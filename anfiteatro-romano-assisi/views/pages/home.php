<section class="hero section--bone">
  <div class="wrap">
    <p class="micro hero__kicker"><?= e(t('home.kicker')) ?></p>
    <h1 class="display-xl hero__title">
      <span class="line"><span><?= e(t('home.hero_l1')) ?></span></span>
      <span class="line"><span><em><?= e(t('home.hero_l2')) ?></em></span></span>
    </h1>
    <div class="hero__foot">
      <p class="brace"><?= e(t('home.hero_tag')) ?></p>
      <p class="lead"><?= e(t('home.hero_lead')) ?></p>
    </div>
  </div>
  <svg class="ellipse hero__ellipse" viewBox="0 0 400 260" aria-hidden="true" focusable="false"><ellipse cx="200" cy="130" rx="198" ry="128"/><ellipse cx="200" cy="130" rx="120" ry="70"/></svg>
</section>

<section class="cover section--bone" aria-label="<?= e(t('home.cover_label')) ?>">
  <div class="cover__media" data-parallax>
    <?= picture(slot('home.hero'), alt(slot('home.hero')), '100vw', true) ?>
  </div>
  <div class="wrap cover__bar">
    <?= $view->partial('booking-bar', ['app' => $app, 'unit' => $unit]) ?>
  </div>
</section>

<section class="section section--ink intro">
  <div class="wrap intro__grid">
    <div>
      <p class="brace reveal"><?= e(t('home.intro_tag')) ?></p>
      <h2 class="display-l reveal"><?= e(t('home.intro_title')) ?></h2>
    </div>
    <div class="intro__text">
      <p class="lead reveal"><?= rich('home.intro_p1', ['apartment' => route('apartment'), 'area' => route('area')]) ?></p>
      <p class="reveal"><?= e(t('home.intro_p2')) ?></p>
      <?= $view->partial('facts', ['unit' => $unit]) ?>
    </div>
  </div>
</section>

<div class="marquee section--ink" data-marquee>
  <p class="sr-only"><?= e(t('home.marquee_sr')) ?></p>
  <div class="marquee__track" aria-hidden="true">
    <?php for ($i = 0; $i < 2; $i++): ?><span><?php foreach ($app->translator()->raw('home.marquee') as $word): ?><b><?= e($word) ?></b><i></i><?php endforeach; ?></span><?php endfor; ?>
  </div>
</div>

<section class="section section--bone feature">
  <div class="wrap feature__grid">
    <a class="feature__photo reveal" href="<?= e(route('apartment')) ?>" data-cursor="<?= e(t('common.discover')) ?>" tabindex="-1" aria-hidden="true">
      <?= picture(slot('home.story'), '', '(min-width: 992px) 58vw, 92vw') ?>
    </a>
    <div class="feature__text">
      <p class="micro reveal"><?= e(t('home.feature_kicker')) ?></p>
      <h2 class="display-l reveal"><?= e(t('home.feature_title')) ?></h2>
      <p class="brace reveal"><?= e(t('home.feature_tag')) ?></p>
      <p class="reveal"><?= e(t('home.feature_text')) ?></p>
      <a class="btn btn--ink reveal" href="<?= e(route('apartment')) ?>"><?= e(t('home.feature_cta')) ?> <?= icon('arrow') ?></a>
    </div>
  </div>
</section>

<section class="section section--ink">
  <div class="wrap">
    <header class="section-head">
      <h2 class="display-l reveal"><?= e(t('home.gallery_title')) ?></h2>
      <p class="brace reveal"><?= e(t('home.gallery_tag')) ?></p>
    </header>
    <?= $view->partial('gallery', ['names' => array_slice($unit['gallery'], 0, 9)]) ?>
    <p class="center"><a class="btn btn--ghost" href="<?= e(route('apartment')) ?>#foto"><?= e(t('home.gallery_all')) ?> <?= icon('arrow') ?></a></p>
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

<section class="section section--paper">
  <div class="wrap">
    <header class="section-head">
      <h2 class="display-l reveal"><?= e(t('home.area_title')) ?></h2>
      <p class="brace reveal"><?= e(t('home.area_tag')) ?></p>
    </header>
    <p class="lead measure reveal"><?= e(t('home.area_text')) ?></p>
    <?= $view->partial('places', ['app' => $app]) ?>
    <p><a class="btn btn--ink" href="<?= e(route('area')) ?>"><?= e(t('home.area_cta')) ?> <?= icon('arrow') ?></a></p>
  </div>
</section>

<section class="section section--ink arrive">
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
