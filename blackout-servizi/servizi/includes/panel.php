<?php
/* Il sistema al lavoro: ogni agente apre la schermata del suo lavoro, seguendo
   lo stesso contatto dalla ricerca al contratto (azienda e contatti inventati).
   Nomi e testi delle voci si modificano dal pannello admin; le schermate sono un esempio fisso. */
defined('BLACKOUT') || exit;

$PN_NAV = ['Oggi', 'Da approvare', 'Contatti', 'Trattative', 'Social', 'Report'];
$PN_VIEW_NAV = [2, 2, 1, 1, 1, 3, 4, 5];   // voce del menu evidenziata per ogni schermata
$PN_FOUND = [
    ['Studio Bianchi Commercialisti', 'Commercialisti · Perugia centro'],
    ['Ottica Moretti', 'Negozio · Corciano'],
    ['Palestra Fit Point', 'Sport · Bastia Umbra'],
    ['Condominio Via Verdi 12', 'Amministratore · Perugia'],
    ['Agenzia Viaggi Sole', 'Negozio · Assisi'],
];
$PN_READ = [
    ['Sito web', 'studio in crescita, due nuovi soci'],
    ['Attività', 'ricevono clienti ogni giorno'],
    ['Dimensioni', '12 persone, uffici su due piani'],
    ['Recapiti', 'email e telefono verificati'],
];
$PN_CHECKS = ['Tono coerente con il vostro marchio', 'Nome, azienda e indirizzo corretti', 'Nessuna promessa fuori dalle vostre regole', 'Dominio di invio autenticato', 'Collegamenti funzionanti'];
$PN_MAILS = [
    ['Studio Bianchi Commercialisti', 'Pulizia serale dei vostri uffici di via Mazzini'],
    ['Condominio Via Verdi 12', 'Scale e parti comuni: un preventivo in 48 ore'],
];
$PN_CALLS = [
    ['Studio Bianchi Commercialisti', 'ha risposto: «Possiamo sentirci? Siamo in 12»'],
    ['Palestra Fit Point', 'ha chiesto un sopralluogo'],
];
$PN_DEALS = [
    'Interessato'     => [['Ottica Moretti', 'vetrine e negozio']],
    'Sopralluogo'     => [['Palestra Fit Point', 'spogliatoi e sala']],
    'Offerta inviata' => [['Studio Bianchi', 'tre sere a settimana', 'out'], ['Farmacia Centrale', 'ogni mattina']],
    'Cliente'         => [['Studio Bianchi', 'contratto firmato', 'in'], ['Studio legale Galli', 'uffici, ogni sera']],
];
$PN_REPORT = [['412', 'email inviate'], ['61', 'risposte'], ['23', 'interessati'], ['6', 'nuovi clienti']];
$PN_ROWS = [
    ['Studio Bianchi', 'ricerca Scout', 'ha risposto', 'appuntamento', 'Cliente'],
    ['Palestra Fit Point', 'ricerca Scout', 'ha risposto', 'sopralluogo', 'Sopralluogo'],
    ['Ottica Moretti', 'vostro elenco', 'ha risposto', 'da richiamare', 'Interessato'],
];

/** L'email di esempio, come la vede chi la riceve. */
function pn_email(bool $full): string
{
    $lines = $full
        ? ['Gentile dottor Bianchi,', 'il vostro studio riceve clienti ogni giorno: per questo proponiamo la pulizia serale, fuori dall’orario di ricevimento.', 'Possiamo passare per un sopralluogo gratuito e lasciarvi un preventivo entro 48 ore.', 'Un saluto cordiale,<br><b>Marta Rossi</b> · Pulizie Rossi srl']
        : ['Gentile dottor Bianchi,', 'il vostro studio riceve clienti ogni giorno: per questo proponiamo la pulizia serale…'];
    $h = '<div class="pn-email"><p class="pn-email__brand">Pulizie Rossi srl</p>';
    foreach ($lines as $i => $l) {
        $h .= '<p class="pn-in pn-slow" style="--i:' . $i . '">' . $l . '</p>';
    }
    return $h . '</div>';
}
?>
    <div class="rv pn" id="pannello" data-panel>
      <div class="pn__tabs" role="tablist" aria-label="Gli agenti e le loro schermate">
