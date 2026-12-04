<?php
declare(strict_types=1);
define('BLACKOUT', true);
require __DIR__ . '/includes/bootstrap.php';
require __DIR__ . '/includes/content.php';

// Esito per chi invia il modulo senza JavaScript (send.php reindirizza qui).
$esito = isset($_GET['esito']) ? (string) $_GET['esito'] : '';

require __DIR__ . '/includes/header.php';
?>
<main id="main">

<!-- HERO -->
<section id="top" class="hero">
  <div class="container hero__inner">
    <div class="fade eyebrow-live">
      <span class="live-dot" aria-hidden="true"><span class="ping"></span></span>Marketing e sviluppo commerciale su misura
    </div>
    <h1 class="hero__title">
      <span class="line"><span class="rise" style="animation-delay:.05s">Il vostro marketing,</span></span>
      <span class="line"><span class="rise" style="animation-delay:.18s"><span class="sf accent" style="font-size:1.08em">progettato</span> intorno</span></span>
      <span class="line"><span class="rise" style="animation-delay:.31s">alla vostra azienda.</span></span>
    </h1>
    <div class="fade hero__bottom" style="animation-delay:.7s">
      <div class="hero__copy">
        <p class="hero__lead">Sistemi su misura che trovano i clienti giusti, li contattano con il messaggio giusto e vi tengono presenti nel tempo. Tecnologia proprietaria al lavoro ogni giorno. Persone che supervisionano ogni passaggio.</p>
        <div class="hero__ctas">
          <a href="#contatti" class="lnk btn btn--light">Raccontateci la vostra esigenza <span class="arr" aria-hidden="true">→</span></a>
          <a href="#sistema" class="btn btn--ghost">Guardate il sistema al lavoro</a>
        </div>
      </div>
      <!-- live feed -->
      <div class="feed" aria-live="polite">
        <div class="feed__head"><span>Attività in corso</span><span class="feed__live"><span aria-hidden="true"></span>live</span></div>
        <div class="feed__list" id="feed" data-feed="<?= e(json_encode($FEED, JSON_UNESCAPED_UNICODE)) ?>">
<?php foreach (feed_rows($FEED, 0) as $k => $f): ?>
          <div class="feed__row" style="opacity:<?= $FEED_OPACITY[$k] ?>"><div class="fade feed__item"><span class="feed__bot" aria-hidden="true" style="background:<?= $f['c'] ?>"><span></span><span></span></span><span class="feed__text"><span><?= e($f['who']) ?></span> <?= e($f['t']) ?></span></div></div>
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
<div class="marquee">
  <div class="mq"><?php foreach (array_merge($MARQUEE, $MARQUEE) as $i => $m): ?><span class="marquee__item"<?= $i >= count($MARQUEE) ? ' aria-hidden="true"' : '' ?>><?= e($m) ?><span aria-hidden="true"></span></span><?php endforeach; ?></div>
</div>

<!-- MANIFESTO + FOTO 1 -->
<section id="manifesto" class="manifesto">
  <div class="container manifesto__inner">
    <p class="label">01 — Il nostro approccio</p>
    <p class="manifesto__text"><?php foreach (manifesto_words($MANIFESTO) as $w): ?><span class="wd" style="color:<?= $w['c'] ?>"><?= e($w['t']) ?> </span><?php endforeach; ?></p>
    <div class="manifesto__row">
      <figure class="rv photo manifesto__photo">
        <?= picture('foto1', 1600, 1066, 'Una professionista rivede dei documenti alla scrivania, la sera, alla luce di una lampada', '38% 35%', false) ?>
        <span class="shade shade--55" aria-hidden="true"></span>
        <span class="badge" aria-hidden="true"><?= bot(22, 17, 5, ACC, 4, 5, 6) ?>Bozza pronta · in attesa del vostro sì</span>
      </figure>
      <div class="manifesto__side">
        <p class="manifesto__lead">La tecnologia prepara, cerca, scrive e ricorda. Le persone decidono. Ogni messaggio che esce porta il vostro nome, e prima di uscire è passato sotto occhi umani.</p>
        <div class="owns">
          <p class="owns__intro">Nessun altro dovrebbe decidere al posto vostro su</p>
          <div class="owns__list">
<?php foreach ($OWNS as $i => $o): ?>
            <span class="card chip"><span aria-hidden="true" style="background:<?= SC[$i % 4] ?>"></span><?= e($o) ?></span>
