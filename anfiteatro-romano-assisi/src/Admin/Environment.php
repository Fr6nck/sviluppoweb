<?php
declare(strict_types=1);

namespace App\Admin;

use App\Storage\JsonStore;
use App\Support\Env;

/**
 * The .env editor: reads, validates and rewrites the configuration file.
 * Rules it keeps: a secret is never given back to the page (only "set, N characters"); only the lines that
 * change are rewritten, comments and unknown lines stay; the file is copied before every write; the log holds
 * who changed which keys, never a value.
 */
final class Environment
{
    public const KEEP = 10;
    private const LOG = 'config-log';
    private const LOG_KEEP = 50;

    public const GROUPS = ['site' => 'Sito', 'booking' => 'Prenotazioni', 'payment' => 'Pagamento online', 'mail' => 'E-mail', 'codes' => 'Codici'];

    /**
     * type: text | url | email | emails | int | bool | select | host | locale | locales | secret.
     * "default" is what the site uses when the line is missing: shown in the form so that saving it changes nothing.
     */
    private const FIELDS = [
        'APP_ENV' => ['site', 'Ambiente', 'select', 'Decide quanto è severa la Verifica: in produzione le mancanze gravi bloccano la pubblicazione.',
            'options' => ['local' => 'Sviluppo (local)', 'staging' => 'Prova (staging)', 'production' => 'Produzione (production)'], 'default' => 'local', 'required' => true],
        'APP_URL' => ['site', 'Indirizzo del sito', 'url', 'Completo, con https:// e senza barra finale. Finisce nelle e-mail, nei link di pagamento e nei calendari per Booking.com e Airbnb.', 'required' => true],
        'APP_NOINDEX' => ['site', 'Nascondi il sito a Google', 'bool', 'Sì per un sito di prova. No quando il sito deve comparire nelle ricerche.', 'default' => '1'],
        'APP_DEBUG' => ['site', 'Modalità di sviluppo (debug)', 'bool', 'Sempre No su un sito pubblico.', 'default' => '0'],
        'SITE_ACCESS_CODE' => ['site', 'Codice di accesso al sito', 'secret', 'Vuoto: decide la pagina Accesso al sito. Un codice (6–40 lettere, numeri o trattini) chiude il sito con quel codice. La parola off lo tiene aperto.',
            'pattern' => '/^(off|[A-Za-z0-9-]{6,40})$/i', 'patternHelp' => 'Scrivi off oppure un codice di 6–40 lettere, numeri o trattini.'],
        'APP_DEFAULT_LOCALE' => ['site', 'Lingua principale', 'locale', 'La lingua che si apre dall’indirizzo senza lingua.', 'default' => 'it', 'required' => true],
        'APP_LOCALES' => ['site', 'Lingue attive', 'locales', 'Separate da virgola, per esempio it,en. La lingua principale deve esserci.', 'default' => 'it,en', 'required' => true],

        'BOOKING_MIN_NIGHTS' => ['booking', 'Notti minime', 'int', 'Vuoto: vale il numero scritto nella pagina La casa.', 'min' => 1, 'max' => 30],

        'PAYMENT_PROVIDER' => ['payment', 'Pagamento online', 'select', 'Spento: il sito raccoglie richieste senza pagamento.', 'options' => ['' => 'Spento', 'sumup' => 'SumUp'], 'default' => ''],
        'PAYMENT_MODE' => ['payment', 'Modalità', 'select', 'In prova si usano le chiavi di prova e non viene addebitato nulla. Reale: soldi veri.', 'options' => ['test' => 'Prova (test)', 'live' => 'Reale (live)'], 'default' => 'test', 'required' => true],
        'SUMUP_API_KEY' => ['payment', 'SumUp: chiave API reale', 'secret', 'Dal pannello SumUp, sezione sviluppatori.'],
        'SUMUP_MERCHANT_CODE' => ['payment', 'SumUp: codice esercente reale', 'text', 'Il codice dell’account che incassa.', 'pattern' => '/^[A-Za-z0-9]{4,20}$/', 'patternHelp' => 'Solo lettere e numeri, da 4 a 20.'],
        'SUMUP_TEST_API_KEY' => ['payment', 'SumUp: chiave API di prova', 'secret', 'Dell’account di prova (sandbox).'],
        'SUMUP_TEST_MERCHANT_CODE' => ['payment', 'SumUp: codice esercente di prova', 'text', 'Dell’account di prova (sandbox).', 'pattern' => '/^[A-Za-z0-9]{4,20}$/', 'patternHelp' => 'Solo lettere e numeri, da 4 a 20.'],

        'MAIL_TRANSPORT' => ['mail', 'Come partono le e-mail', 'select', 'Solo su file non spedisce nulla: serve in sviluppo. In produzione usa SMTP.',
            'options' => ['log' => 'Solo su file (log)', 'smtp' => 'SMTP', 'mail' => 'Funzione mail() del server'], 'default' => 'log', 'required' => true],
        'MAIL_FROM_ADDRESS' => ['mail', 'Mittente', 'email', 'Con SMTP deve essere la casella con cui si accede, altrimenti molti server rifiutano il messaggio.'],
        'MAIL_FROM_NAME' => ['mail', 'Nome del mittente', 'text', 'Vuoto: il nome della casa.'],
        'MAIL_TO_ADDRESS' => ['mail', 'Chi riceve le richieste (riserva)', 'emails', 'Usato solo se nella pagina E-mail non è salvato nessun indirizzo. Fino a 5, separati da virgola.'],
        'MAIL_SMTP_HOST' => ['mail', 'SMTP: server', 'host', 'Per esempio smtp.dominio.it. Senza https:// e senza porta.'],
        'MAIL_SMTP_PORT' => ['mail', 'SMTP: porta', 'int', '465 = cifrata dall’inizio, 587 = STARTTLS.', 'min' => 1, 'max' => 65535, 'default' => '587'],
        'MAIL_SMTP_USER' => ['mail', 'SMTP: utente', 'text', 'Vuoto con una password: si accede con l’indirizzo del mittente.'],
        'MAIL_SMTP_PASSWORD' => ['mail', 'SMTP: password', 'secret', 'La password della casella.'],
        'MAIL_SMTP_ENCRYPTION' => ['mail', 'SMTP: cifratura', 'select', 'Automatica: scelta dalla porta.', 'options' => ['' => 'Automatica', 'ssl' => 'ssl', 'tls' => 'tls', 'none' => 'nessuna'], 'default' => ''],

        'ADMIN_SETUP_TOKEN' => ['codes', 'Codice di attivazione del gestore', 'secret', 'Serve una volta, per creare l’account da /admin/setup?token=… Poi va svuotato.', 'minLength' => 16, 'urlSafe' => true],
        'SUPERADMIN_SETUP_TOKEN' => ['codes', 'Codice di attivazione dell’agenzia', 'secret', 'Serve una volta, per creare l’account da /admin/super?token=… Poi va svuotato.', 'minLength' => 16, 'urlSafe' => true],
        'PREFLIGHT_TOKEN' => ['codes', 'Codice della Verifica', 'secret', 'Apre la Verifica da /preflight/<codice>. Vuoto: solo dalla gestione o dalla riga di comando.', 'minLength' => 24, 'urlSafe' => true],
    ];

