<?php
/**
 * Dashboard. Top to bottom in the order the owner needs it: what to do now, how the month is going,
 * who is arriving, what came in, what is still missing on the site.
 */
$bookings = $stats->received('booking');
$messages = $stats->received('message');
$arrivals = $stats->arrivals();
$strip = $stats->strip();
$toRead = $stats->newCount();
$max = max(1, ...array_column($series, 'value'));
$total = array_sum(array_column($series, 'value'));

$weekdays = ['domenica', 'lunedì', 'martedì', 'mercoledì', 'giovedì', 'venerdì', 'sabato'];
$shortDays = ['D', 'L', 'M', 'M', 'G', 'V', 'S'];
$months = ['gennaio', 'febbraio', 'marzo', 'aprile', 'maggio', 'giugno', 'luglio', 'agosto', 'settembre', 'ottobre', 'novembre', 'dicembre'];
$shortMonths = ['gen', 'feb', 'mar', 'apr', 'mag', 'giu', 'lug', 'ago', 'set', 'ott', 'nov', 'dic'];
$today = new DateTimeImmutable('today');
$long = static fn (DateTimeImmutable $d): string => $weekdays[(int) $d->format('w')] . ' ' . $d->format('j') . ' ' . $months[(int) $d->format('n') - 1];
$daysTo = static fn (string $iso): int => (int) $today->diff(new DateTimeImmutable($iso))->format('%r%a');
$inDays = static fn (int $n): string => $n <= 0 ? 'oggi' : ($n === 1 ? 'domani' : "tra $n giorni");
$ago = static function (string $created) use ($today): string {
    $n = (int) (new DateTimeImmutable(substr($created, 0, 10)))->diff($today)->format('%r%a');
    return $n <= 0 ? 'oggi' : ($n === 1 ? 'ieri' : ($n < 31 ? "$n giorni fa" : date('d/m/Y', strtotime($created))));
};
$nights = static fn (array $row): int => (int) (new DateTimeImmutable($row['arrivo']))->diff(new DateTimeImmutable($row['partenza']))->format('%a');
$name = static fn (array $row): string => $row['type'] === 'booking' ? trim($row['first_name'] . ' ' . $row['last_name']) : (string) $row['name'];
$initials = static function (string $full): string {
    $parts = preg_split('/\s+/u', trim($full)) ?: [];
    return mb_strtoupper(mb_substr($parts[0] ?? '', 0, 1) . (count($parts) > 1 ? mb_substr((string) end($parts), 0, 1) : ''));
};
// Trend against the 30 days before: a word and an arrow, never a colour alone.
$trend = static function (array $n): array {
    $d = $n['now'] - $n['before'];
    return $d === 0 ? ['flat', 'come i 30 giorni prima'] : ($d > 0 ? ['up', "+$d sui 30 giorni prima"] : ['down', "$d sui 30 giorni prima"]);
};
$status = static fn (array $row): string => '<span class="status status--' . e($row['status']) . '">' . e(App\Controller\AdminController::STATUS[$row['status']]) . '</span>';
// "Da completare" grouped by the part of the site each value belongs to (the text before the colon).
$groups = [];
foreach ($missing as $item) {
    [$group, $label] = str_contains($item['label'], ':') ? array_map('trim', explode(':', $item['label'], 2)) : ['Altro', $item['label']];
    $groups[$group][] = ['label' => $label, 'url' => $item['url']];
}
$next = $arrivals[0] ?? null;
?>
<?php foreach ($payments->problems() as $problem): ?><div class="alert alert--error"><?= e($problem) ?></div><?php endforeach; ?>
<?php if ($payments->enabled()): ?><div class="alert"><?= $payments->mode() === 'test'
    ? '<strong>Pagamento online in modalità di prova.</strong> Gli ospiti vedono l’avviso «prova» e non viene incassato nulla. Per incassare davvero: PAYMENT_MODE=live nel file .env.'
    : '<strong>Pagamento online attivo</strong> con ' . e($payments->providerName()) . '. Gli ospiti pagano il totale quando prenotano, se c’è una tariffa per quel numero di ospiti.' ?></div><?php endif; ?>

