<?php
/** Admin layout: sidebar on desktop, top navigation on phones, light and dark themes. */
$nav = [
    '' => 'Bacheca', '/richieste' => 'Richieste', '/calendario' => 'Calendario', '/casa' => 'La casa', '/alloggio' => 'Alloggio e tariffe',
];
if (($user['role'] ?? '') === 'super') {
    $nav += ['/faq' => 'Domande frequenti', '/cronologia' => 'Cronologia', '/email' => 'E-mail'];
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
<link rel="icon" href="<?= e(asset('img/favicon.svg')) ?>" type="image/svg+xml">
<link rel="stylesheet" href="<?= e(asset('css/admin.css')) ?>">
</head>
<body class="<?= $chrome ? 'has-chrome' : 'is-bare' ?>">
<a class="skip" href="#main">Vai al contenuto</a>
<?php if ($chrome): ?>
<header class="top">
  <a class="brand" href="<?= e($base) ?>"><span aria-hidden="true">a·r</span> <span class="brand__text" aria-hidden="true">Gestione</span><span class="sr-only">Bacheca</span></a>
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
  <ul>
  <?php foreach ($nav as $path => $label): $current = $path === '' ? $here === '' : str_starts_with($here, $path); ?>
    <li><a href="<?= e($base . $path) ?>"<?= $current ? ' aria-current="page"' : '' ?>><?= e($label) ?><?php if ($path === '/richieste' && $newCount > 0): ?> <span class="badge"><?= $newCount ?><span class="sr-only"> da leggere</span></span><?php endif; ?></a></li>
  <?php endforeach; ?>
  </ul>
  <?php if ($missingCount > 0): ?>
  <div class="side__card">
    <p><strong><?= $missingCount ?></strong> <?= $missingCount === 1 ? 'dato da completare' : 'dati da completare' ?></p>
    <a class="btn btn--small" href="<?= e($base) ?>#da-completare">Completa ora</a>
  </div>
  <?php endif; ?>
  <p class="side__who"><?= e($user['user']) ?> · <?= $user['role'] === 'super' ? 'agenzia' : 'gestore' ?><br><a href="<?= e(route('home')) ?>">Vai al sito</a></p>
</nav>
<?php endif; ?>
<main id="main" tabindex="-1">
  <?php if ($flash): ?><div class="alert alert--<?= e($flash[0]) ?>" role="<?= $flash[0] === 'error' ? 'alert' : 'status' ?>"><?= e($flash[1]) ?></div><?php endif; ?>
  <h1><?= e($title) ?></h1>
  <?= $content ?>
  <p class="version">Versione del sito: <?= $version ? e($version['date'] . ' · ' . $version['commit']) : 'sviluppo (nessuna release costruita)' ?></p>
</main>
</body>
</html>
