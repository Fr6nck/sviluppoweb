<?php
/**
 * Aggiornatore di Welcome MyHouse — per quando l'estrazione dal Gestore file dell'hosting non va a segno.
 *
 * Si caricano DUE file nella cartella del sito (quella che contiene index.php e la cartella app/):
 *   - aggiorna-welcomemyhouse.php   (questo file)
 *   - aggiorna-welcomemyhouse.zip   (il pacchetto: index.php, controllo.php, .htaccess, web.config, app/, assets/)
 * poi si apre nel browser  https://IL-SITO/aggiorna-welcomemyhouse.php?chiave=LA-CHIAVE  e si preme «Aggiorna adesso».
 *
 * Cosa fa, in ordine:
 *   1. controlla di essere nella cartella giusta, che lo zip sia proprio quello atteso (impronta SHA-256) e che i file
 *      si possano scrivere; se qualcosa non torna si ferma senza toccare niente;
 *   2. estrae lo zip in una cartella d'appoggio dentro app/storage (che dal web non si raggiunge): finché l'estrazione
 *      non è completa il sito resta com'è;
 *   3. mette da parte una copia dei file di adesso (app/storage/copie-aggiornamento/…/prima);
 *   4. sposta i file nuovi al loro posto, uno per uno;
 *   5. sposta nella stessa copia gli avanzi di un vecchio caricamento finito un livello troppo in alto
 *      (src/, views/, lang/, migrations/, tools/, config.php… accanto a index.php: il sito non li usa);
 *   6. svuota la memoria del codice PHP (OPcache), cancella lo zip e sé stesso.
 * NON tocca mai app/storage (database, foto, registri, sessioni) né app/config.local.php (le chiavi).
 *
 * La chiave nell'indirizzo serve perché nessun altro possa avviarlo; senza, risponde «Pagina non trovata».
 * CHIAVE e IMPRONTA si scrivono quando si prepara il pacchetto (strumenti/prepara-aggiornatore.sh).
 */
const CHIAVE = '__CHIAVE__';
const IMPRONTA = '__IMPRONTA__';
const PACCHETTO = 'aggiorna-welcomemyhouse.zip';
const VERSIONE = '__VERSIONE__';
/** Quello che lo zip può portare, e quello che non si tocca mai. */
const AMMESSI = ['index.php', 'controllo.php', '.htaccess', 'web.config', 'app', 'assets'];
const MAI = ['app/storage', 'app/config.local.php', 'app/config.local.bak.php'];
/** Gli avanzi accanto a index.php (il contenuto di app/ caricato per sbaglio nella radice). */
const AVANZI = ['src', 'views', 'lang', 'migrations', 'tools', 'config.php', 'config.local.esempio.php', 'LEGGIMI.md'];

header('Content-Type: text/html; charset=utf-8');
header('Cache-Control: no-store');
header('X-Robots-Tag: noindex, nofollow');
// Il modello non ancora preparato (chiave «__…») non si avvia mai; senza la chiave giusta, «Pagina non trovata».
if (str_starts_with(CHIAVE, '__') || strlen(CHIAVE) < 32 || !is_string($_GET['chiave'] ?? null) || !hash_equals(CHIAVE, $_GET['chiave'])) { http_response_code(404); exit('Pagina non trovata.'); }
@set_time_limit(300);
@ignore_user_abort(true);