    /** @param list<string> $languages languages the site has texts for */
    public function __construct(private readonly string $file, private readonly string $backupDir, private readonly JsonStore $store, private readonly array $languages)
    {
    }

    /** @return array<string, array<string, mixed>> */
    public function fields(): array
    {
        $fields = [];
        foreach (self::FIELDS as $key => $def) {
            [$group, $label, $type, $help] = $def;
            $field = ['group' => $group, 'label' => $label, 'type' => $type, 'help' => $help] + array_slice($def, 4);
            if ($type === 'locale') {
                $field['type'] = 'select';
                $field['options'] = array_combine($this->languages, $this->languages);
            }
            $fields[$key] = $field;
        }
        return $fields;
    }

    public function exists(): bool
    {
        return is_file($this->file);
    }

    /** Can the site rewrite the file (and keep a copy first)? */
    public function writable(): bool
    {
        $target = is_file($this->file) ? is_writable($this->file) && is_writable(dirname($this->file)) : is_writable(dirname($this->file));
        return $target && (is_dir($this->backupDir) ? is_writable($this->backupDir) : is_writable(dirname($this->backupDir)));
    }

    /**
     * What the form shows. Secrets carry no value, only their length.
     * @return array<string, array{value: string, set: bool, length: int, host: bool}>
     */
    public function state(): array
    {
        $file = $this->fileValues();
        $state = [];
        foreach (self::FIELDS as $key => $def) {
            $fromHost = getenv($key);
            $host = $fromHost !== false && $fromHost !== '';
            $value = $host ? $fromHost : ($file[$key] ?? ($def['default'] ?? ''));
            $state[$key] = ['value' => $def[2] === 'secret' ? '' : $value, 'set' => $value !== '', 'length' => mb_strlen($value), 'host' => $host];
        }
        return $state;
    }