<?php endforeach; ?>
          </div>
        </div>
      </div>
    </div>
  </div>
</section>

<!-- IL SISTEMA AL LAVORO -->
<section id="sistema" class="system">
  <?= picture('sfondo', 1920, 1080, '', '50% 50%', true, true) ?>
  <span class="system__shade" aria-hidden="true"></span>
  <div class="container system__inner">
    <div class="rv sec-head">
      <div class="sec-head__title">
        <p class="label">02 — Il sistema al lavoro</p>
        <h2 class="h2">Mentre leggete,<br><span class="sf accent sf-lg">qualcuno lavora.</span></h2>
      </div>
      <p class="sec-head__lead">Tre stazioni, sempre attive. Ogni contatto passa dall'una all'altra finché non diventa una conversazione. Anteprima illustrativa.</p>
    </div>
    <div class="stations">
      <div class="station">
        <p class="label">Stazione 1</p>
        <h3>Trova</h3>
        <p class="station__desc">Cerca nella nicchia, valuta, mette in fila.</p>
        <p class="station__num"><span data-counter="n1">128</span><span class="station__unit">contatti trovati</span></p>
      </div>
      <div class="link-track" aria-hidden="true">
        <span class="link-track__line"></span>
        <span class="sh shuttle"><?= bot(30, 24, 7, '#F4E6F1', 5, 7, 8) ?><span class="cr" style="background:var(--accent)"></span></span>
      </div>
      <div class="station">
        <p class="label">Stazione 2</p>
        <h3>Contatta</h3>
        <p class="station__desc">Scrive con la vostra voce, aspetta il vostro sì, parte.</p>
        <p class="station__num"><span data-counter="n2">61</span><span class="station__unit">email lette</span></p>
        <span class="dp drop" aria-hidden="true" style="background:var(--accent)"></span>
      </div>
      <div class="link-track" aria-hidden="true">
        <span class="link-track__line"></span>
        <span class="sh shuttle" style="animation-delay:-3.5s"><?= bot(30, 24, 7, '#A548BF', 5, 7, 8) ?><span class="cr" style="animation-delay:-3.5s;background:#EBC6F2"></span></span>
      </div>
      <div class="station">
        <p class="label">Stazione 3</p>
        <h3>Segue</h3>
        <p class="station__desc">Ricorda, ricontatta, passa la palla a una persona.</p>
        <p class="station__num"><span data-counter="n3">14</span><span class="station__unit">conversazioni aperte</span></p>
        <span class="dp drop" aria-hidden="true" style="animation-delay:-3.5s;background:#EBC6F2"></span>
      </div>
    </div>
    <p class="system__note">I numeri in questa sezione sono una simulazione a scopo illustrativo. Quelli veri li trovate ogni mese nel vostro report.</p>
  </div>
</section>

<!-- SERVIZI -->
<section id="servizi" class="light services">
  <div class="container services__inner">
    <div class="rv sec-head">
      <div class="sec-head__title">
        <p class="label label--light">03 — Cosa costruiamo</p>
        <h2 class="h2">Non pacchetti.<br><span class="sf sf-lg" style="color:#6E2A7E">Sistemi.</span></h2>
      </div>
      <p class="sec-head__lead sec-head__lead--light">Ogni elemento si combina con gli altri. Si parte da uno, si cresce quando i risultati lo giustificano. Toccate una riga per aprirla.</p>
    </div>
    <div class="pillars">
<?php foreach ($PILLARS as $i => $p): $on = $i === 0; ?>
      <button type="button" class="row<?= $on ? ' is-open' : '' ?>" aria-expanded="<?= $on ? 'true' : 'false' ?>" aria-controls="pillar-<?= $i ?>">
        <span class="row__head">
          <span class="row__n">0<?= $i + 1 ?></span>
          <span class="row__t"><?= e($p['t']) ?></span>
          <span class="row__s"><?= e($p['s']) ?></span>
          <span class="row__sign" aria-hidden="true"><?= $on ? '−' : '+' ?></span>
        </span>
        <span class="row__panel" id="pillar-<?= $i ?>"<?= $on ? '' : ' hidden' ?>>
          <span class="row__icon"><span class="bob row__bot" aria-hidden="true"><?= bot(26, 20, 6, '#12071A', 4, 6, 7, '#F4E6F1') ?><span style="width:10px;height:10px;background:#D08BE3"></span></span><span class="grid12" aria-hidden="true"><?= pixel_cells(pillar_cells($p['g'], $PIXEL_PAL), 'px') ?></span></span>
          <span class="row__body">
            <span class="row__d"><?= e($p['d']) ?></span>
            <span class="tags"><?php foreach ($p['tags'] as $tg): ?><span><?= e($tg) ?></span><?php endforeach; ?></span>
          </span>
        </span>
      </button>
