<?php
/**
 * Pannello del locale — Settimana dei menù: i pasti di sette giorni in una tabella,
 * la copia di un menù su più giorni e la pubblicazione di tutte le bozze insieme.
 */
declare(strict_types=1);

require dirname(__DIR__) . '/app/platform/core.php';
require __DIR__ . '/_parts.php';
pf_boot('staff', '../');
$me = staff_require('menu');
$v = $me['venue'];
$vid = (int) $v['id'];
$meals = array_values(array_intersect(array_keys(PF_MEALS), (array) $v['settings']['meals']));
$w = valid_day(is_post() ? post('w') : get_param('w')) ? week_monday(is_post() ? post('w') : get_param('w')) : week_monday(today());
$days = [];
for ($i = 0; $i < 7; $i++) {
    $days[] = day_add($w, $i);
}
$self = 'settimana.php?w=' . $w;

if (is_post()) {
    pf_csrf_check();
    if (post('azione') === 'copia') {
        $src = q_one('SELECT * FROM ' . t('menus') . ' WHERE id = ? AND venue_id = ?', [(int) post('da'), $vid]);
        $targets = is_array($_POST['su'] ?? null) ? array_map('strval', $_POST['su']) : [];
        $done = [];
        $skipped = 0;
        if (!$src) {
            pf_flash('error', 'Scegli il menù da copiare.');
            redirect($self);
        }
        $srcD = menu_decode($src);
        foreach ($targets as $tg) {
            [$d, $m] = array_pad(explode('|', $tg), 2, '');
            if (!in_array($d, $days, true) || !in_array($m, $meals, true) || $d < today() || ($d === (string) $src['day'] && $m === (string) $src['meal'])) {
                continue;
            }
            $cur = menu_get($vid, $d, $m, true);
            if ($cur && $cur['status'] !== 'bozza') {
                $skipped++;       // un menù già uscito non si sovrascrive da qui
                continue;
            }
            menu_save($v, $d, $m, ['mode' => (string) $src['mode'], 'cutoff' => null, 'show_prices' => (bool) $src['show_prices'], 'note' => (string) $src['note'], 'data' => $srcD['data'], 'photo' => '']);
            $done[] = PF_MEALS[$m] . ' ' . day_it($d, 'short');
        }
        if ($done) {
            pf_event($vid, 'menu_copiato', PF_MEALS[$src['meal']] . ' ' . $src['day'] . ' → ' . implode(', ', $done));
        }
        pf_flash($done ? 'ok' : 'info', ($done ? 'Copiato come bozza su: ' . implode(', ', $done) . '. Controlla e pubblica.' : 'Nessun pasto scelto da riempire.')
            . ($skipped ? ' ' . ($skipped === 1 ? 'Un pasto era già pubblicato' : $skipped . ' pasti erano già pubblicati') . ' e non è stato toccato.' : ''));
        redirect($self);
    }
    if (post('azione') === 'pubblica') {
        $ok = [];
        $no = [];
        $warned = 0;
        foreach ($days as $d) {
            foreach ($meals as $m) {
                $menu = menu_get($vid, $d, $m, true);
                if (!$menu || $menu['status'] !== 'bozza' || $d < today()) {
                    continue;
                }
                if ($why = menu_publish_problem($v, $menu)) {
                    $no[] = PF_MEALS[$m] . ' ' . day_it($d, 'short') . ' (' . $why . ')';
                    continue;
                }
                $warned += menu_publish($v, $d, $m);
                $ok[] = PF_MEALS[$m] . ' ' . day_it($d, 'short');
            }
        }
        if ($ok) {
            pf_event($vid, 'menu_pubblicato', implode(', ', $ok));
            pf_flash('ok', 'Pubblicati: ' . implode(', ', $ok) . '.' . ($warned ? ' ' . ($warned === 1 ? 'Un ospite avvisato.' : $warned . ' avvisi agli ospiti.') : ''));
        }
        if ($no) {
            pf_flash('warn', 'Non pubblicati: ' . implode(', ', $no) . '.');
        }
        if (!$ok && !$no) {
            pf_flash('info', 'Non ci sono bozze da pubblicare in questa settimana.');
        }
        redirect($self);
    }
    redirect($self);
}

/* ---------- Dati della settimana ---------- */
$menus = [];
foreach (q('SELECT * FROM ' . t('menus') . ' WHERE venue_id = ? AND day BETWEEN ? AND ?', [$vid, $days[0], $days[6]])->fetchAll() as $m) {
    $menus[$m['day'] . '|' . $m['meal']] = menu_decode($m);
}
$counts = [];
foreach (q('SELECT day, meal, COUNT(*) AS n FROM ' . t('bookings') . " WHERE venue_id = ? AND day BETWEEN ? AND ? AND status IN ('prenotato', 'confermato') GROUP BY day, meal", [$vid, $days[0], $days[6]])->fetchAll() as $r) {
    $counts[$r['day'] . '|' . $r['meal']] = (int) $r['n'];
}
$drafts = count(array_filter($menus, static fn ($m) => $m['status'] === 'bozza' && $m['day'] >= today()));

