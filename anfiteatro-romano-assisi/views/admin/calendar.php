<?php
/** Month calendar of the unit, periods, channel sync and manual blocks. */
$token = App\Support\Csrf::token();
$months = $app->translator()->raw('dates.months');
$monthName = ucfirst($months[(int) $month->format('n') - 1]) . ' ' . $month->format('Y');
$mese = $month->format('Y-m');
$self = $base . '/calendario?mese=' . $mese;
$today = date('Y-m-d');
$sources = [
    'direct' => ['D', 'Prenotazione diretta', 'prenotazione diretta'],
    'channel' => ['B', 'Prenotazione dal canale', 'prenotazione dal canale'],
    'manual' => ['M', 'Blocco manuale', 'blocco manuale'],
];
$d = static fn (string $iso): string => date('d/m/Y', strtotime($iso));
$when = static fn (?int $time): string => $time ? date('d/m/Y H:i', $time) : 'mai';
$lead = (int) $month->format('N') - 1;               // empty cells before the 1st (weeks start on Monday)
$days = (int) $month->format('t');
$visible = array_filter($periods, static fn (array $p): bool => $p['from'] < $month->modify('+1 month')->format('Y-m-d') && $p['to'] > $month->format('Y-m-d'));
?>
<p class="intro">Una casella colorata è una notte occupata: dal 7 al 10 sono occupate le notti del 7, dell’8 e del 9; il 10 è libero. Gli ospiti sul sito non vedono mai questo calendario: sanno solo se le date che chiedono sono libere.</p>

<section class="card" aria-labelledby="month-title">
  <div class="card__head">
    <h2 id="month-title"><?= e($monthName) ?></h2>
    <p class="tabs">
      <a href="<?= e($base) ?>/calendario?mese=<?= $month->modify('-1 month')->format('Y-m') ?>">← <span class="sr-only">Mese </span>precedente</a>
      <a href="<?= e($base) ?>/calendario">Oggi</a>
      <a href="<?= e($base) ?>/calendario?mese=<?= $month->modify('+1 month')->format('Y-m') ?>"><span class="sr-only">Mese </span>successivo →</a>
    </p>
  </div>
  <ul class="legend">
    <li><span class="cal-mark cal-mark--free" aria-hidden="true"></span> Libera</li>
    <?php foreach ($sources as $key => [$letter, $label]): ?><li><span class="cal-mark cal-mark--<?= $key ?>" aria-hidden="true"><?= $letter ?></span> <?= e($label) ?></li><?php endforeach; ?>
  </ul>
  <table class="cal">
    <caption class="sr-only">Notti di <?= e($monthName) ?></caption>
    <thead><tr><?php foreach (['Lunedì', 'Martedì', 'Mercoledì', 'Giovedì', 'Venerdì', 'Sabato', 'Domenica'] as $name): ?><th scope="col"><abbr title="<?= $name ?>"><?= mb_substr($name, 0, 3) ?></abbr></th><?php endforeach; ?></tr></thead>
    <tbody>
    <?php for ($cell = 0; $cell < $lead + $days; $cell++):
        if ($cell % 7 === 0) { echo '<tr>'; }
        if ($cell < $lead) { echo '<td class="cal__empty"></td>'; }
        else {
            $date = $month->modify('+' . ($cell - $lead) . ' day')->format('Y-m-d');
            $source = $nights[$date] ?? null;
            $classes = 'cal__day' . ($source ? " cal__day--$source" : '') . ($date < $today ? ' is-past' : '') . ($date === $today ? ' is-today' : '');
            echo '<td class="' . $classes . '"><span class="cal__num">' . ($cell - $lead + 1) . '</span>'
                . ($source ? '<span class="cal__letter" aria-hidden="true">' . $sources[$source][0] . '</span><span class="sr-only"> occupata: ' . $sources[$source][2] . '</span>' : '<span class="sr-only"> libera</span>')
                . ($date === $today ? '<span class="sr-only"> (oggi)</span>' : '') . '</td>';
        }
        if ($cell % 7 === 6 || $cell === $lead + $days - 1) { echo "</tr>\n"; }
    endfor; ?>
    </tbody>
  </table>
  <h3>Periodi occupati in questo mese</h3>
  <?php if (!$visible): ?><p class="muted">Nessuna notte occupata in questo mese.</p><?php else: ?>
  <ul class="rows rows--plain">
    <?php foreach ($visible as $p): ?>
    <li><span><span class="cal-mark cal-mark--<?= $p['source'] ?>" aria-hidden="true"><?= $sources[$p['source']][0] ?></span>
      <strong><?= e($sources[$p['source']][1]) ?></strong> dal <?= e($d($p['from'])) ?> al <?= e($d($p['to'])) ?>
      <?php if ($p['source'] === 'direct'): ?> · <a href="<?= e($base) ?>/richieste/<?= e($p['id']) ?>"><?= e($p['label']) ?></a><?= !empty($p['hold']) ? ' · in attesa di pagamento (notti tenute per 35 minuti)' : '' ?><?php endif; ?>
      <?php if ($p['source'] === 'manual' && $p['note'] !== ''): ?> · <?= e($p['note']) ?><?php endif; ?></span></li>
    <?php endforeach; ?>
  </ul>
  <?php endif; ?>
  <p><a class="btn" href="#blocca">Blocca date</a></p>