<?php endforeach; ?>
    </div>
  </div>
</section>

<!-- OUTLINE BAND -->
<div class="outline-band" aria-hidden="true">
  <div class="mq r"><span class="ol">SU MISURA · PER VOI · SU MISURA · PER VOI · </span><span class="ol">SU MISURA · PER VOI · SU MISURA · PER VOI · </span></div>
</div>
<div class="stripes" aria-hidden="true">
  <span class="st" style="background:#EBC6F2"></span><span class="st" style="background:#D08BE3"></span><span class="st" style="background:#A548BF"></span><span class="st" style="background:#6E2A7E"></span><span class="st" style="background:#3B1640"></span>
</div>

<!-- SOLUZIONI + FOTO 2 -->
<section id="soluzioni" class="solutions">
  <div class="container solutions__inner">
    <div class="rv sec-head solutions__head">
      <div class="sec-head__title">
        <p class="label">04 — Esempi di soluzioni costruite</p>
        <h2 class="h2">Esigenze diverse.<br><span class="sf accent sf-lg">Sistemi diversi.</span></h2>
      </div>
      <p class="sec-head__lead" style="max-width:380px">Tre progetti reali, tre combinazioni diverse. Scorrete per vederli.</p>
    </div>
    <div class="snap cases" tabindex="0" aria-label="Esempi di soluzioni, scorrete orizzontalmente">
      <figure class="photo case-photo">
        <?= picture('foto2', 1800, 1202, 'Un imprenditore riflette davanti al computer, con appunti e post-it sulla scrivania', '30% 50%') ?>
        <span class="shade shade--50" aria-hidden="true"></span>
        <figcaption>Ogni progetto parte da una conversazione.</figcaption>
      </figure>
<?php foreach ($CASES as $cs): ?>
      <article class="card case" style="--c-bg:<?= $cs['bg'] ?>;--c-fg:<?= $cs['fg'] ?>;--c-ln:<?= $cs['ln'] ?>;--c-dot:<?= $cs['dot'] ?>;--c-chip:<?= $cs['chip'] ?>;--c-chipfg:<?= $cs['chipFg'] ?>">
        <div class="case__top">
          <span class="case__label"><?= e($cs['l']) ?></span>
          <span class="grid6" aria-hidden="true"><?= pixel_cells($cs['px']) ?></span>
        </div>
        <p class="case__title"><?= e($cs['t']) ?></p>
        <div class="case__bottom">
          <ul class="case__list"><?php foreach ($cs['b'] as $bi): ?><li><span aria-hidden="true"></span><?= e($bi) ?></li><?php endforeach; ?></ul>
          <p class="case__chip">Obiettivo: <?= e($cs['o']) ?></p>
        </div>
      </article>
<?php endforeach; ?>
      <article class="case-cta">
        <p class="sf">E il vostro?</p>
        <a href="#contatti" class="lnk">Costruiamolo insieme <span class="arr" aria-hidden="true">→</span></a>
      </article>
    </div>
  </div>
</section>

<!-- METODO + FOTO 3 -->
<section id="metodo" class="light method">
  <div class="container method__inner">
    <div class="rv method__intro">
      <p class="label label--light">05 — Il metodo</p>
      <h2 class="h2 h2--method">Prima capiamo come lavorate. <span class="sf sf-lg" style="color:#6E2A7E">Poi costruiamo.</span></h2>
      <figure class="photo method__photo"><?= picture('foto3', 1600, 1066, 'Colleghi a un tavolo discutono una planimetria su fogli di carta', '50% 30%') ?></figure>
    </div>
    <div class="timeline">
      <span class="timeline__track" aria-hidden="true"></span>
      <span class="fl timeline__fill" aria-hidden="true"></span>
      <span class="timeline__rail" aria-hidden="true"><span class="rd timeline__bot"><?= bot(30, 24, 7, '#12071A', 5, 7, 8, '#F4E6F1') ?></span></span>
      <div class="timeline__steps">
