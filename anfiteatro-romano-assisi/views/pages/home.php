<?php
$words = $app->translator()->raw('home.marquee');
// The opening photos: the house first (home.hero), then Assisi. Each place can be changed in the admin (Immagini).
$captions = $app->translator()->raw('home.slides');
$slides = [];
foreach (['home.hero', 'home.slide2', 'home.slide3', 'home.slide4', 'home.slide5', 'home.slide6'] as $i => $place) {
    $id = slot($place);
    if ($id !== '' && $app->images()->photo($id) !== null) {
        $slides[] = ['id' => $id, 'caption' => (string) ($captions[$i] ?? '')];
    }
}
$total = count($slides);
$two = static fn (int $n): string => str_pad((string) $n, 2, '0', STR_PAD_LEFT);
?>
<section class="hero hero--photo" aria-label="<?= e(t('home.cover_label')) ?>">
  <?php // The photos change behind the words. Without scripts they form a strip that can be swiped; the words stay put. ?>
  <div class="hero__media cover__media slider" data-parallax data-slider role="region" aria-roledescription="carousel" aria-label="<?= e(t('home.slides_label')) ?>">
    <div class="slider__track">
      <?php foreach ($slides as $i => $slide): ?>
      <div class="slide<?= $i === 0 ? ' is-active' : '' ?>" role="group" aria-roledescription="slide" aria-label="<?= e(t('home.slide_of', [':n' => $i + 1, ':total' => $total])) ?>" data-caption="<?= e($slide['caption']) ?>">
        <?= picture($slide['id'], alt($slide['id']), '100vw', $i === 0) ?>
        <?php if ($slide['caption'] !== ''): ?><span class="sr-only"><?= e($slide['caption']) ?></span><?php endif; ?>
      </div>
      <?php endforeach; ?>
    </div>
  </div>
  <div class="wrap hero__top">
    <div>
      <p class="micro hero__kicker"><?= e(t('home.kicker')) ?></p>
      <h1 class="display-xl hero__title split"><?= split_text(t('home.hero_l1') . ' ' . t('home.hero_l2')) ?></h1>
    </div>
    <div class="hero__side">
      <p class="brace"><?= e(t('home.hero_tag')) ?></p>
      <p class="lead"><?= e(t('home.hero_lead')) ?></p>
      <a class="btn" href="<?= e(route('book')) ?>"><?= e(t('common.book_now')) ?></a>
    </div>
    <?php if ($total > 1): // Controls exist only where the script can run them. ?>
    <div class="hero__nav slider__nav" data-slider-nav hidden>
      <div class="slider__now">
        <p class="slider__count" aria-hidden="true"><span data-slider-n>01</span><span class="slider__total"> / <?= $two($total) ?></span></p>
        <p class="slider__caption" data-slider-caption aria-live="off"><?= e($slides[0]['caption']) ?></p>
      </div>
      <div class="slider__buttons">
        <button class="slider__btn slider__btn--prev" type="button" data-slider-prev><?= icon('arrow') ?><span class="sr-only"><?= e(t('common.prev')) ?></span></button>
        <button class="slider__btn" type="button" data-slider-toggle>
          <svg class="icon slider__pause" viewBox="0 0 24 24" aria-hidden="true" focusable="false"><path fill="currentColor" d="M7 5h3.2v14H7zM13.8 5H17v14h-3.2z"/></svg>
          <svg class="icon slider__play" viewBox="0 0 24 24" aria-hidden="true" focusable="false"><path fill="currentColor" d="M8 5l11 7-11 7z"/></svg>
          <span class="sr-only" data-label-pause="<?= e(t('common.pause')) ?>" data-label-play="<?= e(t('common.play')) ?>"><?= e(t('common.pause')) ?></span>
        </button>
        <button class="slider__btn" type="button" data-slider-next><?= icon('arrow') ?><span class="sr-only"><?= e(t('common.next')) ?></span></button>
      </div>
      <div class="slider__dots">
        <?php foreach ($slides as $i => $slide): ?>
        <button class="slider__dot" type="button" data-slide-to="<?= $i ?>"<?= $i === 0 ? ' aria-current="true"' : '' ?>><span class="sr-only"><?= e(t('home.slide_of', [':n' => $i + 1, ':total' => $total]) . ($slide['caption'] !== '' ? ': ' . $slide['caption'] : '')) ?></span></button>
        <?php endforeach; ?>
      </div>
    </div>
    <?php endif; ?>
  </div>
  <?php // The name, carved large at the foot of the photographs. Decorative: the heading above says what the page is. ?>
  <p class="hero__word split" aria-hidden="true" data-drift><?= split_text('Anfiteatro Romano') ?></p>
</section>

<section class="cover section--bone">
  <div class="wrap cover__bar">
    <?= $view->partial('booking-bar', ['app' => $app, 'unit' => $unit]) ?>
  </div>
</section>

<section class="section section--bone intro">
  <div class="wrap intro__grid">
    <div class="intro__head">
      <p class="brace reveal"><?= e(t('home.intro_tag')) ?></p>
      <h2 class="display-l reveal"><?= e(t('home.intro_title')) ?></h2>
    </div>
    <div class="intro__photo">
      <div class="intro__arch reveal"><?= picture(slot('apartment.detail2'), alt(slot('apartment.detail2')), '(min-width: 992px) 30vw, 70vw') ?></div>
    </div>
    <div class="intro__text">
      <p class="lead reveal"><?= rich('home.intro_p1', ['apartment' => route('apartment'), 'area' => route('area')]) ?></p>
      <p class="reveal"><?= e(t('home.intro_p2')) ?></p>
    </div>
    <div class="intro__facts"><?= $view->partial('facts', ['unit' => $unit]) ?></div>
  </div>
