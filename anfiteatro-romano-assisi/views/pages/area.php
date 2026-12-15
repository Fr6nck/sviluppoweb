<section class="page-head section--bone">
  <div class="wrap">
    <p class="micro"><?= e(t('area.kicker')) ?></p>
    <h1 class="display-xl"><?= e(t('area.title')) ?></h1>
    <p class="brace"><?= e(t('area.tag')) ?></p>
  </div>
  <svg class="ellipse page-head__ellipse" viewBox="0 0 400 260" aria-hidden="true" focusable="false"><ellipse cx="200" cy="130" rx="198" ry="128"/><ellipse cx="200" cy="130" rx="120" ry="70"/></svg>
</section>

<section class="section section--bone section--tight">
  <div class="wrap story">
    <div class="story__cols">
      <?php foreach ($app->translator()->raw('area.story') as $p): ?><p class="reveal"><?= e($p) ?></p><?php endforeach; ?>
    </div>
    <?php // The story had the right half of the page to itself, empty: one of the lanes it talks about stands there. ?>
    <div class="story__photo reveal"><?= picture(slot('area.photo'), alt(slot('area.photo')), '(min-width: 992px) 52vw, 92vw') ?></div>
  </div>
</section>

<section class="section section--ink">
  <div class="wrap">
    <header class="section-head">
      <h2 class="display-l reveal"><?= e(t('area.door_title')) ?></h2>
      <p class="brace reveal"><?= e(t('area.door_tag')) ?></p>
    </header>
    <?= $view->partial('places', ['app' => $app]) ?>
    <p class="muted"><?= e(t('area.times_note')) ?></p>
  </div>
</section>

<section class="section section--paper">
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
  </div>
</section>

<section class="section section--bone">
  <div class="wrap">
    <h2 class="title"><?= e(t('area.links_title')) ?></h2>
    <p class="measure"><?= e(t('area.links_text')) ?> <?= tbc() ?></p>
  </div>
</section>
