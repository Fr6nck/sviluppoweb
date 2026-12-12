<section class="page-hero section--ink">
  <div class="page-hero__media"><?= picture($unit['hero'], alt($unit['hero']), '100vw', true) ?></div>
  <div class="wrap page-hero__text">
    <p class="micro"><?= e(t('unit.kicker')) ?></p>
    <h1 class="display-xl"><?= e(t('unit.title')) ?></h1>
    <p class="brace"><?= e(t('unit.tag')) ?></p>
  </div>
</section>

<section class="section section--bone">
  <div class="wrap">
    <?= $view->partial('facts', ['unit' => $unit]) ?>
    <p class="unit-actions"><a class="btn btn--ink" href="#foto"><?= e(t('common.see_photos')) ?></a> <a class="btn btn--ghost" href="#prenota"><?= e(t('common.book')) ?></a></p>
    <div class="story">
      <h2 class="title reveal"><?= e(t('unit.story_title')) ?></h2>
      <div class="story__cols">
        <?php foreach ($app->translator()->raw('unit.story') as $p): ?><p class="reveal"><?= e($p) ?></p><?php endforeach; ?>
      </div>
    </div>
  </div>
</section>

<section class="section section--ink timeline-section">
  <div class="wrap">
    <header class="section-head">
      <h2 class="display-l reveal"><?= e(t('unit.time_title')) ?></h2>
      <p class="brace reveal"><?= e(t('unit.time_tag')) ?></p>
    </header>
    <ol class="timeline">
      <?php foreach ($app->translator()->raw('unit.timeline') as $row): ?>
      <li class="reveal"><p class="timeline__when"><?= e($row[0]) ?></p><h3><?= e($row[1]) ?></h3><p><?= e($row[2]) ?></p></li>
      <?php endforeach; ?>
    </ol>
    <div class="duo">
      <div class="reveal"><?= picture(slot('apartment.detail1'), alt(slot('apartment.detail1')), '(min-width: 768px) 46vw, 92vw') ?></div>
      <div class="reveal"><?= picture(slot('apartment.detail2'), alt(slot('apartment.detail2')), '(min-width: 768px) 46vw, 92vw') ?></div>
    </div>
  </div>
</section>

<section class="section section--bone">
  <div class="wrap">
    <header class="section-head">
      <h2 class="display-l reveal"><?= e(t('home.comfort_title')) ?></h2>
      <p class="brace reveal"><?= e(t('home.comfort_tag')) ?></p>
    </header>
    <?= $view->partial('amenities', ['unit' => $unit]) ?>
  </div>
</section>

<section class="section section--ink" id="foto">
  <div class="wrap">
    <header class="section-head">
      <h2 class="display-l reveal"><?= e(t('home.gallery_title')) ?></h2>
      <p class="brace reveal"><?= e(t('unit.gallery_tag')) ?></p>
    </header>
    <?= $view->partial('gallery', ['names' => $unit['gallery']]) ?>
  </div>
</section>

<section class="section section--paper">
  <div class="wrap rules">
    <div>
      <h2 class="title"><?= e(t('unit.rules_title')) ?></h2>
      <dl class="datalist">
        <div><dt><?= e(t('info.checkin')) ?></dt><dd><?= val($app->setting('stay.checkin_from')) ?></dd></div>
        <div><dt><?= e(t('info.checkout')) ?></dt><dd><?= val($app->setting('stay.checkout_by')) ?></dd></div>
        <div><dt><?= e(t('info.pets')) ?></dt><dd><?= val(loc($app->setting('stay.pets'))) ?></dd></div>
        <div><dt><?= e(t('info.smoking')) ?></dt><dd><?= val(loc($app->setting('stay.smoking'))) ?></dd></div>
      </dl>
      <p><a class="link" href="<?= e(route('info')) ?>"><?= e(t('unit.all_info')) ?></a></p>
    </div>
    <div>
      <h2 class="title"><?= e(t('unit.cin_title')) ?></h2>
      <p class="cin"><?= e($app->setting('legal.cin')) ?></p>
      <p class="muted"><?= e(t('unit.cin_text')) ?></p>
    </div>
  </div>
</section>

<section class="section section--bone" id="prenota">
  <div class="wrap">
    <header class="section-head">
      <h2 class="display-l"><?= e(t('unit.book_title')) ?></h2>
      <p class="brace"><?= e(t('unit.book_tag')) ?></p>
    </header>
    <?= $view->partial('booking-bar', ['app' => $app, 'unit' => $unit]) ?>
  </div>
</section>
