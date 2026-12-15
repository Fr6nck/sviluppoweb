<?php
declare(strict_types=1);
define('BLACKOUT', true);
require __DIR__ . '/includes/bootstrap.php';
require __DIR__ . '/includes/content.php';

// Anteprima dal pannello admin: mostra la bozza non ancora pubblicata.
$isPreview = false;
if (isset($_GET['anteprima'])) {
    require __DIR__ . '/includes/auth.php';
    $isPreview = admin_logged();
    if ($isPreview) {
        header('Cache-Control: no-store, private');
        header('X-Robots-Tag: noindex, nofollow');
    }
}
$C = content_load($config, $isPreview);

// Esito per chi invia il modulo senza JavaScript (send.php reindirizza qui).
$esito = isset($_GET['esito']) ? (string) $_GET['esito'] : '';

$H = $C['hero']; $MA = $C['manifesto']; $SI = $C['sistema']; $SE = $C['servizi']; $SO = $C['soluzioni'];
$ME = $C['metodo']; $GA = $C['garanzie']; $FA = $C['faq']; $CO = $C['contatti'];
$FEED = feed_for_js($H['feed']);
$FEED_OPACITY = ['1', '.7', '.45'];
$arr = ' <span class="arr" aria-hidden="true">→</span>';
$okTitle = rich($CO['ok_title']);
// Consenso: il testo tra *asterischi* diventa il link all'informativa.
$consent = preg_replace('/\*([^*\n]+)\*/u', '<a href="' . e($C['general']['privacy_url']) . '" target="_blank" rel="noopener">$1</a>', tx($CO['consent']));

require __DIR__ . '/includes/header.php';
?>
<main id="main">

<!-- HERO -->
<section id="top" class="hero">
  <div class="container hero__inner">
    <div class="fade eyebrow-live">
      <span class="live-dot" aria-hidden="true"><span class="ping"></span></span><?= tx($H['eyebrow']) ?>

    </div>
    <h1 class="hero__title">
<?php foreach (rich_lines($H['title']) as $i => $line): ?>
      <span class="line"><span class="rise" style="animation-delay:<?= number_format(0.05 + $i * 0.13, 2, '.', '') ?>s"><?= $line ?></span></span>
<?php endforeach; ?>
    </h1>
    <div class="fade hero__bottom" style="animation-delay:.7s">
      <div class="hero__copy">
        <p class="hero__lead"><?= tx($H['lead']) ?></p>
        <div class="hero__ctas">
          <a href="#contatti" class="lnk btn btn--light"><?= tx($H['cta1']) ?><?= $arr ?></a>
          <a href="#sistema" class="btn btn--ghost"><?= tx($H['cta2']) ?></a>
        </div>
      </div>
      <!-- live feed -->
      <div class="feed" aria-live="polite">
        <div class="feed__head"><span><?= tx($H['feed_title']) ?></span><span class="feed__live"><span aria-hidden="true"></span>live</span></div>
        <div class="feed__list" id="feed" data-feed="<?= e(json_encode($FEED, JSON_UNESCAPED_UNICODE)) ?>">
<?php foreach (feed_rows($FEED, 0) as $k => $f): ?>
          <div class="feed__row" style="opacity:<?= $FEED_OPACITY[$k] ?>"><div class="fade feed__item"><span class="feed__bot" aria-hidden="true" style="background:<?= $f['c'] ?>"><span></span><span></span></span><span class="feed__text"><span><?= tx($f['who']) ?></span> <?= tx($f['t']) ?></span></div></div>
<?php endforeach; ?>
        </div>
      </div>
    </div>
  </div>
  <!-- cantiere: bot che costruiscono il campo -->
  <div class="site" aria-hidden="true">
    <div class="w1" style="top:-44px"><span class="bob walker"><?= bot(34, 26, 8, '#F4E6F1', 6, 8, 9, '#12071A', '<span class="antenna"></span><span class="antenna__tip"></span>') ?><span style="width:14px;height:14px;background:#D08BE3"></span></span></div>
    <div class="w2" style="top:-40px"><span class="bob walker" style="animation-delay:.4s"><?= bot(28, 22, 7, ACC, 5, 7, 8) ?><span style="width:12px;height:12px;background:#A548BF"></span></span></div>
    <div class="w3" style="top:-36px"><span class="bob walker" style="animation-delay:.8s"><?= bot(24, 18, 6, '#A548BF', 4, 6, 6) ?><span style="width:10px;height:10px;background:#EBC6F2"></span></span></div>
    <div class="grid36 field"><?= pixel_cells(hero_field(), 'bd') ?></div>
  </div>
