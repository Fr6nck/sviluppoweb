<header class="site-header" data-header>
  <a class="wordmark" href="<?= e(route('home')) ?>">
    <span class="sr-only"><?= e($app->setting('name')) ?>: <?= e(t('nav.home')) ?></span>
    <span class="wordmark__full" aria-hidden="true">Anfiteatro Romano<span class="wordmark__sub">Assisi</span></span>
  </a>
  <nav class="site-header__tools" aria-label="<?= e(t('common.quick_nav')) ?>">
    <?php // The three pages asked for most, in the bar on wide screens; the full list is in the menu. ?>
    <ul class="site-header__links">
      <?php foreach (['apartment', 'area', 'contact'] as $p): ?><li><a href="<?= e(route($p)) ?>"<?= $p === $page ? ' aria-current="page"' : '' ?>><?= e(t("nav.$p")) ?></a></li><?php endforeach; ?>
    </ul>
    <?= $view->partial('langswitch', ['app' => $app, 'page' => $page]) ?>
    <a class="pill pill--header" href="<?= e(route('book')) ?>"><?= e(t('common.book')) ?></a>
    <?php // Without JavaScript this link jumps to the footer navigation; with it, it opens the full-screen menu. ?>
    <a class="menu-toggle" href="#footer-nav" data-menu-open aria-controls="menu">
      <span class="menu-toggle__label"><?= e(t('common.menu')) ?></span>
      <span class="menu-toggle__bars" aria-hidden="true"><span></span><span></span></span>
    </a>
  </nav>
</header>
