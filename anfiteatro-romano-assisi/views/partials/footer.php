<?php $c = $app->setting('contacts'); ?>
<footer class="site-footer">
  <div class="wrap">
    <div class="site-footer__top">
      <div class="site-footer__cta">
        <?php if ($page !== 'book'): ?>
        <p class="brace"><?= e(t('footer.cta_tag')) ?></p>
        <p class="display-l"><?= e(t('footer.cta_l1')) ?> <?= e(t('footer.cta_l2')) ?></p>
        <a class="btn" href="<?= e(route('book')) ?>"><?= e(t('common.book_now')) ?></a>
        <?php endif; ?>
      </div>
      <div class="site-footer__grid">
        <nav id="footer-nav" aria-label="<?= e(t('footer.pages')) ?>" tabindex="-1">
          <h2 class="micro"><?= e(t('footer.pages')) ?></h2>
          <ul class="plain">
          <?php foreach (['home', 'apartment', 'area', 'info', 'contact', 'book', 'privacy'] as $p): ?>
            <li><a href="<?= e(route($p)) ?>"<?= $p === $page ? ' aria-current="page"' : '' ?>><?= e(t("nav.$p")) ?></a></li>
          <?php endforeach; ?>
          </ul>
        </nav>
        <div>
          <h2 class="micro"><?= e(t('footer.where')) ?></h2>
          <p><?= e(t('footer.where_text')) ?></p>
        </div>
        <div>
          <h2 class="micro"><?= e(t('footer.language')) ?></h2>
          <?= $view->partial('langswitch', ['app' => $app, 'page' => $page]) ?>
        </div>
      </div>
    </div>
    <div class="site-footer__base">
      <dl class="site-footer__contacts">
        <div><dt class="micro"><?= e(t('contact.phone')) ?></dt><dd><?= $c['phone'] ? '<a href="tel:' . e(preg_replace('/[^+\d]/', '', $c['phone'])) . '">' . e($c['phone']) . '</a>' : tbc() ?></dd></div>
        <div><dt class="micro"><?= e(t('footer.address')) ?></dt><dd><?= val($app->setting('address.street')) ?></dd></div>
        <div><dt class="micro"><?= e(t('contact.email')) ?></dt><dd><?= $c['email'] ? '<a href="mailto:' . e($c['email']) . '">' . e($c['email']) . '</a>' : tbc() ?> · <a class="link" href="<?= e(route('contact')) ?>"><?= e(t('common.write_us')) ?></a></dd></div>
      </dl>
      <p class="site-footer__word split reveal" aria-hidden="true"><?= split_text('Anfiteatro Romano') ?></p>
      <div class="site-footer__legal">
        <p>© <?= date('Y') ?> <?= e($app->setting('name')) ?> · <?= e(t('footer.cin')) ?> <?= e($app->setting('legal.cin')) ?></p>
        <p><?= e(t('footer.legal_name')) ?>: <?= val($app->setting('legal_name')) ?> · <?= e(t('footer.tax_id')) ?>: <?= val($app->setting('tax_id')) ?></p>
      </div>
    </div>
  </div>
</footer>
