<ul class="langs" aria-label="<?= e(t('common.lang_label')) ?>">
<?php foreach ($app->locales() as $l): ?>
  <li><a href="<?= e(route($page ?? 'home', [], $l)) ?>" lang="<?= e($l) ?>" hreflang="<?= e($l) ?>"<?= $l === $app->locale() ? ' aria-current="true"' : '' ?>><abbr title="<?= e(t("languages.$l")) ?>"><?= e(strtoupper($l)) ?></abbr></a></li>
<?php endforeach; ?>
</ul>
