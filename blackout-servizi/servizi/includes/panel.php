<?php
/* Pannello cliente in azione: dimostrazione animata (azienda e contatti inventati).
   I testi accanto si modificano dal pannello admin; le schermate sono un esempio fisso. */
defined('BLACKOUT') || exit;

$PN_NAV = ['Oggi', 'Da approvare', 'Contatti', 'Trattative'];
$PN_STATS = [['18', 'nuovi contatti'], ['6', 'email da approvare'], ['9', 'da chiamare'], ['7', 'trattative aperte']];
$PN_MAILS = [
    ['Studio Bianchi Commercialisti', 'Pulizia serale dei vostri uffici di via Mazzini'],
    ['Condominio Via Verdi 12', 'Scale e parti comuni: un preventivo in 48 ore'],
];
$PN_CALLS = [
    ['Ottica Moretti', 'ha risposto: «quanto costa a settimana?»'],
    ['Palestra Fit Point', 'ha chiesto un sopralluogo'],
    ['Agenzia Viaggi Sole', 'interessata, nuovo negozio'],
];
$PN_STORY = [
    ['lun', 'Trovato dallo Scout', 'commercialisti, Perugia centro'],
    ['mar', 'Email approvata e inviata', '«Pulizia serale dei vostri uffici»'],
    ['gio', 'Risposta ricevuta', '«Possiamo sentirci? Siamo in 12»'],
    ['ven', 'Telefonata: appuntamento', 'sopralluogo fissato'],
    ['lun', 'Offerta inviata', 'tre sere a settimana'],
];
$PN_DEALS = [
    'Interessato'     => [['Agenzia Viaggi Sole', 'negozio, una volta a settimana'], ['Ottica Moretti', 'vetrine e negozio']],
    'Sopralluogo'     => [['Palestra Fit Point', 'spogliatoi e sala'], ['Cond. Via Verdi 12', 'scale, due volte a settimana']],
    'Offerta inviata' => [['Studio Bianchi', 'tre sere a settimana', 'out'], ['Farmacia Centrale', 'ogni mattina']],
    'Cliente'         => [['Studio Bianchi', 'contratto firmato', 'in'], ['Studio legale Galli', 'uffici, ogni sera']],
];
$PA = $C['pannello'];
?>
<section id="pannello" class="panel-sec">
  <div class="container panel-sec__inner">
    <div class="rv sec-head">
      <div class="sec-head__title">
        <p class="label"><?= tx($PA['label']) ?></p>
        <h2 class="h2"><?= rich($PA['title']) ?></h2>
      </div>
      <p class="sec-head__lead"><?= tx($PA['lead']) ?></p>
    </div>

    <div class="rv pn" data-panel>
      <div class="pn__tabs" role="tablist" aria-label="Schermate del pannello">
<?php foreach ($PA['points'] as $i => $pt): if ($i > 3) { break; } ?>
        <button type="button" class="pn-tab<?= $i === 0 ? ' is-on' : '' ?>" role="tab" id="pn-tab-<?= $i ?>" aria-controls="pn-view-<?= $i ?>" aria-selected="<?= $i === 0 ? 'true' : 'false' ?>"<?= $i === 0 ? '' : ' tabindex="-1"' ?>>
          <span class="pn-tab__n" aria-hidden="true"><?= $i + 1 ?></span>
          <span class="pn-tab__b"><span class="pn-tab__t"><?= tx($pt['title']) ?></span><span class="pn-tab__d"><?= tx($pt['text']) ?></span></span>
          <span class="pn-tab__prog" aria-hidden="true"><i></i></span>
        </button>
<?php endforeach; ?>
      </div>

      <div class="pn__win">
        <div class="pn__bar" aria-hidden="true"><i></i><i></i><i></i><span>blackout.in/agenti · Pulizie Rossi srl</span></div>
        <div class="pn__body">
          <div class="pn__side" aria-hidden="true">
            <span class="pn__brand">BLACKOUT <em class="sf">agenti</em></span>
<?php foreach ($PN_NAV as $i => $n): ?>
            <span class="pn__nav<?= $i === 0 ? ' is-on' : '' ?>" data-go="<?= $i ?>"><?= e($n) ?><?= $i === 1 ? '<b>6</b>' : '' ?></span>
<?php endforeach; ?>
            <span class="pn__access">Accesso cliente</span>
          </div>

          <div class="pn__views">
            <!-- Oggi -->
            <div class="pn__view is-active" id="pn-view-0" role="tabpanel" aria-labelledby="pn-tab-0">
              <p class="pn__h">Buongiorno, Pulizie Rossi srl</p>
              <p class="pn__sub">Pulizie per uffici, condomini e negozi</p>
              <div class="pn-stats">