$qui = __DIR__;
$e = fn(string $s) => htmlspecialchars($s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');

/** Tutti i file sotto una cartella, come percorsi relativi. */
function file_sotto(string $dir): array
{
    $out = [];
    $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::LEAVES_ONLY);
    foreach ($it as $f) if ($f->isFile() && !$f->isLink()) $out[] = ltrim(str_replace('\\', '/', substr($f->getPathname(), strlen($dir))), '/');
    sort($out);
    return $out;
}
function vietato(string $rel): bool
{
    foreach (MAI as $m) if ($rel === $m || str_starts_with($rel, $m . '/')) return true;
    return false;
}
function ammesso(string $rel): bool
{
    if ($rel === '' || str_contains($rel, '..') || $rel[0] === '/' || str_contains($rel, "\0")) return false;
    return in_array(explode('/', $rel)[0], AMMESSI, true) && !vietato($rel);
}
function togli_cartella(string $dir): void
{
    if (!is_dir($dir)) return;
    $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST);
    foreach ($it as $f) { $f->isDir() && !$f->isLink() ? @rmdir($f->getPathname()) : @unlink($f->getPathname()); }
    @rmdir($dir);
}
function pagina(string $titolo, string $corpo): never
{
    echo '<!doctype html><html lang="it"><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><meta name="robots" content="noindex">'
       . '<title>' . htmlspecialchars($titolo) . '</title><style>body{margin:0;background:#faf5ec;color:#231b12;font:16px/1.55 system-ui,-apple-system,"Segoe UI",sans-serif}'
       . 'main{max-width:680px;margin:40px auto;padding:0 20px}h1{font:400 34px/1.1 Georgia,serif;margin:0 0 12px}li{margin:6px 0}'
       . '.ok{color:#1f6b3f;font-weight:600}.no{color:#9c2b20;font-weight:600}.nota{background:#f9edd2;border-radius:16px;padding:14px 18px}'
       . '.err{background:#f8e3df;color:#9c2b20;border-radius:16px;padding:14px 18px}button{font:inherit;font-weight:600;background:#b4451f;color:#fff8f2;border:0;border-radius:999px;'
       . 'padding:14px 28px;cursor:pointer}button:focus-visible,a:focus-visible{outline:2px solid #b4451f;outline-offset:2px}code{background:#f1e9db;padding:1px 5px;border-radius:5px}'
       . 'a{color:#b4451f}</style><main><h1>' . htmlspecialchars($titolo) . '</h1>' . $corpo . '</main></html>';
    exit;
}

// ------------------------------------------------------------------ i controlli (non toccano niente)
$zip = $qui . '/' . PACCHETTO;
$controlli = [];
$giusta = is_file("$qui/index.php") && is_dir("$qui/app/src") && is_file("$qui/app/config.php") && is_dir("$qui/app/storage");
$controlli[] = [$giusta, 'La cartella è quella del sito (c\'è index.php e la cartella app/ con src e storage).',
                'Questa non è la cartella del sito: i due file vanno caricati dove stanno index.php e la cartella app/ (su Hostinger: domains → il tuo dominio → public_html).'];
$installato = $giusta && (is_file("$qui/app/storage/instance.php") || is_file("$qui/app/config.local.php"));
$controlli[] = [$installato, 'Il sito è installato (i suoi dati sono in app/storage, e lì restano).', 'In app/storage non trovo i dati del sito: fermo tutto, per non aggiornare la cartella sbagliata.'];
$cePacchetto = is_file($zip);
$controlli[] = [$cePacchetto, 'Il pacchetto ' . PACCHETTO . ' è qui accanto.', 'Manca ' . PACCHETTO . ': caricalo nella stessa cartella di questo file.'];
$impronta = $cePacchetto ? (string) @hash_file('sha256', $zip) : '';
$controlli[] = [$cePacchetto && hash_equals(IMPRONTA, $impronta), 'Il pacchetto è quello giusto, intero (impronta verificata).',
                'Il pacchetto non è quello atteso, o il caricamento si è interrotto: ricaricalo (deve pesare ' . '__PESO__' . ').'];
$estrattore = class_exists('ZipArchive') ? 'zip' : (class_exists('PharData') ? 'phar' : '');
$controlli[] = [$estrattore !== '', 'Il server sa aprire gli zip.', 'Su questo server PHP non sa aprire gli zip (manca l\'estensione zip): attivala dal pannello dell\'hosting, in «Configurazione PHP».'];
$scrivibile = $giusta && is_writable($qui) && is_writable("$qui/index.php") && is_writable("$qui/app") && is_writable("$qui/app/src") && is_writable("$qui/app/storage") && (!is_dir("$qui/assets") || is_writable("$qui/assets"));
$controlli[] = [$scrivibile, 'I file del sito si possono sostituire.', 'I file del sito non si possono scrivere (permessi): controlla che cartelle e file siano del tuo utente, permessi 755 e 644.'];
$tuttoOk = !array_filter($controlli, fn($c) => !$c[0]);
$elenco = '<ul>' . implode('', array_map(fn($c) => '<li><span class="' . ($c[0] ? 'ok">OK' : 'no">NO') . '</span> · ' . $e($c[0] ? $c[1] : $c[2]) . '</li>', $controlli)) . '</ul>';

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST' || ($_POST['vai'] ?? '') !== '1') {
    $avanzi = array_values(array_filter(AVANZI, fn($a) => file_exists("$qui/$a")));
    pagina('Aggiornamento di Welcome MyHouse', '<p>Versione del pacchetto: <b>' . $e(VERSIONE) . '</b>.</p>' . $elenco
        . ($tuttoOk
            ? '<p class="nota">Premendo il bottone: i file del programma vengono sostituiti con quelli nuovi; <b>database, foto, registri (app/storage) e chiavi (app/config.local.php) non si toccano</b>. '
              . 'Una copia dei file di adesso resta in <code>app/storage/copie-aggiornamento</code>.'
              . ($avanzi ? ' Vengono messi nella stessa copia anche gli avanzi di un vecchio caricamento accanto a index.php (<code>' . implode('</code>, <code>', array_map($e, $avanzi)) . '</code>): il sito non li usa.' : '')
              . ' Alla fine questo file e lo zip si cancellano da soli.</p>'
              . '<form method="post"><input type="hidden" name="vai" value="1"><button type="submit">Aggiorna adesso</button></form>'
              . '<p><small>Dura pochi secondi: non chiudere la pagina finché non compare l\'esito.</small></p>'
            : '<p class="err">Non posso aggiornare finché i punti «NO» qui sopra non sono a posto. Non ho toccato niente.</p>'));
}
if (!$tuttoOk) pagina('Aggiornamento non partito', $elenco . '<p class="err">Non ho toccato niente.</p>');