</section>

<!-- MARQUEE -->
<?php $MARQUEE = $C['marquee']['items']; if ($MARQUEE): ?>
<div class="marquee">
  <div class="mq"><?php foreach (array_merge($MARQUEE, $MARQUEE) as $i => $m): ?><span class="marquee__item"<?= $i >= count($MARQUEE) ? ' aria-hidden="true"' : '' ?>><?= tx($m) ?><span aria-hidden="true"></span></span><?php endforeach; ?></div>
</div>
<?php endif; ?>

<!-- MANIFESTO + FOTO 1 -->
<section id="manifesto" class="manifesto">
  <div class="container manifesto__inner">
    <p class="label"><?= tx($MA['label']) ?></p>
    <p class="manifesto__text"><?php foreach (manifesto_words($MA['text']) as $w): ?><span class="wd" style="color:<?= $w['c'] ?>"><?= e($w['t']) ?> </span><?php endforeach; ?></p>
    <div class="manifesto__row">
      <figure class="rv photo manifesto__photo">
        <?= picture($MA['photo'], false) ?>
        <span class="shade shade--55" aria-hidden="true"></span>
        <span class="badge" aria-hidden="true"><?= bot(22, 17, 5, ACC, 4, 5, 6) ?><?= tx($MA['badge']) ?></span>
      </figure>
      <div class="manifesto__side">
        <p class="manifesto__lead"><?= tx($MA['lead']) ?></p>
        <div class="owns">
          <p class="owns__intro"><?= tx($MA['owns_intro']) ?></p>
          <div class="owns__list">
<?php foreach ($MA['owns'] as $i => $o): ?>
            <span class="card chip"><span aria-hidden="true" style="background:<?= SC[$i % 4] ?>"></span><?= tx($o) ?></span>
<?php endforeach; ?>
          </div>
        </div>
      </div>
    </div>
  </div>
</section>

<!-- IL SISTEMA AL LAVORO -->
<section id="sistema" class="system">
  <?= picture($SI['bg'], true, true) ?>
  <span class="system__shade" aria-hidden="true"></span>
  <div class="container system__inner">
    <div class="rv sec-head">
      <div class="sec-head__title">
        <p class="label"><?= tx($SI['label']) ?></p>
        <h2 class="h2"><?= rich($SI['title']) ?></h2>
      </div>
      <p class="sec-head__lead"><?= tx($SI['lead']) ?></p>
    </div>
    <div class="stations stations--<?= count($SI['stations']) ?>">
<?php foreach ($SI['stations'] as $i => $st): ?>
<?php if ($i > 0): ?>
      <div class="link-track" aria-hidden="true">
        <span class="link-track__line"></span>
<?php if ($i === 1): ?>
        <span class="sh shuttle"><?= bot(30, 24, 7, '#F4E6F1', 5, 7, 8) ?><span class="cr" style="background:var(--accent)"></span></span>
<?php elseif ($i === 2): ?>
        <span class="sh shuttle" style="animation-delay:-3.5s"><?= bot(30, 24, 7, '#A548BF', 5, 7, 8) ?><span class="cr" style="animation-delay:-3.5s;background:#EBC6F2"></span></span>
<?php else: ?>
        <span class="sh shuttle" style="animation-delay:-1.75s"><?= bot(30, 24, 7, '#EBC6F2', 5, 7, 8) ?><span class="cr" style="animation-delay:-1.75s;background:#A548BF"></span></span>
<?php endif; ?>
      </div>
<?php endif; ?>
      <div class="station">
        <p class="label"><?= tx($st['label']) ?></p>
        <h3><?= tx($st['title']) ?></h3>
        <p class="station__desc"><?= tx($st['desc']) ?></p>
        <p class="station__num"><span data-counter data-start="<?= e((string) $st['start']) ?>" data-step="<?= e((string) $st['step']) ?>"><?= (int) $st['start'] ?></span><span class="station__unit"><?= tx($st['unit']) ?></span></p>
<?php if ($i === 1): ?>
        <span class="dp drop" aria-hidden="true" style="background:var(--accent)"></span>
<?php elseif ($i === 2): ?>
        <span class="dp drop" aria-hidden="true" style="animation-delay:-3.5s;background:#EBC6F2"></span>
<?php elseif ($i >= 3): ?>
        <span class="dp drop" aria-hidden="true" style="animation-delay:-1.75s;background:#A548BF"></span>
<?php endif; ?>
      </div>
<?php endforeach; ?>
    </div>
    <p class="system__note"><?= tx($SI['note']) ?></p>
  </div>
