<?php
/**
 * Piattaforma ChiMangia — manutenzione: backup del database, controlli di sistema,
 * esportazione ed eliminazione dei dati di un locale.
 * Caricato solo dove serve (super admin e lavori giornalieri).
 */
declare(strict_types=1);

defined('CM_ROOT') || exit;

/* ---------- Backup ---------- */

function backup_dir(): string
{
    $dir = storage_path('backups');
    if (!is_dir($dir)) {
        @mkdir($dir, 0700, true);
        @file_put_contents($dir . '/.htaccess', "Require all denied\n");
    }
    return $dir;
}

function db_prefix(): string
{
    return (string) preg_replace('/[^a-z0-9_]/i', '', (string) (cfg('db', [])['prefix'] ?? 'cm_'));
}

/** Tabelle dell'installazione (solo quelle con il prefisso configurato). */
function db_tables(): array
{
    $like = str_replace(['\\', '_', '%'], ['\\\\', '\\_', '\\%'], db_prefix()) . '%';
    return q('SHOW TABLES LIKE ' . db()->quote($like))->fetchAll(PDO::FETCH_COLUMN);
}

/**
 * Crea un backup completo del database (struttura e dati) nella cartella dati privata.
 * Le tabelle di servizio (tentativi di accesso, limiti, token) vengono salvate vuote.
 * Il file viene scritto con un nome provvisorio (.part) e prende il nome definitivo solo quando è completo:
 * un backup interrotto a metà (memoria, tempo, disco pieno) non può passare per buono.
 * Restituisce il nome del file; se qualcosa va storto lancia un'eccezione e non lascia file a metà.
 */
