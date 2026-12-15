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

<?php
$hour = (int) date('G');
$hello = $hour < 5 ? 'Buonanotte' : ($hour < 13 ? 'Buongiorno' : ($hour < 18 ? 'Buon pomeriggio' : 'Buonasera'));
// The day in one sentence, written from the same numbers as the rest of the page.
$line = $toRead === 0 ? 'Hai letto tutto.' : ($toRead === 1 ? 'C’è <strong>una richiesta</strong> che aspetta una risposta.' : "Ci sono <strong>$toRead richieste</strong> che aspettano una risposta.");
if ($next) {
    $n = $daysTo($next['arrivo']);
    $line .= ' <strong>' . e($name($next)) . '</strong> arriva ' . ($n <= 0 ? 'oggi' : ($n === 1 ? 'domani' : "tra $n giorni")) . '.';
} else {
    $line .= ' Nessun arrivo richiesto nei prossimi 30 giorni.';
}
$stays = $stats->stays();
$lanes = $stays ? max(array_column($stays, 'lane')) + 1 : 1;
$tb = $trend($bookings); $tm = $trend($messages);
$photo = slot('home.hero');
?>
<section class="hero" aria-label="Oggi">
  <span class="hero__mark" aria-hidden="true"><?= brand_mark('hero__emblem') ?></span>
  <div class="hero__text">
    <p class="hero__date"><?= e($long($today)) ?> <?= $today->format('Y') ?></p>
    <p class="hero__hello"><?= e($hello) ?>, <em><?= e($user['user']) ?></em>.</p>
    <p class="hero__line"><?= $line ?></p>
    <p class="hero__actions">
      <a class="hero__go" href="<?= e($base) ?>/richieste?stato=new"><?= $toRead === 0 ? 'Apri le richieste' : 'Leggi adesso' ?> <?= admin_icon('arrow') ?></a>
      <a class="hero__link" href="<?= e($base) ?>/calendario"><?= admin_icon('calendar') ?> Calendario</a>
      <a class="hero__link" href="<?= e(route('home')) ?>"><?= admin_icon('external') ?> Vai al sito</a>
    </p>
  </div>
  <div class="hero__arch">
    <?php // The door of the house, in the shape of its own arch. Decoration here: the same photo is described on the site. ?>
    <div class="hero__photo"><?= picture($photo, '', '(min-width: 1000px) 320px, 60vw', true) ?></div>
    <?php if ($next): $d = new DateTimeImmutable($next['arrivo']); ?>
    <a class="ticket" href="<?= e($base) ?>/richieste/<?= e($next['id']) ?>">
      <span class="ticket__date" aria-hidden="true"><span class="ticket__day"><?= $d->format('j') ?></span><span class="ticket__month"><?= e($shortMonths[(int) $d->format('n') - 1]) ?></span></span>
      <span class="ticket__body"><span class="ticket__kicker">Prossimo arrivo</span><strong><?= e($name($next)) ?></strong>
        <span><span class="sr-only"><?= e($long($d)) ?>, </span><?= $nights($next) ?> <?= $nights($next) === 1 ? 'notte' : 'notti' ?> · <?= (int) $next['ospiti'] ?> <?= (int) $next['ospiti'] === 1 ? 'ospite' : 'ospiti' ?> · <?= e(mb_strtolower(App\Controller\AdminController::STATUS[$next['status']])) ?></span></span>
    </a>
    <?php endif; ?>
  </div>
  <div class="ledger">
    <a class="ledger__item tile--strong" href="<?= e($base) ?>/richieste?stato=new"><span class="tile__num"><?= $toRead ?></span><span class="ledger__label">da leggere</span><span class="ledger__note"><?= $toRead === 0 ? 'tutto letto' : 'richieste e messaggi nuovi' ?></span></a>
    <div class="ledger__item"><span class="tile__num"><?= $bookings['now'] ?></span><span class="ledger__label">richieste di soggiorno</span><span class="ledger__note"><?= admin_icon($tb[0]) ?> <?= e($tb[1]) ?></span></div>
    <div class="ledger__item"><span class="tile__num"><?= $messages['now'] ?></span><span class="ledger__label">messaggi</span><span class="ledger__note"><?= admin_icon($tm[0]) ?> <?= e($tm[1]) ?></span></div>
    <div class="ledger__item"><span class="tile__num"><?= $stats->nightsNext30() ?></span><span class="ledger__label">notti richieste</span><span class="ledger__note"><?= admin_icon('calendar') ?> <?= count($arrivals) ?> <?= count($arrivals) === 1 ? 'arrivo' : 'arrivi' ?> in 30 giorni</span></div>
  </div>
</section>

