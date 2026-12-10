<?php
/** Pannello del locale — Cucina: piatti da preparare e presenti, pasto per pasto. Pensata per telefono e tablet. */
declare(strict_types=1);

require dirname(__DIR__) . '/app/platform/core.php';
require __DIR__ . '/_parts.php';
pf_boot('staff', '../');
$me = staff_require('presenti');
$v = $me['venue'];
$vid = (int) $v['id'];
$day = is_post() && valid_day(post('g')) ? post('g') : ui_day_param();
$meal = is_post() && isset(PF_MEALS[post('p')]) ? post('p') : ui_meal_param($v);
$self = 'cucina.php?g=' . $day . '&p=' . $meal;
$canExtra = can('conferma', $me);

if (is_post()) {
    pf_csrf_check();
    if (!$canExtra) {
        pf_flash('error', 'Il tuo ruolo non può aggiungere coperti.');
    } elseif (post('azione') === 'extra_aggiungi') {
        $qty = (int) post('qty');
        // L'importo lo scrive solo chi vede prezzi e riepiloghi; per gli altri vale quello del listino.
        $amount = can('prezzi', $me) ? (trim(post('amount')) === '' ? null : to_number(post('amount'))) : extra_default_amount($v, $day, $meal);
        if ($qty < 1 || $qty > 500) {
            pf_flash('error', 'Indica quanti coperti, da 1 a 500.');
        } else {
            extra_add($v, $day, $meal, $qty, post('label'), post('company') !== '' ? (int) post('company') : null, $amount, (int) $me['id']);
            pf_event($vid, 'coperti_aggiunti', PF_MEALS[$meal] . ' ' . $day . ': ' . $qty . (post('label') !== '' ? ' · ' . clean_text(post('label'), 120) : ''));
            pf_flash('ok', ($qty === 1 ? 'Un coperto aggiunto' : $qty . ' coperti aggiunti') . ': contano in cucina e nel riepilogo del mese.');
        }
    } elseif (post('azione') === 'extra_togli') {
        $x = q_one('SELECT * FROM ' . t('extras') . ' WHERE id = ? AND venue_id = ?', [(int) post('id'), $vid]);
        if ($x) {
            q('DELETE FROM ' . t('extras') . ' WHERE id = ?', [$x['id']]);
            pf_event($vid, 'coperti_tolti', PF_MEALS[$x['meal']] . ' ' . $x['day'] . ': ' . $x['qty'] . ((string) $x['label'] !== '' ? ' · ' . $x['label'] : ''));
            pf_flash('ok', 'Coperti tolti.');
        }
    }
    redirect($self . '#esterni');
}
$menu = menu_get($vid, $day, $meal);
$k = kitchen_data($v, $day, $meal);
$c = $k['count'];
$stats = day_stats($v, $day);
$showNotes = can('note', $me);

$actions = can('stampe', $me) ? '<a class="btn btn-line" href="stampa.php?tipo=cucina&amp;g=' . $day . '" target="_blank" rel="noopener">' . icon('printer', 18) . 'Stampa il foglio</a>' : '';
ui_staff_start('In cucina, *' . day_it($day, 'rel') . '*', 'cucina.php', ['eyebrow' => 'Cucina', 'actions' => $actions, 'narrow' => true]);
// Il tablet in cucina resta acceso: i numeri si aggiornano da soli ogni minuto.
echo '<span data-autorefresh="60" hidden></span>';

echo '<div class="row-between">' . ui_day_nav($day, 'cucina.php?p=' . $meal . '&g=');
$tabs = [];
foreach ((array) $v['settings']['meals'] as $m) {
    $tabs[] = ['cucina.php?g=' . $day . '&p=' . $m, PF_MEALS[$m], $m === $meal, $stats[$m]['ok'] + $stats[$m]['wait']];
}
echo ui_seg($tabs, 'Pasto') . '</div>';

$mealWord = $meal === 'pranzo' ? 'del pranzo' : 'della cena';
$status = (string) ($menu['status'] ?? 'nuovo');
echo '<p class="status-line' . ($status === 'pubblicato' ? ' live' : '') . '">' . match ($status) {
    'pubblicato' => icon('check', 18) . '<span>Menù pubblicato: le risposte arrivano fino alle <strong>' . cutoff_hm($v, $day, $meal, $menu) . '</strong>.</span>',
    'chiuso' => icon('clock', 18) . '<span>Risposte chiuse: questi sono i numeri definitivi.</span>',
    default => icon('info', 18) . '<span>Menù ' . $mealWord . ' non ancora pubblicato: per ora vedi chi ha prenotato.</span>',
} . '</p>';