// ------------------------------------------------------------------ l'aggiornamento
$blocco = @fopen("$qui/app/storage/aggiornamento.lock", 'c');
if (!$blocco || !flock($blocco, LOCK_EX | LOCK_NB)) pagina('Aggiornamento già in corso', '<p class="nota">Un altro aggiornamento sta girando proprio adesso: aspetta un minuto e ricarica il sito.</p>');
$base = "$qui/app/storage/copie-aggiornamento/" . date('Y-m-d-His');
$nuovo = "$base/nuovo"; $prima = "$base/prima"; $messi = "$base/avanzi";
$fallito = function (string $perche, bool $toccato) use ($e, $nuovo, $blocco, $qui): never {
    togli_cartella($nuovo);
    @flock($blocco, LOCK_UN); @fclose($blocco); @unlink("$qui/app/storage/aggiornamento.lock");
    pagina('Aggiornamento non riuscito', '<p class="err">' . $e($perche) . '</p><p>' . ($toccato
        ? 'Alcuni file sono già stati sostituiti: <b>ricarica questa pagina e premi di nuovo «Aggiorna adesso»</b> (riparte da capo, senza danni). Se si ripete, i file di prima sono in <code>app/storage/copie-aggiornamento</code>.'
        : 'Il sito è rimasto com\'era: non ho sostituito nessun file.') . '</p>');
};
if (!@mkdir($nuovo, 0755, true) && !is_dir($nuovo)) $fallito('Non riesco a creare la cartella d\'appoggio in app/storage.', false);

// 2 · Si estrae tutto nella cartella d'appoggio: finché non è completo, il sito non cambia.
try {
    if ($estrattore === 'zip') {
        $z = new ZipArchive();
        if ($z->open($zip) !== true) throw new RuntimeException('lo zip non si apre');
        for ($i = 0; $i < $z->numFiles; $i++) {
            $nome = (string) $z->getNameIndex($i);
            if (str_ends_with($nome, '/')) continue;
            if (!ammesso($nome)) throw new RuntimeException('nel pacchetto c\'è un file che non dovrebbe esserci: ' . $nome);
        }
        if (!$z->extractTo($nuovo)) throw new RuntimeException('estrazione interrotta (spazio su disco?)');
        $attesi = 0;
        for ($i = 0; $i < $z->numFiles; $i++) if (!str_ends_with((string) $z->getNameIndex($i), '/')) $attesi++;
        $z->close();
    } else {
        $p = new PharData($zip);
        $p->extractTo($nuovo, null, true);
        $attesi = iterator_count(new RecursiveIteratorIterator($p));
    }
} catch (Throwable $x) { $fallito('Non riesco a estrarre il pacchetto: ' . $x->getMessage() . '.', false); }
$file = file_sotto($nuovo);
foreach ($file as $rel) if (!ammesso($rel)) $fallito('Nel pacchetto c\'è un file che non dovrebbe esserci (' . $rel . ').', false);
if (count($file) < $attesi || !in_array('index.php', $file, true) || !in_array('app/src/Config.php', $file, true)) $fallito('Il pacchetto estratto è incompleto (' . count($file) . ' file su ' . $attesi . ').', false);

