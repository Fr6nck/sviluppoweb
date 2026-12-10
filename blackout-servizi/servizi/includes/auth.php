<?php
/**
 * Accesso al pannello admin: un solo account in storage/admin.json,
 * sessione PHP + cookie "resta collegato" firmato, limite ai tentativi.
 */
defined('BLACKOUT') || exit;

const ADMIN_FILE     = STORAGE_DIR . '/admin.json';
const ADMIN_COOKIE   = 'bo_remember';
const ADMIN_REMEMBER = 2592000; // 30 giorni
const LOGIN_MAX      = 6;       // tentativi falliti...
const LOGIN_WINDOW   = 900;     // ...in 15 minuti

function admin_is_https(): bool
{
    return (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');
}

/** Cartella del sito nell'URL (i cookie valgono solo lì). */
function admin_cookie_path(): string
{
    $dir = str_replace('\\', '/', dirname((string) ($_SERVER['SCRIPT_NAME'] ?? '/')));
    $dir = preg_replace('~/admin$~', '', $dir) ?? $dir;
    return rtrim($dir, '/') . '/';
}

function admin_session(): void
{
    if (session_status() === PHP_SESSION_ACTIVE) {
        return;
    }
    session_name('bo_admin');
    session_set_cookie_params([
        'lifetime' => 0, 'path' => admin_cookie_path(), 'secure' => admin_is_https(),
        'httponly' => true, 'samesite' => 'Lax',
    ]);
    ini_set('session.use_strict_mode', '1');
    ini_set('session.use_only_cookies', '1');
    // Se la cartella delle sessioni del server non è utilizzabile, usiamo storage/sessions.
    $sp = (string) session_save_path();
    $sp = str_contains($sp, ';') ? substr($sp, (int) strrpos($sp, ';') + 1) : $sp;
    if (ini_get('session.save_handler') === 'files' && $sp !== '' && !@is_writable($sp)) {
        $own = STORAGE_DIR . '/sessions';
        if (is_dir($own) || @mkdir($own, 0700, true)) {
            session_save_path($own);
        }
    }
    @session_start();
}

/** Token per i moduli di accesso: firmato, non dipende dalla sessione (vale 2 ore). */
function admin_form_token(): string
{
    $t = (string) time();
    return $t . '.' . hash_hmac('sha256', 'admin-form|' . $t, form_secret());
}

function admin_form_token_ok(?string $token): bool
{
    if (!is_string($token) || !preg_match('/^(\d{9,11})\.([a-f0-9]{64})$/', $token, $m)) {
        return false;
    }
    return hash_equals(hash_hmac('sha256', 'admin-form|' . $m[1], form_secret()), $m[2]) && (int) $m[1] > time() - 7200 && (int) $m[1] <= time() + 60;
}

function admin_data(): ?array
{
    $d = read_json(ADMIN_FILE);
    return ($d && is_string($d['user'] ?? null) && is_string($d['hash'] ?? null)) ? $d : null;
}

function admin_exists(): bool
{
    return admin_data() !== null;
}

/** Impronta della password: cambiandola, sessioni e cookie precedenti decadono. */
function admin_stamp(array $a): string
{
    return substr(hash_hmac('sha256', $a['user'] . '|' . $a['hash'], form_secret()), 0, 32);
}

function admin_remember_sign(string $user, int $exp, array $a): string
{
    return hash_hmac('sha256', 'remember|' . $user . '|' . $exp . '|' . $a['hash'], form_secret());
}

function admin_set_remember(array $a): void
{
    $exp = time() + ADMIN_REMEMBER;
    $val = base64_encode($a['user']) . '.' . $exp . '.' . admin_remember_sign($a['user'], $exp, $a);
    setcookie(ADMIN_COOKIE, $val, ['expires' => $exp, 'path' => admin_cookie_path(), 'secure' => admin_is_https(), 'httponly' => true, 'samesite' => 'Lax']);
}

function admin_clear_remember(): void
{
    setcookie(ADMIN_COOKIE, '', ['expires' => time() - 3600, 'path' => admin_cookie_path(), 'secure' => admin_is_https(), 'httponly' => true, 'samesite' => 'Lax']);
}

function admin_start_login(array $a): void
{
    admin_session();
    @session_regenerate_id(true);
    $_SESSION['admin'] = ['user' => $a['user'], 'stamp' => admin_stamp($a)];
    $_SESSION['csrf'] = bin2hex(random_bytes(24));
}

/** L'utente è collegato? (sessione valida oppure cookie "resta collegato") */
function admin_logged(): bool
{
    static $cached = null;
    if ($cached !== null) {
        return $cached;
    }
    $a = admin_data();
    if (!$a) {
        return $cached = false;
    }
    admin_session();
    $s = $_SESSION['admin'] ?? null;
    if (is_array($s) && hash_equals(admin_stamp($a), (string) ($s['stamp'] ?? ''))) {
        return $cached = true;
    }
    $c = (string) ($_COOKIE[ADMIN_COOKIE] ?? '');
    if ($c !== '' && preg_match('~^([A-Za-z0-9+/=]{1,200})\.(\d{9,11})\.([a-f0-9]{64})$~', $c, $m)) {
        $user = (string) base64_decode($m[1], true);
        $exp  = (int) $m[2];
        if ($exp > time() && hash_equals($a['user'], $user) && hash_equals(admin_remember_sign($user, $exp, $a), $m[3])) {
            admin_start_login($a);
            return $cached = true;
        }
    }
    return $cached = false;
}

function admin_user(): string
{
    return (string) ($_SESSION['admin']['user'] ?? '');
}

function admin_csrf(): string
{
    admin_session();
    if (empty($_SESSION['csrf'])) {
        $_SESSION['csrf'] = bin2hex(random_bytes(24));
    }
    return $_SESSION['csrf'];
}

function admin_csrf_ok(?string $token): bool
{
    admin_session();
    return is_string($token) && $token !== '' && !empty($_SESSION['csrf']) && hash_equals($_SESSION['csrf'], $token);
}

/* ---------- limite ai tentativi di accesso ---------- */

function admin_client_ip(): string
{
    return (string) ($_SERVER['REMOTE_ADDR'] ?? '0.0.0.0');
}

function admin_throttle_file(): string
{
    $dir = STORAGE_DIR . '/ratelimit';
    if (!is_dir($dir)) {
        @mkdir($dir, 0750, true);
    }
    return $dir . '/login-' . hash('sha256', admin_client_ip() . form_secret()) . '.json';
}

/** Secondi di attesa rimasti (0 = si può provare). */
function admin_throttle_wait(): int
{
    $hits = array_values(array_filter((array) (read_json(admin_throttle_file()) ?? []), static fn ($t) => is_int($t) && $t > time() - LOGIN_WINDOW));
    return count($hits) >= LOGIN_MAX ? max(1, min($hits) + LOGIN_WINDOW - time()) : 0;
}

function admin_throttle_fail(): void
{
    $f = admin_throttle_file();
    $hits = array_values(array_filter((array) (read_json($f) ?? []), static fn ($t) => is_int($t) && $t > time() - LOGIN_WINDOW));
    $hits[] = time();
    write_json($f, $hits);
}

function admin_throttle_clear(): void
{
    @unlink(admin_throttle_file());
}

/* ---------- azioni ---------- */

/** Regole per utente e password. Restituisce un messaggio di errore o ''. */
function admin_check_credentials(string $user, string $pass): string
{
    if (!preg_match('/^[A-Za-z0-9._@\-]{3,60}$/', $user)) {
        return 'Il nome utente deve avere da 3 a 60 caratteri (lettere, numeri, punto, trattino, @).';
    }
    if (strlen($pass) < 10) {
        return 'La password deve avere almeno 10 caratteri.';
    }
    if (strlen($pass) > 200) {
        return 'La password è troppo lunga.';
    }
    return '';
}

function admin_store(string $user, string $pass): bool
{
    return write_json(ADMIN_FILE, ['user' => $user, 'hash' => password_hash($pass, PASSWORD_DEFAULT), 'updated_at' => date('c')]);
}

/** Verifica le credenziali e apre la sessione. */
function admin_login(string $user, string $pass, bool $remember): bool
{
    $a = admin_data();
    // Verifica sempre un hash, anche se l'utente è sbagliato (stesso tempo di risposta).
    $hash = $a['hash'] ?? '$2y$10$usesomesillystringfore7hnbRJHxXVLeakoG8K30oukPsA.ztMG';
    $ok = password_verify($pass, $hash) && $a && hash_equals($a['user'], $user);
    if (!$ok) {
        return false;
    }
    if (password_needs_rehash($a['hash'], PASSWORD_DEFAULT)) {
        admin_store($a['user'], $pass);
        $a = admin_data() ?? $a;
    }
    admin_start_login($a);
    $remember ? admin_set_remember($a) : admin_clear_remember();
    return true;
}

function admin_logout(): void
{
    admin_session();
    $_SESSION = [];
    if (session_status() === PHP_SESSION_ACTIVE) {
        $p = session_get_cookie_params();
        setcookie(session_name(), '', ['expires' => time() - 3600, 'path' => $p['path'], 'secure' => $p['secure'], 'httponly' => true, 'samesite' => 'Lax']);
        @session_destroy();
    }
    admin_clear_remember();
}
