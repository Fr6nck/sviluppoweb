<?php
/** Pannello admin: primo accesso, login e applicazione. */
declare(strict_types=1);
define('BLACKOUT', true);
require __DIR__ . '/../includes/bootstrap.php';
require __DIR__ . '/../includes/auth.php';

header('Cache-Control: no-store, private');
header('X-Robots-Tag: noindex, nofollow');
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: same-origin');
header("Content-Security-Policy: default-src 'self'; img-src 'self' data: blob:; style-src 'self' 'unsafe-inline' https://fonts.googleapis.com; font-src https://fonts.gstatic.com; frame-src 'self'; frame-ancestors 'self'; base-uri 'self'; form-action 'self'");

$exists    = admin_exists();
$setupCode = trim((string) $config['admin_setup_code']);
$writable  = is_dir(STORAGE_DIR) && is_writable(STORAGE_DIR);
$error     = '';
$user      = '';

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    $user = trim((string) ($_POST['user'] ?? ''));
    $pass = (string) ($_POST['pass'] ?? '');
    $wait = admin_throttle_wait();

    if (!admin_form_token_ok($_POST['csrf'] ?? null)) {
        $error = 'La pagina era scaduta. Riprovate.';
    } elseif ($wait > 0) {
        $error = 'Troppi tentativi. Riprovate tra ' . (int) ceil($wait / 60) . ' minuti.';
    } elseif (!$exists) {
        // Primo accesso: creazione dell'account, protetta dal codice in config.php.
        if ($setupCode === '' || !hash_equals($setupCode, trim((string) ($_POST['code'] ?? '')))) {
            admin_throttle_fail();
            $error = 'Il codice di configurazione non è corretto.';
        } elseif ($pass !== (string) ($_POST['pass2'] ?? '')) {
            $error = 'Le due password non coincidono.';
        } elseif ($err = admin_check_credentials($user, $pass)) {
            $error = $err;
        } elseif (!admin_store($user, $pass)) {
            $error = 'Impossibile salvare: la cartella storage non è scrivibile.';
        } else {
            admin_throttle_clear();
            admin_login($user, $pass, true);
            header('Location: ./?entra=1');
            exit;
        }
    } elseif (admin_login($user, $pass, !empty($_POST['remember']))) {
        admin_throttle_clear();
        header('Location: ./?entra=1');
        exit;
    } else {
        admin_throttle_fail();
        $error = 'Nome utente o password non corretti.';
    }
}

$logged = admin_logged();
$csrf   = $logged ? admin_csrf() : admin_form_token();
// Accesso riuscito ma sessione non conservata: il server non accetta i cookie.
if (!$logged && isset($_GET['entra']) && $error === '') {
    $error = 'Accesso riuscito, ma il browser non ha conservato la sessione. Controllate che i cookie siano attivi e riprovate.';
}
$v = static fn (string $f) => @filemtime(__DIR__ . '/' . $f) ?: 1;
?><!doctype html>
<html lang="it">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
<title>Blackout · Pannello</title>
<meta name="robots" content="noindex, nofollow">
<meta name="theme-color" content="#12071A">
<meta name="mobile-web-app-capable" content="yes">
<meta name="apple-mobile-web-app-capable" content="yes">
<meta name="apple-mobile-web-app-status-bar-style" content="black-translucent">
<meta name="apple-mobile-web-app-title" content="Blackout">
<link rel="manifest" href="manifest.webmanifest">
<link rel="icon" href="../assets/img/favicon.svg" type="image/svg+xml">
<link rel="apple-touch-icon" href="assets/icon-180.png">
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=Inter+Tight:wght@600;700&amp;family=Inter:wght@400;500;600&amp;family=Instrument+Serif:ital@1&amp;display=swap" rel="stylesheet">
<link rel="stylesheet" href="assets/admin.css?v=<?= $v('assets/admin.css') ?>">
</head>
<?php if ($logged): ?>
<body class="is-app">
<div id="app" data-csrf="<?= e($csrf) ?>" data-user="<?= e(admin_user()) ?>">
  <div class="boot" role="status"><span class="agent" aria-hidden="true"><i></i><i></i></span><p>Carico i contenuti…</p></div>
