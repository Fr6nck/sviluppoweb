<ul class="places">
<?php foreach ($app->content('places') as $place): ?>
  <li class="reveal">
    <?= icon($place['icon']) ?>
    <div>
      <h3 class="places__name"><?= e(loc($place['name'])) ?></h3>
      <p><?= e(loc($place['note'])) ?></p>
    </div>
    <p class="places__time">
      <?php if ($place['minutes'] === 0): ?><?= e(t('area.here')) ?>
      <?php elseif ($place['minutes'] !== null): ?><?= e(t('area.minutes', [], $place['minutes'])) ?>
      <?php elseif (!empty($place['near'])): ?><?= e(t('area.near')) ?>
      <?php else: ?><?= tbc() ?><?php endif; ?>
    </p>
    <a class="link" href="<?= e($place['map']) ?>" rel="noopener external"><?= e(t('area.map')) ?><span class="sr-only">: <?= e(loc($place['name'])) ?> (<?= e(t('common.external')) ?>)</span></a>
  </li>
<?php endforeach; ?>
</ul>