<div class="dash-head">
  <div>
    <p class="dash-head__date"><?= e(ucfirst($long($today))) ?> <?= $today->format('Y') ?></p>
    <p class="dash-head__title" aria-hidden="true">Bacheca</p>
  </div>
  <p class="dash-head__actions">
    <a class="btn btn--small btn--ghost" href="<?= e($base) ?>/calendario"><?= admin_icon('calendar') ?> Calendario</a>
    <a class="btn btn--small btn--ghost" href="<?= e(route('home')) ?>"><?= admin_icon('external') ?> Vai al sito</a>
  </p>
</div>

<div class="focus">
  <a class="focus__main tile--strong" href="<?= e($base) ?>/richieste?stato=new">
    <span class="focus__kicker">Da fare adesso</span>
    <span class="focus__count"><span class="tile__num"><?= $toRead ?></span> <span class="focus__what"><?= $toRead === 1 ? 'richiesta da leggere' : 'richieste da leggere' ?></span></span>
    <span class="focus__note"><?= $toRead === 0 ? 'Hai letto tutto. Le nuove richieste compaiono qui.' : 'Chi scrive aspetta una risposta: apri le più recenti per prime.' ?></span>
    <span class="focus__go"><?= $toRead === 0 ? 'Apri le richieste' : 'Leggi adesso' ?> <?= admin_icon('arrow') ?></span>
  </a>
  <div class="focus__next">
    <span class="focus__kicker">Prossimo arrivo</span>
    <?php if ($next): $d = new DateTimeImmutable($next['arrivo']); ?>
    <a class="arrival arrival--big" href="<?= e($base) ?>/richieste/<?= e($next['id']) ?>">
      <span class="arrival__date" aria-hidden="true"><span class="arrival__day"><?= $d->format('j') ?></span><span class="arrival__month"><?= e($shortMonths[(int) $d->format('n') - 1]) ?></span></span>
      <span class="arrival__body"><strong><?= e($name($next)) ?></strong>
        <span><span class="sr-only"><?= e($long($d)) ?>, </span><?= e(ucfirst($inDays($daysTo($next['arrivo'])))) ?> · <?= $nights($next) ?> <?= $nights($next) === 1 ? 'notte' : 'notti' ?> · <?= (int) $next['ospiti'] ?> <?= (int) $next['ospiti'] === 1 ? 'ospite' : 'ospiti' ?></span></span>
    </a>
    <p class="focus__state"><?= $status($next) ?> <?= $next['status'] === 'confirmed' ? '' : '<span>È una richiesta: diventa prenotazione quando la confermi.</span>' ?></p>
    <?php else: ?>
    <p class="focus__empty">Nessun arrivo richiesto nei prossimi 30 giorni.</p>
    <?php endif; ?>
  </div>
</div>

<div class="tiles">
  <?php foreach ([['bed', $bookings['now'], 'Richieste di soggiorno', 'negli ultimi 30 giorni', $trend($bookings)], ['message', $messages['now'], 'Messaggi', 'negli ultimi 30 giorni', $trend($messages)]] as [$icon, $num, $label, $span, $t]): ?>
  <div class="tile"><span class="tile__icon"><?= admin_icon($icon) ?></span><span class="tile__num"><?= $num ?></span><span class="tile__label"><?= e($label) ?></span><span class="tile__note"><?= e($span) ?></span>
    <span class="trend trend--<?= e($t[0]) ?>"><?= admin_icon($t[0]) ?> <?= e($t[1]) ?></span></div>
  <?php endforeach; ?>
  <div class="tile"><span class="tile__icon"><?= admin_icon('moon') ?></span><span class="tile__num"><?= $stats->nightsNext30() ?></span><span class="tile__label">Notti richieste</span><span class="tile__note">nei prossimi 30 giorni</span>
    <span class="trend trend--flat"><?= admin_icon('calendar') ?> <?= count($arrivals) ?> <?= count($arrivals) === 1 ? 'arrivo' : 'arrivi' ?></span></div>
</div>