</section>

<div class="grid-2">
<section class="card" id="canale" aria-labelledby="canale-title" tabindex="-1">
  <h2 id="canale-title">Booking.com → sito</h2>
  <p class="help">Il sito legge il calendario di Booking.com (funziona anche con Airbnb) e chiude da solo le notti già vendute lì. Legge solo le date, mai i nomi.</p>
  <?php if ($channel['url'] !== null): ?>
  <dl class="data">
    <div><dt>Stato</dt><dd><?php if ($channel['error']): ?><span class="status status--refused">Ultima lettura non riuscita</span><?php else: ?><span class="status status--confirmed">Collegato</span><?php endif; ?></dd></div>
    <div><dt>Ultima lettura riuscita</dt><dd><?= e($when($channel['read_at'])) ?> · <?= count($channel['periods']) ?> <?= count($channel['periods']) === 1 ? 'periodo occupato' : 'periodi occupati' ?></dd></div>
    <?php if ($channel['error']): ?><div><dt>Problema</dt><dd><?= e($channel['error']) ?> Restano valide le notti dell’ultima lettura riuscita.</dd></div><?php endif; ?>
  </dl>
  <form method="post" action="<?= e($self) ?>">
    <input type="hidden" name="_token" value="<?= e($token) ?>"><input type="hidden" name="azione" value="aggiorna">
    <button class="btn btn--ghost" type="submit">Aggiorna ora</button>
  </form>
  <p class="help">Il sito rilegge il calendario da solo, al massimo ogni 20 minuti, quando qualcuno cerca delle date.</p>
  <?php endif; ?>
  <form class="stack form-top" method="post" action="<?= e($self) ?>#canale" novalidate>
    <input type="hidden" name="_token" value="<?= e($token) ?>"><input type="hidden" name="azione" value="link">
    <div class="field<?= $linkError ? ' field--error' : '' ?>">
      <label for="ical-url">Calendario di Booking.com (link iCal)</label>
      <input id="ical-url" type="url" name="url" value="<?= e($old['url'] ?? $channel['url'] ?? '') ?>" placeholder="https://…" aria-describedby="ical-url-help<?= $linkError ? ' ical-url-error' : '' ?>"<?= $linkError ? ' aria-invalid="true"' : '' ?>>
      <p class="help" id="ical-url-help">In Booking.com: Tariffe e disponibilità → Sincronizza calendari → Esporta calendario. Lascia vuoto e salva per togliere il collegamento.</p>
      <?php if ($linkError): ?><p class="error" id="ical-url-error"><?= e($linkError) ?></p><?php endif; ?>
    </div>
    <div><button class="btn" type="submit">Salva il link</button></div>
  </form>