</section>

<?php require __DIR__ . '/includes/panel.php'; ?>

<!-- SERVIZI -->
<section id="servizi" class="light services">
  <div class="container services__inner">
    <div class="rv sec-head">
      <div class="sec-head__title">
        <p class="label label--light"><?= tx($SE['label']) ?></p>
        <h2 class="h2"><?= rich($SE['title']) ?></h2>
      </div>
      <p class="sec-head__lead sec-head__lead--light"><?= tx($SE['lead']) ?></p>
    </div>
    <div class="pillars">
<?php foreach ($SE['pillars'] as $i => $p): $on = $i === 0; ?>
      <button type="button" class="row<?= $on ? ' is-open' : '' ?>" aria-expanded="<?= $on ? 'true' : 'false' ?>" aria-controls="pillar-<?= $i ?>">
        <span class="row__head">
          <span class="row__n"><?= sprintf('%02d', $i + 1) ?></span>
          <span class="row__t"><?= tx($p['title']) ?></span>
          <span class="row__s"><?= tx($p['subtitle']) ?></span>
          <span class="row__sign" aria-hidden="true"><?= $on ? '−' : '+' ?></span>
        </span>
        <span class="row__panel" id="pillar-<?= $i ?>"<?= $on ? '' : ' hidden' ?>>
          <span class="row__icon"><span class="bob row__bot" aria-hidden="true"><?= bot(26, 20, 6, '#12071A', 4, 6, 7, '#F4E6F1') ?><span style="width:10px;height:10px;background:#D08BE3"></span></span><span class="grid12" aria-hidden="true"><?= pixel_cells(pillar_cells($p['icon']), 'px') ?></span></span>
          <span class="row__body">
            <span class="row__d"><?= tx($p['desc']) ?></span>
            <span class="tags"><?php foreach ($p['tags'] as $tg): ?><span><?= tx($tg) ?></span><?php endforeach; ?></span>
          </span>
        </span>
      </button>
<?php endforeach; ?>
    </div>
  </div>
</section>

<div class="stripes" aria-hidden="true">
  <span class="st" style="background:#EBC6F2"></span><span class="st" style="background:#D08BE3"></span><span class="st" style="background:#A548BF"></span><span class="st" style="background:#6E2A7E"></span><span class="st" style="background:#3B1640"></span>
</div>

<!-- SOLUZIONI + FOTO 2 -->
<section id="soluzioni" class="solutions">
  <div class="container solutions__inner">
    <div class="rv sec-head solutions__head">
      <div class="sec-head__title">
        <p class="label"><?= tx($SO['label']) ?></p>
        <h2 class="h2"><?= rich($SO['title']) ?></h2>
      </div>
      <p class="sec-head__lead" style="max-width:380px"><?= tx($SO['lead']) ?></p>
    </div>
    <div class="snap cases" tabindex="0" aria-label="Esempi di soluzioni, scorrete orizzontalmente">
<?php if ($SO['photo']['src'] !== ''): ?>
      <figure class="photo case-photo">
        <?= picture($SO['photo']) ?>
        <span class="shade shade--50" aria-hidden="true"></span>
        <figcaption><?= tx($SO['caption']) ?></figcaption>
      </figure>
<?php endif; ?>
<?php foreach ($SO['cases'] as $cs): $th = CASE_THEMES[$cs['theme']] ?? CASE_THEMES['chiaro']; ?>
      <article class="card case" style="--c-bg:<?= $th['bg'] ?>;--c-fg:<?= $th['fg'] ?>;--c-ln:<?= $th['ln'] ?>;--c-dot:<?= $th['dot'] ?>;--c-chip:<?= $th['chip'] ?>;--c-chipfg:<?= $th['chipFg'] ?>">
        <div class="case__top">
          <span class="case__label"><?= tx($cs['label']) ?></span>
          <span class="grid6" aria-hidden="true"><?= pixel_cells(case_pixels($th['seed'], $th['px'])) ?></span>
        </div>
        <p class="case__title"><?= tx($cs['title']) ?></p>
        <div class="case__bottom">
          <ul class="case__list"><?php foreach ($cs['bullets'] as $bi): ?><li><span aria-hidden="true"></span><?= tx($bi) ?></li><?php endforeach; ?></ul>
          <?php if ($cs['goal'] !== ''): ?><p class="case__chip"><?= tx(trim($SO['goal_prefix'] . ' ' . $cs['goal'])) ?></p><?php endif; ?>
        </div>
      </article>