// 3 · La copia dei file di adesso (solo il programma: mai app/storage né le chiavi).
$daCopiare = [];
foreach (AMMESSI as $a) {
    if (is_file("$qui/$a")) $daCopiare[] = $a;
    elseif (is_dir("$qui/$a")) foreach (file_sotto("$qui/$a") as $r) if (!vietato("$a/$r")) $daCopiare[] = "$a/$r";
}
foreach ($daCopiare as $rel) {
    $dst = "$prima/$rel";
    if (!is_dir(dirname($dst)) && !@mkdir(dirname($dst), 0755, true) && !is_dir(dirname($dst))) $fallito('Non riesco a fare la copia dei file di adesso.', false);
    if (!@copy("$qui/$rel", $dst)) $fallito('Non riesco a copiare ' . $rel . ' (spazio su disco?).', false);
}

// 4 · I file nuovi al loro posto (index.php per ultimo: fino a lì gira ancora il sito di prima).
usort($file, fn($a, $b) => ($a === 'index.php') <=> ($b === 'index.php') ?: strcmp($a, $b));
$fatti = 0;
foreach ($file as $rel) {
    $src = "$nuovo/$rel"; $dst = "$qui/$rel";
    if (!is_dir(dirname($dst)) && !@mkdir(dirname($dst), 0755, true) && !is_dir(dirname($dst))) $fallito('Non riesco a creare la cartella di ' . $rel . '.', $fatti > 0);
    if (is_dir($dst)) $fallito('Al posto del file ' . $rel . ' sul server c\'è una cartella: toglila e riprova.', $fatti > 0);
    if (!@rename($src, $dst) && !(@copy($src, $dst) && @unlink($src))) $fallito('Non riesco a scrivere ' . $rel . ' (permessi?).', $fatti > 0);
    @chmod($dst, 0644);
    if (function_exists('opcache_invalidate') && str_ends_with($rel, '.php')) @opcache_invalidate($dst, true);
    $fatti++;
}

// 5 · Gli avanzi accanto a index.php: da parte, nella copia (il sito legge app/, non loro).
$spostati = [];
if (is_file("$qui/app/src/Config.php") && is_file("$qui/app/config.php")) {
    foreach (AVANZI as $a) {
        if (!file_exists("$qui/$a")) continue;
        if (!is_dir($messi)) @mkdir($messi, 0755, true);
        if (@rename("$qui/$a", "$messi/$a")) $spostati[] = $a;
    }
}

// 6 · Pulizia: memoria del codice, cartella d'appoggio, zip e questo file.
if (function_exists('opcache_reset')) @opcache_reset();
clearstatcache();
togli_cartella($nuovo);
$riuscito = is_file("$qui/app/src/Blog.php") && is_file("$qui/assets/blog-editor.js") && str_contains((string) @file_get_contents("$qui/index.php"), 'routes_blog');
$tolti = @unlink($zip);
$tolti = @unlink(__FILE__) && $tolti;
@flock($blocco, LOCK_UN); @fclose($blocco); @unlink("$qui/app/storage/aggiornamento.lock");

pagina($riuscito ? 'Aggiornamento fatto.' : 'Aggiornamento finito, ma qualcosa non torna',
    '<p>' . ($riuscito ? '<span class="ok">OK</span> · ' . $fatti . ' file aggiornati alla versione <b>' . $e(VERSIONE) . '</b>.'
                       : '<span class="no">Attenzione</span> · ho sostituito ' . $fatti . ' file ma non trovo quelli del Blog: scrivici cosa vedi qui.') . '</p>'
    . ($spostati ? '<p>Messi da parte gli avanzi del vecchio caricamento: <code>' . implode('</code>, <code>', array_map($e, $spostati)) . '</code>.</p>' : '')
    . '<p class="nota">Adesso:</p><ol><li><a href="./">Apri il sito</a>: alla prima apertura il database si aggiorna da solo (qualche secondo). Il logo deve dire «Welcome MyHouse».</li>'
    . '<li>Entra in Amministrazione → Sistema → Cache → «Svuota tutto».</li><li>Il Blog è in Amministrazione, nel menu a sinistra in fondo: gruppo «Sito» → «Blog» (oppure aggiungi <code>/admin/blog</code> all\'indirizzo).</li></ol>'
    . '<p><small>La copia dei file di prima è in <code>app/storage/copie-aggiornamento/' . $e(basename($base)) . '</code> (dal web non si raggiunge): tra qualche settimana la puoi cancellare.'
    . ($tolti ? ' Questo file e lo zip si sono cancellati da soli.' : ' <b>Cancella a mano dal Gestore file <code>aggiorna-welcomemyhouse.php</code> e <code>' . PACCHETTO . '</code></b>: non si sono potuti cancellare da soli.') . '</small></p>');