<section class="card card--timeline" aria-labelledby="strip-title">
  <div class="card__head"><div><h2 id="strip-title">I prossimi 30 giorni</h2><p class="muted">Ogni barra è un soggiorno richiesto dal sito. Per le notti di altri canali guarda il calendario.</p></div>
    <a class="more" href="<?= e($base) ?>/calendario">Apri il calendario <?= admin_icon('arrow') ?></a></div>
  <?php
  // Drawn on the server as one SVG: positions are attributes, so no inline styles are needed. 40 units per day.
  $col = 40; $top = 64; $laneH = 46; $height = $top + $lanes * $laneH + 8;
  ?>
  <div class="timeline" tabindex="0" role="group" aria-label="Soggiorni richiesti nei prossimi 30 giorni, scorri in orizzontale">
    <svg class="timeline__svg" viewBox="0 0 1200 <?= $height ?>" width="1200" height="<?= $height ?>" focusable="false">
      <defs><pattern id="hatch" width="7" height="7" patternUnits="userSpaceOnUse" patternTransform="rotate(45)"><rect class="tl__hatch-bg" width="7" height="7"/><rect class="tl__hatch-line" width="2.2" height="7"/></pattern></defs>
      <?php foreach ($strip as $i => $cell): $x = $i * $col; ?>
      <?php if (in_array($cell['weekday'], [0, 6], true)): ?><rect class="tl__weekend" x="<?= $x ?>" y="0" width="<?= $col ?>" height="<?= $height ?>"/><?php endif; ?>
      <?php if ($i === 0): ?><rect class="tl__today" x="0" y="0" width="<?= $col ?>" height="<?= $height ?>"/><?php endif; ?>
      <?php if ($i > 0): ?><line class="tl__rule" x1="<?= $x ?>.5" y1="<?= $top - 8 ?>" x2="<?= $x ?>.5" y2="<?= $height ?>"/><?php endif; ?>
      <text class="tl__wd" x="<?= $x + 20 ?>" y="16" text-anchor="middle"><?= $shortDays[$cell['weekday']] ?></text>
      <text class="tl__num<?= $i === 0 ? ' tl__num--today' : '' ?>" x="<?= $x + 20 ?>" y="38" text-anchor="middle"><?= $cell['day'] ?></text>
      <?php endforeach; ?>
      <line class="tl__base" x1="0" y1="<?= $top - 8 ?>.5" x2="1200" y2="<?= $top - 8 ?>.5"/>
      <?php foreach ($stays as $bar): $x = $bar['from'] * $col + ($bar['arrives'] ? 20 : 0); $w = max(18, $bar['span'] * $col - ($bar['arrives'] ? 0 : 20)); $y = $top + $bar['lane'] * $laneH;
        $inside = $w >= 150; // A short stay has no room for a name: it is written next to the bar instead.
        $labelX = $inside ? $x + 16 : $x + $w + 10; $outsideFits = $labelX + 130 < 1200; $state = $bar['status'] === 'confirmed' ? 'confirmed' : 'requested'; ?>
      <a href="<?= e($base) ?>/richieste/<?= e($bar['id']) ?>" aria-label="<?= e($bar['name'] . ', dal ' . date('d/m', strtotime($bar['arrivo'])) . ' al ' . date('d/m', strtotime($bar['partenza'])) . ', ' . ($state === 'confirmed' ? 'confermata' : 'richiesta')) ?>">
        <rect class="tl__bar tl__bar--<?= $state ?>" x="<?= $x ?>" y="<?= $y ?>" width="<?= $w ?>" height="34"<?= $state === 'requested' ? ' fill="url(#hatch)"' : '' ?>/>
        <?php if ($bar['arrives']): ?><rect class="tl__start" x="<?= $x ?>" y="<?= $y ?>" width="5" height="34"/><?php endif; ?>
        <?php if ($inside || $outsideFits): ?><text class="tl__name<?= $inside && $state === 'confirmed' ? ' tl__name--confirmed' : '' ?>" x="<?= $labelX ?>" y="<?= $y + 21.5 ?>"><?= e($bar['name']) ?></text><?php endif; ?>
      </a>
      <?php endforeach; ?>
      <?php if (!$stays): ?><text class="tl__empty" x="600" y="<?= $top + 20 ?>" text-anchor="middle">Nessuna notte richiesta nei prossimi 30 giorni</text><?php endif; ?>
    </svg>
  </div>
  <p class="legend"><span class="legend__item"><span class="legend__key legend__key--requested"></span> Richiesta</span> <span class="legend__item"><span class="legend__key legend__key--confirmed"></span> Confermata</span> <span class="legend__item"><span class="legend__key legend__key--arrival"></span> Giorno di arrivo</span></p>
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
      <?php
      $w = count($series) * 80; $last = count($series) - 1; $pts = [];
      foreach ($series as $i => $bar) { $pts[] = [$i * 80 + 40, 150 - (int) round(112 * $bar['value'] / $max)]; }
      $path = 'M' . implode('L', array_map(static fn (array $p): string => $p[0] . ' ' . $p[1], $pts));
      ?>
      <svg class="chart" viewBox="0 0 <?= $w ?> 200" role="img" aria-labelledby="chart-title">
        <defs><linearGradient id="fade" x1="0" y1="0" x2="0" y2="1"><stop class="chart__fade-a" offset="0"/><stop class="chart__fade-b" offset="1"/></linearGradient></defs>
        <?php foreach ([38, 75, 112] as $y): ?><line class="chart__grid" x1="0" y1="<?= $y ?>.5" x2="<?= $w ?>" y2="<?= $y ?>.5"/><?php endforeach; ?>
        <line class="chart__axis" x1="0" y1="150.5" x2="<?= $w ?>" y2="150.5"/>
        <path class="chart__area" fill="url(#fade)" d="<?= $path ?>L<?= $pts[$last][0] ?> 150L<?= $pts[0][0] ?> 150Z"/>
        <path class="chart__line" pathLength="1" d="<?= $path ?>"/>
        <?php foreach ($series as $i => $bar): [$x, $y] = $pts[$i]; ?>
        <circle class="chart__dot<?= $i === $last ? ' chart__dot--now' : '' ?>" cx="<?= $x ?>" cy="<?= $y ?>" r="<?= $i === $last ? 5 : 3.5 ?>"/>
        <?php if ($bar['value'] > 0): ?><text class="chart__value" x="<?= $x ?>" y="<?= $y - 12 ?>" text-anchor="middle"><?= $bar['value'] ?></text><?php endif; ?>
        <text class="chart__label<?= $i === $last ? ' chart__label--now' : '' ?>" x="<?= $x ?>" y="174" text-anchor="middle"><?= e($bar['label']) ?></text>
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
