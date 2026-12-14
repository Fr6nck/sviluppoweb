<dialog class="menu" id="menu" aria-label="<?= e(t('common.menu')) ?>" data-menu>
  <div class="menu__top">
    <span class="wordmark" aria-hidden="true"><?= brand_mark() ?><span class="wordmark__text">Assisi Anfiteatro<br>Romano</span></span>
    <button class="menu__close" type="button" data-menu-close><?= e(t('common.close')) ?> <span aria-hidden="true">×</span></button>
  </div>
  <div class="menu__body">
    <nav class="menu__nav" aria-label="<?= e(t('common.main_nav')) ?>">
      <ul>
      <?php foreach (['home', 'apartment', 'area', 'info', 'contact'] as $i => $p): $label = t("nav.$p"); ?>
        <li><a class="swap" href="<?= e(route($p)) ?>"<?= $p === $page ? ' aria-current="page"' : '' ?>>
          <span class="menu__num" aria-hidden="true">0<?= $i + 1 ?></span>
          <span class="swap__text"><span data-text="<?= e($label) ?>"><?= e($label) ?></span></span>
        </a></li>
      <?php endforeach; ?>
      </ul>
    </nav>
    <div class="menu__side">
      <div class="menu__photos" aria-hidden="true">
        <?= picture(slot('menu.1'), '', '160px') ?>
        <?= picture(slot('menu.2'), '', '160px') ?>
        <?= picture(slot('menu.3'), '', '160px') ?>
      </div>
      <a class="btn" href="<?= e(route('book')) ?>"><?= e(t('common.book_now')) ?></a>
      <ul class="menu__small">
        <?php if ($wa = $app->setting('contacts.whatsapp')): ?><li><a class="link" href="https://wa.me/<?= e($wa) ?>" rel="noopener">WhatsApp</a></li><?php endif; ?>
        <?php if ($ig = $app->setting('contacts.instagram')): ?><li><a class="link" href="<?= e($ig) ?>" rel="noopener">Instagram</a></li><?php endif; ?>
        <li><a class="link" href="<?= e(route('privacy')) ?>"><?= e(t('nav.privacy')) ?></a></li>
      </ul>
    </div>
  </div>
</dialog>