<?php foreach ($STEPS as $s): ?>
        <div class="rv step"><span class="step__mark" aria-hidden="true" style="background:<?= $s['c'] ?>"></span><p class="step__k"><?= e($s['k']) ?></p><h3><?= e($s['t']) ?></h3><p class="step__d"><?= e($s['d']) ?></p></div>
<?php endforeach; ?>
      </div>
    </div>
  </div>
</section>

<!-- GARANZIE BENTO + FOTO 4 -->
<section class="light bento-sec" aria-label="Garanzie">
  <div class="container bento">
    <div class="card rv bento__rule">
      <p class="label label--plain">La regola che non cambia</p>
      <p class="bento__big">Nulla parte <span class="sf" style="font-size:1.08em">senza</span> il vostro sì.</p>
      <p class="bento__text">Approvate voi, delegate a noi, o entrambi. Ogni messaggio porta il vostro marchio e la vostra voce.</p>
      <span class="bob bento__bot" aria-hidden="true"><?= bot(44, 34, 10, '#12071A', 7, 10, 12, '#F4E6F1') ?><span class="bento__wait">in attesa…</span></span>
    </div>
    <figure class="rv photo bento__photo"><?= picture('foto4', 1200, 1500, 'Ritratto della referente dedicata, sorridente, a braccia conserte', '50% 22%') ?><span class="tag-dark">Il vostro referente</span></figure>
    <div class="card rv tile tile--dark"><h3>Un referente dedicato</h3><p>Una persona che conosce il vostro progetto e risponde delle sue prestazioni.</p></div>
    <div class="card rv tile tile--white"><h3>Dati di vostra proprietà</h3><p>Contatti e risultati restano vostri, in fogli condivisi a cui accedete quando volete.</p></div>
    <div class="card rv tile tile--white"><h3>Si integra con il team</h3><p>Accanto a commerciali e marketing interni, senza sostituirli né complicare i processi.</p></div>
    <div class="card rv tile tile--pink"><h3>Riservatezza</h3><p>Strategie, listini e contatti restano tra voi e noi.</p></div>
  </div>
</section>

<!-- FAQ -->
<section id="faq" class="faq">
  <div class="container faq__inner">
    <div class="faq__head">
      <p class="label">06 — Domande</p>
      <h2 class="h2 h2--faq">Domande <span class="sf accent sf-lg">frequenti</span></h2>
    </div>
    <div class="faq__list">
<?php foreach ($FAQS as $i => $f): $o = $i === 0; ?>
      <div class="faq__item<?= $o ? ' is-open' : '' ?>">
        <h3 class="faq__h"><button type="button" class="faq__q" id="faq-q-<?= $i ?>" aria-expanded="<?= $o ? 'true' : 'false' ?>" aria-controls="faq-a-<?= $i ?>"><?= e($f['q']) ?><span class="faq__icon" aria-hidden="true"><?= $o ? '−' : '+' ?></span></button></h3>
        <p class="fade faq__a" id="faq-a-<?= $i ?>" role="region" aria-labelledby="faq-q-<?= $i ?>"<?= $o ? '' : ' hidden' ?>><?= str_replace('{tempo_avvio}', c('tempo_avvio'), e($f['a'])) ?></p>
      </div>
<?php endforeach; ?>
    </div>
  </div>
</section>

<!-- CONTATTI -->
<section id="contatti" class="contact">
  <div class="container contact__inner">
    <div class="contact__intro">
      <p class="label" style="color:var(--accent)">Preventivo su misura</p>
      <h2 class="h2 h2--contact">Raccontateci la vostra <span class="sf accent" style="font-size:1.08em">esigenza.</span></h2>
      <p class="contact__lead">Bastano poche righe. Vi ricontattiamo per un primo incontro e, se ha senso lavorare insieme, vi presentiamo una proposta costruita sulla vostra azienda.</p>
      <a href="<?= c('calendly_url') ?>" class="lnk contact__call" target="_blank" rel="noopener">Oppure prenotate subito una chiamata <span class="arr" aria-hidden="true">→</span></a>
    </div>

    <div class="contact__formwrap" id="form-wrap">