if (can('menu', $me) && feature('foto', $v) && in_array($status, ['nuovo', 'bozza'], true) && $day >= today()) {
    echo '<form method="post" action="menu.php" enctype="multipart/form-data" class="card card-cream stack-s">' . csrf_field()
        . '<input type="hidden" name="g" value="' . $day . '"><input type="hidden" name="p" value="' . $meal . '"><input type="hidden" name="azione" value="foto_rapida">'
        . '<label class="btn btn-dark btn-big btn-block" for="foto-rapida">' . icon('camera', 22) . 'Fotografa il menù ' . $mealWord . '</label>'
        . '<input class="sr-only" type="file" id="foto-rapida" name="foto" accept="image/jpeg,image/png,image/webp" capture="environment" data-autosubmit>'
        . '<p class="small muted">Scatti la foto e il menù è pubblicato. Per i piatti a scelta usa <a href="menu.php?g=' . $day . '&amp;p=' . $meal . '">Menù e pasti</a>.</p></form>';
}

$live = !in_array($status, ['nuovo', 'bozza'], true);
echo '<div class="kpis kpis-3">' . ui_kpi($live ? 'Coperti' : 'Prenotati', $c['total'],
    $live ? ($c['waiting'] ? $c['confirmed'] . ' confermati · ' . $c['waiting'] . ' senza risposta' : 'tutti confermati') : '', 'navy')
    . ui_kpi('Con diete', $showNotes ? $c['diets'] : '—', '') . ui_kpi('Varianti', $c['variants'], '', $c['variants'] ? 'zaff' : '') . '</div>';

// Posti massimi: quanti ne restano, o di quanto la reception li ha superati.
if (($cap = meal_capacity($v, $meal)) > 0) {
    $taken = meal_taken($vid, $day, $meal);
    echo '<p class="co-note" id="posti">' . icon($taken > $cap ? 'alert' : 'users', 16)
        . ($taken > $cap ? '<strong>Oltre i posti massimi: ' . $taken . ' coperti su ' . $cap . '.</strong>'
            : ($taken === $cap ? 'Posti esauriti: ' . $taken . ' su ' . $cap . '. Gli ospiti non possono più prenotare.' : $taken . ' coperti su ' . $cap . ' posti: ' . ($cap - $taken === 1 ? 'ne resta 1.' : 'ne restano ' . ($cap - $taken) . '.')))
        . '</p>';
}

/*
 * Note degli ospiti nel resoconto: diete ed esigenze scritte dall'ospite, nota della reception, variante.
 * Stanno sotto il piatto che la persona ha scelto; chi non ha piatti scelti finisce in «Altre note».
 * Diete e note solo a chi ha il permesso di vederle (come sul foglio stampato); le varianti a tutti.
 */
$noteBits = static function (array $p) use ($showNotes): string {
    $bits = [];
    if ($showNotes) {
        foreach ($p['diets'] as $d) {
            $bits[] = '<b>' . e((string) $d) . '</b>';
        }
        if ($p['needs'] !== '') {
            $bits[] = e($p['needs']);
        }
        if ($p['knote'] !== '') {
            $bits[] = '<i>Nota: ' . e($p['knote']) . '</i>';
        }
    }
    if ($p['variant'] !== '' && $p['variant_status'] !== 'rifiutata') {
        $bits[] = '<span class="kn-var">Variante' . ($p['variant_status'] === 'attesa' ? ' da approvare' : '') . ': ' . e($p['variant']) . '</span>';
    }
    return implode(' · ', $bits);
};
$noted = [];       // persone con qualcosa da dire alla cucina
foreach ($k['groups'] as $g) {
    foreach ($g['people'] as $p) {
        if (($html = $noteBits($p)) !== '') {
            $noted[] = $p + ['note_html' => $html];
        }
    }
}
$noteItem = static fn (array $p, bool $withChoice = false): string => '<li><span class="kn-name">' . e($p['name']) . ':</span> '
    . ($withChoice && $p['choice'] !== '' ? '<span class="kn-choice">' . e($p['choice']) . '</span> · ' : '') . $p['note_html'] . '</li>';
