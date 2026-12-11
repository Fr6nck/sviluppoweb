<dl class="facts">
  <div><dt><?= e(t('unit.guests')) ?></dt><dd><?= val($unit['occupancy']['max']) ?></dd></div>
  <div><dt><?= e(t('unit.bedrooms')) ?></dt><dd><?= val($unit['bedrooms']) ?></dd></div>
  <div><dt><?= e(t('unit.beds')) ?></dt><dd><?= val($unit['beds']) ?></dd></div>
  <div><dt><?= e(t('unit.bathrooms')) ?></dt><dd><?= val($unit['bathrooms']) ?></dd></div>
  <div><dt><?= e(t('unit.size')) ?></dt><dd><?= val($unit['size_m2'], ' m²') ?></dd></div>
</dl>
