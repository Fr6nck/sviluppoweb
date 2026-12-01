<?php
/**
 * Pannello del locale — Prenotazioni in blocco: segna o toglie pranzi e cene a più ospiti insieme,
 * per un periodo e per i giorni della settimana scelti (una squadra per tre settimane, una società che lascia il cantiere).
 */
declare(strict_types=1);

require dirname(__DIR__) . '/app/platform/core.php';
require __DIR__ . '/_parts.php';
pf_boot('staff', '../');
$me = staff_require('conferma');
$v = $me['venue'];
$vid = (int) $v['id'];
$meals = array_values(array_intersect(array_keys(PF_MEALS), (array) $v['settings']['meals']));
$withCompany = feature('societa', $v);

// Chi: ospiti confermati di una società (o tutti), con una ricerca per restringere.
$fCompany = $withCompany ? get_param('s', is_post() ? post('s') : '') : '';
$qStr = clean_text(get_param('q', is_post() ? post('q') : ''), 80);
$where = ['g.venue_id = ?', "g.status = 'confermato'"];
$args = [$vid];
if ($fCompany === '0') {
    $where[] = 'g.company_id IS NULL';
} elseif ($fCompany !== '' && ctype_digit($fCompany)) {
    $where[] = 'g.company_id = ?';
    $args[] = (int) $fCompany;
}
if ($qStr !== '') {
    $like = '%' . str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $qStr) . '%';
    $where[] = "(CONCAT(g.first_name, ' ', g.last_name) LIKE ? OR CONCAT(g.last_name, ' ', g.first_name) LIKE ?)";
    array_push($args, $like, $like);
}
$guests = q(
    'SELECT g.*, c.name AS company FROM ' . t('guests') . ' g LEFT JOIN ' . t('companies') . ' c ON c.id = g.company_id
     WHERE ' . implode(' AND ', $where) . ' ORDER BY g.last_name, g.first_name LIMIT 201',
    $args
)->fetchAll();
$tooMany = count($guests) > 200;
$guests = array_slice($guests, 0, 200);
$back = 'prenota.php?' . http_build_query(array_filter(['s' => $fCompany, 'q' => $qStr], static fn ($x) => $x !== ''));

if (is_post()) {
    pf_csrf_check();
    $picked = array_map('intval', is_array($_POST['g'] ?? null) ? $_POST['g'] : []);
    $chosen = array_values(array_filter($guests, static fn ($g) => in_array((int) $g['id'], $picked, true)));
    $from = post('dal');
    $to = post('al');
    $weekdays = array_values(array_intersect(range(1, 7), array_map('intval', is_array($_POST['giorni'] ?? null) ? $_POST['giorni'] : [])));
    $which = array_values(array_intersect($meals, is_array($_POST['pasti'] ?? null) ? array_map('strval', $_POST['pasti']) : []));
    $on = post('azione') !== 'togli';
    $span = valid_day($from) && valid_day($to) ? (int) round((strtotime($to) - strtotime($from)) / 86400) + 1 : 0;
    if (!$chosen) {
        pf_flash('error', 'Scegli almeno un ospite.');
    } elseif (!valid_day($from) || !valid_day($to) || $to < $from) {
        pf_flash('error', 'Controlla le date: la fine non può venire prima dell\'inizio.');
    } elseif ($from < today()) {
        pf_flash('error', 'Si parte da oggi in poi. Per correggere i giorni passati apri la scheda dell\'ospite, parte «Storico».');
    } elseif ($span > 93) {
        pf_flash('error', 'Al massimo tre mesi per volta.');
    } elseif (!$weekdays || !$which) {
        pf_flash('error', 'Scegli almeno un giorno della settimana e un pasto.');
    } elseif (count($chosen) * $span * count($which) > 8000) {
        pf_flash('error', 'Sono troppi pasti in una volta: dividi per società o per periodo.');
    } else {
        $r = bookings_bulk($v, $chosen, $from, $to, $weekdays, $which, $on);
        pf_event($vid, $on ? 'pasti_segnati_in_blocco' : 'pasti_tolti_in_blocco', count($chosen) . ' ospiti · ' . range_short($from, $to) . ' · ' . $r['done'] . ' pasti');
        $n = static fn (int $k, string $one, string $many): string => $k === 1 ? $one : $k . ' ' . $many;
        $msg = $on
            ? ($r['done'] ? $n($r['done'], 'Un pasto segnato', 'pasti segnati') : 'Nessun pasto nuovo da segnare') . ' per ' . $n(count($chosen), 'un ospite', 'ospiti') . '.'
            : ($r['done'] ? $n($r['done'], 'Un pasto tolto', 'pasti tolti') : 'Nessun pasto da togliere') . ' a ' . $n(count($chosen), 'un ospite', 'ospiti') . '.';
        $msg .= ($r['same'] ? ' ' . $n($r['same'], 'Uno era già così', 'erano già così') . '.' : '')
            . ($r['closed'] ? ' Saltati i giorni di chiusura.' : '');
        pf_flash('ok', $msg . ($on ? ' Valgono anche dopo l\'orario limite e non vengono disdetti se l\'ospite non risponde.' : ''));
        if ($r['full']) {
            $list = array_map(static fn ($k) => PF_MEALS[explode('|', $k)[1]] . ' ' . day_it(explode('|', $k)[0], 'short'), array_slice($r['full'], 0, 6));
            pf_flash('warn', 'Oltre i posti massimi: ' . implode(', ', $list) . (count($r['full']) > 6 ? ' e altri ' . (count($r['full']) - 6) : '') . '.');
        }
    }
    redirect($back);
}