function backup_create(string $label = 'manuale'): string
{
    @set_time_limit(300);
    $pdo = db();
    $dir = backup_dir();
    if (!is_dir($dir) || !is_writable($dir)) {
        throw new RuntimeException('La cartella dei backup non è scrivibile.');
    }
    // Un backup alla volta: due richieste arrivate insieme non devono scriverne due.
    $lock = $pdo->quote('cm_backup_' . db_prefix());
    if ((int) $pdo->query('SELECT GET_LOCK(' . $lock . ', 0)')->fetchColumn() !== 1) {
        throw new RuntimeException('Un altro backup è già in corso: riprova tra un minuto.');
    }
    $gz = function_exists('gzopen');
    $label = preg_replace('/[^a-z]/', '', $label) ?: 'manuale';
    $name = 'chimangia-db-' . date('Ymd-His') . '-' . $label . '-' . bin2hex(random_bytes(16)) . '.sql' . ($gz ? '.gz' : '');
    $path = $dir . '/' . $name;
    $tmp = $path . '.part';
    $h = null;
    $mysql = $pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql';
    try {
        foreach (glob($dir . '/*.part') ?: [] as $old) {     // resti di un backup interrotto in passato
            if (time() - (int) filemtime($old) > 3600) {
                @unlink($old);
            }
        }
        $tables = db_tables();
        $h = $gz ? gzopen($tmp, 'wb6') : fopen($tmp, 'wb');
        if (!$h) {
            throw new RuntimeException('La cartella dei backup non è scrivibile.');
        }
        $w = static function (string $s) use ($h, $gz): void {
            $n = $gz ? gzwrite($h, $s) : fwrite($h, $s);
            if ($s !== '' && ($n === false || $n === 0)) {
                throw new RuntimeException('Scrittura del backup non riuscita: forse lo spazio è finito.');
            }
        };
        $skipData = array_map(static fn ($t) => db_prefix() . $t, ['login_attempts', 'pf_rate', 'pf_tokens', 'contact_rate', 'password_resets']);
        $w("-- ChiMangia " . CM_VERSION . " · backup del " . date('d/m/Y H:i') . "\nSET NAMES utf8mb4;\nSET FOREIGN_KEY_CHECKS = 0;\n\n");
        $rowsOut = 0;
        foreach ($tables as $table) {
            $st = $pdo->query('SHOW CREATE TABLE `' . $table . '`');
            $create = $st->fetch(PDO::FETCH_NUM);
            $st->closeCursor();
            $w("DROP TABLE IF EXISTS `$table`;\n" . $create[1] . ";\n\n");
            if (in_array($table, $skipData, true)) {
                continue;
            }
            // Le righe si leggono a flusso, una alla volta: una tabella grande non deve stare tutta in memoria.
            if ($mysql) {
                $pdo->setAttribute(PDO::MYSQL_ATTR_USE_BUFFERED_QUERY, false);
            }
            $st = $pdo->query('SELECT * FROM `' . $table . '`');
            $batch = [];
            while ($row = $st->fetch(PDO::FETCH_NUM)) {
                $vals = array_map(static fn ($v) => $v === null ? 'NULL' : (is_int($v) || is_float($v) ? (string) $v : $pdo->quote((string) $v)), $row);
                $batch[] = '(' . implode(',', $vals) . ')';
                $rowsOut++;
                if (count($batch) >= 200) {
                    $w("INSERT INTO `$table` VALUES\n" . implode(",\n", $batch) . ";\n");
                    $batch = [];
                }
            }
            $st->closeCursor();
            if ($mysql) {
                $pdo->setAttribute(PDO::MYSQL_ATTR_USE_BUFFERED_QUERY, true);
            }
            if ($batch) {
                $w("INSERT INTO `$table` VALUES\n" . implode(",\n", $batch) . ";\n");
            }
            $w("\n");
        }
        $w("SET FOREIGN_KEY_CHECKS = 1;\n-- fine del backup: " . count($tables) . " tabelle, $rowsOut righe\n");
        $closed = $gz ? gzclose($h) : fclose($h);
        $h = null;
        if (!$closed || !is_file($tmp) || filesize($tmp) < 200 || !@rename($tmp, $path)) {
            throw new RuntimeException('Il file del backup non è stato completato.');
        }
        @chmod($path, 0600);
        return $name;
    } catch (Throwable $e) {
        if ($h) {
            $gz ? @gzclose($h) : @fclose($h);
        }
        @unlink($tmp);
        throw $e;
    } finally {
        if ($mysql) {
            $pdo->setAttribute(PDO::MYSQL_ATTR_USE_BUFFERED_QUERY, true);
        }
        $pdo->query('SELECT RELEASE_LOCK(' . $lock . ')')->closeCursor();
    }
}

/**
 * Backup automatico del giorno. Si considera fatto solo quando il file è completo; se non riesce,
 * resta scritto il motivo e si riprova dopo tre ore (non a ogni richiesta dei visitatori).
 */
function backup_auto_run(): void
{
    if (!setting('pf_backup_auto', true) || (string) setting('pf_backup_ok_day', '') === today()) {
        return;
    }
    if (time() - (int) setting('pf_backup_try_at', 0) < 3 * 3600) {
        return;
    }
    // Segnato prima di cominciare: se il processo muore a metà (memoria, tempo) il tentativo risulta comunque.
    setting_set('pf_backup_try_at', time());
    try {
        backup_create('automatico');
        backup_prune((int) setting('pf_backup_keep', 7));
        setting_set('pf_backup_ok_day', today());
        setting_set('pf_backup_error', '');
    } catch (Throwable $e) {
        setting_set('pf_backup_error', mb_substr($e->getMessage(), 0, 200));
        log_message('Backup automatico non riuscito: ' . $e->getMessage());
    }
}

/**
 * Esito del backup automatico: ['state' => ok|warn|bad, 'text' => frase].
 * «bad» quando l'ultimo tentativo non ha prodotto un file completo.
 */
