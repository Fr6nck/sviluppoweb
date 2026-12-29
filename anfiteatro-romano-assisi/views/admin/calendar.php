<?php
/** Month calendar of the unit, periods, channel sync (Booking.com, Airbnb) and manual blocks. */
use App\Booking\ExternalCalendars;

$token = App\Support\Csrf::token();
$months = $app->translator()->raw('dates.months');
$monthName = ucfirst($months[(int) $month->format('n') - 1]) . ' ' . $month->format('Y');
$mese = $month->format('Y-m');
$self = $base . '/calendario?mese=' . $mese;
$today = date('Y-m-d');
$sources = [
    'direct' => ['D', 'Prenotazione diretta', 'prenotazione diretta'],
    'booking' => ['B', 'Prenotazione da Booking.com', 'prenotazione da Booking.com'],
    'airbnb' => ['A', 'Prenotazione da Airbnb', 'prenotazione da Airbnb'],
    'manual' => ['M', 'Blocco manuale', 'blocco manuale'],
];
$sourceOf = static fn (array $p): string => $p['source'] === 'channel' ? $p['channel'] : $p['source'];
$d = static fn (string $iso): string => date('d/m/Y', strtotime($iso));
$when = static fn (?int $time): string => $time ? date('d/m/Y H:i', $time) : 'mai';
$lead = (int) $month->format('N') - 1;               // empty cells before the 1st (weeks start on Monday)
$days = (int) $month->format('t');
$end = $month->modify('+1 month')->format('Y-m-d');
$visible = array_filter($periods, static function (array $p) use ($month, $end, $nights): bool {
    if ($p['from'] >= $end || $p['to'] <= $month->format('Y-m-d')) {
        return false;
    }
    if ($p['source'] !== 'channel' || !$p['echo']) {
        return true;
    }
    // A channel repeating dates the site sent it is listed only where nothing else explains the closed night.
    for ($day = new DateTimeImmutable(max($p['from'], $month->format('Y-m-d'))); $day->format('Y-m-d') < min($p['to'], $end); $day = $day->modify('+1 day')) {
        if (($nights[$day->format('Y-m-d')] ?? null) === $p['channel']) {
            return true;
        }
    }
    return false;
});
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
    <?php foreach ($visible as $p): $k = $sourceOf($p); ?>
    <li><span><span class="cal-mark cal-mark--<?= $k ?>" aria-hidden="true"><?= $sources[$k][0] ?></span>
      <strong><?= e($p['source'] === 'channel' && $p['echo'] ? ExternalCalendars::name($k) . ': chiusura inviata dal sito' : $sources[$k][1]) ?></strong> dal <?= e($d($p['from'])) ?> al <?= e($d($p['to'])) ?>
      <?php if ($p['source'] === 'channel' && $p['echo']): ?> · <?= e(ExternalCalendars::name($k)) ?> la ripete finché non rilegge il calendario del sito<?php endif; ?>
      <?php if ($p['source'] === 'direct'): ?> · <a href="<?= e($base) ?>/richieste/<?= e($p['id']) ?>"><?= e($p['label']) ?></a><?= !empty($p['hold']) ? ' · in attesa di pagamento (notti tenute per 35 minuti)' : '' ?><?php endif; ?>
      <?php if ($p['source'] === 'manual' && $p['note'] !== ''): ?> · <?= e($p['note']) ?><?php endif; ?></span></li>
    <?php endforeach; ?>
  </ul>
  <?php endif; ?>
  <p><a class="btn" href="#blocca">Blocca date</a></p>
</section>

<?php
// Where each platform keeps its calendar links (the names of the menus can change a little over time).
$where = [
    'booking' => ['export' => 'In Booking.com: Tariffe e disponibilità → Sincronizza calendari → Esporta calendario.',
        'import' => 'In Booking.com: Tariffe e disponibilità → Sincronizza calendari → Importa calendario.'],
    'airbnb' => ['export' => 'In Airbnb: Calendario → scegli l’annuncio → Disponibilità → Collega calendari → Esporta il calendario.',
        'import' => 'In Airbnb: Calendario → scegli l’annuncio → Disponibilità → Collega calendari → Importa il calendario; dagli un nome, per esempio «Sito».'],
];
?>
<div class="grid-2" id="canale">
<?php foreach ($channels as $ch => $channel):
    $name = ExternalCalendars::name($ch);
    $others = implode(' e ', array_map([ExternalCalendars::class, 'name'], array_diff(array_keys(ExternalCalendars::CHANNELS), [$ch])));
    $error = $linkError && $linkError[0] === $ch ? $linkError[1] : null; ?>