    /** Lines of the file this page does not edit: names only. @return list<string> */
    public function otherKeys(): array
    {
        return array_values(array_diff(array_keys($this->fileValues()), array_keys(self::FIELDS)));
    }

    /**
     * Turns the posted form into the list of real changes.
     * @param array<string, mixed> $values posted v[KEY]
     * @param array<string, mixed> $clear posted svuota[KEY], for secrets
     * @return array{0: array<string, string>, 1: array<string, string>} changes, errors
     */
    public function parse(array $values, array $clear): array
    {
        $file = $this->fileValues();
        $changes = [];
        $errors = [];
        foreach ($this->fields() as $key => $field) {
            $fromHost = getenv($key);
            if (($fromHost !== false && $fromHost !== '') || !isset($values[$key]) && !isset($clear[$key])) {
                continue; // set by the hosting (read-only), or not in the form
            }
            $current = $file[$key] ?? ($field['default'] ?? '');
            $raw = is_string($values[$key] ?? '') ? (string) ($values[$key] ?? '') : '';
            if ($field['type'] === 'secret') {
                if (isset($clear[$key])) {
                    $new = '';
                } elseif (trim($raw) === '') {
                    continue; // empty box = keep what is there
                } else {
                    $new = trim($raw);
                }
            } else {
                $new = trim($raw);
            }
            // The reader takes one line per value and strips quotes at the ends: anything else would come back different.
            if (preg_match('/[\x00-\x1F\x7F]/', $raw)) {
                $errors[$key] = 'Il valore non può andare a capo né contenere caratteri di controllo.';
                continue;
            }
            if ($new !== '' && (str_contains('"\'', $new[0]) || str_contains('"\'', $new[strlen($new) - 1]))) {
                $errors[$key] = 'Il valore non può iniziare o finire con le virgolette.';
                continue;
            }
            if (mb_strlen($new) > 500) {
                $errors[$key] = 'Troppo lungo: al massimo 500 caratteri.';
                continue;
            }
            $problem = $new === '' ? (!empty($field['required']) ? 'Questo valore è obbligatorio.' : null) : $this->check($field, $new);
            if ($problem !== null) {
                $errors[$key] = $problem;
            } elseif ($new !== $current) {
                $changes[$key] = $new;
            }
        }
        // One rule across two fields: a main language that is not active would leave the home page without a language.
        $result = $changes + $file;
        $locales = array_filter(array_map('trim', explode(',', $result['APP_LOCALES'] ?? 'it,en')));
        if (!isset($errors['APP_LOCALES'], $errors['APP_DEFAULT_LOCALE']) && !getenv('APP_LOCALES') && !in_array($result['APP_DEFAULT_LOCALE'] ?? 'it', $locales, true)
            && (isset($changes['APP_LOCALES']) || isset($changes['APP_DEFAULT_LOCALE']))) {
            $errors['APP_LOCALES'] = 'La lingua principale deve essere tra le lingue attive.';
        }
        return [$errors ? [] : $changes, $errors];
    }