function backup_auto_status(): array
{
    if (!setting('pf_backup_auto', true)) {
        return ['state' => 'warn', 'text' => 'spento: i backup si fanno solo a mano'];
    }
    $okDay = (string) setting('pf_backup_ok_day', '');
    $try = (int) setting('pf_backup_try_at', 0);
    $err = (string) setting('pf_backup_error', '');
    if ($okDay === today()) {
        return ['state' => 'ok', 'text' => 'fatto oggi'];
    }
    if ($try > 0 && time() - $try > 600 && date('Y-m-d', $try) > $okDay) {
        return ['state' => 'bad', 'text' => 'non riuscito il ' . date('d/m/Y \\a\\l\\l\\e H:i', $try) . ($err !== '' ? ' (' . $err . ')' : ' (interrotto: memoria o tempo del server)')
            . ' · ultimo riuscito: ' . ($okDay !== '' ? date('d/m/Y', (int) strtotime($okDay)) : 'mai') . ' · nuovo tentativo dopo le ' . date('H:i', $try + 3 * 3600)];
    }
    return ['state' => $okDay !== '' && $okDay >= day_add(today(), -2) ? 'ok' : 'warn', 'text' => $okDay !== '' ? 'ultimo il ' . date('d/m/Y', (int) strtotime($okDay)) : 'non ancora eseguito'];
}

/**
 * Zip di tutte le immagini caricate (foto dei menù e immagini del sito): il backup del database non le contiene.
 * Restituisce il percorso di un file temporaneo da inviare e poi cancellare.
 */
