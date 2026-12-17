<?php
/** Pannello del locale — Impostazioni: dati, pasti e orari, prezzi, diete, messaggi. */
declare(strict_types=1);

require dirname(__DIR__) . '/app/platform/core.php';
require __DIR__ . '/_parts.php';
pf_boot('staff', '../');
$me = staff_require('impostazioni');
$v = $me['venue'];
$vid = (int) $v['id'];
$s = $v['settings'];
$modes = ['formule' => 'Formule a prezzo fisso', 'piatto' => 'Prezzo per piatto', 'nessuno' => 'Nessun prezzo'];
if (!feature('formule', $v)) {
    unset($modes['formule']);
}

/**
 * Sezioni del listino dal modulo: antipasti, primi, secondi e contorni sempre, più quelle aggiunte dal locale
 * (chiave «x» + 6 caratteri, nome scritto a mano). Ogni piatto: nome, prezzo, allergeni. Una sezione aggiunta
 * senza nome e senza piatti sparisce.
 */
function course_sections_from_post(mixed $keys, mixed $src): array
{
    $keys = is_array($keys) ? array_values(array_unique(array_filter($keys, 'is_string'))) : [];
    $src = is_array($src) ? $src : [];
    $out = [];
    foreach (array_unique(array_merge(array_keys(PF_COURSE_BUILTIN), $keys)) as $k) {
        $builtin = isset(PF_COURSE_BUILTIN[$k]);
        if (!$builtin && !preg_match('/^x[a-z0-9]{6}$/', $k)) {
            continue;
        }
        $in = is_array($src[$k] ?? null) ? $src[$k] : [];
        $items = [];
        foreach (is_array($in['name'] ?? null) ? $in['name'] : [] as $i => $name) {
            $name = clean_text(is_string($name) ? $name : '', 120);
            if ($name === '') {
                continue;
            }
            $id = is_string($in['id'][$i] ?? null) && preg_match('/^[a-z0-9]{3,12}$/', $in['id'][$i]) ? $in['id'][$i] : substr(bin2hex(random_bytes(5)), 0, 8);
            $items[] = ['id' => $id, 'name' => $name, 'price' => max(0, to_number(is_string($in['price'][$i] ?? null) ? $in['price'][$i] : '')),
                'allergens' => allergens_clean(is_string($in['allergens'][$i] ?? null) ? $in['allergens'][$i] : '')];
        }
        $label = $builtin ? PF_COURSE_BUILTIN[$k][0] : clean_text(is_string($in['label'] ?? null) ? $in['label'] : '', 40);
        if (!$builtin && $label === '' && !$items) {
            continue;
        }
        $out[] = ['key' => $k, 'label' => $label !== '' ? $label : 'Altri piatti', 'auto' => ($in['auto'] ?? '') === '1', 'items' => array_slice($items, 0, 40)];
    }
    return array_slice($out, 0, 16);
}

/** Righe "etichetta + prezzo" (bevande, voci finali): tiene l'id se c'è, altrimenti lo crea. */
function priced_rows(mixed $src, string $labelKey = 'label'): array
{
    $out = [];
    if (!is_array($src) || !is_array($src['label'] ?? null)) {
        return $out;
    }
    foreach ($src['label'] as $i => $label) {
        $label = clean_text(is_string($label) ? $label : '', 60);
        if ($label === '') {
            continue;
        }
        $id = is_string($src['id'][$i] ?? null) && preg_match('/^[a-z0-9]{3,12}$/', $src['id'][$i]) ? $src['id'][$i] : substr(bin2hex(random_bytes(5)), 0, 8);
        $out[] = ['id' => $id, $labelKey => $label, 'price' => max(0, to_number(is_string($src['price'][$i] ?? null) ? $src['price'][$i] : ''))];
    }
    return array_slice($out, 0, 20);
}

