<?php
/** Caricamento configurazione e funzioni comuni. */
defined('BLACKOUT') || exit;

$defaults = [
    'mail_to' => '', 'mail_from' => '', 'mail_from_name' => 'Blackout',
    'smtp' => ['host' => '', 'port' => 465, 'secure' => 'ssl', 'username' => '', 'password' => '', 'timeout' => 15],
    'calendly_url' => '#contatti', 'privacy_url' => '#', 'tempo_risposta' => '', 'tempo_avvio' => '',
    'ragione_sociale' => '', 'piva' => '', 'email_assistenza' => '', 'accent' => '#D08BE3',
    'secret' => '', 'min_fill_seconds' => 3, 'rate_limit_max' => 5, 'rate_limit_window' => 3600,
    'admin_setup_code' => '',
];
// Se config.php è stato salvato con caratteri invisibili prima di <?php (BOM, righe vuote),
// li scartiamo: altrimenti il server non potrebbe più impostare cookie e intestazioni.
ob_start();
$loaded = require dirname(__DIR__) . '/config.php';
ob_end_clean();
$config = array_replace($defaults, is_array($loaded) ? $loaded : []);
$config['smtp'] = array_replace($defaults['smtp'], (array) ($config['smtp'] ?? []));
if (!preg_match('/^#[0-9a-fA-F]{6}$/', (string) $config['accent'])) {
    $config['accent'] = '#D08BE3';
}

const STORAGE_DIR = __DIR__ . '/../storage';

require_once __DIR__ . '/store.php';

/** Escape HTML. */
function e(?string $s): string
{
    return htmlspecialchars((string) $s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

/** Sostituisce i segnaposto {tempo_risposta}, {anno}… con i valori delle impostazioni. */
function fill_vars(string $s): string
{
    global $C;
    if (!str_contains($s, '{')) {
        return $s;
    }
    $g = $C['general'] ?? [];
    return strtr($s, [
        '{tempo_risposta}'   => (string) ($g['tempo_risposta'] ?? ''),
        '{tempo_avvio}'      => (string) ($g['tempo_avvio'] ?? ''),
        '{ragione_sociale}'  => (string) ($g['ragione_sociale'] ?? ''),
        '{piva}'             => (string) ($g['piva'] ?? ''),
        '{email_assistenza}' => (string) ($g['email_assistenza'] ?? ''),
        '{anno}'             => date('Y'),
    ]);
}

/** Testo semplice pronto per l'HTML. */
function tx(?string $s): string
{
    return e(fill_vars((string) $s));
}

/** Testo con *corsivo colorato* e a capo. */
function rich(?string $s): string
{
    $h = tx($s);
    $h = preg_replace('/\*([^*\n]+)\*/u', '<em class="sf">$1</em>', $h) ?? $h;
    return str_replace("\n", '<br>', $h);
}

/** Come rich(), ma ogni riga separata (per il titolo animato dell'apertura). */
function rich_lines(?string $s): array
{
    $lines = [];
    foreach (explode("\n", (string) $s) as $line) {
        if (trim($line) !== '') {
            $lines[] = rich($line);
        }
    }
    return $lines;
}

/** Chiave segreta per firmare il token del modulo e i cookie del pannello. */
function form_secret(): string
{
    global $config;
    if (is_string($config['secret']) && strlen($config['secret']) >= 16) {
        return $config['secret'];
    }
    $file = STORAGE_DIR . '/.secret';
    if (is_readable($file)) {
        $s = trim((string) file_get_contents($file));
        if (strlen($s) >= 32) {
            return $s;
        }
    }
    $s = bin2hex(random_bytes(32));
    if (@file_put_contents($file, $s, LOCK_EX) !== false) {
        @chmod($file, 0600);
        return $s;
    }
    // storage/ non scrivibile: chiave derivata dall'installazione.
    return hash('sha256', __DIR__ . php_uname() . 'blackout');
}

/** Token con l'ora di caricamento del modulo, firmato. */
function form_token(): string
{
    $t = (string) time();
    return $t . '.' . hash_hmac('sha256', $t, form_secret());
}

/** Restituisce il timestamp del token, o null se non valido. */
function form_token_time(string $token): ?int
{
    if (!preg_match('/^(\d{9,11})\.([a-f0-9]{64})$/', $token, $m)) {
        return null;
    }
    return hash_equals(hash_hmac('sha256', $m[1], form_secret()), $m[2]) ? (int) $m[1] : null;
}

/** Il valore è ancora un segnaposto tra parentesi quadre? */
function is_placeholder(string $v): bool
{
    return $v === '' || (bool) preg_match('/^\[.*\]$/', trim($v));
}
