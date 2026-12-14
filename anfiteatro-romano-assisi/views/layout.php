<?php
/** @var App\App $app */
$locale = $app->locale();
$name = $app->setting('name');
$canonical = $page ? $app->baseUrl() . route($page) : null;
?>
<!doctype html>
<html lang="<?= e($locale) ?>">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= e($title) ?><?= $page === 'home' ? '' : ' · ' . e($name) ?></title>
<?php if ($description !== ''): ?><meta name="description" content="<?= e($description) ?>">
<?php endif; if ($app->noindex() || !$page): ?><meta name="robots" content="noindex, nofollow">
<?php endif; if ($canonical): ?><link rel="canonical" href="<?= e($canonical) ?>">
<?php foreach ($app->locales() as $l): ?><link rel="alternate" hreflang="<?= e($l) ?>" href="<?= e($app->baseUrl() . route($page, [], $l)) ?>">
<?php endforeach; ?><link rel="alternate" hreflang="x-default" href="<?= e($app->baseUrl() . route($page, [], $app->defaultLocale())) ?>">
<meta property="og:title" content="<?= e($title) ?>">
<meta property="og:description" content="<?= e($description) ?>">
<meta property="og:type" content="website">
<meta property="og:url" content="<?= e($canonical) ?>">
<meta property="og:image" content="<?= e($app->baseUrl() . photo_url(slot('social'))) ?>">
<?php endif; ?><meta name="theme-color" content="#9c3f2a">
<?php if ($icon = $app->images()->iconUrl('32')): ?><link rel="icon" href="<?= e($icon) ?>" type="image/png" sizes="32x32">
<link rel="icon" href="<?= e($app->images()->iconUrl('192')) ?>" type="image/png" sizes="192x192">
<link rel="apple-touch-icon" href="<?= e($app->images()->iconUrl('180')) ?>">
<?php else: ?><link rel="icon" href="<?= e(asset('img/favicon.svg')) ?>" type="image/svg+xml">
<?php endif; ?>
<link rel="preload" href="<?= e($app->basePath) ?>/assets/fonts/ibm-plex-sans-latin-400-normal.woff2" as="font" type="font/woff2" crossorigin>
<link rel="preload" href="<?= e($app->basePath) ?>/assets/fonts/eb-garamond-latin-400-normal.woff2" as="font" type="font/woff2" crossorigin>
<link rel="stylesheet" href="<?= e(asset('css/site.css')) ?>">
<script src="<?= e(asset('js/intro.js')) ?>"></script>
<script src="<?= e(asset('js/site.js')) ?>" defer></script>
<?php if ($page === 'home' || $page === 'apartment'): ?><script type="application/ld+json"><?= $view->partial('jsonld', ['app' => $app, 'unit' => $unit]) ?></script>
<?php endif; ?>
</head>
<body class="page-<?= e($page ?? 'error') ?>">
<a class="skip" href="#main"><?= e(t('common.skip')) ?></a>
<?php /* Opening sheet and page-transition sheet. Decoration only: hidden unless intro.js or site.js asks for it. */ ?>
<div class="preloader" aria-hidden="true">
  <span class="preloader__mark"><?= brand_mark() ?></span>
  <p class="preloader__name split"><?= split_text('Anfiteatro Romano') ?></p>
  <span class="preloader__line"></span>
  <p class="preloader__sub split"><?= split_text('Assisi') ?></p>
</div>
<?= $view->partial('header', ['app' => $app, 'page' => $page]) ?>
<main id="main" tabindex="-1">
<?= $content ?>
</main>
<?= $view->partial('footer', ['app' => $app, 'page' => $page]) ?>
<?= $view->partial('menu', ['app' => $app, 'page' => $page]) ?>
<?php if ($page !== 'book'): ?>
<nav class="sticky-pill" data-sticky-pill hidden aria-label="<?= e(t('common.book')) ?>">
  <a class="sticky-pill__main" href="<?= e(route('book')) ?>"><?= e(t('common.book')) ?></a>
  <a href="<?= e(route('contact')) ?>"><?= e(t('common.write_us')) ?></a>
</nav>
<?php endif; ?>
</body>
</html>