<section class="card" id="canale-<?= $ch ?>" aria-labelledby="canale-<?= $ch ?>-title" tabindex="-1">
  <h2 id="canale-<?= $ch ?>-title"><?= e($name) ?></h2>
  <h3><?= e($name) ?> → sito</h3>
  <p class="help">Il sito legge il calendario di <?= e($name) ?> e chiude da solo le notti già vendute lì. Legge solo le date, mai i nomi.</p>
  <?php if ($channel['url'] !== null): ?>
  <dl class="data">
    <div><dt>Stato</dt><dd><?php if ($channel['error']): ?><span class="status status--refused">Ultima lettura non riuscita</span><?php else: ?><span class="status status--confirmed">Collegato</span><?php endif; ?></dd></div>
    <div><dt>Ultima lettura riuscita</dt><dd><?= e($when($channel['read_at'])) ?> · <?= count($channel['periods']) ?> <?= count($channel['periods']) === 1 ? 'periodo occupato' : 'periodi occupati' ?></dd></div>
    <?php if ($channel['error']): ?><div><dt>Problema</dt><dd><?= e($channel['error']) ?> Restano valide le notti dell’ultima lettura riuscita.</dd></div><?php endif; ?>
  </dl>
  <form method="post" action="<?= e($self) ?>#canale-<?= $ch ?>">
    <input type="hidden" name="_token" value="<?= e($token) ?>"><input type="hidden" name="azione" value="aggiorna">
    <button class="btn btn--ghost" type="submit">Aggiorna ora<span class="sr-only"> i calendari dei canali</span></button>
  </form>
  <p class="help">Il sito rilegge i calendari da solo, al massimo ogni 20 minuti, quando qualcuno cerca delle date.</p>
  <?php endif; ?>
  <form class="stack form-top" method="post" action="<?= e($self) ?>#canale-<?= $ch ?>" novalidate>
    <input type="hidden" name="_token" value="<?= e($token) ?>"><input type="hidden" name="azione" value="link"><input type="hidden" name="canale" value="<?= $ch ?>">
    <div class="field<?= $error ? ' field--error' : '' ?>">
      <label for="ical-url-<?= $ch ?>">Calendario di <?= e($name) ?> (link iCal)</label>
      <input id="ical-url-<?= $ch ?>" type="url" name="url" value="<?= e($old['url'][$ch] ?? $channel['url'] ?? '') ?>" placeholder="https://…" aria-describedby="ical-url-<?= $ch ?>-help<?= $error ? " ical-url-$ch-error" : '' ?>"<?= $error ? ' aria-invalid="true"' : '' ?>>
      <p class="help" id="ical-url-<?= $ch ?>-help"><?= e($where[$ch]['export']) ?> Lascia vuoto e salva per togliere il collegamento.</p>
      <?php if ($error): ?><p class="error" id="ical-url-<?= $ch ?>-error"><?= e($error) ?></p><?php endif; ?>
    </div>
    <div><button class="btn" type="submit">Salva il link<span class="sr-only"> di <?= e($name) ?></span></button></div>
  </form>

  <h3 class="form-top">Sito → <?= e($name) ?></h3>
  <p class="help">Il calendario che il sito prepara per <?= e($name) ?>: le richieste che hai confermato, i blocchi manuali e le prenotazioni arrivate da <?= e($others) ?>, solo come date «Non disponibile», senza nomi e senza note. Le notti vendute su <?= e($name) ?> non gli vengono rimandate.</p>
  <div class="field">
    <label for="export-url-<?= $ch ?>">Link da incollare in <?= e($name) ?></label>
    <input id="export-url-<?= $ch ?>" type="text" value="<?= e($exportUrls[$ch]) ?>" readonly aria-describedby="export-url-<?= $ch ?>-help">
    <p class="help" id="export-url-<?= $ch ?>-help"><?= e($where[$ch]['import']) ?> Il link è segreto: non pubblicarlo.</p>
  </div>
  <p class="help"><?= e($name) ?> rilegge questo link con i suoi tempi (anche qualche ora): per una prenotazione telefonica dell’ultimo minuto, chiudi le date anche lì.</p>
</section>
<?php endforeach; ?>
</div>

<section class="card" id="blocchi" aria-labelledby="blocchi-title" tabindex="-1">
  <h2 id="blocchi-title">Blocchi manuali</h2>
  <?php if (!$blocks): ?><p class="muted">Nessun blocco attivo.</p><?php else: ?>
  <ul class="rows rows--plain">
    <?php foreach ($blocks as $block): $o = $block['overlap']; ?>
    <li>
      <div><strong>Dal <?= e($d($block['from'])) ?> al <?= e($d($block['to'])) ?></strong> · <?= $o['nights'] ?> <?= $o['nights'] === 1 ? 'notte' : 'notti' ?><?= $block['note'] !== '' ? ' · ' . e($block['note']) : '' ?>
        <?php if ($o['covered'] > 0): $who = implode(' e ', $o['channels']); ?>
        <p class="help"><?= e($o['covered'] === $o['nights'] ? "Anche $who ha venduto queste notti" : "Anche $who ha venduto {$o['covered']} di queste {$o['nights']} notti") ?>: se il blocco era per quella prenotazione puoi toglierlo. Le notti sono contate una volta sola.</p>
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