if ($k['totals']) {
    echo '<section class="card" id="piatti"><div class="card-head"><h2>Piatti da preparare</h2>' . ($noted ? '<p>' . (count($noted) === 1 ? '1 persona con note' : count($noted) . ' persone con note') . '</p>' : '') . '</div><div class="totals">';
    foreach ($k['totals'] as $section => $items) {
        echo '<div><h3>' . e($section) . '</h3>';
        foreach ($items as $name => $n) {
            $who = array_filter($noted, static fn ($p) => ($p['dishes'][$section] ?? null) === (string) $name);
            echo '<div class="total-row"><span>' . e((string) $name) . '</span><strong>' . (int) $n . '</strong></div>'
                . ($who ? '<ul class="dish-notes">' . implode('', array_map(static fn ($p) => $noteItem($p), $who)) . '</ul>' : '');
        }
        echo '</div>';
    }
    echo '</div>';
    $rest = array_filter($noted, static fn ($p) => !$p['dishes']);
    if ($rest) {
        echo '<div class="kn-rest"><h3>Altre note</h3><ul class="dish-notes">' . implode('', array_map(static fn ($p) => $noteItem($p), $rest)) . '</ul></div>';
    }
    echo '</section>';
} elseif ($noted) {
    // Menù non ancora pubblicato o in foto: nessun piatto da contare, ma le note servono lo stesso.
    echo '<section class="card" id="piatti"><div class="card-head"><h2>Note per la cucina</h2><p>' . (count($noted) === 1 ? '1 persona' : count($noted) . ' persone') . '</p></div>'
        . '<ul class="dish-notes">' . implode('', array_map(static fn ($p) => $noteItem($p, true), $noted)) . '</ul></section>';
}
// I totali per piatto coprono solo chi ha scelto: il resto dei coperti va detto, altrimenti i conti non tornano.
$missing = (string) ($menu['mode'] ?? 'scelta') === 'scelta' && $live ? $c['nochoice'] + $c['waiting'] + $c['extra'] : 0;
if ($missing > 0) {
    $why = array_filter([$c['nochoice'] ? $c['nochoice'] . ($c['nochoice'] === 1 ? ' segnato' : ' segnati') . ' dalla reception' : '', $c['extra'] ? $c['extra'] . ' senza registrazione' : '']);
    echo '<p class="co-note" id="senza-piatti">' . icon('info', 16) . ($missing === 1 ? '1 coperto è' : $missing . ' coperti sono') . ' senza piatti scelti'
        . ($why ? ' (' . implode(', ', $why) . ')' : '')
        . ($k['totals'] ? ': non ' . ($missing === 1 ? 'è' : 'sono') . ' nei totali per piatto.' : '.') . '</p>';
}

/* ---------- Coperti senza registrazione ---------- */
if ($k['extras'] || $canExtra) {
    echo '<section class="card card-cream" id="esterni"><div class="card-head"><h2>Senza registrazione</h2><p>' . ($c['extra'] ? ($c['extra'] === 1 ? '1 coperto' : $c['extra'] . ' coperti') : 'Visitatori, esterni, ospiti di un giorno') . '</p></div>';
    if ($k['extras']) {
        echo '<div class="list-line">';
        foreach ($k['extras'] as $x) {
            echo '<div class="row-between"><span><strong>' . (int) $x['qty'] . ' × ' . e((string) $x['label'] !== '' ? (string) $x['label'] : 'Coperti') . '</strong>'
                . ((string) ($x['company'] ?? '') !== '' ? ' <span class="muted small">· ' . e((string) $x['company']) . '</span>' : '')
                . ($x['amount'] !== null && can('prezzi', $me) ? ' <span class="muted small">· ' . e(euro((float) $x['amount'])) . ' a coperto</span>' : '') . '</span>'
                . ($canExtra ? ui_post_btn('cucina.php', ['azione' => 'extra_togli', 'id' => $x['id'], 'g' => $day, 'p' => $meal], 'Togli', 'btn btn-small btn-line', 'Togliere questi coperti?') : '') . '</div>';
        }
        echo '</div>';
    }
    if ($canExtra) {
        $cos = feature('societa', $v) ? companies_all($vid) : [];
        $opts = ['' => 'Nessuna'];
        foreach ($cos as $co) {
            $opts[(string) $co['id']] = (string) $co['name'];
        }
        $def = can('prezzi', $me) ? extra_default_amount($v, $day, $meal) : null;
        echo '<details' . (!$k['extras'] ? '' : '') . '><summary class="btn btn-small btn-line">' . icon('plus', 16) . 'Aggiungi coperti</summary>'
            . '<form method="post" action="cucina.php" class="form">' . csrf_field() . '<input type="hidden" name="azione" value="extra_aggiungi"><input type="hidden" name="g" value="' . $day . '"><input type="hidden" name="p" value="' . $meal . '">'
            . '<div class="form-grid">' . ui_field('qty', 'Quanti', '1', ['type' => 'number', 'required' => true, 'attrs' => 'min="1" max="500" inputmode="numeric"'])
            . ui_field('label', 'Chi sono', '', ['attrs' => 'maxlength="120"', 'placeholder' => 'Es. visitatori in cantiere'])
            . ($cos ? ui_field('company', 'Si fattura a', '', ['type' => 'select', 'options' => $opts]) : '')
            . (can('prezzi', $me) && (string) $v['settings']['price_mode'] !== 'nessuno' ? ui_field('amount', 'Importo a coperto', $def !== null ? number_format($def, 2, ',', '') : '', ['attrs' => 'inputmode="decimal"', 'placeholder' => 'Es. 12,50']) : '')
            . '</div><p class="hint">Contano nei coperti di cucina e nel riepilogo del mese, sotto la società scelta.</p><div><button type="submit" class="btn btn-dark">Aggiungi</button></div></form></details>';
    }
    echo '</section>';
}

