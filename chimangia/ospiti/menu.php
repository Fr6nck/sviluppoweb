<?php
/**
 * Menù per l'ospite.
 *   menu.php                      → i prossimi pasti con un menù già uscito
 *   menu.php?g=AAAA-MM-GG&p=pasto → formula, piatti, bevanda, extra; conferma, variante, disdetta
 * Dopo l'orario limite la pagina è di sola lettura: le modifiche passano dalla reception.
 */
declare(strict_types=1);

require dirname(__DIR__) . '/app/platform/core.php';
pf_boot('guest', '../');
require __DIR__ . '/_comuni.php';

$me = guest_require();
$venue = $me['venue'];
$s = $venue['settings'];
$day = get_param('g');
$meal = get_param('p');
$pending = g_pending((int) $me['id']);

/* =====================================================================
 * Elenco dei menù usciti
 * ===================================================================== */
if ($day === '' && $meal === '') {
    $rows = q(
        'SELECT day, meal FROM ' . t('menus') . " WHERE venue_id = ? AND status IN ('pubblicato', 'chiuso') AND day >= ? ORDER BY day, meal DESC LIMIT 30",
        [$venue['id'], today()]
    )->fetchAll();
    $mine = bookings_of_guest((int) $me['id'], today(), day_add(today(), 60));
    ui_guest_start('Il *menù*', 'menu.php', ['eyebrow' => g_hello($me)]);
    if (!$rows) {
        echo '<div class="card">' . ui_empty('Nessun menù pubblicato per ora. Quando esce, lo trovi qui' . (feature('notifiche', $venue) ? ' e ti arriva un avviso.' : '.'), 'utensils') . '</div>';
    } else {
        echo '<section class="card stack-s"><div class="list-line">';
        foreach ($rows as $r) {
            [$label, $tone] = g_state($venue, $mine[$r['day'] . '|' . $r['meal']] ?? null, (string) $r['day'], (string) $r['meal'], $pending);
            $ts = (int) strtotime((string) $r['day']);
            echo '<a class="g-item" href="menu.php?g=' . e((string) $r['day']) . '&amp;p=' . e((string) $r['meal']) . '">'
                . '<span class="g-date" aria-hidden="true"><b>' . (int) date('j', $ts) . '</b>' . e(mb_substr(PF_MONTHS[(int) date('n', $ts)], 0, 3)) . '</span>'
                . '<span class="grow"><strong>' . e(g_meal_title((string) $r['day'], (string) $r['meal'])) . '</strong><small>' . e($label) . '</small></span>'
                . ($tone === 'zaff' ? '<span class="g-pill">Scegli</span>' : '') . icon('chev-right', 20) . '</a>';
        }
        echo '</div></section>';
    }
    echo '<a class="btn btn-line btn-block" href="pasti.php">' . icon('calendar', 18) . 'Segna altri pasti</a>';
    ui_guest_end();
    exit;
}

/* =====================================================================
 * Un pasto
 * ===================================================================== */
if (!valid_day($day) || !isset(PF_MEALS[$meal])) {
    redirect('menu.php');
}
$menu = menu_get((int) $venue['id'], $day, $meal);
$here = 'menu.php?g=' . $day . '&p=' . $meal;
$word = $meal === 'pranzo' ? 'il pranzo' : 'la cena';
$Word = $meal === 'pranzo' ? 'Pranzo' : 'Cena';
$done = $meal === 'pranzo' ? 'o' : 'a';       // disdett-o / disdett-a

if (!$menu || $menu['status'] === 'bozza') {
    ui_guest_start('Menù non ancora *pronto*', 'menu.php', ['back' => 'pasti.php', 'back_label' => 'I miei pasti', 'lead' => e(day_it($day))]);
    echo '<div class="card">' . ui_empty('Il menù di questo pasto non è ancora stato pubblicato. Quando esce, lo trovi qui.', 'clock') . '</div>';
    ui_guest_end();
    exit;
}

$data = $menu['data'];
$courses = menu_courses($menu);
$pr = choice_pricing($venue, $menu);
$effMode = $pr['mode'];
$pricesOn = $pr['on'];
$waitingReg = $me['status'] === 'attesa';     // registrazione non ancora confermata dalla reception
$open = $menu['status'] === 'pubblicato' && meal_open($venue, $day, $meal, $menu);
$limit = cutoff_hm($venue, $day, $meal, $menu);
$canVariant = feature('varianti', $venue);
$error = '';