<?php foreach ($SI['agents'] as $i => $ag): if ($i > 7) { break; } ?>
        <button type="button" class="pn-tab<?= $i === 0 ? ' is-on' : '' ?>" role="tab" id="pn-tab-<?= $i ?>" aria-controls="pn-view-<?= $i ?>" aria-selected="<?= $i === 0 ? 'true' : 'false' ?>"<?= $i === 0 ? '' : ' tabindex="-1"' ?>>
          <span class="pn-tab__n" aria-hidden="true"><?= $i + 1 ?></span>
          <span class="pn-tab__b"><span class="pn-tab__l"><?= tx($ag['label']) ?></span><span class="pn-tab__t"><?= tx($ag['title']) ?></span><span class="pn-tab__d"><?= tx($ag['desc']) ?></span></span>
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
            <span class="pn__nav<?= $i === $PN_VIEW_NAV[0] ? ' is-on' : '' ?>"><?= e($n) ?><?= $i === 1 ? '<b>6</b>' : '' ?></span>
<?php endforeach; ?>
            <span class="pn__access">Accesso cliente</span>
          </div>

          <div class="pn__views">
            <!-- 1 · Scout trova -->
            <div class="pn__view is-active" id="pn-view-0" role="tabpanel" aria-labelledby="pn-tab-0" data-nav="<?= $PN_VIEW_NAV[0] ?>">
              <div class="pn__hrow"><p class="pn__h">Contatti trovati oggi</p><span class="pn-chip">Scout</span></div>
              <p class="pn__sub">Uffici, studi e negozi · Perugia e provincia</p>
              <div class="pn-list">
<?php foreach ($PN_FOUND as $i => $f): ?>
                <div class="pn-row pn-in pn-slow" style="--i:<?= $i ?>"><div><b><?= e($f[0]) ?></b><span><?= e($f[1]) ?></span></div><span class="pn-ok">indirizzo verificato</span></div>
<?php endforeach; ?>
              </div>
            </div>

            <!-- 2 · Analista valuta -->
            <div class="pn__view" id="pn-view-1" role="tabpanel" aria-labelledby="pn-tab-1" data-nav="<?= $PN_VIEW_NAV[1] ?>">
              <div class="pn__hrow"><p class="pn__h">Studio Bianchi Commercialisti</p><span class="pn-chip">Analista</span></div>
              <p class="pn__sub">La scheda del contatto, pronta per chi chiama</p>
              <div class="pn-cols">
                <div class="pn-card pn-in" style="--i:0">
                  <p class="pn-k">Cosa ha guardato</p>
<?php foreach ($PN_READ as $i => $r): ?>
                  <div class="pn-item pn-in pn-slow" style="--i:<?= $i ?>"><b><?= e($r[0]) ?></b><span><?= e($r[1]) ?></span></div>
<?php endforeach; ?>
                </div>
                <div class="pn-card pn-card--tint pn-in pn-slow" style="--i:4">
                  <p class="pn-k">L’Analista dice</p>
                  <div class="pn-item"><b>Interesse: alto</b><span>Studio in crescita, uffici ampliati: l’ordine degli spazi conta.</span></div>
                  <div class="pn-item"><b>Spunto per la telefonata</b><span>Proporre la pulizia serale, fuori orario di ricevimento, con un sopralluogo gratuito.</span></div>
                </div>
              </div>
            </div>

            <!-- 3 · Mailer scrive -->
            <div class="pn__view" id="pn-view-2" role="tabpanel" aria-labelledby="pn-tab-2" data-nav="<?= $PN_VIEW_NAV[2] ?>">
              <div class="pn__hrow"><p class="pn__h">Pulizia serale dei vostri uffici di via Mazzini</p><span class="pn-chip">Bozza del Mailer</span></div>
              <p class="pn__sub">Come la vede chi la riceve</p>
              <?= pn_email(true) ?>
            </div>

            <!-- 4 · Supervisore controlla -->
            <div class="pn__view" id="pn-view-3" role="tabpanel" aria-labelledby="pn-tab-3" data-nav="<?= $PN_VIEW_NAV[3] ?>">
              <div class="pn__hrow"><p class="pn__h">Controllo prima dell’approvazione</p><span class="pn-chip">Supervisore</span></div>
              <p class="pn__sub">Se qualcosa non va, l’email si ferma qui</p>
              <div class="pn-cols">
                <?= pn_email(false) ?>
                <div class="pn-card">
                  <p class="pn-k">Controlli</p>
<?php foreach ($PN_CHECKS as $i => $c): ?>
                  <div class="pn-check pn-in pn-slow" style="--i:<?= $i ?>"><?= e($c) ?></div>
<?php endforeach; ?>
                  <span class="pn-ok pn-in pn-slow" style="--i:5">pronta per il vostro sì</span>
                </div>
              </div>
            </div>

            <!-- 5 · Voi approvate -->
            <div class="pn__view" id="pn-view-4" role="tabpanel" aria-labelledby="pn-tab-4" data-nav="<?= $PN_VIEW_NAV[4] ?>">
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
                  <span class="pn-btn pn-btn--alt">Chiedi una modifica</span>
                  <span class="pn-btn pn-btn--no">Rifiuta</span>
                  <span class="pn-cur" aria-hidden="true"></span>
                </div>
              </div>
