<?php $c = $app->setting('contacts'); ?>
<footer class="site-footer">
  <div class="wrap">
    <?php if ($page !== 'book'): ?>
    <div class="site-footer__cta">
      <p class="brace"><?= e(t('footer.cta_tag')) ?></p>
      <p class="display-l"><?= e(t('footer.cta_l1')) ?><br><em><?= e(t('footer.cta_l2')) ?></em></p>
      <a class="btn btn--fill btn--xl" href="<?= e(route('book')) ?>" data-fill data-magnetic><span><?= e(t('common.book_now')) ?></span></a>
    </div>
    <?php endif; ?>
    <div class="site-footer__grid">
      <div>
        <h2 class="micro"><?= e(t('footer.contacts')) ?></h2>
        <ul class="plain">
          <li><?= e(t('contact.email')) ?>: <?= $c['email'] ? '<a class="link" href="mailto:' . e($c['email']) . '">' . e($c['email']) . '</a>' : tbc() ?></li>
          <li><?= e(t('contact.phone')) ?>: <?= $c['phone'] ? '<a class="link" href="tel:' . e(preg_replace('/[^+\d]/', '', $c['phone'])) . '">' . e($c['phone']) . '</a>' : tbc() ?></li>
          <li><a class="link" href="<?= e(route('contact')) ?>"><?= e(t('common.write_us')) ?></a></li>
        </ul>
      </div>
      <nav id="footer-nav" aria-label="<?= e(t('footer.pages')) ?>" tabindex="-1">
        <h2 class="micro"><?= e(t('footer.pages')) ?></h2>
        <ul class="plain">
        <?php foreach (['home', 'apartment', 'area', 'info', 'contact', 'book', 'privacy'] as $p): ?>
          <li><a class="link" href="<?= e(route($p)) ?>"<?= $p === $page ? ' aria-current="page"' : '' ?>><?= e(t("nav.$p")) ?></a></li>
        <?php endforeach; ?>
        </ul>
      </nav>
      <div>
        <h2 class="micro"><?= e(t('footer.where')) ?></h2>
        <p><?= e(t('footer.where_text')) ?></p>
        <p><?= e(t('footer.address')) ?>: <?= val($app->setting('address.street')) ?></p>
      </div>
      <div>
        <h2 class="micro"><?= e(t('footer.language')) ?></h2>
        <?= $view->partial('langswitch', ['app' => $app, 'page' => $page]) ?>
      </div>
    </div>
    <p class="site-footer__word" aria-hidden="true">anfiteatro romano<span>.</span></p>
    <div class="site-footer__legal">
      <p>© <?= date('Y') ?> <?= e($app->setting('name')) ?> · <?= e(t('footer.cin')) ?> <?= e($app->setting('legal.cin')) ?></p>
      <p><?= e(t('footer.legal_name')) ?>: <?= val($app->setting('legal_name')) ?> · <?= e(t('footer.tax_id')) ?>: <?= val($app->setting('tax_id')) ?></p>
    </div>
  </div>
</footer>