if (is_post() && in_array(post('azione'), ['chiusura', 'riapri'], true)) {
    pf_csrf_check();
    $from = post('dal');
    $to = post('al') !== '' ? post('al') : $from;
    if (!valid_day($from) || !valid_day($to) || $to < $from) {
        pf_flash('error', 'Controlla le date: la fine non può venire prima dell\'inizio.');
    } elseif (post('azione') === 'riapri') {
        closure_remove($v, $from, $to);
        pf_event($vid, 'chiusura_tolta', range_short($from, $to));
        pf_flash('ok', 'Chiusura tolta: ' . range_short($from, $to) . ' si può di nuovo prenotare. I pasti disdetti per la chiusura non tornano da soli.');
    } elseif ($to < today()) {
        pf_flash('error', 'Scegli giorni da oggi in poi.');
    } elseif ((strtotime($to) - strtotime($from)) / 86400 > 91) {
        pf_flash('error', 'Una chiusura può durare al massimo tre mesi: dividila in più parti.');
    } else {
        $r = closure_add($v, max($from, today()), $to, clean_text(post('nota'), 160));
        pf_event($vid, 'chiusura_aggiunta', range_short($from, $to) . ' · ' . $r['meals'] . ' pasti disdetti');
        pf_flash('ok', 'Chiuso ' . range_short(max($from, today()), $to) . '. '
            . ($r['meals'] ? ($r['meals'] === 1 ? 'Un pasto già prenotato è stato disdetto' : $r['meals'] . ' pasti già prenotati sono stati disdetti') . ' e ' . ($r['guests'] === 1 ? 'l\'ospite è stato avvisato.' : 'gli ' . $r['guests'] . ' ospiti sono stati avvisati.') : 'Non c\'erano pasti prenotati in quei giorni.'));
    }
    redirect('impostazioni.php#chiusure');
}

if (is_post()) {
    pf_csrf_check();
    $name = clean_text(post('name'), 160);
    $email = mb_strtolower(post('email'));
    if (mb_strlen($name) < 2) {
        pf_flash('error', 'Scrivi il nome del locale.');
        redirect('impostazioni.php');
    }
    if ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
        pf_flash('error', 'L\'email di contatto non è valida.');
        redirect('impostazioni.php');
    }
    q('UPDATE ' . t('venues') . ' SET name = ?, phone = ?, address = ?, email = ?, vat = ?, updated_at = ? WHERE id = ?',
        [$name, clean_text(post('phone'), 40), clean_text(post('address'), 255), $email !== '' ? $email : $v['email'], clean_text(post('vat'), 40), now(), $vid]);

    $meals = array_values(array_intersect(array_keys(PF_MEALS), (array) ($_POST['meals'] ?? [])));
    $formulas = [];
    $fsrc = $_POST['formula'] ?? null;
    if (is_array($fsrc) && is_array($fsrc['name'] ?? null)) {
        foreach ($fsrc['name'] as $i => $fname) {
            $fname = clean_text(is_string($fname) ? $fname : '', 60);
            $type = is_string($fsrc['type'][$i] ?? null) ? $fsrc['type'][$i] : '';
            if ($fname === '' || !isset(pf_formula_types()[$type])) {
                continue;
            }
            $fid = is_string($fsrc['id'][$i] ?? null) && preg_match('/^[a-z0-9]{3,12}$/', $fsrc['id'][$i]) ? $fsrc['id'][$i] : substr(bin2hex(random_bytes(5)), 0, 8);
            $formulas[] = ['id' => $fid, 'name' => $fname, 'desc' => pf_formula_types()[$type][0], 'price' => max(0, to_number(is_string($fsrc['price'][$i] ?? null) ? $fsrc['price'][$i] : '')), 'type' => $type];
        }
    }
    $diets = array_slice(array_values(array_unique(array_filter(array_map(static fn ($l) => str_replace('|', ' ', clean_text($l, 40)), explode("\n", clean_lines(post('diets'), 1000)))))), 0, 20);
    venue_patch($vid, 'settings', [
        'meals' => $meals ?: ['pranzo', 'cena'],
        'cutoff_pranzo' => valid_time(post('cutoff_pranzo')) ? post('cutoff_pranzo') : $s['cutoff_pranzo'],
        'cutoff_cena' => valid_time(post('cutoff_cena')) ? post('cutoff_cena') : $s['cutoff_cena'],
        'cutoff_days_pranzo' => max(0, min(2, (int) post('cutoff_days_pranzo'))),
        'cutoff_days_cena' => max(0, min(2, (int) post('cutoff_days_cena'))),
        'capacity_pranzo' => max(0, min(2000, (int) post('capacity_pranzo'))),
        'capacity_cena' => max(0, min(2000, (int) post('capacity_cena'))),
        'reminder_minutes' => in_array((int) post('reminder_minutes'), [0, 30, 60, 120, 180], true) ? (int) post('reminder_minutes') : 60,
        'guest_totals' => post('guest_totals') === '1',
        'closed_days' => array_values(array_intersect(range(1, 7), array_map('intval', (array) ($_POST['closed_days'] ?? [])))),
        'horizon' => max(1, min(60, (int) post('horizon'))),
        'auto_cancel' => post('auto_cancel') === '1',
        'auto_confirm' => post('auto_confirm') === '1',
        'price_mode' => isset($modes[post('price_mode')]) ? post('price_mode') : $s['price_mode'],
        'formulas' => $formulas,
        'courses' => course_sections_from_post($_POST['sez_keys'] ?? null, $_POST['sez'] ?? null),
        'drinks' => priced_rows($_POST['drink'] ?? null),
        'extras' => priced_rows($_POST['extra'] ?? null),
        'diets' => $diets,
        'welcome' => clean_lines(post('welcome'), 600),
        'wa_text' => clean_lines(post('wa_text'), 600) ?: pf_default_settings()['wa_text'],
    ]);
    pf_event($vid, 'impostazioni_modificate', '');
    pf_flash('ok', 'Impostazioni salvate.');
    redirect('impostazioni.php');
}

