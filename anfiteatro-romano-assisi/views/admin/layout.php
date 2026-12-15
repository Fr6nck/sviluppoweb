<?php
/** Admin layout: sidebar on desktop, top navigation on phones, light and dark themes. */
$nav = [
    '' => 'Bacheca', '/richieste' => 'Richieste', '/calendario' => 'Calendario', '/casa' => 'La casa', '/alloggio' => 'Alloggio e tariffe',
];
if (($user['role'] ?? '') === 'super') {
    $nav += ['/immagini' => 'Immagini', '/testi' => 'Testi del sito', '/faq' => 'Domande frequenti', '/cronologia' => 'Cronologia', '/email' => 'E-mail', '/accesso' => 'Accesso al sito', '/canali' => 'Canali (prova)', '/verifica' => 'Verifica', '/configurazione' => 'Configurazione'];
} else {
    $nav += ['/alloggio/foto' => 'Foto dell’appartamento'];
}
$nav += ['/account' => 'Account'];
$here = rtrim(substr((string) parse_url($_SERVER['REQUEST_URI'] ?? '', PHP_URL_PATH), strlen($base)), '/');
$version = is_file($app->root . '/config/versione.php') ? require $app->root . '/config/versione.php' : null;
$token = App\Support\Csrf::token();
?>
<!doctype html>
<html lang="it"<?= $theme !== '' ? ' data-theme="' . e($theme) . '"' : '' ?>>
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex, nofollow">
<title><?= e($title) ?> · Gestione <?= e($app->setting('name')) ?></title>
<link rel="icon" href="<?= e($app->images()->iconUrl('32') ?? asset('img/favicon.svg')) ?>"<?= $app->images()->icon() ? ' type="image/png"' : ' type="image/svg+xml"' ?>>
<link rel="stylesheet" href="<?= e(asset('css/admin.css')) ?>">
<link rel="manifest" href="<?= e($base) ?>/manifest.webmanifest">
<link rel="apple-touch-icon" href="<?= e($app->images()->iconUrl('180') ?? asset('img/app/apple-touch-180.png')) ?>">
<meta name="theme-color" content="#9c3f2a">
<meta name="mobile-web-app-capable" content="yes">
<meta name="apple-mobile-web-app-capable" content="yes">
<meta name="apple-mobile-web-app-title" content="Gestione">
<script src="<?= e(asset('js/admin.js')) ?>" defer></script>
</head>
<body class="<?= $chrome ? 'has-chrome' : 'is-bare' ?>" data-base="<?= e($base) ?>"<?php if ($chrome): ?> data-signed-in data-to-read="<?= (int) $newCount ?>" data-vapid="<?= e($vapid) ?>" data-token="<?= e($token) ?>"<?php endif; ?>>
<a class="skip" href="#main">Vai al contenuto</a>
<?php if ($chrome): ?>
<header class="top">
  <a class="brand" href="<?= e($base) ?>"><?= brand_mark() ?> <span class="brand__text" aria-hidden="true">Gestione</span><span class="sr-only">Bacheca</span></a>
  <form class="search" action="<?= e($base) ?>/richieste" method="get" role="search">
    <label class="sr-only" for="top-q">Cerca tra le richieste</label>
    <input id="top-q" type="search" name="q" placeholder="Cerca nome, e-mail, riferimento">
    <button class="btn btn--small" type="submit">Cerca</button>
  </form>
  <div class="top__tools">
    <form action="<?= e($base) ?>/tema" method="post">
      <input type="hidden" name="_token" value="<?= e($token) ?>">
      <input type="hidden" name="back" value="<?= e($here) ?>">
      <button class="btn btn--small btn--ghost theme-to-dark" type="submit" name="tema" value="dark">Tema scuro</button>
      <button class="btn btn--small btn--ghost theme-to-light" type="submit" name="tema" value="light">Tema chiaro</button>
    </form>
    <form action="<?= e($base) ?>/logout" method="post">
      <input type="hidden" name="_token" value="<?= e($token) ?>">
      <button class="btn btn--small btn--ghost" type="submit">Esci</button>
    </form>
  </div>