    /** @param array<string, mixed> $field */
    private function check(array $field, string &$value): ?string
    {
        switch ($field['type']) {
            case 'url':
                $value = rtrim($value, '/');
                $parts = parse_url($value);
                $ok = is_array($parts) && in_array($parts['scheme'] ?? '', ['http', 'https'], true) && preg_match('/^[a-z0-9.-]+$/i', $parts['host'] ?? '')
                    && !isset($parts['query']) && !isset($parts['fragment']) && !isset($parts['user']) && !preg_match('/\s/', $value);
                return $ok ? null : 'Scrivi l’indirizzo completo, per esempio https://www.dominio.it (senza ? o #).';
            case 'email':
                return filter_var($value, FILTER_VALIDATE_EMAIL) ? null : 'Non è un indirizzo e-mail valido.';
            case 'emails':
                $list = array_values(array_filter(array_map('trim', explode(',', $value)), static fn (string $one): bool => $one !== ''));
                foreach ($list as $one) {
                    if (!filter_var($one, FILTER_VALIDATE_EMAIL)) {
                        return 'Non è un indirizzo e-mail valido: ' . $one;
                    }
                }
                $value = implode(',', $list);
                return count($list) > 5 ? 'Al massimo 5 indirizzi.' : null;
            case 'int':
                if (!preg_match('/^\d{1,6}$/', $value) || (int) $value < $field['min'] || (int) $value > $field['max']) {
                    return 'Scrivi un numero intero da ' . $field['min'] . ' a ' . $field['max'] . '.';
                }
                $value = (string) (int) $value;
                return null;
            case 'bool':
                return in_array($value, ['0', '1'], true) ? null : 'Scegli Sì o No.';
            case 'select':
                return array_key_exists($value, $field['options']) ? null : 'Scegli uno dei valori proposti.';
            case 'host':
                return preg_match('/^(?=.{1,253}$)[a-z0-9]([a-z0-9.-]*[a-z0-9])?$/i', $value) ? null : 'Solo il nome del server, per esempio smtp.dominio.it.';
            case 'locales':
                $list = array_values(array_unique(array_filter(array_map('trim', explode(',', strtolower($value))), static fn (string $one): bool => $one !== '')));
                if ($unknown = array_diff($list, $this->languages)) {
                    return 'Lingua senza testi sul sito: ' . implode(', ', $unknown) . '. Disponibili: ' . implode(', ', $this->languages) . '.';
                }
                $value = implode(',', $list);
                return $list ? null : 'Serve almeno una lingua.';
            case 'secret':
            case 'text':
                if (isset($field['pattern']) && !preg_match($field['pattern'], $value)) {
                    return $field['patternHelp'];
                }
                if (isset($field['minLength']) && strlen($value) < $field['minLength']) {
                    return 'Troppo corto: almeno ' . $field['minLength'] . ' caratteri.';
                }
                // These codes travel inside an address.
                if (!empty($field['urlSafe']) && !preg_match('/^[A-Za-z0-9_-]+$/', $value)) {
                    return 'Solo lettere, numeri, trattino e trattino basso.';
                }
                return null;
        }
        return null;
    }

    /**
     * Copies the file, then rewrites only the changed lines.
     * @param array<string, string> $changes
     * @return ?string plain-language problem, or null when written
     */
    public function save(array $changes, string $user): ?string
    {
        if (!$changes) {
            return null;
        }
        $before = is_file($this->file) ? (string) file_get_contents($this->file) : null;
        $lines = $before === null ? [] : preg_split('/\r\n|\n|\r/', rtrim($before, "\r\n"));
        $left = $changes;
        foreach ($lines as $i => $line) {
            $key = self::keyOf($line);
            if ($key !== null && array_key_exists($key, $changes)) {
                $lines[$i] = $key . '=' . $changes[$key];
                unset($left[$key]);
            }
        }
        foreach ($left as $key => $value) {
            $lines[] = $key . '=' . $value;
        }
        return $this->write($before, implode("\n", $lines) . "\n", array_keys($changes), $user, 'save');
    }

    /**
     * Copies kept before each write, newest first.
     * @return list<array{id: string, at: string, user: string, keys: list<string>, action: string}>
     */
    public function backups(): array
    {
        $list = [];
        foreach ($this->log() as $entry) {
            if ($entry['backup'] !== null && is_file($this->backupDir . '/' . $entry['backup'] . '.env')) {
                $list[] = ['id' => $entry['backup'], 'at' => $entry['at'], 'user' => $entry['user'], 'keys' => $entry['keys'], 'action' => $entry['action']];
            }
        }
        return $list;
    }