$pricedRow = static function (string $key, array $it = []): string {
    return '<div class="opt-row" data-row><input type="hidden" name="' . $key . '[id][]" value="' . e((string) ($it['id'] ?? '')) . '">'
        . '<input type="text" name="' . $key . '[label][]" value="' . e((string) ($it['label'] ?? '')) . '" maxlength="60" aria-label="Nome" placeholder="Nome">'
        . '<input type="text" inputmode="decimal" class="lp-price" name="' . $key . '[price][]" value="' . ((float) ($it['price'] ?? 0) > 0 ? e(number_format((float) $it['price'], 2, ',', '')) : '') . '" aria-label="Prezzo in euro" placeholder="Prezzo €">'
        . '<button type="button" class="round" data-remove-row aria-label="Togli">' . icon('trash', 18) . '</button></div>';
};
/** Un piatto del listino: nome, prezzo, cestino e, sotto, gli allergeni (come nel menù). */
$courseRow = static function (string $key, string $label, array $it = []): string {
    $n = 'sez[' . $key . ']';
    return '<div class="dish-row" data-row><input type="hidden" name="' . $n . '[id][]" value="' . e((string) ($it['id'] ?? '')) . '">'
        . '<input type="text" name="' . $n . '[name][]" value="' . e((string) ($it['name'] ?? '')) . '" maxlength="120" aria-label="' . e($label) . ': nome del piatto" placeholder="Nome del piatto">'
        . '<input type="text" inputmode="decimal" class="lp-price" name="' . $n . '[price][]" value="' . ((float) ($it['price'] ?? 0) > 0 ? e(number_format((float) $it['price'], 2, ',', '')) : '') . '" aria-label="' . e($label) . ': prezzo in euro" placeholder="Prezzo €">'
        . '<button type="button" class="round" data-remove-row aria-label="Togli questo piatto">' . icon('trash', 18) . '</button>'
        . '<input type="text" class="dish-allergens" name="' . $n . '[allergens][]" value="' . e(implode(', ', (array) ($it['allergens'] ?? []))) . '" maxlength="200" aria-label="' . e($label) . ': allergeni" placeholder="Allergeni, es. glutine, latte" list="dl-allergeni"></div>';
};
/** Una categoria del listino. Quelle aggiunte dal locale hanno il nome da scrivere e si possono togliere. */
$courseBlock = static function (string $key, array $c) use ($courseRow): string {
    $label = (string) ($c['label'] ?? '');
    $custom = !isset(PF_COURSE_BUILTIN[$key]);
    $h = '<div class="stack-s course-block"' . ($custom ? ' data-row' : '') . '><input type="hidden" name="sez_keys[]" value="' . e($key) . '">'
        . ($custom
            ? '<div class="course-head"><label class="sr-only" for="sez-' . e($key) . '">Nome della categoria</label><input type="text" id="sez-' . e($key) . '" name="sez[' . e($key) . '][label]" value="' . e($label) . '" maxlength="40" placeholder="Nome della categoria, es. Pizze" required>'
                . '<button type="button" class="btn btn-small btn-line" data-remove-row>' . icon('trash', 16) . 'Togli la categoria</button></div>'
            : '<span class="label">' . e($label) . '</span>')
        . '<div class="dish-rows" id="righe-sez-' . e($key) . '">';
    foreach ((array) ($c['items'] ?? []) as $it) {
        $h .= $courseRow($key, $label ?: 'Categoria', $it);
    }
    return $h . '</div><template id="tpl-sez-' . e($key) . '">' . $courseRow($key, $label ?: 'Categoria') . '</template>'
        . '<div><button type="button" class="btn btn-small btn-line" data-add-row="tpl-sez-' . e($key) . '" data-into="righe-sez-' . e($key) . '">' . icon('plus', 16) . 'Aggiungi</button></div>'
        . ui_check('sez[' . $key . '][auto]', 'In ogni menù nuovo', (bool) ($c['auto'] ?? true)) . '</div>';
};
$formulaRow = static function (array $f = []): string {
    $h = '<div class="formula-row" data-row><input type="hidden" name="formula[id][]" value="' . e((string) ($f['id'] ?? '')) . '">'
        . '<input type="text" name="formula[name][]" value="' . e((string) ($f['name'] ?? '')) . '" maxlength="60" aria-label="Nome della formula" placeholder="Nome, es. Base">'
        . '<select name="formula[type][]" class="f-desc" aria-label="Cosa comprende">';
    foreach (pf_formula_types() as $k => [$lab]) {
        $h .= '<option value="' . $k . '"' . (($f['type'] ?? 'completo') === $k ? ' selected' : '') . '>' . e($lab) . '</option>';
    }
    return $h . '</select><input type="text" inputmode="decimal" name="formula[price][]" value="' . ((float) ($f['price'] ?? 0) > 0 ? e(number_format((float) $f['price'], 2, ',', '')) : '') . '" aria-label="Prezzo in euro" placeholder="Prezzo €">'
        . '<button type="button" class="round" data-remove-row aria-label="Togli">' . icon('trash', 18) . '</button></div>';
};