</header>
<nav class="side" aria-label="Sezioni">
  <a class="side__brand" href="<?= e($base) ?>"><?= brand_mark() ?><span aria-hidden="true">Assisi Anfiteatro<br>Romano</span><span class="sr-only">Bacheca</span></a>
  <?php
  // The same links as before, in the order people use them: what happens every day, what the site says, how it is set up.
  $groups = ['Ogni giorno' => ['', '/richieste', '/calendario'], 'Il sito' => ['/casa', '/alloggio', '/alloggio/foto', '/immagini', '/testi', '/faq'],
      'Impostazioni' => ['/email', '/accesso', '/canali', '/verifica', '/configurazione', '/cronologia', '/account']];
  $icons = ['' => 'home', '/richieste' => 'inbox', '/calendario' => 'calendar', '/casa' => 'house', '/alloggio' => 'bed', '/alloggio/foto' => 'image', '/immagini' => 'image',
      '/testi' => 'text', '/faq' => 'question', '/cronologia' => 'history', '/email' => 'mail', '/accesso' => 'lock', '/canali' => 'link', '/verifica' => 'check',
      '/configurazione' => 'sliders', '/account' => 'user'];
  ?>
  <div class="side__nav">
  <?php foreach ($groups as $group => $paths): $paths = array_values(array_filter($paths, static fn (string $p): bool => isset($nav[$p]))); if (!$paths) { continue; } ?>
  <div class="side__group">
    <p class="side__label" aria-hidden="true"><?= e($group) ?></p>
    <ul>
    <?php foreach ($paths as $path): $label = $nav[$path]; $current = $path === '' ? $here === '' : ($here === $path || str_starts_with($here, $path . '/')) && !($path === '/alloggio' && str_starts_with($here, '/alloggio/foto')); ?>
      <li><a href="<?= e($base . $path) ?>"<?= $current ? ' aria-current="page"' : '' ?>><?= admin_icon($icons[$path] ?? 'flat') ?><span class="side__text"><?= e($label) ?></span><?php if ($path === '/richieste' && $newCount > 0): ?> <span class="badge"><?= $newCount ?><span class="sr-only"> da leggere</span></span><?php endif; ?></a></li>
    <?php endforeach; ?>
    </ul>
  </div>
  <?php endforeach; ?>
  </div>
  <?php if ($missingCount > 0): ?>
  <div class="side__card">
    <p><strong><?= $missingCount ?></strong> <?= $missingCount === 1 ? 'dato da completare' : 'dati da completare' ?></p>
    <a class="btn btn--small" href="<?= e($base) ?>#da-completare">Completa</a>
  </div>
  <?php endif; ?>
  <p class="side__who"><span class="side__avatar" aria-hidden="true"><?= e(mb_strtoupper(mb_substr($user['user'], 0, 1))) ?></span><span><strong><?= e($user['user']) ?></strong><br><?= $user['role'] === 'super' ? 'agenzia' : 'gestore' ?> · <a href="<?= e(route('home')) ?>">Vai al sito</a></span></p>
</nav>
<?php endif; ?>
<main id="main" tabindex="-1">
  <?php if ($flash): ?><div class="alert alert--<?= e($flash[0]) ?>" role="<?= $flash[0] === 'error' ? 'alert' : 'status' ?>"><?= e($flash[1]) ?></div><?php endif; ?>
  <?php foreach ($notices ?? [] as $notice): ?><div class="alert alert--notice"><strong>Attenzione.</strong> <?= e($notice['text']) ?><?php if ($notice['url']): ?> <a href="<?= e($base . $notice['url']) ?>"><?= e($notice['link']) ?></a><?php endif; ?></div><?php endforeach; ?>
  <?php // The dashboard opens with its own heading block (date, actions): its title stays for screen readers. ?>
  <h1<?= $chrome && $here === '' ? ' class="sr-only"' : '' ?>><?= e($title) ?></h1>
  <?= $content ?>
  <p class="version">Versione del sito: <?= $version ? e($version['date'] . ' · ' . $version['commit']) : 'sviluppo (nessuna release costruita)' ?></p>
</main>
<?php if ($chrome): ?>
<?php // Both start hidden: the script shows them only on a phone, after login, when they make sense. ?>
<aside class="appbar" id="install-banner" aria-labelledby="install-title" hidden>
  <h2 id="install-title">Metti la gestione sul telefono</h2>
  <div data-install="android" hidden>
    <p>Si apre come un’app, dall’icona, e ti avvisa quando arriva una richiesta.</p>
    <p class="appbar__actions"><button class="btn btn--small" type="button" data-install-go>Installa</button> <button class="btn btn--small btn--ghost" type="button" data-install-later>Non ora</button></p>
  </div>
  <div data-install="ios" hidden>
    <ol>
      <li>Tocca <strong>Condividi</strong> nella barra di Safari.</li>
      <li>Scegli <strong>Aggiungi alla schermata Home</strong>.</li>
      <li>Apri la gestione <strong>dalla nuova icona</strong>: lì puoi attivare le notifiche.</li>
    </ol>
    <p class="appbar__actions"><button class="btn btn--small btn--ghost" type="button" data-install-later>Non ora</button></p>
  </div>
</aside>
<aside class="appbar" id="notify-banner" aria-labelledby="notify-title" hidden>
  <h2 id="notify-title">Attiva le notifiche su questo telefono</h2>
  <p>Ti avvisiamo quando arriva una richiesta, un pagamento o un messaggio.</p>
  <p class="appbar__error" data-push-error role="alert" hidden></p>
  <p class="appbar__actions"><button class="btn btn--small" type="button" data-push-on>Attiva le notifiche</button> <button class="btn btn--small btn--ghost" type="button" data-notify-later>Non ora</button></p>
</aside>
<?php endif; ?>
</body>
</html>