    /** Puts back the file as it was before one of the last changes. The current file is copied first. */
    public function restore(string $id, string $user): ?string
    {
        if (!preg_match('/^[0-9]{8}-[0-9]{6}-[0-9]{6}$/', $id) || !is_file($this->backupDir . '/' . $id . '.env')) {
            return 'Questa copia non esiste più.';
        }
        $content = (string) file_get_contents($this->backupDir . '/' . $id . '.env');
        $old = self::parseValues($content);
        $now = $this->fileValues();
        $keys = [];
        foreach (array_unique([...array_keys($old), ...array_keys($now)]) as $key) {
            if (($old[$key] ?? '') !== ($now[$key] ?? '')) {
                $keys[] = $key;
            }
        }
        if (!$keys) {
            return 'Il file è già uguale a quella copia.';
        }
        return $this->write(is_file($this->file) ? (string) file_get_contents($this->file) : null, $content, $keys, $user, 'restore');
    }

    /** @return list<array{at: string, user: string, keys: list<string>, backup: ?string, action: string}> newest first */
    public function log(): array
    {
        return array_reverse($this->store->read(self::LOG));
    }

    /**
     * Dangerous combinations, read from the values the site is using now.
     * @param array{manager: bool, super: bool} $accounts which accounts exist
     * @return list<string>
     */
    public function warnings(array $accounts): array
    {
        $get = static fn (string $key, string $default = ''): string => Env::get($key, $default);
        $env = strtolower($get('APP_ENV', 'local'));
        $production = $env === 'production';
        $warnings = [];
        if (!$this->exists()) {
            $warnings[] = 'Il file .env non esiste ancora: il sito sta usando i valori predefiniti. Il primo salvataggio lo crea.';
        }
        if ($env === 'test') {
            $warnings[] = 'L’ambiente è «test»: abbassa alcune difese e serve solo ai test automatici. Scegli prova o produzione.';
        }
        if ($get('APP_DEBUG', '0') !== '0' && $env !== 'local') {
            $warnings[] = 'La modalità di sviluppo (debug) è accesa su un sito raggiungibile da fuori: spegnila.';
        }
        if ($production && !str_starts_with($get('APP_URL'), 'https://')) {
            $warnings[] = 'In produzione l’indirizzo del sito deve iniziare con https://.';
        }
        if ($production && $get('APP_NOINDEX', '1') !== '0') {
            $warnings[] = 'Il sito è in produzione ma nascosto a Google: va bene fino al giorno dell’apertura, poi metti No.';
        }
        if (!$production && $get('APP_NOINDEX', '1') === '0') {
            $warnings[] = 'Il sito non è in produzione ma è visibile a Google: un sito di prova non deve finire nelle ricerche.';
        }
        if ($get('PAYMENT_PROVIDER') !== '') {
            $live = strtolower($get('PAYMENT_MODE', 'test')) === 'live';
            $prefix = $live ? 'SUMUP_' : 'SUMUP_TEST_';
            if ($get($prefix . 'API_KEY') === '' || $get($prefix . 'MERCHANT_CODE') === '') {
                $warnings[] = 'Il pagamento online è acceso in modalità ' . ($live ? 'reale' : 'di prova') . ' ma mancano la chiave o il codice esercente di quella modalità: gli ospiti non possono pagare.';
            }
            if ($live && !$production) {
                $warnings[] = 'Pagamenti reali su un sito che non è in produzione: chi prova una prenotazione paga davvero.';
            }
            if (!$live && $production) {
                $warnings[] = 'Sito in produzione con il pagamento in modalità di prova: gli ospiti vedono «modalità di prova» e non viene incassato nulla.';
            }
        }
        $transport = strtolower($get('MAIL_TRANSPORT', 'log'));
        if ($transport === 'log' && $env !== 'local') {
            $warnings[] = 'Le e-mail vengono solo scritte su file: né gli ospiti né il gestore ricevono nulla.';
        }
        if ($transport === 'smtp' && ($get('MAIL_SMTP_HOST') === '' || $get('MAIL_SMTP_PASSWORD') === '')) {
            $warnings[] = 'Invio con SMTP ma manca il server o la password.';
        }
        if ($transport !== 'log' && $get('MAIL_FROM_ADDRESS') === '' && !filter_var($get('MAIL_SMTP_USER'), FILTER_VALIDATE_EMAIL)) {
            $warnings[] = 'Manca il mittente delle e-mail.';
        }
        foreach (['manager' => ['ADMIN_SETUP_TOKEN', 'del gestore'], 'super' => ['SUPERADMIN_SETUP_TOKEN', 'dell’agenzia']] as $role => [$key, $whose]) {
            if ($get($key) !== '' && $accounts[$role]) {
                $warnings[] = "L’account $whose esiste già ma il suo codice di attivazione è ancora impostato: svuotalo.";
            }
        }
        $token = $get('PREFLIGHT_TOKEN');
        if ($token !== '' && strlen($token) < 24) {
            $warnings[] = 'Il codice della Verifica è più corto di 24 caratteri: l’indirizzo della verifica resta spento.';
        }
        return $warnings;
    }