$dayOpts = ['0' => 'Lo stesso giorno', '1' => 'Il giorno prima', '2' => 'Due giorni prima'];
ui_staff_start('Le *impostazioni*', 'impostazioni.php', ['lead' => 'Valgono per tutti i menù nuovi. Orario limite e prezzi si possono cambiare anche pasto per pasto.']);
echo '<form method="post" action="impostazioni.php" class="stack" novalidate>' . csrf_field();

echo '<div class="grid-even"><section class="card"><div class="card-head"><h2>Il locale</h2></div><div class="form">'
    . ui_field('name', 'Nome', (string) $v['name'], ['required' => true, 'attrs' => 'maxlength="160"'])
    . ui_field('address', 'Indirizzo', (string) $v['address'], ['attrs' => 'maxlength="255"'])
    . '<div class="form-grid">' . ui_field('phone', 'Telefono per gli ospiti', (string) $v['phone'], ['type' => 'tel', 'hint' => 'È il numero da chiamare dopo l\'orario limite.'])
    . ui_field('email', 'Email di contatto', (string) $v['email'], ['type' => 'email']) . '</div>'
    . ui_field('vat', 'Partita IVA', (string) $v['vat'], ['attrs' => 'maxlength="40"'])
    . '</div></section>';

echo '<section class="card"><div class="card-head"><h2>Pasti e orari</h2></div><div class="form">'
    . '<div class="field"><span class="label">Pasti che servi</span>' . ui_chips('meals[]', PF_MEALS, (array) $s['meals']) . '</div>'
    . '<div class="form-grid">' . ui_field('cutoff_pranzo', 'Pranzo: risposte entro le', (string) $s['cutoff_pranzo'], ['type' => 'time'])
        . ui_field('cutoff_days_pranzo', 'Di quale giorno', (string) cutoff_days($v, 'pranzo'), ['type' => 'select', 'options' => $dayOpts])
        . ui_field('cutoff_cena', 'Cena: risposte entro le', (string) $s['cutoff_cena'], ['type' => 'time'])
        . ui_field('cutoff_days_cena', 'Di quale giorno', (string) cutoff_days($v, 'cena'), ['type' => 'select', 'options' => $dayOpts]) . '</div>'
    . '<p class="hint">Il giorno prima serve a chi fa la spesa o prepara in anticipo: per il pranzo di martedì, le risposte si chiudono lunedì all\'ora scelta.</p>'
    . '<div class="form-grid">' . ui_field('capacity_pranzo', 'Posti a pranzo', (int) $s['capacity_pranzo'] > 0 ? (string) $s['capacity_pranzo'] : '', ['type' => 'number', 'attrs' => 'min="0" max="2000" inputmode="numeric"', 'placeholder' => 'Nessun limite'])
        . ui_field('capacity_cena', 'Posti a cena', (int) $s['capacity_cena'] > 0 ? (string) $s['capacity_cena'] : '', ['type' => 'number', 'attrs' => 'min="0" max="2000" inputmode="numeric"', 'placeholder' => 'Nessun limite']) . '</div>'
    . '<p class="hint">Raggiunti i posti, gli ospiti non possono più prenotare quel pasto; la reception può sempre aggiungere qualcuno.</p>'
    . '<div class="field"><span class="label">Giorni di chiusura</span>' . ui_chips('closed_days[]', array_map('ucfirst', PF_DAYS), array_map('strval', (array) $s['closed_days'])) . '</div>'
    . ui_field('horizon', 'Giorni prenotabili in anticipo', (string) $s['horizon'], ['type' => 'number', 'attrs' => 'min="1" max="60"'])
    . ui_switch('auto_cancel', 'Disdetta automatica', !empty($s['auto_cancel']), 'Chi non risponde al menù entro l\'orario viene disdetto.')
    . ui_switch('auto_confirm', 'Conferma automatica dei nuovi ospiti', !empty($s['auto_confirm']), 'Spenta: ogni registrazione passa dalla reception prima di contare in cucina.')
    . ui_field('reminder_minutes', 'Promemoria a chi non ha ancora scelto', (string) (int) $s['reminder_minutes'], ['type' => 'select',
        'options' => ['0' => 'Nessun promemoria', '30' => '30 minuti prima dell\'orario limite', '60' => 'Un\'ora prima', '120' => 'Due ore prima', '180' => 'Tre ore prima'],
        'hint' => 'Arriva nell\'area ospiti' . (feature('email', $v) ? ' e per email a chi l\'ha indicata' : '') . ', solo a chi ha prenotato e non ha ancora risposto.'])
    . ui_switch('guest_totals', 'Gli ospiti vedono l\'importo dei loro pasti', !empty($s['guest_totals']), 'Nello storico dell\'area ospiti, con il totale del mese.')
    . '</div></section></div>';

