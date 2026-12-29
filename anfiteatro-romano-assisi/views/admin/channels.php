<?php
/** Channel switch (test feature): see src/Booking/ChannelSwitch.php for the list of files to delete with it. */
$token = App\Support\Csrf::token();
$connected = $switch['connected'];
$day = static fn (string $iso): string => date('d/m/Y', strtotime($iso));
?>
<p class="intro">Una funzione di prova, solo per l’agenzia: stacca il sito dai calendari dei canali (Booking.com, Airbnb) e lo riattacca. Serve per fare verifiche o per passare a un altro sistema; nell’uso normale i canali restano collegati.</p>
<section class="card" id="azione" aria-labelledby="switch-title">
  <div class="card__head"><h2 id="switch-title">Stato</h2><span class="status <?= $connected ? 'status--confirmed' : 'status--new' ?>"><?= $connected ? 'Canali collegati' : 'Canali scollegati' ?></span></div>
  <?php if ($switch['at']): ?><p class="muted"><?= $connected ? 'Ricollegati' : 'Scollegati' ?> il <?= e(date('d/m/Y \a\l\l\e H:i', $switch['at'])) ?> da <?= e($switch['by']) ?>.</p><?php endif; ?>
  <form class="stack" method="post" action="<?= e($base) ?>/canali">
    <input type="hidden" name="_token" value="<?= e($token) ?>">
    <?php if ($connected): ?>
    <ul class="checklist">
      <li>Il sito smette di leggere i calendari dei canali.</li>
      <li>Le notti lette finora vengono tolte: sul sito tornano prenotabili, anche se su Booking.com o Airbnb sono occupate.</li>
      <li>I link restano salvati. Le prenotazioni dirette e i blocchi manuali non vengono toccati.</li>
      <li>I calendari che il sito offre ai canali continuano a rispondere.</li>
    </ul>
    <label class="check"><input type="checkbox" name="capito" value="1"> Ho capito: finché i canali sono scollegati possono arrivare doppie prenotazioni.</label>
    <div class="actions"><button class="btn btn--danger" type="submit" name="azione" value="scollega">Scollega i canali</button></div>
    <?php else: ?>
    <p>Ricollegando, il sito rilegge subito i calendari e le notti occupate sui canali tornano a bloccare il sito.</p>
    <div class="actions"><button class="btn" type="submit" name="azione" value="ricollega">Ricollega e rileggi adesso</button></div>
    <?php endif; ?>
  </form>
</section>
<?php foreach ($rows as $row): ?>
<section class="card" aria-labelledby="unit-<?= e($row['unit']['id']) ?>">
  <h2 id="unit-<?= e($row['unit']['id']) ?>"><?= e(loc($row['unit']['name']) ?? $row['unit']['id']) ?></h2>
  <?php foreach ($row['states'] as $ch => $state): $name = App\Booking\ExternalCalendars::name($ch); ?>
  <h3><?= e($name) ?></h3>
  <dl class="facts">
    <div><dt>Link di <?= e($name) ?></dt><dd><?= $state['url'] === null ? 'Non impostato' : 'Salvato' ?></dd></div>
    <div><dt>Notti lette da <?= e($name) ?></dt><dd><?= $state['url'] === null ? '—' : (!$connected ? 'Nessuna: canali scollegati' : ($state['read_at'] ? count($state['periods']) . ' ' . (count($state['periods']) === 1 ? 'periodo' : 'periodi') . ', letti il ' . e(date('d/m/Y H:i', $state['read_at'])) : 'Ancora nessuna lettura')) ?></dd></div>
    <?php if ($state['error']): ?><div><dt>Ultimo errore</dt><dd><?= e($state['error']) ?></dd></div><?php endif; ?>
  </dl>
  <?php endforeach; ?>
  <h3>Restano comunque occupate sul sito</h3>
  <?php if (!$row['kept']): ?><p class="muted">Nessuna prenotazione diretta e nessun blocco manuale da oggi in poi.</p>
  <?php else: ?>
  <ul class="plain">
    <?php foreach ($row['kept'] as $period): ?><li><?= e($day($period['from'])) ?> → <?= e($day($period['to'])) ?> · <?= $period['source'] === 'manual' ? 'blocco manuale' : 'prenotazione diretta' ?></li><?php endforeach; ?>
  </ul>
  <?php endif; ?>
</section>
<?php endforeach; ?>
