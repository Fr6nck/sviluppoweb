<?php
$s = $app->setting('stay');
// Tourist tax in words, built only from the parts the owner has filled in.
$tax = null;
if (($s['tourist_tax']['amount'] ?? null) !== null) {
    $tax = t('info.tax_amount', [':amount' => number_format((float) $s['tourist_tax']['amount'], 2, $app->locale() === 'it' ? ',' : '.', '')]);
    if ($n = $s['tourist_tax']['max_nights'] ?? null) {
        $tax .= ' ' . t('info.tax_max', [], (int) $n);
    }
    if ($n = $s['tourist_tax']['exempt_under'] ?? null) {
        $tax .= ' ' . t('info.tax_exempt', [':n' => (string) $n]);
    }
}
$rows = [
    'checkin' => $s['checkin_from'] === null ? null : $s['checkin_from'] . ($s['checkin_to'] ? ' – ' . $s['checkin_to'] : ''),
    'checkout' => $s['checkout_by'],
    'min_stay' => $s['min_nights'] === null ? null : t('booking.nights', [], (int) $s['min_nights']),
    'tax' => $tax,
    'documents' => loc($s['documents']),
    'children' => loc($s['children']),
    'pets' => loc($s['pets']),
    'smoking' => loc($s['smoking']),
    'languages' => loc($s['languages']),
    'parking' => t('info.parking_text'),
    'ztl' => t('info.ztl_text'),
    'accessibility' => loc($s['accessibility']),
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