if (is_post()) {
    pf_csrf_check();
    $act = post('azione') ?: 'conferma';      // Invio da tastiera: nessun pulsante premuto, vale «Confermo»
    if ($act === 'variante' && !$canVariant) {
        $act = 'conferma';
    }
    if ($act === 'conferma' || $act === 'variante') {
        $variant = $act === 'variante' ? clean_text(post('variante'), 500) : '';
        if ($act === 'variante' && $variant === '') {
            $error = 'Scrivi la variante che vorresti.';
        } else {
            // «Confermo» non tocca la variante già chiesta o approvata: si toglie solo con la sua casella.
            $error = (string) booking_answer($venue, $me, $menu, $_POST, $variant, $act === 'conferma' && post('togli_variante') === '1');
            if ($error === '') {
                $vs = (string) (booking_get((int) $me['id'], $day, $meal)['variant_status'] ?? '');
                if ($waitingReg) {
                    $msg = ($menu['mode'] === 'foto' ? 'Presenza salvata' : 'Scelta salvata') . '. Arriva in cucina appena la reception conferma la tua registrazione.';
                } else {
                    $msg = $Word . ' confermat' . $done . '. ' . ($vs === 'attesa' ? 'La variante va approvata: ti avvisiamo della risposta.' : ($vs === 'approvata' ? 'La variante approvata resta valida. Buon appetito!' : 'Buon appetito!'));
                }
                pf_flash('ok', $msg);
                redirect($here);
            }
        }
    } elseif ($act === 'disdici' || $act === 'aggiungi') {
        $r = booking_toggle($venue, $me, $day, $meal, $act === 'aggiungi');
        if ($r === 'ok') {
            pf_flash('ok', $act === 'disdici' ? $Word . ' disdett' . $done . '. La cucina è stata avvisata.' : $Word . ' prenotat' . $done . '.');
        } elseif ($r === 'richiesta') {
            pf_flash('info', 'Richiesta inviata alla reception: fuori orario serve la sua approvazione. Ti avvisiamo della risposta.');
        } elseif ($r === 'pieno') {
            pf_flash('error', 'Posti esauriti per ' . $word . ' di ' . day_it($day, 'rel') . '. Se vuoi mangiare lo stesso chiama la reception.');
        } elseif ($r === 'no') {
            pf_flash('error', 'Questa modifica non è consentita.');
        }
        redirect($r === 'ok' && $act === 'disdici' ? 'pasti.php' : $here);
    } else {
        redirect($here);
    }
}

$b = booking_get((int) $me['id'], $day, $meal);
$active = booking_active($b);
$saved = choices_decode((string) ($b['choices'] ?? ''));
[$stateLabel, $stateTone] = g_state($venue, $b, $day, $meal, $pending);
$locked = isset($pending[$day . '|' . $meal . '|disdetta']) || isset($pending[$day . '|' . $meal . '|aggiunta']);

// Selezione da mostrare: quella appena inviata (se c'è stato un errore) oppure quella salvata.
$hasVariant = $b && $active && (string) $b['variant'] !== '' && in_array($b['variant_status'], ['attesa', 'approvata'], true);
if ($error !== '') {
    $sel = choice_selection_posted() + ['variant' => post('variante')];
} else {
    $sel = choice_selection($saved) + ['variant' => $hasVariant && (string) $b['variant_status'] === 'attesa' ? (string) $b['variant'] : ''];
}

$lead = e(day_it($day)) . ' · ' . ($open
    ? 'rispondi entro le <strong>' . e($limit) . '</strong>' . (!empty($s['auto_cancel']) ? ', altrimenti ' . $word . ' viene disdett' . $done : '')
    : 'risposte chiuse alle ' . e($limit));
ui_guest_start($open ? 'Cosa prendi a *' . ($meal === 'pranzo' ? 'pranzo' : 'cena') . '*?' : $Word . ' di *' . day_it($day, 'rel') . '*', 'menu.php', ['back' => 'pasti.php', 'back_label' => 'I miei pasti', 'lead' => $lead]);

