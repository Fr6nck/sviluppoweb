<?php /** Masonry of photos. Each item is a link to the large file: the lightbox is an enhancement. */ ?>
<ul class="gallery" data-gallery>
<?php foreach ($names as $name): ?>
  <li class="reveal"><a href="<?= e(photo_url($name)) ?>" data-cursor="<?= e(t('common.open')) ?>" data-caption="<?= e(alt($name) . (credit($name) !== '' ? ' — ' . credit($name) : '')) ?>">
    <?= picture($name, alt($name), '(min-width: 992px) 31vw, (min-width: 600px) 46vw, 92vw') ?>
  </a><?php if (credit($name) !== ''): ?><small class="gallery__credit"><?= e(credit($name)) ?></small><?php endif; ?></li>
<?php endforeach; ?>
</ul>
<dialog class="lightbox" data-lightbox aria-label="<?= e(t('common.photos')) ?>">
  <button class="lightbox__close" type="button" data-lightbox-close><?= e(t('common.close')) ?> <span aria-hidden="true">×</span></button>
  <figure>
    <img src="data:image/gif;base64,R0lGODlhAQABAAAAACH5BAEKAAEALAAAAAABAAEAAAICTAEAOw==" alt="" data-lightbox-img>
    <figcaption data-lightbox-caption aria-live="polite"></figcaption>
  </figure>
  <div class="lightbox__nav">
    <button type="button" class="pill" data-lightbox-prev><?= e(t('common.prev')) ?></button>
    <span data-lightbox-count aria-hidden="true"></span>
    <button type="button" class="pill" data-lightbox-next><?= e(t('common.next')) ?></button>
  </div>
</dialog>
