<?php
/** Caricamento configurazione e funzioni comuni. */
defined('BLACKOUT') || exit;

$defaults = [
    'mail_to' => '', 'mail_from' => '', 'mail_from_name' => 'Blackout',
    'smtp' => ['host' => '', 'port' => 465, 'secure' => 'ssl', 'username' => '', 'password' => '', 'timeout' => 15],
    'calendly_url' => '#contatti', 'privacy_url' => '#', 'tempo_risposta' => '', 'tempo_avvio' => '',
    'ragione_sociale' => '', 'piva' => '', 'email_assistenza' => '', 'accent' => '#D08BE3',
    'secret' => '', 'min_fill_seconds' => 3, 'rate_limit_max' => 5, 'rate_limit_window' => 3600,
];
$loaded = require dirname(__DIR__) . '/config.php';
$config = array_replace($defaults, is_array($loaded) ? $loaded : []);
$config['smtp'] = array_replace($defaults['smtp'], (array) ($config['smtp'] ?? []));
if (!preg_match('/^#[0-9a-fA-F]{3,8}$/', (string) $config['accent'])) {
    $config['accent'] = '#D08BE3';
}

const STORAGE_DIR = __DIR__ . '/../storage';

/** Escape HTML. */
function e(?string $s): string
{
    return htmlspecialchars((string) $s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

/** Valore di configurazione, già escapato per HTML. */
function c(string $key): string
{
    global $config;
    return e((string) ($config[$key] ?? ''));
}

/** Chiave segreta per firmare il token del modulo. */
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
