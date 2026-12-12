<section class="page-head section--bone">
  <div class="wrap">
    <p class="micro"><?= e(t('privacy.kicker')) ?></p>
    <h1 class="display-l"><?= e(t('privacy.title')) ?></h1>
  </div>
</section>
<section class="section section--paper section--tight">
  <div class="wrap prose">
    <h2><?= e(t('privacy.controller_title')) ?></h2>
    <p><?= e(t('privacy.controller_text')) ?> <?= val($app->setting('legal.privacy_controller')) ?></p>
    <?php foreach ($app->translator()->raw('privacy.sections') as $section): ?>
    <h2><?= e($section[0]) ?></h2>
    <?php foreach (array_slice($section, 1) as $p): ?><p><?= e($p) ?></p><?php endforeach; ?>
    <?php endforeach; ?>
    <?php if ($app->payments()->enabled()): $section = $app->translator()->raw('pay.privacy'); ?>
    <h2><?= e($section[0]) ?></h2>
    <?php foreach (array_slice($section, 1) as $p): ?><p><?= e(strtr($p, [':provider' => $app->payments()->providerName()])) ?></p><?php endforeach; ?>
    <?php endif; ?>
  </div>
</section>