if ($error !== '') {
    echo '<div class="notice notice-error" role="alert">' . e($error) . '</div>';
}
if ($waitingReg) {
    echo '<div class="info-line">' . icon('clock') . '<span>La reception non ha ancora confermato la tua registrazione: fino ad allora la cucina non conta i tuoi pasti. Puoi già scegliere i piatti.</span></div>';
}
if ((string) $menu['note'] !== '') {
    echo '<div class="info-line">' . icon('info') . '<span>' . e((string) $menu['note']) . '</span></div>';
}

/** Riquadro con lo stato della prenotazione e ciò che è stato scelto. */
$summary = static function () use ($b, $active, $saved, $stateLabel, $stateTone, $pricesOn, $waitingReg): string {
    if (!$b || (!$active && $b['status'] !== 'scaduto')) {
        return '';
    }
    $choice = choices_text($saved);
    $ok = $b['status'] === 'confermato';
    $html = '<section class="g-status' . ($ok ? ' is-ok' : ($b['status'] === 'scaduto' ? ' is-off' : '')) . '">'
        . '<span class="g-status-ico" aria-hidden="true">' . icon($ok ? 'check' : ($b['status'] === 'scaduto' ? 'x' : 'clock'), 22) . '</span>'
        . '<div class="g-status-body"><p class="g-status-title">' . e($ok && $waitingReg ? 'Scelta salvata · registrazione da confermare' : $stateLabel) . '</p>';
    if ($ok) {
        if ($choice !== '') {
            $html .= '<p class="g-status-choice">' . e($choice) . '</p>';
        }
        $meta = [];
        if (!empty($saved['formula']['name'])) {
            $meta[] = 'Formula ' . (string) $saved['formula']['name'];
        }
        if ($pricesOn && $b['amount'] !== null && (float) $b['amount'] > 0) {
            $meta[] = 'Totale ' . g_price((float) $b['amount']);
        }
        if ($meta) {
            $html .= '<p class="small muted">' . e(implode(' · ', $meta)) . '</p>';
        }
        if ((string) $b['variant'] !== '') {
            $html .= '<p class="g-status-variant">' . icon('edit', 16) . '<span>Variante: ' . e((string) $b['variant']) . '</span></p>';
        }
    }
    return $html . '</div></section>';
};

/* ---------- Sola lettura: orario passato o menù chiuso ---------- */
if (!$open) {
    echo $summary();
    echo '<div class="info-line">' . icon('clock') . '<span>Le risposte sono chiuse alle ' . e($limit) . '. Per cambiare chiama la reception'
        . ((string) $venue['phone'] !== '' ? ': <a href="tel:' . e((string) $venue['phone']) . '">' . e(phone_show((string) $venue['phone'])) . '</a>' : '') . '.</span></div>';
    echo '<section class="card stack-s"><h2>Il menù</h2>';
    if ($menu['mode'] === 'foto' && (string) $menu['photo'] !== '') {
        echo '<img class="photo-preview" src="../uploads/' . e((string) $menu['photo']) . '" alt="Foto del menù: ' . e(mb_strtolower(g_meal_title($day, $meal))) . '">';
    } elseif ($courses) {
        echo '<div class="g-menu-read">';
        foreach ($courses as $course) {
            echo '<div><p class="req-kind">' . e(course_label($venue, $menu, $course)) . '</p><ul>';
            foreach ($data['courses'][$course] as $x) {
                $mineDish = (string) ($saved['dishes'][$course]['id'] ?? '') === (string) $x['id'] && $active;
                echo '<li' . ($mineDish ? ' class="is-mine"' : '') . '>' . e((string) $x['name']) . (!empty($x['allergens']) ? ' <small class="muted">(' . e(mb_strtolower(implode(', ', (array) $x['allergens']))) . ')</small>' : '') . ($mineDish ? ' <span class="sr-only">(la tua scelta)</span>' . icon('check', 16) : '') . '</li>';
            }
            echo '</ul></div>';
        }
        echo '</div>';
    } else {
        echo '<p class="small muted">Menù del giorno, senza piatti da scegliere.</p>';
    }
    echo '</section>';
    if ($day >= today() && !$locked) {
        echo '<form method="post" action="' . e($here) . '" data-once>' . csrf_field()
            . ($active
                ? '<button type="submit" name="azione" value="disdici" class="btn btn-line btn-danger btn-block">Chiedo di disdire ' . e($word) . '</button>'
                : '<button type="submit" name="azione" value="aggiungi" class="btn btn-line btn-block">Chiedo di aggiungere ' . e($word) . '</button>')
            . '<p class="hint g-center">Fuori orario la richiesta va approvata dalla reception.</p></form>';
    }
    ui_guest_end();
    exit;
}