function uploads_zip(): string
{
    if (!class_exists('ZipArchive')) {
        throw new RuntimeException('Su questo server manca l\'estensione zip: scarica la cartella uploads/ dal pannello dell\'hosting.');
    }
    @set_time_limit(300);
    $tmp = backup_dir() . '/immagini-' . bin2hex(random_bytes(4)) . '.zip.part';
    $zip = new ZipArchive();
    if ($zip->open($tmp, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
        throw new RuntimeException('Non riesco a creare lo zip nella cartella dei backup.');
    }
    $n = 0;
    foreach (glob(CM_ROOT . '/uploads/*') ?: [] as $f) {
        if (is_file($f) && preg_match('/\.(jpe?g|png|webp|gif|svg|avif)$/i', $f)) {
            $zip->addFile($f, 'uploads/' . basename($f));
            $n++;
        }
    }
    if ($n === 0) {
        $zip->addFromString('uploads/LEGGIMI.txt', "Nessuna immagine caricata.\n");
    }
    if (!$zip->close()) {
        @unlink($tmp);
        throw new RuntimeException('Lo zip delle immagini non è stato completato.');
    }
    return $tmp;
}

/** @return list<array{name:string,size:int,time:int,auto:bool}> dal più recente */
function backup_list(): array
{
    $out = [];
    foreach (glob(backup_dir() . '/chimangia-db-*.sql*') ?: [] as $f) {
        if (!preg_match('/\.sql(\.gz)?$/', $f)) {
            continue;      // file provvisori (.part): non sono backup completi
        }
        $out[] = ['name' => basename($f), 'size' => (int) filesize($f), 'time' => (int) filemtime($f), 'auto' => str_contains(basename($f), '-automatico-')];
    }
    usort($out, static fn ($a, $b) => $b['time'] <=> $a['time']);
    return $out;
}

function backup_path(string $name): ?string
{
    if (!preg_match('/^chimangia-db-[0-9]{8}-[0-9]{6}-[a-z]+-[a-f0-9]{6}([a-f0-9]{26})?\.sql(\.gz)?$/', $name)) {      // 6 cifre fino alla 5.4.0, poi 32
        return null;
    }
    $p = backup_dir() . '/' . $name;
    return is_file($p) ? $p : null;
}

/** Tiene solo gli ultimi $keep backup automatici (quelli manuali non vengono toccati). */
function backup_prune(int $keep): void
{
    $auto = array_values(array_filter(backup_list(), static fn ($b) => $b['auto']));
    foreach (array_slice($auto, max(1, $keep)) as $b) {
        @unlink(backup_dir() . '/' . $b['name']);
    }
}

function bytes_it(int $b): string
{
    if ($b >= 1048576) {
        return number_format($b / 1048576, 1, ',', '.') . ' MB';
    }
    return number_format(max(1, (int) round($b / 1024)), 0, ',', '.') . ' KB';
}

/* ---------- Stato del sistema ---------- */

function db_size(): int
{
    $like = str_replace(['\\', '_', '%'], ['\\\\', '\\_', '\\%'], db_prefix()) . '%';
    return (int) q_value('SELECT COALESCE(SUM(data_length + index_length), 0) FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name LIKE ?', [$like]);
}

/** @return list<array{0:string,1:string,2:string}> [voce, valore, stato: ok|warn|bad] */
function system_checks(): array
{
    $c = [];
    $c[] = ['Versione ChiMangia', CM_VERSION . ' (database ' . (string) setting('db_version', '?') . ')', (string) setting('db_version', '') === CM_VERSION ? 'ok' : 'warn'];
    $c[] = ['PHP', PHP_VERSION, version_compare(PHP_VERSION, '8.1.0', '>=') ? 'ok' : 'bad'];
    foreach (['pdo_mysql' => 'bad', 'mbstring' => 'bad', 'openssl' => 'bad', 'fileinfo' => 'warn', 'gd' => 'warn', 'zlib' => 'warn'] as $ext => $level) {
        $c[] = ['Estensione ' . $ext, extension_loaded($ext) ? 'presente' : 'assente', extension_loaded($ext) ? 'ok' : $level];
    }
    $c[] = ['Database', (string) q_value('SELECT VERSION()') . ' · ' . bytes_it(db_size()), 'ok'];
    foreach (['cache' => 'Cache delle pagine', 'logs' => 'Registro errori', 'sessions' => 'Sessioni del pannello', 'sessions-staff' => 'Sessioni dei locali', 'sessions-guest' => 'Sessioni degli ospiti', 'backups' => 'Backup'] as $dir => $label) {
        $p = storage_path($dir);
        if (!is_dir($p)) {
            @mkdir($p, 0700, true);
        }
        $c[] = [$label, is_writable($p) ? 'scrivibile' : 'non scrivibile', is_writable($p) ? 'ok' : 'bad'];
    }
    // Dati privati (backup, registro, sessioni) dentro la cartella del sito: protetti solo da .htaccess.
    $inside = str_starts_with(str_replace('\\', '/', (string) realpath(storage_path())) . '/', str_replace('\\', '/', (string) realpath(CM_ROOT)) . '/');
    $c[] = ['Cartella dei dati privati', $inside ? 'dentro la cartella del sito: protetta solo da .htaccess, meglio spostarla fuori (vedi README)' : 'fuori dalla cartella del sito', $inside ? 'warn' : 'ok'];
    $c[] = ['Cartella delle immagini', is_writable(CM_ROOT . '/uploads') ? 'scrivibile' : 'non scrivibile', is_writable(CM_ROOT . '/uploads') ? 'ok' : 'bad'];
    $c[] = ['HTTPS', is_https() ? 'attivo' : 'non attivo', is_https() ? 'ok' : 'warn'];
    $c[] = ['Invio email', (string) setting('mail_transport', 'mail') === 'smtp' ? 'SMTP' : 'mail() del server', (string) setting('mail_transport', 'mail') === 'smtp' ? 'ok' : 'warn'];
    $pending = (int) q_value('SELECT COUNT(*) FROM ' . t('outbox') . ' WHERE sent_at IS NULL AND attempts < 3');
    $failed = (int) q_value('SELECT COUNT(*) FROM ' . t('outbox') . ' WHERE sent_at IS NULL AND attempts >= 3');
    $c[] = ['Email in coda', $pending . ' da inviare · ' . $failed . ' non riuscite', $failed > 0 ? 'warn' : 'ok'];
    $tick = (int) setting('pf_tick_at', 0);
    $c[] = ['Lavori periodici', $tick ? 'ultima esecuzione ' . date('d/m/Y H:i', $tick) : 'mai eseguiti', $tick && time() - $tick < 86400 ? 'ok' : 'warn'];
    $last = backup_list()[0] ?? null;
    $c[] = ['Ultimo backup', $last ? date('d/m/Y H:i', $last['time']) . ' · ' . bytes_it($last['size']) : 'nessuno', $last && time() - $last['time'] < 3 * 86400 ? 'ok' : 'warn'];
    $ba = backup_auto_status();
    $c[] = ['Backup automatico', $ba['text'], $ba['state']];
    $c[] = ['Cartella install/', is_file(CM_ROOT . '/install/index.php') ? 'ancora presente: va cancellata' : 'rimossa', is_file(CM_ROOT . '/install/index.php') ? 'warn' : 'ok'];
    $c[] = ['Modalità sviluppo', cfg('debug', false) ? 'attiva: gli errori sono visibili' : 'spenta', cfg('debug', false) ? 'warn' : 'ok'];
    return $c;
}

/** Ultime righe di un file di testo (per il registro degli errori). */
function log_tail(string $file, int $lines = 80): string
{
    if (!is_file($file) || !is_readable($file)) {
        return '';
    }
    $size = (int) filesize($file);
    $h = fopen($file, 'rb');
    if (!$h) {
        return '';
    }
    fseek($h, max(0, $size - 60000));
    $data = (string) stream_get_contents($h);
    fclose($h);
    return implode("\n", array_slice(explode("\n", trim($data)), -$lines));
}

function error_log_file(): string
{
    return storage_path('logs') . '/php-errors.log';
}

/* ---------- Dati di un locale ---------- */

const PF_VENUE_TABLES = ['staff', 'companies', 'guests', 'rooms', 'nights', 'menus', 'bookings', 'extras', 'requests', 'notices', 'events', 'outbox'];

/** Tutti i dati del locale in un array (senza le password), per l'esportazione in JSON. */
function venue_export(int $venueId): array
{
    $venue = q_one('SELECT * FROM ' . t('venues') . ' WHERE id = ?', [$venueId]);
    if (!$venue) {
        return [];
    }
    unset($venue['notes']);      // note interne del fornitore: non sono dati del cliente
    $out = ['esportato_il' => now(), 'versione' => CM_VERSION, 'locale' => $venue];
    foreach (PF_VENUE_TABLES as $table) {
        if ($table === 'outbox') {
            continue;
        }
        $rows = q('SELECT * FROM ' . t($table) . ' WHERE venue_id = ?', [$venueId])->fetchAll();
        foreach ($rows as &$r) {
            unset($r['password_hash']);
        }
        unset($r);
        $out[$table] = $rows;
    }
    return $out;
}

/**
 * Elimina il locale con tutti i suoi dati e le foto dei menù. Irreversibile.
 * Le righe si cancellano in un'unica transazione (o tutte o nessuna); le foto solo dopo, a cancellazione riuscita.
 */
function venue_delete(int $venueId): void
{
    $photos = q('SELECT photo FROM ' . t('menus') . " WHERE venue_id = ? AND photo <> ''", [$venueId])->fetchAll(PDO::FETCH_COLUMN);
    $pdo = db();
    $own = !$pdo->inTransaction();
    if ($own) {
        $pdo->beginTransaction();
    }
    try {
        foreach (PF_VENUE_TABLES as $table) {
            q('DELETE FROM ' . t($table) . ' WHERE venue_id = ?', [$venueId]);
        }
        q('DELETE FROM ' . t('venues') . ' WHERE id = ?', [$venueId]);
        if ($own) {
            $pdo->commit();
        }
    } catch (Throwable $e) {
        if ($own) {
            $pdo->rollBack();
        }
        throw $e;
    }
    foreach ($photos as $photo) {
        pf_image_delete((string) $photo);
    }
}