<section class="card" aria-labelledby="strip-title">
  <div class="card__head"><h2 id="strip-title">I prossimi 30 giorni</h2><a class="more" href="<?= e($base) ?>/calendario">Apri il calendario <?= admin_icon('arrow') ?></a></div>
  <?php // One cell per day. State is written for screen readers and marked with a pattern, not only a colour. ?>
  <ol class="strip">
    <?php foreach ($strip as $i => $cell): $d = new DateTimeImmutable($cell['date']); $word = ['confirmed' => 'confermata', 'requested' => 'richiesta', '' => 'libera'][$cell['state']]; ?>
    <li class="strip__day<?= $cell['state'] !== '' ? ' strip__day--' . e($cell['state']) : '' ?><?= $i === 0 ? ' strip__day--today' : '' ?><?= in_array($cell['weekday'], [0, 6], true) ? ' strip__day--weekend' : '' ?>">
      <span class="strip__wd" aria-hidden="true"><?= $shortDays[$cell['weekday']] ?></span>
      <span class="strip__num" aria-hidden="true"><?= $cell['day'] ?></span>
      <?php if ($cell['arrival']): ?><span class="strip__dot" aria-hidden="true"></span><?php endif; ?>
      <span class="sr-only"><?= e($long($d)) ?>: <?= $word ?><?= $cell['arrival'] ? ', arrivo' : '' ?></span>
    </li>
    <?php endforeach; ?>
  </ol>
  <p class="legend"><span class="legend__item"><span class="legend__key legend__key--requested"></span> Richiesta</span> <span class="legend__item"><span class="legend__key legend__key--confirmed"></span> Confermata</span> <span class="legend__item"><span class="legend__key legend__key--arrival"></span> Arrivo</span>
    <span class="legend__note">Solo le richieste arrivate dal sito: per le notti di altri canali guarda il calendario.</span></p>
</section>

