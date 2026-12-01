<?php
/**
 * Area ospiti — Pasti passati: mese per mese, con lo stato di ogni pasto e, se il locale lo permette, il totale.
 *   storico.php?m=AAAA-MM
 */
declare(strict_types=1);

require dirname(__DIR__) . '/app/platform/core.php';
pf_boot('guest', '../');
require __DIR__ . '/_comuni.php';

$me = guest_require();
$venue = $me['venue'];
$id = (int) $me['id'];
$first = substr((string) $me['created_at'], 0, 7);
$ym = preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', get_param('m')) ? get_param('m') : date('Y-m');
$ym = max($first, min($ym, date('Y-m')));
$from = $ym . '-01';
$to = min(date('Y-m-t', (int) strtotime($from)), today());
$money = !empty($venue['settings']['guest_totals']) && (string) $venue['settings']['price_mode'] !== 'nessuno';
$hotel = feature('hotel', $venue);

$rows = q('SELECT * FROM ' . t('bookings') . ' WHERE guest_id = ? AND venue_id = ? AND day BETWEEN ? AND ? ORDER BY day DESC, meal', [$id, $venue['id'], $from, $to])->fetchAll();
$eaten = array_values(array_filter($rows, 'booking_active'));
$total = array_sum(array_map(static fn ($b) => (float) ($b['amount'] ?? 0), $eaten));
$noPrice = count(array_filter($eaten, static fn ($b) => $b['amount'] === null));
$nights = $hotel ? (int) q_value('SELECT COUNT(*) FROM ' . t('nights') . " WHERE guest_id = ? AND venue_id = ? AND day BETWEEN ? AND ? AND status = 'confermata'", [$id, $venue['id'], $from, $to]) : 0;

$prev = date('Y-m', (int) strtotime($from . ' -1 month'));
$next = date('Y-m', (int) strtotime($from . ' +1 month'));
ui_guest_start('Pasti *passati*', 'profilo.php', ['back' => 'profilo.php', 'back_label' => 'Profilo', 'lead' => e(ucfirst(month_it($ym)))]);

echo '<nav class="g-week-head g-month" aria-label="Mese">'
    . ($ym > $first ? '<a class="round" href="storico.php?m=' . $prev . '" aria-label="Mese precedente">' . icon('chev-left', 18) . '</a>' : '<span class="round-gap"></span>')
    . '<span class="g-week-label">' . e(ucfirst(month_it($ym))) . '</span>'
    . ($ym < date('Y-m') ? '<a class="round" href="storico.php?m=' . $next . '" aria-label="Mese successivo">' . icon('chev-right', 18) . '</a>' : '<span class="round-gap"></span>') . '</nav>';

echo '<div class="kpis kpis-' . ($money ? ($hotel ? '3' : '2') : ($hotel ? '2' : '1')) . '">' . ui_kpi('Pasti', count($eaten), $ym === date('Y-m') ? 'fino a oggi' : 'nel mese')
    . ($hotel ? ui_kpi('Notti', $nights, 'confermate') : '')
    . ($money ? ui_kpi('Totale', g_price($total), $noPrice ? ($noPrice === 1 ? '1 pasto senza importo' : $noPrice . ' pasti senza importo') : 'come da listino', 'zaff') : '') . '</div>';

echo '<section class="card stack-s">';
if (!$rows) {
    echo ui_empty('In questo mese non hai pasti.', 'utensils');
} else {
    echo '<div class="list-line">';
    foreach ($rows as $b) {
        $on = booking_active($b);
        $choice = choices_text(choices_decode((string) $b['choices']));
        $state = ['confermato' => ['Consumato', 'ok'], 'prenotato' => ['Prenotato', 'ok'], 'disdetto' => ['Disdetto', 'soft'], 'scaduto' => ['Senza risposta', 'soft']][$b['status']] ?? ['', ''];
        echo '<div class="row-between' . ($on ? '' : ' muted') . '"><span><strong>' . e(day_it((string) $b['day'], 'short') . ' · ' . PF_MEALS[$b['meal']]) . '</strong>'
            . ($choice !== '' ? '<span class="sub small">' . e($choice) . '</span>' : '') . '</span>'
            . '<span class="tags">' . ui_tag($state[0], $state[1]) . ($money && $on && $b['amount'] !== null ? '<strong class="nowrap">' . e(g_price((float) $b['amount'])) . '</strong>' : '') . '</span></div>';
    }
    echo '</div>';
}
echo '</section>';
if ($money) {
    echo '<p class="small muted g-center">Gli importi vengono dal menù scelto. Il conto lo fa il locale' . (feature('societa', $venue) && $me['company_id'] ? ', di solito alla tua società' : '') . '.</p>';
}
ui_guest_end();