<?php endforeach; ?>
      <article class="case-cta">
        <p class="sf"><?= tx($SO['cta_title']) ?></p>
        <a href="#contatti" class="lnk"><?= tx($SO['cta_link']) ?><?= $arr ?></a>
      </article>
    </div>
  </div>
</section>

<!-- METODO + FOTO 3 -->
<section id="metodo" class="light method">
  <div class="container method__inner">
    <div class="rv method__intro">
      <p class="label label--light"><?= tx($ME['label']) ?></p>
      <h2 class="h2 h2--method"><?= rich($ME['title']) ?></h2>
<?php if ($ME['photo']['src'] !== ''): ?>
      <figure class="photo method__photo"><?= picture($ME['photo']) ?></figure>
<?php endif; ?>
    </div>
    <div class="timeline">
      <span class="timeline__track" aria-hidden="true"></span>
      <span class="fl timeline__fill" aria-hidden="true"></span>
      <span class="timeline__rail" aria-hidden="true"><span class="rd timeline__bot"><?= bot(30, 24, 7, '#12071A', 5, 7, 8, '#F4E6F1') ?></span></span>
      <div class="timeline__steps">
<?php foreach ($ME['steps'] as $i => $s): ?>
        <div class="rv step"><span class="step__mark" aria-hidden="true" style="background:<?= STEP_COLORS[$i % 4] ?>"></span><p class="step__k"><?= tx($s['k']) ?></p><h3><?= tx($s['title']) ?></h3><p class="step__d"><?= tx($s['desc']) ?></p></div>
<?php endforeach; ?>
      </div>
    </div>
  </div>
</section>

<!-- GARANZIE BENTO + FOTO 4 -->
<section id="garanzie" class="light bento-sec" aria-label="Garanzie">
  <div class="container bento">
    <div class="card rv bento__rule">
      <p class="label label--plain"><?= tx($GA['rule_label']) ?></p>
      <p class="bento__big"><?= rich($GA['rule_title']) ?></p>
      <p class="bento__text"><?= tx($GA['rule_text']) ?></p>
      <span class="bob bento__bot" aria-hidden="true"><?= bot(44, 34, 10, '#12071A', 7, 10, 12, '#F4E6F1') ?><span class="bento__wait"><?= tx($GA['bot_label']) ?></span></span>
    </div>
<?php if ($GA['photo']['src'] !== ''): ?>
    <figure class="rv photo bento__photo"><?= picture($GA['photo']) ?><?php if ($GA['photo_tag'] !== ''): ?><span class="tag-dark"><?= tx($GA['photo_tag']) ?></span><?php endif; ?></figure>
<?php endif; ?>
<?php foreach ($GA['tiles'] as $i => $tl): ?>
    <div class="card rv tile tile--<?= TILE_STYLES[$i % 4] ?>"><h3><?= tx($tl['title']) ?></h3><p><?= tx($tl['text']) ?></p></div>
<?php endforeach; ?>
  </div>
</section>

<!-- FAQ -->
<section id="faq" class="faq">
  <div class="container faq__inner">
    <div class="faq__head">
      <p class="label"><?= tx($FA['label']) ?></p>
      <h2 class="h2 h2--faq"><?= rich($FA['title']) ?></h2>
    </div>
    <div class="faq__list">
<?php foreach ($FA['items'] as $i => $f): $o = $i === 0; ?>
      <div class="faq__item<?= $o ? ' is-open' : '' ?>">
        <h3 class="faq__h"><button type="button" class="faq__q" id="faq-q-<?= $i ?>" aria-expanded="<?= $o ? 'true' : 'false' ?>" aria-controls="faq-a-<?= $i ?>"><?= tx($f['q']) ?><span class="faq__icon" aria-hidden="true"><?= $o ? '−' : '+' ?></span></button></h3>
        <p class="fade faq__a" id="faq-a-<?= $i ?>" role="region" aria-labelledby="faq-q-<?= $i ?>"<?= $o ? '' : ' hidden' ?>><?= nl2br(tx($f['a']), false) ?></p>
      </div>
<?php endforeach; ?>
    </div>
  </div>
</section>

<!-- CONTATTI -->
<section id="contatti" class="contact">
  <div class="container contact__inner">
    <div class="contact__intro">
      <p class="label" style="color:var(--accent)"><?= tx($CO['label']) ?></p>
      <h2 class="h2 h2--contact"><?= rich($CO['title']) ?></h2>
      <p class="contact__lead"><?= tx($CO['lead']) ?></p>
      <?php if ($C['general']['calendly_url'] !== '' && $CO['call_label'] !== ''): ?>
      <a href="<?= e($C['general']['calendly_url']) ?>" class="lnk contact__call" target="_blank" rel="noopener"><?= tx($CO['call_label']) ?><?= $arr ?></a>