if (!$k['groups'] && !$k['extras']) {
    echo '<section class="card">' . ui_empty('Nessuno ha prenotato questo pasto.', 'utensils') . '</section>';
}
$reqByBooking = [];
foreach (q('SELECT id, booking_id FROM ' . t('requests') . " WHERE venue_id = ? AND kind = 'variante' AND status = 'attesa' AND day = ? AND meal = ?", [$vid, $day, $meal])->fetchAll() as $r) {
    $reqByBooking[(int) $r['booking_id']] = (int) $r['id'];
}
// Con molti coperti l'elenco per persona diventa lunghissimo: ogni società si apre con un tocco.
// Restano aperte da sole quelle con una variante da approvare.
$fold = $c['total'] > 40;
foreach ($k['groups'] as $g) {
    $n = count($g['people']);
    $todo = count(array_filter($g['people'], static fn ($p) => $p['variant'] !== '' && $p['variant_status'] === 'attesa'));
    $special = count(array_filter($g['people'], static fn ($p) => $p['variant'] !== '' || ($showNotes && $p['tags'])));
    $sub = $n . ($n === 1 ? ' persona' : ' persone') . ($fold && $special ? ' · ' . $special . ' con diete, note o varianti' : '');
    echo $fold
        ? '<details class="card fold-card"' . ($todo ? ' open' : '') . '><summary class="card-head"><h2>' . e($g['company']) . '</h2><p>' . $sub . '</p></summary>'
        : '<section class="card"><div class="card-head"><h2>' . e($g['company']) . '</h2><p>' . $sub . '</p></div>';
    if ($g['note'] !== '') {
        echo '<p class="co-note">' . icon('info', 16) . 'Nota società: ' . e($g['note']) . '</p>';
    }
    echo '<div class="list-line">';
    foreach ($g['people'] as $p) {
        echo '<div class="person"><div class="person-top">' . ui_avatar($p['name'], 'avatar-sm') . '<span class="person-name">' . e($p['name']) . '</span>' . ($p['formula'] !== '' ? ui_tag($p['formula']) : '')
            . ($p['status'] === 'prenotato' && $live ? ui_tag($status === 'pubblicato' ? 'Non ha ancora risposto' : 'Senza risposta', 'zaff') : '')
            . ($p['nochoice'] && $live && (string) ($menu['mode'] ?? '') === 'scelta'
                ? (can('conferma', $me) ? '<a class="tag tag-soft" href="scelta.php?id=' . $p['guest_id'] . '&amp;g=' . $day . '&amp;p=' . $meal . '">Scegli i piatti</a>' : ui_tag('Senza piatti scelti', 'soft')) : '') . '</div>';
        if ($showNotes && $p['diets']) {
            echo '<div class="tags tags-sm">' . implode('', array_map(static fn ($d) => ui_tag((string) $d, 'diet'), $p['diets'])) . '</div>';
        }
        if ($showNotes && ($p['needs'] !== '' || $p['knote'] !== '')) {
            echo '<p class="person-note">' . ($p['needs'] !== '' ? e($p['needs']) : '') . ($p['needs'] !== '' && $p['knote'] !== '' ? ' · ' : '') . ($p['knote'] !== '' ? '<i>Nota: ' . e($p['knote']) . '</i>' : '') . '</p>';
        }
        if ($p['choice'] !== '') {
            echo '<p class="small muted">' . e($p['choice']) . '</p>';
        }
        if ($p['variant'] !== '') {
            echo '<div class="variant"><div><strong>Variante' . ($p['variant_status'] === 'attesa' ? ' richiesta' : ($p['variant_status'] === 'approvata' ? ' approvata' : ' rifiutata')) . ':</strong> ' . e($p['variant']) . '</div>';
            if ($p['variant_status'] === 'attesa' && can('richieste', $me) && isset($reqByBooking[$p['booking_id']])) {
                $back = 'cucina.php?g=' . $day . '&p=' . $meal;
                echo '<form method="post" action="richieste.php" class="row">' . csrf_field() . '<input type="hidden" name="id" value="' . $reqByBooking[$p['booking_id']] . '"><input type="hidden" name="back" value="' . e($back) . '">'
                    . '<button type="submit" name="esito" value="si" class="btn btn-small btn-dark">Approva</button><button type="submit" name="esito" value="no" class="btn btn-small btn-line">Rifiuta</button></form>';
            }
            echo '</div>';
        }
        echo '</div>';
    }
    echo '</div>' . ($fold ? '</details>' : '</section>');
}
ui_shell_end();