$label = day_it($days[0], 'short') . ' – ' . day_it($days[6], 'short');
ui_staff_start('La *settimana*', 'menu.php', [
    'eyebrow' => 'Menù e pasti', 'back' => 'menu.php', 'back_label' => 'Menù del giorno',
    'actions' => $drafts ? ui_post_btn('settimana.php', ['azione' => 'pubblica', 'w' => $w], icon('check', 18) . 'Pubblica le bozze (' . $drafts . ')', 'btn btn-dark',
        'Pubblicare tutte le bozze di questa settimana? Gli ospiti che hanno prenotato quei pasti vengono avvisati.') : '',
]);
echo '<div class="row-between"><div class="row"><a class="round" href="settimana.php?w=' . day_add($w, -7) . '" aria-label="Settimana precedente">' . icon('chev-left', 18) . '</a>'
    . '<strong class="week-label">' . e($label) . '</strong><a class="round" href="settimana.php?w=' . day_add($w, 7) . '" aria-label="Settimana successiva">' . icon('chev-right', 18) . '</a>'
    . ($w !== week_monday(today()) ? '<a class="btn btn-small btn-line" href="settimana.php">Questa settimana</a>' : '') . '</div></div>';

$tags = ['nuovo' => ['Da fare', ''], 'bozza' => ['Bozza', 'zaff'], 'pubblicato' => ['Pubblicato', 'ok'], 'chiuso' => ['Chiuso', 'soft']];
echo '<section class="card"><div class="table-wrap"><table class="table stack-sm week-table"><thead><tr><th>Giorno</th>';
foreach ($meals as $m) {
    echo '<th>' . PF_MEALS[$m] . '</th>';
}
echo '</tr></thead><tbody>';
foreach ($days as $d) {
    echo '<tr' . ($d === today() ? ' class="row-mark"' : '') . '><td data-th="Giorno"><strong>' . e(day_it($d, 'short')) . '</strong>' . ($d === today() ? ' <span class="muted small">oggi</span>' : '') . '</td>';
    foreach ($meals as $m) {
        $k = $d . '|' . $m;
        $menu = $menus[$k] ?? null;
        echo '<td data-th="' . PF_MEALS[$m] . '">';
        if (!meal_served($v, $d, $m)) {
            echo '<span class="muted">Chiuso</span></td>';
            continue;
        }
        $st = (string) ($menu['status'] ?? 'nuovo');
        $what = '';
        if ($menu && $menu['mode'] === 'foto') {
            $what = 'Menù in foto';
        } elseif ($menu) {
            $c = $menu['data']['courses'];
            $what = implode(' · ', array_filter([count($c['primo']) ? count($c['primo']) . ' primi' : '', count($c['secondo']) ? count($c['secondo']) . ' secondi' : '', count($c['contorno']) ? count($c['contorno']) . ' contorni' : ''])) ?: 'Nessun piatto';
        }
        echo '<a class="week-cell" href="menu.php?g=' . $d . '&amp;p=' . $m . '">' . ui_tag($tags[$st][0], $tags[$st][1]) . ($what !== '' ? '<span class="small">' . e($what) . '</span>' : '')
            . '<span class="small muted">' . (($counts[$k] ?? 0) === 1 ? '1 prenotato' : (int) ($counts[$k] ?? 0) . ' prenotati') . '</span></a></td>';
    }
    echo '</tr>';
}
echo '</tbody></table></div></section>';

/* ---------- Copia un menù su altri giorni ---------- */
$sources = q('SELECT id, day, meal, mode, data FROM ' . t('menus') . ' WHERE venue_id = ? AND day BETWEEN ? AND ? ORDER BY day DESC, meal LIMIT 60', [$vid, day_add($w, -28), $days[6]])->fetchAll();
$opts = [];
foreach ($sources as $m) {
    $dd = json_decode((string) $m['data'], true);
    $n = array_sum(array_map(static fn ($x) => count((array) $x), (array) ($dd['courses'] ?? [])));
    if ($m['mode'] === 'scelta' && $n > 0) {
        $opts[(string) $m['id']] = PF_MEALS[$m['meal']] . ' di ' . day_it((string) $m['day'], 'short') . ' · ' . ($n === 1 ? '1 piatto' : $n . ' piatti');
    }
}
$free = [];
foreach ($days as $d) {
    foreach ($meals as $m) {
        $st = (string) ($menus[$d . '|' . $m]['status'] ?? 'nuovo');
        if ($d >= today() && meal_served($v, $d, $m) && in_array($st, ['nuovo', 'bozza'], true)) {
            $free[$d . '|' . $m] = PF_MEALS[$m] . ' ' . day_it($d, 'short') . ($st === 'bozza' ? ' (bozza)' : '');
        }
    }
}
echo '<section class="card card-cream"><div class="card-head"><h2>Copia un menù su più giorni</h2><p>Diventano bozze da controllare e pubblicare</p></div>';
if (!$opts) {
    echo '<p class="muted small">Non ci sono ancora menù a scelta da copiare nelle ultime settimane.</p>';
} elseif (!$free) {
    echo '<p class="muted small">In questa settimana non ci sono pasti da riempire: sono tutti già pubblicati, chiusi o passati.</p>';
} else {
    echo '<form method="post" action="settimana.php" class="form">' . csrf_field() . '<input type="hidden" name="azione" value="copia"><input type="hidden" name="w" value="' . $w . '">'
        . ui_field('da', 'Menù da copiare', '', ['type' => 'select', 'options' => $opts])
        . '<div class="field"><span class="label">Su quali pasti</span>' . ui_chips('su[]', $free, []) . '</div>'
        . '<p class="hint">Le bozze già scritte vengono sostituite; i menù già pubblicati non si toccano.</p>'
        . '<div><button type="submit" class="btn btn-dark">' . icon('copy', 18) . 'Copia</button></div></form>';
}
echo '</section>';
ui_shell_end();