<?php if ($esito === 'ok'): ?>
      <div class="result" role="status" tabindex="-1">
        <p class="label" style="color:var(--accent)">Richiesta inviata</p>
        <p class="result__title">Grazie, <span class="sf accent">ci sentiamo presto.</span></p>
        <p class="result__text">Abbiamo ricevuto la vostra richiesta. Vi rispondiamo entro <?= c('tempo_risposta') ?>.</p>
      </div>
<?php else: ?>
      <form class="form" id="form" action="send.php" method="post" novalidate>
<?php if ($esito === 'errore'): ?>
        <p class="form__msg form__msg--err" role="alert">Non siamo riusciti a inviare la richiesta. Controllate i campi e riprovate.</p>
<?php endif; ?>
        <div class="form__grid">
          <div class="field-wrap"><label for="f1">Nome e cognome</label><input id="f1" name="nome" type="text" autocomplete="name" maxlength="120" required></div>
          <div class="field-wrap"><label for="f2">Ruolo in azienda</label><input id="f2" name="ruolo" type="text" autocomplete="organization-title" maxlength="120"></div>
          <div class="field-wrap"><label for="f3">Azienda</label><input id="f3" name="azienda" type="text" autocomplete="organization" maxlength="160" required></div>
          <div class="field-wrap"><label for="f4">Sito web</label><input id="f4" name="sito" type="text" inputmode="url" autocomplete="url" maxlength="200"></div>
          <div class="field-wrap"><label for="f5">Email aziendale</label><input id="f5" name="email" type="email" autocomplete="email" maxlength="190" required></div>
          <div class="field-wrap"><label for="f6">Telefono</label><input id="f6" name="telefono" type="tel" autocomplete="tel" maxlength="40"></div>
        </div>
        <fieldset class="goals">
          <legend>Obiettivo principale</legend>
          <div class="goals__list">
<?php foreach ($GOALS as $i => $g): ?>
            <button type="button" class="goal" aria-pressed="<?= $i === 0 ? 'true' : 'false' ?>" data-value="<?= e($g) ?>"><?= e($g) ?></button>
<?php endforeach; ?>
          </div>
          <input type="hidden" name="obiettivo" id="obiettivo" value="<?= e($GOALS[0]) ?>">
        </fieldset>
        <div class="field-wrap"><label for="f8">Descriveteci la situazione</label><textarea id="f8" name="descrizione" rows="3" maxlength="5000" placeholder="Cosa vendete, a chi, e cosa vorreste ottenere nei prossimi mesi"></textarea></div>
        <label class="consent"><input type="checkbox" name="privacy" value="1" required> <span>Ho letto l'<a href="<?= c('privacy_url') ?>" target="_blank" rel="noopener">informativa sulla privacy</a> e acconsento al trattamento dei dati per essere ricontattato.</span></label>
        <div class="hp" aria-hidden="true"><label for="f9">Lasciate vuoto questo campo</label><input id="f9" name="hp_extra" type="text" tabindex="-1" autocomplete="off"></div>
        <input type="hidden" name="ft" value="<?= e(form_token()) ?>">
        <p class="form__msg" id="form-msg" role="alert" hidden></p>
        <div class="form__foot">
          <p class="form__note">Risposta entro <?= c('tempo_risposta') ?> · nessun impegno</p>
          <button type="submit" class="lnk btn btn--submit">Inviate la richiesta <span class="arr" aria-hidden="true">→</span></button>
        </div>
      </form>
<?php endif; ?>
      <template id="tpl-ok">
        <div class="result fade" role="status" tabindex="-1">
          <p class="label" style="color:var(--accent)">Richiesta inviata</p>
          <p class="result__title">Grazie, <span class="sf accent">ci sentiamo presto.</span></p>
          <p class="result__text">Abbiamo ricevuto la vostra richiesta. Vi rispondiamo entro <?= c('tempo_risposta') ?>.</p>
        </div>
      </template>
      <template id="tpl-err">
        <div class="result fade" role="alert" tabindex="-1">
          <p class="label" style="color:#F2A0A0">Invio non riuscito</p>
          <p class="result__title">Qualcosa <span class="sf accent">non è andato.</span></p>
          <p class="result__text" data-msg>La richiesta non è partita. Riprovate tra poco.</p>
          <button type="button" class="btn btn--ghost result__back" data-back>Torna al modulo</button>
        </div>
      </template>
    </div>
  </div>
</section>

</main>
<?php
require __DIR__ . '/includes/footer.php';
