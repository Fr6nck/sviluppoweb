<?php
$bookings = $stats->received('booking');
$messages = $stats->received('message');
$trend = static function (array $n): string {
    $d = $n['now'] - $n['before'];
    return $d === 0 ? 'come nei 30 giorni precedenti' : ($d > 0 ? "+$d" : (string) $d) . ' rispetto ai 30 giorni precedenti';
};
$max = max(1, ...array_column($series, 'value'));
$arrivals = $stats->arrivals();
$when = static fn (string $iso): string => date('d/m/Y', strtotime($iso));
?>
<?php foreach ($payments->problems() as $problem): ?><div class="alert alert--error"><?= e($problem) ?></div><?php endforeach; ?>
<?php if ($payments->enabled()): ?><div class="alert"><?= $payments->mode() === 'test'
    ? '<strong>Pagamento online in modalità di prova.</strong> Gli ospiti vedono l’avviso «prova» e non viene incassato nulla. Per incassare davvero: PAYMENT_MODE=live nel file .env.'
    : '<strong>Pagamento online attivo</strong> con ' . e($payments->providerName()) . '. Gli ospiti pagano il totale quando prenotano, se c’è una tariffa per quel numero di ospiti.' ?></div><?php endif; ?>
<div class="tiles">
  <a class="tile tile--strong" href="<?= e($base) ?>/richieste?stato=new"><span class="tile__num"><?= $stats->newCount() ?></span><span class="tile__label">richieste da leggere</span></a>
  <div class="tile"><span class="tile__num"><?= $bookings['now'] ?></span><span class="tile__label">richieste di soggiorno in 30 giorni</span><span class="tile__note"><?= e($trend($bookings)) ?></span></div>
  <div class="tile"><span class="tile__num"><?= $messages['now'] ?></span><span class="tile__label">messaggi in 30 giorni</span><span class="tile__note"><?= e($trend($messages)) ?></span></div>
  <div class="tile"><span class="tile__num"><?= $stats->nightsNext30() ?></span><span class="tile__label">notti richieste nei prossimi 30 giorni</span><span class="tile__note"><?= count($arrivals) ?> <?= count($arrivals) === 1 ? 'arrivo' : 'arrivi' ?></span></div>
</div>

<div class="grid-2">
  <section class="card" aria-labelledby="chart-title">
    <div class="card__head">
      <h2 id="chart-title">Richieste e messaggi ricevuti</h2>
      <p class="tabs"><a href="<?= e($base) ?>"<?= $mode === 'giorni' ? ' aria-current="true"' : '' ?>>7 giorni</a> <a href="<?= e($base) ?>?grafico=mesi"<?= $mode === 'mesi' ? ' aria-current="true"' : '' ?>>6 mesi</a></p>
    </div>
    <?php // Drawn on the server: no chart library, no inline styles. The table below carries the same numbers for screen readers. ?>
    <svg class="chart" viewBox="0 0 <?= count($series) * 60 ?> 190" role="img" aria-labelledby="chart-title">
      <line class="chart__axis" x1="0" y1="150.5" x2="<?= count($series) * 60 ?>" y2="150.5"/>
      <?php foreach ($series as $i => $bar): $h = (int) round(120 * $bar['value'] / $max); ?>
      <rect class="chart__bar" x="<?= $i * 60 + 14 ?>" y="<?= 150 - $h ?>" width="32" height="<?= $h ?>" rx="4"/>
      <text class="chart__value" x="<?= $i * 60 + 30 ?>" y="<?= 142 - $h ?>" text-anchor="middle"><?= $bar['value'] ?></text>
      <text class="chart__label" x="<?= $i * 60 + 30 ?>" y="172" text-anchor="middle"><?= e($bar['label']) ?></text>
      <?php endforeach; ?>
    </svg>
    <div class="sr-only"><table><caption>Richieste e messaggi ricevuti</caption>
      <tr><?php foreach ($series as $bar): ?><th scope="col"><?= e($bar['full']) ?></th><?php endforeach; ?></tr>
      <tr><?php foreach ($series as $bar): ?><td><?= $bar['value'] ?></td><?php endforeach; ?></tr>
    </table></div>
  </section>

  <section class="card" aria-labelledby="latest-title">
    <div class="card__head"><h2 id="latest-title">Ultime ricevute</h2><a href="<?= e($base) ?>/richieste">Tutte</a></div>
    <?php if (!$latest): ?><p class="muted">Ancora nessuna richiesta.</p><?php else: ?>
    <ul class="rows">
      <?php foreach ($latest as $row): ?>
      <li><a href="<?= e($base) ?>/richieste/<?= e($row['id']) ?>"><?= e($row['type'] === 'booking' ? trim($row['first_name'] . ' ' . $row['last_name']) : $row['name']) ?></a>
        <span class="muted"><?= $row['type'] === 'booking' ? 'soggiorno' : 'messaggio' ?> · <?= e($when($row['created'])) ?></span>
        <span class="status status--<?= e($row['status']) ?>"><?= e(App\Controller\AdminController::STATUS[$row['status']]) ?></span></li>
      <?php endforeach; ?>
    </ul>
    <?php endif; ?>
  </section>

  <section class="card" aria-labelledby="arrivals-title">
    <div class="card__head"><h2 id="arrivals-title">Arrivi nei prossimi 30 giorni</h2></div>
    <?php if (!$arrivals): ?><p class="muted">Nessun arrivo richiesto.</p><?php else: ?>
    <ul class="rows">
      <?php foreach ($arrivals as $row): ?>
      <li><a href="<?= e($base) ?>/richieste/<?= e($row['id']) ?>"><?= e($when($row['arrivo'])) ?> → <?= e($when($row['partenza'])) ?></a>
        <span class="muted"><?= e(trim($row['first_name'] . ' ' . $row['last_name'])) ?> · <?= (int) $row['ospiti'] ?> <?= (int) $row['ospiti'] === 1 ? 'ospite' : 'ospiti' ?></span>
        <span class="status status--<?= e($row['status']) ?>"><?= e(App\Controller\AdminController::STATUS[$row['status']]) ?></span></li>
      <?php endforeach; ?>
    </ul>
    <p class="help">Sono richieste, non prenotazioni: diventano tali quando le confermi.</p>
    <?php endif; ?>
  </section>

  <section class="card" id="da-completare" aria-labelledby="todo-title" tabindex="-1">
    <div class="card__head"><h2 id="todo-title">Da completare</h2><span class="badge badge--quiet"><?= count($missing) ?></span></div>
    <?php if (!$missing): ?><p class="muted">Tutto completo: sul sito non c’è più nessun «da confermare» tra questi dati.</p><?php else: ?>
    <p class="help">Ognuna di queste voci compare sul sito come «da confermare».</p>
    <ul class="todo">
      <?php foreach ($missing as $item): ?><li><a href="<?= e($app->basePath . $item['url']) ?>"><?= e($item['label']) ?></a></li><?php endforeach; ?>
    </ul>
    <?php endif; ?>
  </section>
</div>
