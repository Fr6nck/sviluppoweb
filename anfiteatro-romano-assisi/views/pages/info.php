<?php
$s = $app->setting('stay');
$rows = [
    'checkin' => $s['checkin_from'] === null ? null : $s['checkin_from'] . ($s['checkin_to'] ? ' – ' . $s['checkin_to'] : ''),
    'checkout' => $s['checkout_by'],
    'min_stay' => $s['min_nights'] === null ? null : t('booking.nights', [], (int) $s['min_nights']),
    'tax' => null,
    'documents' => null,
    'children' => $s['children'],
    'pets' => $s['pets'],
    'smoking' => $s['smoking'],
    'languages' => $s['languages'],
    'parking' => t('info.parking_text'),
    'ztl' => t('info.ztl_text'),
    'accessibility' => null,
];
?>
<section class="page-head section--bone">
  <div class="wrap">
    <p class="micro"><?= e(t('info.kicker')) ?></p>
    <h1 class="display-xl"><?= e(t('info.title')) ?></h1>
    <p class="brace"><?= e(t('info.tag')) ?></p>
  </div>
</section>
<section class="section section--bone section--tight">
  <div class="wrap">
    <dl class="datalist datalist--wide">
      <?php foreach ($rows as $key => $value): ?>
      <div><dt><?= e(t("info.$key")) ?></dt><dd><?= val($value) ?></dd></div>
      <?php endforeach; ?>
    </dl>
    <?php if ($cancel = loc($s['cancellation'])): ?>
    <h2 class="title"><?= e(t('info.cancellation')) ?></h2>
    <p class="measure"><?= e($cancel) ?></p>
    <?php endif; ?>
    <p class="muted measure"><?= e(t('info.note')) ?></p>
  </div>
</section>
<section class="section section--ink">
  <div class="wrap faq-wrap">
    <header class="section-head">
      <h2 class="display-l"><?= e(t('home.faq_title')) ?></h2>
      <p class="brace"><?= e(t('home.faq_tag')) ?></p>
    </header>
    <?= $view->partial('faq', ['app' => $app]) ?>
  </div>
</section>