$companies = $withCompany ? companies_all($vid) : [];
ui_staff_start('Prenota *in blocco*', 'ospiti.php', [
    'back' => 'ospiti.php', 'back_label' => 'Ospiti',
    'lead' => 'Pranzi e cene per più ospiti insieme: una squadra per qualche settimana, oppure una società che finisce il lavoro.',
]);

echo '<form method="get" action="prenota.php" class="row filters" role="search">';
if ($withCompany) {
    echo '<label class="sr-only" for="s">Società</label><select class="grow" id="s" name="s" data-autosubmit><option value="">Tutte le società</option>'
        . '<option value="0"' . ($fCompany === '0' ? ' selected' : '') . '>Senza società</option>';
    foreach ($companies as $c) {
        echo '<option value="' . (int) $c['id'] . '"' . ($fCompany === (string) $c['id'] ? ' selected' : '') . '>' . e((string) $c['name']) . ' (' . (int) $c['guests'] . ')</option>';
    }
    echo '</select>';
}
echo '<label class="sr-only" for="q">Cerca per nome</label><input class="grow" type="search" id="q" name="q" value="' . e($qStr) . '" placeholder="Cerca per nome">'
    . '<button type="submit" class="btn btn-line">' . icon('search', 18) . 'Cerca</button></form>';

if (!$guests) {
    echo '<section class="card">' . ui_empty('Nessun ospite confermato con questi filtri.', 'users') . '</section>';
    ui_shell_end();
    exit;
}

$d1 = today();
$d2 = day_add($d1, 13);
echo '<form method="post" action="prenota.php" class="grid-2" data-once>' . csrf_field()
    . '<input type="hidden" name="s" value="' . e($fCompany) . '"><input type="hidden" name="q" value="' . e($qStr) . '">'
    . '<section class="card"><div class="card-head"><h2>Chi</h2><p>' . count($guests) . (count($guests) === 1 ? ' ospite' : ' ospiti') . ($tooMany ? ' (i primi 200: restringi con la ricerca)' : '') . '</p></div>'
    . '<div class="row"><button type="button" class="btn btn-small btn-line" data-tick="g[]" data-to="1">Tutti</button><button type="button" class="btn btn-small btn-line" data-tick="g[]" data-to="0">Nessuno</button></div>'
    . '<div class="pick-list">';
foreach ($guests as $g) {
    echo '<label class="check"><input type="checkbox" name="g[]" value="' . (int) $g['id'] . '" checked><span>' . e(guest_name($g))
        . ((string) ($g['company'] ?? '') !== '' && $fCompany === '' ? ' <span class="muted small">· ' . e((string) $g['company']) . '</span>' : '') . '</span></label>';
}
echo '</div></section>'
    . '<aside class="stack"><section class="card card-cream"><div class="card-head"><h2>Quando</h2></div><div class="form">'
    . '<div class="form-grid">' . ui_field('dal', 'Dal', $d1, ['type' => 'date', 'required' => true, 'attrs' => 'min="' . today() . '"'])
    . ui_field('al', 'Al (compreso)', $d2, ['type' => 'date', 'required' => true, 'attrs' => 'min="' . today() . '"']) . '</div>'
    . '<div class="field"><span class="label">Giorni della settimana</span>' . ui_chips('giorni[]', array_map('ucfirst', PF_DAYS), ['1', '2', '3', '4', '5']) . '</div>'
    . '<div class="field"><span class="label">Pasti</span>' . ui_chips('pasti[]', array_intersect_key(PF_MEALS, array_flip($meals)), $meals) . '</div>'
    . ui_chips('azione', ['segna' => 'Segna i pasti', 'togli' => 'Togli i pasti'], ['segna'], 'radio')
    . '<p class="hint">Si salta da solo ogni giorno di chiusura. I pasti segnati da qui valgono anche dopo l\'orario limite; gli ospiti possono comunque scegliere i piatti quando esce il menù.</p>'
    . '<div><button type="submit" class="btn btn-dark btn-block">Applica</button></div></div></section></aside></form>';
ui_shell_end();