</div>
<noscript><p class="noscript">Il pannello ha bisogno di JavaScript attivo.</p></noscript>
<script src="assets/admin.js?v=<?= $v('assets/admin.js') ?>" defer></script>
</body>
<?php else: ?>
<body class="is-auth">
<main class="auth">
  <div class="auth__brand">
    <span class="agent" aria-hidden="true"><i></i><i></i></span>
    <p class="auth__word">BLACKOUT <em>agenti</em></p>
  </div>
<?php if (!$writable): ?>
  <h1>Manca un permesso</h1>
  <p class="auth__lead">La cartella <code>storage</code> non è scrivibile. Dal File Manager di Hostinger impostate i permessi a <strong>755</strong> e ricaricate questa pagina.</p>
<?php elseif (!$exists && $setupCode === ''): ?>
  <h1>Attivate il pannello</h1>
  <p class="auth__lead">Per sicurezza il primo account si crea con un codice che scegliete voi.</p>
  <ol class="auth__steps">
    <li>Aprite il file <code>config.php</code> dal File Manager.</li>
    <li>Alla riga <code>'admin_setup_code'</code> scrivete una parola a vostra scelta, tra gli apici.</li>
    <li>Salvate e ricaricate questa pagina.</li>
  </ol>
  <a class="btn btn--primary btn--block" href="./">Ho fatto, ricarica</a>
<?php elseif (!$exists): ?>
  <h1>Create il vostro account</h1>
  <p class="auth__lead">Si fa una volta sola. Poi entrerete con utente e password.</p>
  <form method="post" class="auth__form" autocomplete="off">
<?php if ($error): ?><p class="auth__err" role="alert"><?= e($error) ?></p><?php endif; ?>
    <label>Codice di configurazione<input name="code" type="password" required autocomplete="off"><small>Quello che avete scritto in config.php.</small></label>
    <label>Nome utente<input name="user" type="text" required value="<?= e($user) ?>" autocapitalize="none" autocorrect="off" spellcheck="false" autocomplete="username"></label>
    <label>Password<input name="pass" type="password" required minlength="10" autocomplete="new-password"><small>Almeno 10 caratteri.</small></label>
    <label>Ripetete la password<input name="pass2" type="password" required minlength="10" autocomplete="new-password"></label>
    <input type="hidden" name="csrf" value="<?= e($csrf) ?>">
    <button class="btn btn--primary btn--block" type="submit">Crea account ed entra</button>
  </form>
<?php else: ?>
  <h1>Bentornati</h1>
  <p class="auth__lead">Entrate per modificare testi e foto della pagina.</p>
  <form method="post" class="auth__form">
<?php if ($error): ?><p class="auth__err" role="alert"><?= e($error) ?></p><?php endif; ?>
    <label>Nome utente<input name="user" type="text" required value="<?= e($user) ?>" autocapitalize="none" autocorrect="off" spellcheck="false" autocomplete="username"<?= $user === '' ? ' autofocus' : '' ?>></label>
    <label>Password<input name="pass" type="password" required autocomplete="current-password"<?= $user !== '' ? ' autofocus' : '' ?>></label>
    <label class="check"><input type="checkbox" name="remember" value="1" checked> <span>Resta collegato su questo dispositivo</span></label>
    <input type="hidden" name="csrf" value="<?= e($csrf) ?>">
    <button class="btn btn--primary btn--block" type="submit">Entra</button>
  </form>
  <p class="auth__foot"><a href="../">← Torna al sito</a></p>
<?php endif; ?>
</main>
</body>
<?php endif; ?>
</html>