echo '<section class="card"><div class="card-head"><h2>Prezzi</h2><p>Come calcoli il conto dei pasti</p></div><div class="form">'
    . ui_chips('price_mode', $modes, [(string) $s['price_mode']], 'radio');
if (isset($modes['formule'])) {
    echo '<div class="stack-s" data-toggle-for="price_mode" data-toggle-value="formule"><span class="label">Formule proposte nei menù nuovi</span><div class="dish-rows" id="righe-formule">';
    foreach ((array) $s['formulas'] ?: [[]] as $f) {
        echo $formulaRow($f);
    }
    echo '</div><template id="tpl-formula">' . $formulaRow() . '</template><div><button type="button" class="btn btn-small btn-line" data-add-row="tpl-formula" data-into="righe-formule">' . icon('plus', 16) . 'Aggiungi una formula</button></div></div>';
}
// Listino a categorie, con il prezzo per piatto e senza prezzi: antipasti, primi, secondi, contorni e le categorie aggiunte dal locale.
// Senza prezzi i campi del prezzo spariscono (data-mode, vedi app.js) ma i valori restano, per quando si torna al prezzo per piatto.
echo '<div class="stack-s" id="listino" data-toggle-for="price_mode" data-toggle-value="piatto nessuno">'
    . '<span class="label">I piatti, per categoria</span>'
    . '<p class="hint">Le categorie con «In ogni menù nuovo» entrano già quando componi un menù (togli i piatti che quel giorno mancano); le altre le trovi tra i suggerimenti mentre scrivi il nome del piatto. Pasto per pasto puoi sempre cambiare i piatti.' . (feature('prezzi', $v) ? ' Con il prezzo per piatto, nel menù decidi se mostrare i prezzi agli ospiti.' : '') . '</p>'
    . '<datalist id="dl-allergeni">' . implode('', array_map(static fn ($a) => '<option value="' . e($a) . '">', PF_ALLERGENS)) . '</datalist>'
    . '<div class="grid-even course-grid" id="sezioni">';