</section>

<section class="band section--ink" aria-labelledby="band-title">
  <div class="band__text">
    <h2 class="micro" id="band-title"><?= e(t('home.marquee_sr')) ?></h2>
    <ul class="band__list" data-dim>
      <?php foreach ($words as $word): ?><li class="reveal"><?= e($word) ?></li><?php endforeach; ?>
    </ul>
  </div>
  <div class="band__photo reveal"><?= picture(slot('apartment.detail1'), alt(slot('apartment.detail1')), '(min-width: 992px) 58vw, 100vw') ?></div>
</section>

<section class="section section--bone feature">
  <div class="wrap feature__grid">
    <div class="feature__frame">
    <a class="feature__photo reveal" href="<?= e(route('apartment')) ?>" data-cursor="<?= e(t('common.discover')) ?>" tabindex="-1" aria-hidden="true">
      <?= picture(slot('home.story'), '', '(min-width: 992px) 58vw, 92vw') ?>
    </a>
    </div>
    <div class="feature__text">
      <p class="micro reveal"><?= e(t('home.feature_kicker')) ?></p>
      <h2 class="display-l reveal"><?= e(t('home.feature_title')) ?></h2>
      <p class="brace reveal"><?= e(t('home.feature_tag')) ?></p>
      <p class="reveal"><?= e(t('home.feature_text')) ?></p>
      <a class="btn reveal" href="<?= e(route('apartment')) ?>"><?= e(t('home.feature_cta')) ?> <?= icon('arrow') ?></a>
    </div>
  </div>
</section>

<section class="section section--bone section--tight">
  <div class="wrap">
    <header class="section-head">
      <h2 class="display-l reveal"><?= e(t('home.gallery_title')) ?></h2>
      <p class="brace reveal"><?= e(t('home.gallery_tag')) ?></p>
    </header>
    <?= $view->partial('gallery', ['names' => array_slice($unit['gallery'], 0, 9)]) ?>
    <p class="center"><a class="btn" href="<?= e(route('apartment')) ?>#foto"><?= e(t('home.gallery_all')) ?> <?= icon('arrow') ?></a></p>
  </div>
</section>

<?php // The same five words as the band above, passing by. Decoration only: readers and no-motion visitors already have the list. ?>
<div class="ribbon" aria-hidden="true">
  <div class="ribbon__track">
    <?php for ($n = 0; $n < 2; $n++): foreach ($words as $i => $word): ?>
    <span class="ribbon__word<?= $i % 2 ? ' ribbon__word--line' : '' ?>"><?= e($word) ?></span><?= brand_mark('ribbon__mark') ?>
    <?php endforeach; endfor; ?>
  </div>
</div>

<section class="section section--olive">
  <div class="wrap">
    <header class="section-head">
      <h2 class="display-l reveal"><?= e(t('home.comfort_title')) ?></h2>
      <p class="brace reveal"><?= e(t('home.comfort_tag')) ?></p>
    </header>
    <?= $view->partial('amenities', ['unit' => $unit]) ?>
  </div>
</section>

<section class="section section--bone">
  <div class="wrap">
    <header class="section-head">
      <h2 class="display-l reveal"><?= e(t('home.area_title')) ?></h2>
      <p class="brace reveal"><?= e(t('home.area_tag')) ?></p>
    </header>
    <p class="lead measure reveal"><?= e(t('home.area_text')) ?></p>
    <?= $view->partial('places', ['app' => $app]) ?>
    <p><a class="btn" href="<?= e(route('area')) ?>"><?= e(t('home.area_cta')) ?> <?= icon('arrow') ?></a></p>
  </div>
</section>

<?= $view->partial('map', ['app' => $app]) ?>

<section class="section section--paper arrive">
  <div class="wrap arrive__grid">
    <div>
      <h2 class="display-l reveal"><?= e(t('home.arrive_title')) ?></h2>
      <p class="brace reveal"><?= e(t('home.arrive_tag')) ?></p>
    </div>
    <ol class="arrive__steps">
      <?php foreach ($app->translator()->raw('home.arrive_steps') as $i => $step): ?>
      <li class="reveal"><span class="arrive__num" aria-hidden="true">0<?= $i + 1 ?></span><div><h3><?= e($step[0]) ?></h3><p><?= e($step[1]) ?></p></div></li>
      <?php endforeach; ?>
    </ol>
    <div class="host reveal">
      <span class="host__initial" aria-hidden="true"><?= e(mb_substr((string) ($app->setting('owner') ?? '?'), 0, 1)) ?></span>
      <div>
        <h3 class="micro"><?= e(t('home.host_title')) ?></h3>
        <p><?= e(t('home.host_name')) ?>: <?= val($app->setting('owner')) ?></p>
        <p><?= e(t('info.checkin')) ?>: <?= val($app->setting('stay.checkin_from')) ?> · <?= e(t('info.checkout')) ?>: <?= val($app->setting('stay.checkout_by')) ?></p>
      </div>
    </div>
  </div>
</section>

<section class="section section--bone">
  <div class="wrap faq-wrap">
    <header class="section-head">
      <h2 class="display-l reveal"><?= e(t('home.faq_title')) ?></h2>
      <p class="brace reveal"><?= e(t('home.faq_tag')) ?></p>
    </header>
    <?= $view->partial('faq', ['app' => $app]) ?>
  </div>
</section>