<?php foreach ($PN_STATS as $i => $s): ?>
                <div class="pn-stat pn-in" style="--i:<?= $i ?>"><b><?= e($s[0]) ?></b><span><?= e($s[1]) ?></span></div>
<?php endforeach; ?>
              </div>
              <div class="pn-cols">
                <div class="pn-card pn-in" style="--i:4">
                  <p class="pn-k">Da approvare</p>
<?php foreach ($PN_MAILS as $m): ?>
                  <div class="pn-item"><b><?= e($m[0]) ?></b><span>Oggetto: <?= e($m[1]) ?></span></div>
<?php endforeach; ?>
                </div>
                <div class="pn-card pn-in" style="--i:5">
                  <p class="pn-k">Da chiamare oggi</p>
<?php foreach ($PN_CALLS as $c): ?>
                  <div class="pn-item"><b><?= e($c[0]) ?></b><span><?= e($c[1]) ?></span></div>
<?php endforeach; ?>
                </div>
              </div>
            </div>

            <!-- Da approvare -->
            <div class="pn__view" id="pn-view-1" role="tabpanel" aria-labelledby="pn-tab-1">
              <p class="pn__h">Da approvare</p>
              <p class="pn__sub">Nessuna email parte senza il vostro sì</p>
<?php foreach ($PN_MAILS as $i => $m): ?>
              <div class="pn-mail" style="--t:<?= $i === 0 ? '1s' : '3s' ?>">
                <div class="pn-mail__txt">
                  <b><?= e($m[0]) ?></b>
                  <span>Oggetto: <?= e($m[1]) ?></span>
                </div>
                <div class="pn-mail__act">
                  <span class="pn-btn pn-btn--go"><span class="pn-btn__a">Approva</span><span class="pn-btn__b">Approvata ✓</span></span>
                  <span class="pn-btn pn-btn--alt">Modifica</span>
                  <span class="pn-cur" aria-hidden="true"></span>
                </div>
              </div>
<?php endforeach; ?>
              <p class="pn-hint">Il Supervisore ha già controllato tono e consegna.</p>
            </div>

            <!-- Contatti -->
            <div class="pn__view" id="pn-view-2" role="tabpanel" aria-labelledby="pn-tab-2">
              <div class="pn__hrow"><p class="pn__h">Studio Bianchi Commercialisti</p><span class="pn-chip">Offerta inviata</span></div>
              <p class="pn__sub">Perugia · 12 persone · email e telefono verificati</p>
              <div class="pn-cols pn-cols--story">
                <div class="pn-card pn-card--tint pn-in" style="--i:0">
                  <p class="pn-k">L’Analista dice</p>
                  <div class="pn-item"><b>Interesse: alto</b><span>Studio in crescita, uffici ampliati. Ricevono clienti ogni giorno: l’ordine degli spazi conta.</span></div>
                  <div class="pn-item"><b>Spunto per la telefonata</b><span>Proporre la pulizia serale, fuori orario di ricevimento, con un sopralluogo gratuito.</span></div>
                </div>
                <div class="pn-card pn-in" style="--i:1">
                  <p class="pn-k">Storia</p>
                  <ol class="pn-story">
<?php foreach ($PN_STORY as $i => $s): ?>
                    <li style="--i:<?= $i ?>"><time><?= e($s[0]) ?></time><span><b><?= e($s[1]) ?></b><span><?= e($s[2]) ?></span></span></li>
<?php endforeach; ?>
                  </ol>
                </div>
              </div>
            </div>

            <!-- Trattative -->
            <div class="pn__view" id="pn-view-3" role="tabpanel" aria-labelledby="pn-tab-3">
              <p class="pn__h">Trattative</p>
              <p class="pn__sub">Dal primo sì al contratto · le fasi le muovete voi</p>
              <div class="pn-board">
<?php $ci = 0; foreach ($PN_DEALS as $col => $cards): ?>
                <div class="pn-col pn-in<?= $col === 'Cliente' ? ' pn-col--won' : '' ?>" style="--i:<?= $ci++ ?>">
                  <p class="pn-k"><?= e($col) ?></p>
<?php foreach ($cards as $cd): ?>
                  <div class="pn-deal<?= isset($cd[2]) ? ' pn-deal--' . $cd[2] : '' ?>"><div><b><?= e($cd[0]) ?></b><span><?= e($cd[1]) ?></span></div></div>
<?php endforeach; ?>
                </div>
<?php endforeach; ?>
              </div>
            </div>
          </div>
        </div>
      </div>
    </div>
    <p class="system__note"><?= tx($PA['note']) ?></p>
  </div>
</section>
