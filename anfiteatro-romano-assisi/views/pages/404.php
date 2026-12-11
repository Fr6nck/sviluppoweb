<section class="page-head page-head--full section--ink">
  <div class="wrap">
    <?php if (!empty($expired)): ?>
    <h1 class="display-l"><?= e(t('errors.expired_title')) ?></h1>
    <p class="lead measure"><?= e(t('errors.expired_text')) ?></p>
    <?php else: ?>
    <p class="micro">404</p>
    <h1 class="display-xl"><?= e(t('errors.404_title')) ?></h1>
    <p class="lead measure"><?= e(t('errors.404_text')) ?></p>
    <?php endif; ?>
    <p><a class="btn btn--bone" href="<?= e(route('home')) ?>"><?= e(t('booking.back_home')) ?></a></p>
  </div>
</section>
