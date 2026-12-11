<div class="amenities">
<?php foreach ($unit['amenities'] as $group => $items): ?>
  <section class="amenities__group">
    <h3 class="micro"><?= e(t("amenities.groups.$group")) ?></h3>
    <ul>
    <?php foreach ($items as [$icon, $key]): ?>
      <li><?= icon($icon) ?><span><?= e(t("amenities.$key")) ?></span></li>
    <?php endforeach; ?>
    </ul>
  </section>
<?php endforeach; ?>
</div>