<?php endforeach; ?>
            </div>

            <!-- 6 · Il vostro team chiama e chiude -->
            <div class="pn__view" id="pn-view-5" role="tabpanel" aria-labelledby="pn-tab-5" data-nav="<?= $PN_VIEW_NAV[5] ?>">
              <p class="pn__h">Da chiamare oggi</p>
              <div class="pn-list">
<?php foreach ($PN_CALLS as $i => $c): ?>
                <div class="pn-row pn-in" style="--i:<?= $i ?>"><div><b><?= e($c[0]) ?></b><span><?= e($c[1]) ?></span></div></div>
<?php endforeach; ?>
              </div>
              <p class="pn-k pn-k--gap">Trattative · le fasi le muovete voi</p>
              <div class="pn-board">
<?php $ci = 2; foreach ($PN_DEALS as $col => $cards): ?>
                <div class="pn-col pn-in<?= $col === 'Cliente' ? ' pn-col--won' : '' ?>" style="--i:<?= $ci++ ?>">
                  <p class="pn-k"><?= e($col) ?></p>
<?php foreach ($cards as $cd): ?>
                  <div class="pn-deal<?= isset($cd[2]) ? ' pn-deal--' . $cd[2] : '' ?>"><div><b><?= e($cd[0]) ?></b><span><?= e($cd[1]) ?></span></div></div>
<?php endforeach; ?>
                </div>
<?php endforeach; ?>
              </div>
            </div>

            <!-- 7 · Social -->
            <div class="pn__view" id="pn-view-6" role="tabpanel" aria-labelledby="pn-tab-6" data-nav="<?= $PN_VIEW_NAV[6] ?>">
              <div class="pn__hrow"><p class="pn__h">Un post, prima di essere pubblicato</p><span class="pn-chip">Da leggere</span></div>
              <p class="pn__sub">Previsto per giovedì · Instagram e Facebook</p>
              <div class="pn-post">
                <div class="pn-post__img pn-in" style="--i:0" aria-hidden="true"><span>Pulizie Rossi srl</span><b>3 motivi per pulire l’ufficio la sera</b></div>
                <div class="pn-card pn-in" style="--i:1">
                  <p class="pn-k">Testo del post</p>
                  <div class="pn-item"><span>Di giorno si lavora, di sera si pulisce: nessuna interruzione, scrivanie in ordine al mattino, clienti accolti in uno spazio curato.</span></div>
                  <div class="pn-item"><span>Chiedete un sopralluogo gratuito: collegamento in bio.</span></div>
                  <div class="pn-mail__act"><span class="pn-btn pn-btn--ok">Approva</span><span class="pn-btn pn-btn--alt">Chiedi una modifica</span></div>
                </div>
              </div>
            </div>

            <!-- 8 · Report -->
            <div class="pn__view" id="pn-view-7" role="tabpanel" aria-labelledby="pn-tab-7" data-nav="<?= $PN_VIEW_NAV[7] ?>">
              <div class="pn__hrow"><p class="pn__h">Report del mese</p><span class="pn-chip">PDF</span></div>
              <p class="pn__sub">Segue ogni contatto, dalla ricerca al contratto</p>
              <div class="pn-stats">
<?php foreach ($PN_REPORT as $i => $s): ?>
                <div class="pn-stat pn-in" style="--i:<?= $i ?>"><b><?= e($s[0]) ?></b><span><?= e($s[1]) ?></span></div>
<?php endforeach; ?>
              </div>
              <div class="pn-table">
                <div class="pn-tr pn-tr--head"><span>Contatto</span><span>Da dove arriva</span><span>Risposta</span><span>Telefonata</span><span>Fase</span></div>
<?php foreach ($PN_ROWS as $i => $r): ?>
                <div class="pn-tr pn-in pn-slow" style="--i:<?= $i + 1 ?>"><b><?= e($r[0]) ?></b><span><?= e($r[1]) ?></span><span><?= e($r[2]) ?></span><span><?= e($r[3]) ?></span><span><?= e($r[4]) ?></span></div>
<?php endforeach; ?>
              </div>
            </div>
          </div>
        </div>
      </div>
    </div>

    <div class="rv pn-roles">
<?php foreach ($SI['roles'] as $rl): ?>
      <div class="pn-role"><p class="label"><?= tx($rl['title']) ?></p><p><?= tx($rl['text']) ?></p></div>
<?php endforeach; ?>
    </div>