/* ---------- Scelta ---------- */
if ($b && $b['status'] === 'confermato') {
    echo $summary();
    echo '<p class="small muted g-center">Puoi cambiare la scelta fino alle ' . e($limit) . '.</p>';
}

$anyPrice = false;

// Primo pulsante del modulo (nascosto): con Invio da tastiera vale «Confermo», mai «Disdico».
echo '<form method="post" action="' . e($here) . '" class="stack-s" data-choice="' . e($effMode) . '" data-once novalidate>' . csrf_field()
    . '<button type="submit" class="sr-only" tabindex="-1" aria-hidden="true"></button>';

if ($menu['mode'] === 'foto') {
    echo '<section class="card stack-s"><h2>Il menù del giorno</h2>';
    echo (string) $menu['photo'] !== ''
        ? '<img class="photo-preview" src="../uploads/' . e((string) $menu['photo']) . '" alt="Foto del menù: ' . e(mb_strtolower(g_meal_title($day, $meal))) . '">'
        : '<p class="small muted">La foto del menù non è disponibile: chiedi in sala.</p>';
    echo '<p class="small muted">Conferma la tua presenza: i piatti li scegli in sala.</p></section>';
} else {
    [$fields, $anyPrice] = choice_fields_html($venue, $menu, $sel, (bool) $b);
    echo $fields;
}
$showTotal = $menu['mode'] !== 'foto' && $pricesOn && $anyPrice;

if ($hasVariant) {
    // La variante già chiesta resta anche se si cambiano i piatti: si toglie solo spuntando la casella.
    echo '<div class="card card-cream stack-s"><p><strong>Variante ' . ((string) $b['variant_status'] === 'approvata' ? 'approvata' : 'in attesa di risposta') . ':</strong> ' . e((string) $b['variant']) . '</p>'
        . ui_check('togli_variante', 'Toglila: prendo il menù così com\'è') . '</div>';
}
if ($canVariant || ($active && !$locked)) {
    echo '<div class="g-more">';
    if ($canVariant) {
        echo '<button type="button" class="btn btn-line grow" data-show="var-box" aria-controls="var-box">' . icon('edit', 18) . ($hasVariant ? 'Cambio la variante' : 'Chiedo una variante') . '</button>';
    }
    if ($active && !$locked) {
        echo '<button type="submit" name="azione" value="disdici" class="btn btn-line btn-danger grow" formnovalidate data-confirm="Disdire ' . e($word . ' di ' . day_it($day, 'rel')) . '? I piatti scelti vengono cancellati.">'
            . icon('x', 18) . 'Disdico ' . e($word) . '</button>';
    }
    echo '</div>';
}
if ($canVariant) {
    echo '<div class="card card-cream stack-s" id="var-box"' . ($sel['variant'] === '' ? ' hidden' : '') . '>'
        . '<label class="label" for="variante">Che variante vorresti?</label>'
        . '<textarea id="variante" name="variante" rows="2" maxlength="500" placeholder="Es. penne in bianco con burro e parmigiano">' . e($sel['variant']) . '</textarea>'
        . '<p class="hint">La richiesta va approvata: riceverai un avviso con la risposta. Resta valida anche se poi cambi i piatti.</p>'
        . '<button type="submit" name="azione" value="variante" class="btn btn-dark btn-block">Invia la variante</button></div>';
}
// Totale e conferma restano in vista mentre si scelgono i piatti.
echo '<div class="action-bar g-confirm">'
    . ($showTotal ? '<div class="ab-total"><span>Totale</span><strong data-total>' . ($b && $b['amount'] !== null ? e(g_price((float) $b['amount'])) : '—') . '</strong></div>' : '')
    . '<button type="submit" name="azione" value="conferma" class="btn btn-dark btn-big">' . icon('check', 20) . 'Confermo ' . e($word) . '</button></div>';
echo '</form>';
ui_guest_end();