foreach (venue_courses($v) as $key => $c) {
    echo $courseBlock((string) $key, $c);
}
echo '</div><template id="tpl-sezione">' . $courseBlock('xnuovo0', ['label' => '', 'items' => [[]], 'auto' => true]) . '</template>'
    . '<div><button type="button" class="btn btn-small btn-dark" data-add-section="tpl-sezione" data-into="sezioni">' . icon('plus', 16) . 'Aggiungi una categoria</button></div>'
    . '<p class="hint">Una categoria tua, oltre a quelle già pronte: per esempio Pizze, Panini, Insalatone, Piatti unici. Ogni categoria diventa una portata del menù: l\'ospite ne sceglie un piatto.</p></div>'
    . '<div class="grid-even" data-toggle-for="price_mode" data-toggle-value="formule piatto nessuno"><div class="stack-s"><span class="label">Da bere</span><div class="dish-rows" id="righe-bere">';
foreach ((array) $s['drinks'] as $it) {
    echo $pricedRow('drink', $it);
}
echo '</div><template id="tpl-bere">' . $pricedRow('drink') . '</template><div><button type="button" class="btn btn-small btn-line" data-add-row="tpl-bere" data-into="righe-bere">' . icon('plus', 16) . 'Aggiungi</button></div><p class="hint lp-price">Senza prezzo = compresa.</p></div>'
    . '<div class="stack-s"><span class="label">Per finire</span><div class="dish-rows" id="righe-fine">';