</section>

<section class="card" aria-labelledby="export-title">
  <h2 id="export-title">Sito → Booking.com</h2>
  <p class="help">Questo è il calendario del sito: contiene le richieste che hai confermato e i blocchi manuali, solo come date «Non disponibile», senza nomi e senza note. Le notti lette da Booking.com non vengono rimandate indietro.</p>
  <div class="field">
    <label for="export-url">Link da incollare in Booking.com</label>
    <input id="export-url" type="text" value="<?= e($exportUrl) ?>" readonly>
    <p class="help">In Booking.com: Tariffe e disponibilità → Sincronizza calendari → Importa calendario. Il link è segreto: non pubblicarlo.</p>
  </div>
  <p class="help">Booking.com rilegge questo link con i suoi tempi (anche qualche ora): per una prenotazione telefonica dell’ultimo minuto, chiudi le date anche lì.</p>
</section>
</div>

<section class="card" id="blocchi" aria-labelledby="blocchi-title" tabindex="-1">
  <h2 id="blocchi-title">Blocchi manuali</h2>
  <?php if (!$blocks): ?><p class="muted">Nessun blocco attivo.</p><?php else: ?>
  <ul class="rows rows--plain">
    <?php foreach ($blocks as $block): $o = $block['overlap']; ?>
    <li>
      <div><strong>Dal <?= e($d($block['from'])) ?> al <?= e($d($block['to'])) ?></strong> · <?= $o['nights'] ?> <?= $o['nights'] === 1 ? 'notte' : 'notti' ?><?= $block['note'] !== '' ? ' · ' . e($block['note']) : '' ?>
        <?php if ($o['covered'] > 0): ?>
        <p class="help"><?= $o['covered'] === $o['nights'] ? 'Anche il canale segna queste notti come occupate' : "Anche il canale segna come occupate {$o['covered']} di queste {$o['nights']} notti" ?>: se il blocco era per quella prenotazione puoi toglierlo; se era per una prenotazione telefonica, tienilo (il canale potrebbe solo ripetere il blocco che il sito gli invia). Le notti sono contate una volta sola.</p>
        <?php endif; ?></div>
      <form method="post" action="<?= e($self) ?>">
        <input type="hidden" name="_token" value="<?= e($token) ?>"><input type="hidden" name="azione" value="sblocca"><input type="hidden" name="id" value="<?= e($block['id']) ?>">
        <button class="btn btn--small btn--ghost" type="submit">Togli<span class="sr-only"> il blocco dal <?= e($d($block['from'])) ?> al <?= e($d($block['to'])) ?></span></button>
      </form>
    </li>
    <?php endforeach; ?>
  </ul>
  <?php endif; ?>

  <h3 id="blocca" tabindex="-1">Blocca date</h3>
  <?php if ($blockError): ?><div class="alert alert--error" role="alert"><?= e($blockError) ?></div><?php endif; ?>
  <form method="post" action="<?= e($self) ?>#blocca" novalidate>
    <input type="hidden" name="_token" value="<?= e($token) ?>"><input type="hidden" name="azione" value="blocca">
    <div class="fields fields--3">
      <div class="field"><label for="dal">Prima notte bloccata</label><input id="dal" type="date" name="dal" value="<?= e($old['from'] ?? '') ?>" min="<?= $today ?>" required></div>
      <div class="field"><label for="al">Giorno di partenza</label><input id="al" type="date" name="al" value="<?= e($old['to'] ?? '') ?>" min="<?= $today ?>" required aria-describedby="al-help"><p class="help" id="al-help">Il primo giorno di nuovo libero.</p></div>
      <div class="field"><label for="nota">Nota <span class="opt">(facoltativa, la vedi solo tu)</span></label><input id="nota" type="text" name="nota" value="<?= e($old['note'] ?? '') ?>" maxlength="200"></div>
    </div>
    <p class="form-top"><button class="btn" type="submit">Blocca</button></p>
  </form>
</section>