<?php endif; ?>
    </div>

    <div class="contact__formwrap" id="form-wrap">
<?php if ($esito === 'ok'): ?>
      <div class="result" role="status" tabindex="-1">
        <p class="label" style="color:var(--accent)"><?= tx($CO['ok_label']) ?></p>
        <p class="result__title"><?= $okTitle ?></p>
        <p class="result__text"><?= tx($CO['ok_text']) ?></p>
      </div>
<?php else: ?>
      <form class="form" id="form" action="send.php" method="post" novalidate>
<?php if ($esito === 'errore'): ?>
        <p class="form__msg form__msg--err" role="alert">Non siamo riusciti a inviare la richiesta. Controllate i campi e riprovate.</p>
<?php endif; ?>
        <div class="form__grid">
          <div class="field-wrap"><label for="f1"><?= tx($CO['f_nome']) ?></label><input id="f1" name="nome" type="text" autocomplete="name" maxlength="120" required></div>
          <div class="field-wrap"><label for="f2"><?= tx($CO['f_ruolo']) ?></label><input id="f2" name="ruolo" type="text" autocomplete="organization-title" maxlength="120"></div>
          <div class="field-wrap"><label for="f3"><?= tx($CO['f_azienda']) ?></label><input id="f3" name="azienda" type="text" autocomplete="organization" maxlength="160" required></div>
          <div class="field-wrap"><label for="f4"><?= tx($CO['f_sito']) ?></label><input id="f4" name="sito" type="text" inputmode="url" autocomplete="url" maxlength="200"></div>
          <div class="field-wrap"><label for="f5"><?= tx($CO['f_email']) ?></label><input id="f5" name="email" type="email" autocomplete="email" maxlength="190" required></div>
          <div class="field-wrap"><label for="f6"><?= tx($CO['f_telefono']) ?></label><input id="f6" name="telefono" type="tel" autocomplete="tel" maxlength="40"></div>
        </div>
<?php if ($CO['goals']): ?>
        <fieldset class="goals">
          <legend><?= tx($CO['goals_label']) ?></legend>
          <div class="goals__list">
<?php foreach ($CO['goals'] as $i => $g): ?>
            <button type="button" class="goal" aria-pressed="false" data-value="<?= tx($g) ?>"><?= tx($g) ?></button>
<?php endforeach; ?>
          </div>
          <span id="obiettivi" hidden></span>
        </fieldset>
<?php endif; ?>
        <div class="field-wrap"><label for="f8"><?= tx($CO['desc_label']) ?></label><textarea id="f8" name="descrizione" rows="3" maxlength="5000" placeholder="<?= tx($CO['desc_placeholder']) ?>"></textarea></div>
        <label class="consent"><input type="checkbox" name="privacy" value="1" required> <span><?= $consent ?></span></label>
        <div class="hp" aria-hidden="true"><label for="f9">Lasciate vuoto questo campo</label><input id="f9" name="hp_extra" type="text" tabindex="-1" autocomplete="off"></div>
        <input type="hidden" name="ft" value="<?= e(form_token()) ?>">
        <p class="form__msg" id="form-msg" role="alert" hidden></p>
        <div class="form__foot">
<?php if ($CO['note'] !== ''): ?>
          <p class="form__note"><?= tx($CO['note']) ?></p>
<?php endif; ?>
          <button type="submit" class="lnk btn btn--submit"><?= tx($CO['submit']) ?><?= $arr ?></button>
        </div>
      </form>
<?php endif; ?>
      <template id="tpl-ok">
        <div class="result fade" role="status" tabindex="-1">
          <p class="label" style="color:var(--accent)"><?= tx($CO['ok_label']) ?></p>
          <p class="result__title"><?= $okTitle ?></p>
          <p class="result__text"><?= tx($CO['ok_text']) ?></p>
        </div>
      </template>
      <template id="tpl-err">
        <div class="result fade" role="alert" tabindex="-1">
          <p class="label" style="color:#F2A0A0"><?= tx($CO['err_label']) ?></p>
          <p class="result__title"><?= rich($CO['err_title']) ?></p>
          <p class="result__text" data-msg><?= tx($CO['err_text']) ?></p>
          <button type="button" class="btn btn--ghost result__back" data-back><?= tx($CO['back_label']) ?></button>
        </div>
      </template>
    </div>
  </div>
</section>

</main>
<?php
require __DIR__ . '/includes/footer.php';