    // ---------- file ----------

    /** @return array<string, string> */
    private function fileValues(): array
    {
        return is_file($this->file) ? self::parseValues((string) file_get_contents($this->file)) : [];
    }

    /** Same reading rules as Support\Env, so the form shows what the site really uses. @return array<string, string> */
    private static function parseValues(string $content): array
    {
        $values = [];
        foreach (preg_split('/\r\n|\n|\r/', $content) as $line) {
            $key = self::keyOf($line);
            if ($key !== null) {
                $values[$key] = trim(trim(explode('=', trim($line), 2)[1]), "\"'");
            }
        }
        return $values;
    }

    private static function keyOf(string $line): ?string
    {
        $line = trim($line);
        if ($line === '' || $line[0] === '#' || !str_contains($line, '=')) {
            return null;
        }
        return trim(explode('=', $line, 2)[0]);
    }

    /** @param list<string> $keys */
    private function write(?string $before, string $content, array $keys, string $user, string $action): ?string
    {
        if (!is_dir($this->backupDir) && !@mkdir($this->backupDir, 0700, true)) {
            return 'Non riesco a creare la cartella delle copie di sicurezza: nulla è stato cambiato.';
        }
        $lock = fopen($this->backupDir . '/.lock', 'c');
        if ($lock === false || !flock($lock, LOCK_EX)) {
            return 'Non riesco a bloccare il file per scriverlo: riprova.';
        }
        try {
            $backup = null;
            if ($before !== null) {
                // Microseconds: two saves in the same second keep their order.
                $backup = date('Ymd-His') . '-' . substr(sprintf('%.6F', microtime(true)), -6);
                $path = $this->backupDir . '/' . $backup . '.env';
                if (file_put_contents($path, $before) === false) {
                    return 'Non riesco a salvare la copia di sicurezza: nulla è stato cambiato.';
                }
                @chmod($path, 0600);
            }
            // Written beside the file and renamed: a visitor never reads half a file.
            $tmp = $this->file . '.tmp-' . bin2hex(random_bytes(4));
            if (@file_put_contents($tmp, $content) === false) {
                return 'Non riesco a scrivere nella cartella del file .env: nulla è stato cambiato.';
            }
            @chmod($tmp, $before !== null ? (fileperms($this->file) & 0777) : 0600);
            if (!@rename($tmp, $this->file)) {
                @unlink($tmp);
                return 'Non riesco a sostituire il file .env: nulla è stato cambiato.';
            }
            sort($keys);
            $this->store->update(self::LOG, static fn (array $log): array => array_slice(
                [...array_values($log), ['at' => date('c'), 'user' => $user, 'keys' => $keys, 'backup' => $backup, 'action' => $action]], -self::LOG_KEEP));
            $copies = glob($this->backupDir . '/*.env') ?: [];
            sort($copies);
            foreach (array_slice($copies, 0, -self::KEEP) as $old) {
                @unlink($old);
            }
            return null;
        } finally {
            flock($lock, LOCK_UN);
            fclose($lock);
        }
    }
}