<div class="grid-2 grid-2--wide">
  <div class="stack">
    <section class="card" aria-labelledby="arrivals-title">
      <div class="card__head"><h2 id="arrivals-title">Arrivi nei prossimi 30 giorni</h2><span class="badge badge--quiet"><?= count($arrivals) ?></span></div>
      <?php if (!$arrivals): ?><p class="empty">Nessun arrivo richiesto.</p><?php else: ?>
      <ul class="arrivals">
        <?php foreach ($arrivals as $row): $d = new DateTimeImmutable($row['arrivo']); ?>
        <li><a class="arrival" href="<?= e($base) ?>/richieste/<?= e($row['id']) ?>">
            <span class="arrival__date" aria-hidden="true"><span class="arrival__day"><?= $d->format('j') ?></span><span class="arrival__month"><?= e($shortMonths[(int) $d->format('n') - 1]) ?></span></span>
            <span class="arrival__body"><strong><?= e($name($row)) ?></strong>
              <span><span class="sr-only"><?= e($long($d)) ?>, </span><?= e(ucfirst($inDays($daysTo($row['arrivo'])))) ?> · fino al <?= e(date('d/m', strtotime($row['partenza']))) ?> · <?= $nights($row) ?> <?= $nights($row) === 1 ? 'notte' : 'notti' ?> · <?= (int) $row['ospiti'] ?> <?= (int) $row['ospiti'] === 1 ? 'ospite' : 'ospiti' ?></span></span>
          </a><?= $status($row) ?></li>
        <?php endforeach; ?>
      </ul>
      <p class="help">Sono richieste, non prenotazioni: diventano tali quando le confermi.</p>
      <?php endif; ?>
    </section>

    <section class="card" aria-labelledby="chart-title">
      <div class="card__head">
        <div><h2 id="chart-title">Richieste e messaggi ricevuti</h2><p class="muted"><?= $total ?> <?= $mode === 'mesi' ? 'negli ultimi 6 mesi' : 'negli ultimi 7 giorni' ?></p></div>
        <p class="tabs"><a href="<?= e($base) ?>"<?= $mode === 'giorni' ? ' aria-current="true"' : '' ?>>7 giorni</a> <a href="<?= e($base) ?>?grafico=mesi"<?= $mode === 'mesi' ? ' aria-current="true"' : '' ?>>6 mesi</a></p>
      </div>
      <?php // Drawn on the server: no chart library, no inline styles. The table below carries the same numbers for screen readers. ?>
      <?php $w = count($series) * 80; $last = count($series) - 1; ?>
      <svg class="chart" viewBox="0 0 <?= $w ?> 200" role="img" aria-labelledby="chart-title">
        <?php foreach ([30, 70, 110] as $y): ?><line class="chart__grid" x1="0" y1="<?= $y ?>.5" x2="<?= $w ?>" y2="<?= $y ?>.5"/><?php endforeach; ?>
        <line class="chart__axis" x1="0" y1="150.5" x2="<?= $w ?>" y2="150.5"/>
        <?php foreach ($series as $i => $bar): $h = $bar['value'] > 0 ? max(6, (int) round(120 * $bar['value'] / $max)) : 2; ?>
        <rect class="chart__bar<?= $bar['value'] === 0 ? ' chart__bar--zero' : '' ?><?= $i === $last ? ' chart__bar--now' : '' ?>" x="<?= $i * 80 + 22 ?>" y="<?= 150 - $h ?>" width="36" height="<?= $h ?>"/>
        <?php if ($bar['value'] > 0): ?><text class="chart__value" x="<?= $i * 80 + 40 ?>" y="<?= 141 - $h ?>" text-anchor="middle"><?= $bar['value'] ?></text><?php endif; ?>
        <text class="chart__label<?= $i === $last ? ' chart__label--now' : '' ?>" x="<?= $i * 80 + 40 ?>" y="174" text-anchor="middle"><?= e($bar['label']) ?></text>
        <?php endforeach; ?>
      </svg>
      <div class="sr-only"><table><caption>Richieste e messaggi ricevuti</caption>
        <tr><?php foreach ($series as $bar): ?><th scope="col"><?= e($bar['full']) ?></th><?php endforeach; ?></tr>
        <tr><?php foreach ($series as $bar): ?><td><?= $bar['value'] ?></td><?php endforeach; ?></tr>
      </table></div>
    </section>
  </div>

  <section class="card" aria-labelledby="latest-title">
    <div class="card__head"><h2 id="latest-title">Ultime ricevute</h2><a class="more" href="<?= e($base) ?>/richieste">Tutte <?= admin_icon('arrow') ?></a></div>
    <?php if (!$latest): ?><p class="empty">Ancora nessuna richiesta. Quando qualcuno scrive dal sito, la trovi qui.</p><?php else: ?>
    <ul class="feed">
      <?php foreach ($latest as $row): ?>
      <li class="<?= $row['status'] === 'new' ? 'is-new' : '' ?>">
        <span class="feed__avatar" aria-hidden="true"><?= e($initials($name($row))) ?></span>
        <span class="feed__body"><a href="<?= e($base) ?>/richieste/<?= e($row['id']) ?>"><?= e($name($row)) ?></a>
          <span class="feed__meta"><?= admin_icon($row['type'] === 'booking' ? 'bed' : 'message') ?> <?= $row['type'] === 'booking' ? 'Soggiorno' : 'Messaggio' ?> · <?= e($ago($row['created'])) ?></span></span>
        <?= $status($row) ?>
      </li>
      <?php endforeach; ?>
    </ul>
    <?php endif; ?>
  </section>
</div>

<section class="card" id="da-completare" aria-labelledby="todo-title" tabindex="-1">
  <div class="card__head"><div><h2 id="todo-title">Da completare</h2>
    <p class="muted"><?= $missing ? 'Ognuna di queste voci compare sul sito come «da confermare». Tocca una voce per inserirla.' : 'Tutto completo: sul sito non c’è più nessun «da confermare» tra questi dati.' ?></p></div>
    <span class="badge <?= $missing ? '' : 'badge--quiet' ?>"><?= count($missing) ?></span></div>
  <?php if ($missing): ?>
  <div class="todo-groups">
    <?php foreach ($groups as $group => $items): ?>
    <div class="todo-group">
      <p class="todo-group__title"><?= e($group) ?> <span class="todo-group__n"><?= count($items) ?></span></p>
      <ul class="todo">
        <?php foreach ($items as $item): ?><li><a href="<?= e($app->basePath . $item['url']) ?>"><span><span class="sr-only"><?= e($group) ?>: </span><?= e(ucfirst($item['label'])) ?></span><?= admin_icon('arrow') ?></a></li><?php endforeach; ?>
      </ul>
    </div>
    <?php endforeach; ?>
  </div>
  <?php endif; ?>
</section>