foreach ((array) $s['extras'] as $it) {
    echo $pricedRow('extra', $it);
}
echo '</div><template id="tpl-fine">' . $pricedRow('extra') . '</template><div><button type="button" class="btn btn-small btn-line" data-add-row="tpl-fine" data-into="righe-fine">' . icon('plus', 16) . 'Aggiungi</button></div></div></div></div></section>';

echo '<div class="grid-even"><section class="card"><div class="card-head"><h2>Diete e intolleranze</h2><p>Quelle che l\'ospite può indicare</p></div>'
    . ui_field('diets', 'Una per riga', implode("\n", (array) $s['diets']), ['type' => 'textarea', 'rows' => 6, 'hint' => 'L\'ospite può sempre aggiungere altre esigenze a parole sue.']) . '</section>';
echo '<section class="card"><div class="card-head"><h2>Messaggi</h2></div><div class="form">'
    . ui_field('welcome', 'Benvenuto nell\'area ospiti', (string) $s['welcome'], ['type' => 'textarea', 'rows' => 3, 'placeholder' => 'Es. Benvenuto! Qui prenoti pranzo e cena.'])
    . (feature('whatsapp', $v) ? ui_field('wa_text', 'Avviso menù su WhatsApp', (string) $s['wa_text'], ['type' => 'textarea', 'rows' => 4, 'hint' => 'Si riempiono da soli: {pasto} {giorno} {orario} {link} {locale} {piatti}. {link} apre il menù di quel pasto; {piatti} è l\'elenco dei piatti (se non lo metti, nel messaggio per tutti i clienti va in fondo).']) : '')
    . '</div></section></div>';

echo '<div class="action-bar"><span class="action-note">Le modifiche valgono per i menù nuovi.</span><button type="submit" class="btn btn-dark">Salva le impostazioni</button></div></form>';

/* ---------- Chiusure straordinarie: ferie, festività, lavori ---------- */
$ranges = array_values(array_filter(closed_ranges($v), static fn ($r) => $r[1] >= today()));
echo '<section class="card" id="chiusure"><div class="card-head"><h2>Chiusure straordinarie</h2><p>Ferie, festività, lavori</p></div><div class="grid-even"><div class="stack-s">';
if ($ranges) {
    echo '<div class="list-line">';
    foreach ($ranges as [$a, $b]) {
        echo '<div class="row-between"><strong>' . e($a === $b ? day_it($a) : 'dal ' . mb_strtolower(day_it($a)) . ' al ' . mb_strtolower(day_it($b))) . '</strong>'
            . ui_post_btn('impostazioni.php', ['azione' => 'riapri', 'dal' => $a, 'al' => $b], 'Togli', 'btn btn-small btn-line', 'Togliere questa chiusura? Gli ospiti potranno di nuovo prenotare quei giorni.') . '</div>';
    }
    echo '</div>';
} else {
    echo '<p class="muted small">Nessuna chiusura in programma. I giorni di chiusura di ogni settimana si scelgono qui sopra, in «Pasti e orari».</p>';
}
echo '</div><form method="post" action="impostazioni.php" class="form" data-confirm="Chiudere il locale in questi giorni? I pasti già prenotati vengono disdetti e gli ospiti avvisati.">' . csrf_field()
    . '<input type="hidden" name="azione" value="chiusura"><div class="form-grid">' . ui_field('dal', 'Dal', today(), ['type' => 'date', 'required' => true, 'attrs' => 'min="' . today() . '"'])
    . ui_field('al', 'Al (compreso)', today(), ['type' => 'date', 'required' => true, 'attrs' => 'min="' . today() . '"']) . '</div>'
    . ui_field('nota', 'Nota per gli ospiti', '', ['attrs' => 'maxlength="160"', 'placeholder' => 'Es. Buone feste, riapriamo il 7 gennaio'])
    . '<div><button type="submit" class="btn btn-dark">Chiudi questi giorni</button></div></form></div></section>';
ui_shell_end();
