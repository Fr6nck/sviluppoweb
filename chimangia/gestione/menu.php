<?php
/** Pannello del locale — Menù e pasti: composizione del menù di un pasto, orario limite, pubblicazione. */
declare(strict_types=1);

require dirname(__DIR__) . '/app/platform/core.php';
require __DIR__ . '/_parts.php';
pf_boot('staff', '../');
$me = staff_require('menu');
$v = $me['venue'];
$vid = (int) $v['id'];
$s = $v['settings'];
$canScelta = feature('scelta', $v);
$canFoto = feature('foto', $v);
$useFormulas = feature('formule', $v) && $s['price_mode'] === 'formule';
$dishPrices = $s['price_mode'] === 'piatto';

$day = is_post() ? post('g') : get_param('g');
$day = valid_day($day) ? $day : today();
$meal = is_post() && isset(PF_MEALS[post('p')]) ? post('p') : ui_meal_param($v);
$self = 'menu.php?g=' . $day . '&p=' . $meal;
$menu = menu_get($vid, $day, $meal);
// Portate da comporre: le sezioni del listino (con le formule o senza prezzi: primo, secondo e contorno),
// più quelle che questo menù ha già, se nel frattempo la sezione è stata tolta: così i suoi piatti non spariscono salvando.
$editKeys = venue_course_keys($v);
foreach ((array) ($menu['data']['courses'] ?? []) as $k => $list) {
    if ($list && !in_array((string) $k, $editKeys, true)) {
        $editKeys[] = (string) $k;
    }
}

/** Legge le righe ripetibili di un modulo: $src = ['id' => [...], 'name' => [...], ...]. */
function rows_from_post(mixed $src, array $fields): array
{
    $out = [];
    if (!is_array($src) || !is_array($src[$fields[0]] ?? null)) {
        return $out;
    }
    foreach ($src[$fields[0]] as $i => $_) {
        $row = [];
        foreach ($fields as $f) {
            $row[$f] = is_string($src[$f][$i] ?? null) ? trim($src[$f][$i]) : '';
        }
        $out[] = $row;
    }
    return $out;
}

function row_id(string $given): string
{
    return preg_match('/^[a-z0-9]{3,12}$/', $given) ? $given : substr(bin2hex(random_bytes(5)), 0, 8);
}

/** Frase per lo staff su cosa è successo alle scelte già fatte dopo la modifica di un menù uscito. */
function reconcile_note(array $r): string
{
    $n = static fn (int $k, string $one, string $many): string => $k === 1 ? $one : $k . ' ' . $many;
    $out = [];
    if ($r['reset'] > 0) {
        $out[] = $n($r['reset'], 'Un ospite aveva', 'ospiti avevano') . ' scelto un piatto che non c\'è più: ' . ($r['reset'] === 1 ? 'è stato avvisato' : 'sono stati avvisati') . ' di scegliere di nuovo.';
    }
    if ($r['stale'] > 0) {
        $out[] = $n($r['stale'], 'Un ospite resta', 'ospiti restano') . ' con un piatto tolto dal menù: le risposte sono chiuse, sistemalo dalla sua scheda con «Scegli i piatti».';
    }
    if ($r['updated'] > 0) {
        $out[] = $n($r['updated'], 'Una scelta già fatta è stata aggiornata', 'scelte già fatte sono state aggiornate') . ' con i nuovi nomi e prezzi.';
    }
    return $out ? ' ' . implode(' ', $out) : '';
}

if (is_post()) {
    pf_csrf_check();
    $azione = post('azione');
    $photo = (string) ($menu['photo'] ?? '');

    if ($azione === 'copia') {
        $src = (int) post('da') > 0
            ? q_one('SELECT * FROM ' . t('menus') . " WHERE id = ? AND venue_id = ? AND mode = 'scelta'", [(int) post('da'), $vid])
            : q_one('SELECT * FROM ' . t('menus') . " WHERE venue_id = ? AND meal = ? AND day < ? AND mode = 'scelta' ORDER BY day DESC LIMIT 1", [$vid, $meal, $day]);
        if ($src && (string) $src['day'] === $day && (string) $src['meal'] === $meal) {
            $src = null;
        }
        if ($src) {
            $srcD = menu_decode($src);
            menu_save($v, $day, $meal, ['mode' => 'scelta', 'cutoff' => $menu['cutoff'] ?? null, 'show_prices' => (bool) $src['show_prices'], 'note' => '', 'data' => $srcD['data'], 'photo' => $photo]);
            $live = $menu && $menu['status'] !== 'bozza';
            $note = $live ? reconcile_note(menu_reconcile($v, (array) menu_get($vid, $day, $meal, true))) : '';
            pf_event($vid, 'menu_copiato', PF_MEALS[$meal] . ' ' . $day . ' ← ' . $src['day']);
            pf_flash('ok', 'Copiato il menù ' . ($src['meal'] === 'pranzo' ? 'del pranzo' : 'della cena') . ' di ' . day_it((string) $src['day'], 'rel') . '. ' . ($live ? 'Il menù era già uscito: i piatti nuovi sono subito visibili.' . $note : 'Controlla i piatti e pubblica.'));
        } else {
            pf_flash('info', 'Non c\'è ancora un menù precedente da copiare.');
        }
        redirect($self);
    }
    if ($azione === 'ritira' && $menu) {
        q('UPDATE ' . t('menus') . " SET status = 'bozza', closed_at = NULL, updated_at = ? WHERE id = ?", [now(), $menu['id']]);
        pf_event($vid, 'menu_ritirato', PF_MEALS[$meal] . ' ' . $day);
        pf_flash('info', 'Menù ritirato: gli ospiti non lo vedono più. Le risposte già date restano.');
        redirect($self);
    }

    // Foto: nuova, tolta, oppure quella di prima.
    if (!empty($_FILES['foto']['name'])) {
        [$file, $err] = pf_image_upload($_FILES['foto']);
        if ($file === null) {
            // Il resto del modulo si salva lo stesso: resta la foto di prima.
            pf_flash('error', 'La foto non è stata caricata: ' . $err);
        } else {
            pf_image_delete($photo);
            $photo = $file;
        }
    } elseif (post('togli_foto') === '1') {
        pf_image_delete($photo);
        $photo = '';
    }

    if ($azione === 'foto_rapida') {
        // Dalla cucina: una foto e il menù è pubblicato.
        if ($photo === '' || !$canFoto) {
            pf_flash('error', 'Scegli la foto del menù.');
            redirect('cucina.php?g=' . $day . '&p=' . $meal);
        }
        $quick = $menu['data'] ?? menu_blank($v);
        if ((float) ($quick['price'] ?? 0) <= 0) {
            $quick['price'] = menu_photo_price_default($v, $meal);
        }
        menu_save($v, $day, $meal, ['mode' => 'foto', 'cutoff' => null, 'show_prices' => false, 'note' => '', 'data' => $quick, 'photo' => $photo]);
        if (meal_open($v, $day, $meal, menu_get($vid, $day, $meal, true))) {
            $n = menu_publish($v, $day, $meal);
            pf_event($vid, 'menu_pubblicato', PF_MEALS[$meal] . ' ' . $day . ' (foto)');
            pf_flash('ok', 'Foto pubblicata' . ($n ? ': ' . $n . ($n === 1 ? ' ospite avvisato.' : ' ospiti avvisati.') : '.'));
        } else {
            pf_flash('warn', 'Foto salvata come bozza: l\'orario limite è già passato. Apri "Menù e pasti" per spostarlo.');
        }
        redirect('cucina.php?g=' . $day . '&p=' . $meal);
    }

    $mode = post('mode') === 'foto' ? 'foto' : 'scelta';
    if (!$canFoto) {
        $mode = 'scelta';
    } elseif (!$canScelta) {
        $mode = 'foto';
    }
    $data = ['formulas' => [], 'courses' => array_fill_keys($editKeys, []) + ['primo' => [], 'secondo' => [], 'contorno' => []], 'drinks' => [], 'extras' => [],
        'price' => $mode === 'foto' && $s['price_mode'] !== 'nessuno' ? max(0, to_number(post('foto_prezzo'))) : 0];
    if ($useFormulas) {
        foreach (rows_from_post($_POST['formula'] ?? null, ['name', 'id', 'type', 'price']) as $r) {
            if ($r['name'] !== '' && isset(pf_formula_types()[$r['type']])) {
                $data['formulas'][] = ['id' => row_id($r['id']), 'name' => clean_text($r['name'], 60), 'desc' => pf_formula_types()[$r['type']][0], 'price' => max(0, to_number($r['price'])), 'type' => $r['type']];
            }
        }
    }
    foreach ($editKeys as $course) {
        foreach (rows_from_post($_POST['dish'][$course] ?? null, ['name', 'id', 'price', 'allergens']) as $r) {
            if ($r['name'] !== '') {
                $data['courses'][$course][] = ['id' => row_id($r['id']), 'name' => clean_text($r['name'], 120), 'price' => $dishPrices ? max(0, to_number($r['price'])) : 0,
                    'allergens' => allergens_clean($r['allergens'])];
            }
        }
    }
    foreach (['drinks', 'extras'] as $k) {
        $picked = array_map('strval', (array) ($_POST[$k] ?? []));
        foreach ((array) $s[$k] as $item) {
            if (in_array((string) $item['id'], $picked, true)) {
                $data[$k][] = $item;
            }
        }
    }
    $cutoff = valid_time(post('cutoff')) ? post('cutoff') . ':00' : null;
    $was = (string) ($menu['status'] ?? 'nuovo');
    // Cosa impedisce di pubblicare (o di tenere pubblicato) questo menù.
    $dishes = array_sum(array_map('count', $data['courses']));
    $limit = cutoff_at($v, $day, $meal, $cutoff !== null ? hm($cutoff) : (string) $s['cutoff_' . $meal]);
    $problem = match (true) {
        $day < today() && $was !== 'chiuso' => 'Non si può pubblicare il menù di un giorno passato.',
        $mode === 'scelta' && $dishes === 0 => 'Aggiungi almeno un piatto prima di pubblicare.',
        $mode === 'foto' && $photo === '' => 'Carica la foto del menù prima di pubblicare.',
        $mode === 'scelta' && $useFormulas && !$data['formulas'] => 'Aggiungi almeno una formula, oppure cambia il modo dei prezzi nelle Impostazioni.',
        ($azione === 'pubblica' || $was === 'pubblicato') && $was !== 'chiuso' && ($limit === false || $limit <= time()) => 'L\'orario limite per rispondere è già passato: spostalo più avanti.',
        default => null,
    };
    if ($was === 'pubblicato' && $problem !== null) {
        // Gli ospiti stanno già rispondendo: un menù vuoto o con l'orario nel passato non deve andare in linea.
        pf_flash('error', $problem . ' Il menù pubblicato è rimasto com\'era: nessuna modifica è stata salvata.');
        redirect($self);
    }
    menu_save($v, $day, $meal, [
        'mode' => $mode, 'cutoff' => $cutoff, 'show_prices' => $dishPrices && feature('prezzi', $v) && post('show_prices') === '1',
        'note' => clean_text(post('note'), 255), 'data' => $data, 'photo' => $photo,
    ]);
    $menu = menu_get($vid, $day, $meal, true);
    // Menù già uscito: le scelte fatte seguono i nuovi nomi e prezzi; chi aveva un piatto tolto viene avvisato.
    $note = $was === 'pubblicato' || $was === 'chiuso' ? reconcile_note(menu_reconcile($v, $menu)) : '';

    if ($azione === 'pubblica' && $was !== 'pubblicato') {
        $reopen = $was === 'chiuso';
        if ($reopen && ($limit === false || $limit <= time())) {
            pf_flash('info', 'Modifiche salvate. Le risposte restano chiuse: per riaprirle sposta l\'orario limite più avanti e pubblica di nuovo.' . $note);
        } elseif ($problem !== null) {
            pf_flash('error', $problem);
            pf_flash('info', 'Le modifiche sono salvate, ma il menù non è stato pubblicato.');
        } else {
            $n = menu_publish($v, $day, $meal);
            pf_event($vid, $reopen ? 'menu_riaperto' : 'menu_pubblicato', PF_MEALS[$meal] . ' ' . $day);
            pf_flash('ok', $reopen
                ? 'Risposte riaperte fino alle ' . cutoff_hm($v, $day, $meal, $menu) . ($n ? ': ' . ($n === 1 ? 'un pasto disdetto per mancata risposta è tornato prenotato' : $n . ' pasti disdetti per mancata risposta sono tornati prenotati') . ' e gli ospiti sono stati avvisati.' : '.') . $note
                : 'Menù pubblicato' . ($n ? ': ' . $n . ($n === 1 ? ' ospite avvisato.' : ' ospiti avvisati.') : '. Chi prenota questo pasto lo trova nella sua area.')
                    . (feature('whatsapp', $v) ? ' Qui sotto trovi il messaggio da mandare ai clienti su WhatsApp.' : ''));
        }
    } else {
        if ($was === 'pubblicato') {
            pf_event($vid, 'menu_modificato', PF_MEALS[$meal] . ' ' . $day);
        }
        pf_flash('ok', ($menu['status'] === 'bozza' ? 'Bozza salvata.' : 'Modifiche salvate.') . $note);
    }
    redirect($self);
}

$status = (string) ($menu['status'] ?? 'nuovo');
$data = $menu['data'] ?? menu_blank($v);
$mode = (string) ($menu['mode'] ?? ($canScelta ? 'scelta' : 'foto'));
$cutoffTs = meal_cutoff($v, $day, $meal, $menu);
$waiting = (int) q_value(
    'SELECT COUNT(*) FROM ' . t('bookings') . ' b JOIN ' . t('guests') . " g ON g.id = b.guest_id WHERE b.venue_id = ? AND b.day = ? AND b.meal = ? AND b.status = 'prenotato' AND g.status = 'confermato'",
    [$vid, $day, $meal]
);

$hasDishes = array_sum(array_map('count', $data['courses'])) > 0;
$copyAsk = !$hasDishes && $status !== 'pubblicato' && $status !== 'chiuso' ? '' : 'Sostituire i piatti di questo menù con quelli dell\'ultimo menù? Quello che hai scritto qui e non hai salvato va perso.'
    . ($status === 'pubblicato' || $status === 'chiuso' ? ' Il menù è già uscito: chi ha scelto un piatto che non ci sarà più viene avvisato di scegliere di nuovo.' : '');
$actions = '<a class="btn btn-line" href="settimana.php?w=' . week_monday($day) . '">' . icon('calendar', 18) . 'Settimana</a>'
    . (can('presenti', $me) ? '<a class="btn btn-line" href="cucina.php?g=' . $day . '&amp;p=' . $meal . '">' . icon('pot', 18) . 'Vedi in cucina</a>' : '');
// Menù da cui copiare: gli ultimi a scelta, di qualsiasi giorno e pasto (prima quelli dello stesso pasto).
$sources = '';
foreach (q('SELECT id, day, meal, data FROM ' . t('menus') . " WHERE venue_id = ? AND mode = 'scelta' AND NOT (day = ? AND meal = ?) ORDER BY (meal = ?) DESC, ABS(DATEDIFF(day, ?)) LIMIT 30", [$vid, $day, $meal, $meal, $day])->fetchAll() as $m) {
    $dd = json_decode((string) $m['data'], true);
    $n = array_sum(array_map('count', array_map(static fn ($x) => (array) $x, (array) ($dd['courses'] ?? []))));
    if ($n > 0) {
        $sources .= '<option value="' . (int) $m['id'] . '">' . e(PF_MEALS[$m['meal']] . ' di ' . day_it((string) $m['day'], 'short') . ' · ' . ($n === 1 ? '1 piatto' : $n . ' piatti')) . '</option>';
    }
}
// Suggerimenti mentre si scrive: i piatti già usati, con il loro prezzo e gli allergeni.
$used = dishes_used($vid);
$defs = venue_courses($v);
$lists = '<datalist id="dl-allergeni">' . implode('', array_map(static fn ($a) => '<option value="' . e($a) . '">', PF_ALLERGENS)) . '</datalist>';
foreach ($editKeys as $course) {
    // Prima i piatti del listino, con il loro prezzo; poi quelli usati nei menù passati.
    $items = [];
    foreach (venue_uses_listino($v) ? ($defs[$course]['items'] ?? []) : [] as $x) {
        $items[(string) $x['name']] = [$dishPrices ? (float) ($x['price'] ?? 0) : 0.0, (array) ($x['allergens'] ?? [])];
    }
    $items += $used[$course] ?? [];
    $lists .= '<datalist id="dl-' . $course . '">';
    foreach ($items as $name => [$price, $all]) {
        $lists .= '<option value="' . e($name) . '" data-price="' . ($price > 0 ? e(number_format($price, 2, ',', '')) : '') . '" data-allergens="' . e(implode(', ', $all)) . '">';
    }
    $lists .= '</datalist>';
}
ui_staff_start('Componi *il menù*', 'menu.php', ['eyebrow' => 'Menù e pasti', 'actions' => $actions]);
echo '<div class="row-between">' . ui_day_nav($day, 'menu.php?p=' . $meal . '&g=');
$tabs = [];
foreach ((array) $s['meals'] as $m) {
    $tabs[] = ['menu.php?g=' . $day . '&p=' . $m, PF_MEALS[$m], $m === $meal];
}
echo ui_seg($tabs, 'Pasto') . '</div>';

echo '<p class="status-line' . ($status === 'pubblicato' ? ' live' : '') . '">' . match ($status) {
    'pubblicato' => icon('check', 18) . '<span>Pubblicato: gli ospiti rispondono entro le <strong>' . e(cutoff_hm($v, $day, $meal, $menu)) . '</strong>.</span>',
    'chiuso' => icon('clock', 18) . '<span>Risposte chiuse alle ' . e(cutoff_hm($v, $day, $meal, $menu)) . '. Per riaprirle sposta l\'orario più avanti e pubblica di nuovo.</span>',
    'bozza' => icon('edit', 18) . '<span>Bozza: gli ospiti non la vedono finché non pubblichi.</span>',
    default => icon('info', 18) . '<span>Per questo pasto non c\'è ancora un menù.</span>',
} . '</p>';

// Menù pubblicato: il messaggio per i clienti, con il collegamento che porta al menù per guardarlo e prenotare.
// Si manda con WhatsApp Desktop (o WhatsApp Web), oppure si copia e si incolla dove si vuole.
if (feature('whatsapp', $v) && $menu && $status === 'pubblicato') {
    $waMsg = wa_menu_message($v, $menu);
    $waEnc = rawurlencode($waMsg);
    echo '<section class="card card-cream wa-share" id="whatsapp"><div class="card-head"><h2>Avvisa i clienti su WhatsApp</h2><p>Con il collegamento al menù, per guardarlo e prenotare</p></div>'
        . '<div class="field"><label for="wa-msg">Messaggio</label><textarea id="wa-msg" rows="7" maxlength="3000" data-wa-text>' . e($waMsg) . '</textarea>'
        . '<p class="hint">Puoi cambiarlo prima di mandarlo. Il collegamento apre il menù di questo pasto: chi non è ancora registrato si registra e poi ci arriva.</p></div>'
        . '<div class="row wa-actions">'
        . '<a class="btn btn-dark" href="whatsapp://send?text=' . e($waEnc) . '" data-wa-link="whatsapp://send?text=">' . icon('message', 18) . 'Apri WhatsApp Desktop</a>'
        . '<a class="btn btn-line" href="https://web.whatsapp.com/send?text=' . e($waEnc) . '" target="_blank" rel="noopener" data-wa-link="https://web.whatsapp.com/send?text=">WhatsApp Web</a>'
        . '<button type="button" class="btn btn-line" data-copy="#wa-msg">Copia il messaggio</button></div>'
        . '<p class="small muted">In WhatsApp scegli tu a chi mandarlo: un gruppo, una lista broadcast o le singole chat. Con «Copia il messaggio» lo incolli dove vuoi (WhatsApp, Telegram, SMS, email). Sul telefono «Apri WhatsApp Desktop» apre l\'app di WhatsApp.</p></section>';
}

$dishRow = static function (string $course, array $d = []) use ($dishPrices, $v, $menu): string {
    $label = e(course_label($v, $menu, $course, true));
    return '<div class="dish-row' . ($dishPrices ? '' : ' no-price') . '" data-row><input type="hidden" name="dish[' . $course . '][id][]" value="' . e((string) ($d['id'] ?? '')) . '">'
        . '<input type="text" name="dish[' . $course . '][name][]" value="' . e((string) ($d['name'] ?? '')) . '" maxlength="120" aria-label="' . $label . ': nome del piatto" placeholder="Nome del piatto" list="dl-' . $course . '" autocomplete="off" data-dish-name>'
        . ($dishPrices ? '<input type="text" inputmode="decimal" name="dish[' . $course . '][price][]" value="' . ((float) ($d['price'] ?? 0) > 0 ? e(number_format((float) $d['price'], 2, ',', '')) : '') . '" aria-label="' . $label . ': prezzo in euro" placeholder="Prezzo €">' : '')
        . '<button type="button" class="round" data-remove-row aria-label="Togli questo piatto">' . icon('trash', 18) . '</button>'
        . '<input type="text" class="dish-allergens" name="dish[' . $course . '][allergens][]" value="' . e(implode(', ', (array) ($d['allergens'] ?? []))) . '" maxlength="200" aria-label="' . $label . ': allergeni" placeholder="Allergeni, es. glutine, latte" list="dl-allergeni" data-allergens></div>';
};
$formulaRow = static function (array $f = []): string {
    $h = '<div class="formula-row" data-row><input type="hidden" name="formula[id][]" value="' . e((string) ($f['id'] ?? '')) . '">'
        . '<input type="text" name="formula[name][]" value="' . e((string) ($f['name'] ?? '')) . '" maxlength="60" aria-label="Nome della formula" placeholder="Nome, es. Base">'
        . '<select name="formula[type][]" class="f-desc" aria-label="Cosa comprende la formula">';
    foreach (pf_formula_types() as $k => [$lab]) {
        $h .= '<option value="' . $k . '"' . (($f['type'] ?? 'completo') === $k ? ' selected' : '') . '>' . e($lab) . '</option>';
    }
    return $h . '</select><input type="text" inputmode="decimal" name="formula[price][]" value="' . ((float) ($f['price'] ?? 0) > 0 ? e(number_format((float) $f['price'], 2, ',', '')) : '') . '" aria-label="Prezzo della formula in euro" placeholder="Prezzo €">'
        . '<button type="button" class="round" data-remove-row aria-label="Togli questa formula">' . icon('trash', 18) . '</button></div>';
};

echo $lists . '<form method="post" action="menu.php" enctype="multipart/form-data" class="grid-2">' . csrf_field()
    . '<input type="hidden" name="g" value="' . $day . '"><input type="hidden" name="p" value="' . $meal . '"><div class="stack">';

if ($canScelta && $canFoto) {
    echo '<section class="card"><div class="card-head"><h2>Come lo pubblichi</h2></div>'
        . ui_chips('mode', ['scelta' => 'Menù a scelta: gli ospiti scelgono i piatti', 'foto' => 'Foto del menù: gli ospiti confermano la presenza'], [$mode], 'radio') . '</section>';
} else {
    echo '<input type="hidden" name="mode" value="' . $mode . '">';
}

if ($canFoto) {
    echo '<section class="card" data-toggle-for="mode" data-toggle-value="foto"><div class="card-head"><h2>Foto del menù</h2><p>Fotografa il foglio o la lavagna</p></div><div class="stack-s">'
        . '<img id="foto-anteprima" class="photo-preview" alt="Foto del menù" ' . ($menu && $menu['photo'] !== '' ? 'src="../uploads/' . e((string) $menu['photo']) . '"' : 'hidden') . '>'
        . '<div class="field"><label for="foto">' . ($menu && $menu['photo'] !== '' ? 'Sostituisci la foto' : 'Scegli o scatta la foto') . '</label>'
        . '<input type="file" id="foto" name="foto" accept="image/jpeg,image/png,image/webp" capture="environment" data-preview="foto-anteprima"><p class="hint">JPG, PNG o WebP fino a 8 MB. Viene ridotta e ripulita dai dati della fotocamera.</p></div>'
        . ($menu && $menu['photo'] !== '' ? ui_check('togli_foto', 'Togli la foto attuale') : '')
        . ($s['price_mode'] !== 'nessuno' ? ui_field('foto_prezzo', 'Prezzo del pasto', ($fp = (float) ($data['price'] ?? 0) ?: menu_photo_price_default($v, $meal)) > 0 ? number_format($fp, 2, ',', '') : '',
            ['attrs' => 'inputmode="decimal"', 'placeholder' => 'Es. 12,50', 'hint' => 'Con la foto gli ospiti non scelgono i piatti: questo è l\'importo che va nel riepilogo del mese per ogni pasto confermato.']) : '')
        . '</div></section>';
}

if ($canScelta) {
    echo '<div class="stack" data-toggle-for="mode" data-toggle-value="scelta">';
    if ($useFormulas) {
        echo '<section class="card"><div class="card-head"><h2>Formule a prezzo fisso</h2><p>L\'ospite sceglie prima la formula, poi i piatti</p></div><div class="dish-rows" id="righe-formule">';
        foreach ($data['formulas'] ?: [[]] as $f) {
            echo $formulaRow($f);
        }
        echo '</div><template id="tpl-formula">' . $formulaRow() . '</template><p><button type="button" class="btn btn-small btn-line" data-add-row="tpl-formula" data-into="righe-formule">' . icon('plus', 16) . 'Aggiungi una formula</button></p></section>';
    }
    foreach ($editKeys as $course) {
        $list = $data['courses'][$course] ?? [];
        echo '<section class="card"><div class="card-head"><h2>' . e(course_label($v, $menu, $course)) . '</h2><p>L\'ospite ne sceglie uno</p></div><div class="dish-rows" id="righe-' . $course . '">';
        foreach ($list ?: [[], []] as $d) {
            echo $dishRow($course, $d);
        }
        echo '</div><template id="tpl-' . $course . '">' . $dishRow($course) . '</template><p><button type="button" class="btn btn-small btn-line" data-add-row="tpl-' . $course . '" data-into="righe-' . $course . '">' . icon('plus', 16) . 'Aggiungi un piatto</button></p></section>';
    }
    $pick = static function (string $k, string $title, string $hint) use ($s, $data, $menu): string {
        $all = (array) $s[$k];
        if (!$all) {
            return '';
        }
        $opts = [];
        foreach ($all as $it) {
            $opts[(string) $it['id']] = (string) $it['label'] . ((float) $it['price'] > 0 ? ' · + ' . euro((float) $it['price']) : '');
        }
        $sel = $menu ? array_column($data[$k], 'id') : array_keys($opts);
        return '<section class="card"><div class="card-head"><h2>' . $title . '</h2><p>' . $hint . '</p></div>' . ui_chips($k . '[]', $opts, array_map('strval', $sel)) . '</section>';
    };
    echo $pick('extras', 'Per finire', 'Voci facoltative per l\'ospite') . $pick('drinks', 'Da bere', 'Una a scelta') . '</div>';
}

echo '</div><aside class="stack menu-aside"><section class="card card-cream"><div class="card-head"><h2>Impostazioni di questo pasto</h2></div><div class="form">'
    . ui_field('cutoff', 'Gli ospiti rispondono entro le', $menu && $menu['cutoff'] ? hm((string) $menu['cutoff']) : (string) $s['cutoff_' . $meal], ['type' => 'time', 'required' => true,
        'hint' => (cutoff_days($v, $meal) ? 'Del ' . mb_strtolower(day_it(day_add($day, -cutoff_days($v, $meal)))) . ' (' . (cutoff_days($v, $meal) === 1 ? 'il giorno prima' : 'due giorni prima') . ': si cambia in Impostazioni). ' : '')
            . (!empty($s['auto_cancel']) ? 'Chi non risponde viene disdetto in automatico.' : 'Dopo quest\'ora le modifiche vanno approvate da te.')])
    . ($dishPrices && feature('prezzi', $v) ? ui_switch('show_prices', 'Mostra i prezzi agli ospiti', (bool) ($menu['show_prices'] ?? false)) : '')
    . ui_field('note', 'Nota per gli ospiti', (string) ($menu['note'] ?? ''), ['attrs' => 'maxlength="255"', 'placeholder' => 'Es. oggi pesce fresco'])
    . '<button type="submit" name="azione" value="pubblica" class="btn btn-dark btn-block">' . ($status === 'pubblicato' ? 'Salva le modifiche' : 'Pubblica' . ($waiting ? ' e avvisa ' . $waiting . ($waiting === 1 ? ' ospite' : ' ospiti') : '')) . '</button>'
    . ($status !== 'pubblicato' ? '<button type="submit" name="azione" value="salva" class="btn btn-line btn-block">Salva come bozza</button>' : '')
    . ($canScelta && $sources ? '<div class="field"><label for="f-da">Copia i piatti da</label><select id="f-da" name="da">' . $sources . '</select></div>'
        . '<button type="submit" name="azione" value="copia" class="btn btn-line btn-block" formnovalidate' . ($copyAsk !== '' ? ' data-confirm="' . e($copyAsk) . '"' : '') . '>' . icon('copy', 18) . 'Copia</button>' : '')
    . ($status === 'pubblicato' ? '<button type="submit" name="azione" value="ritira" class="btn btn-danger btn-block" formnovalidate data-confirm="Ritirare il menù? Gli ospiti non lo vedono più finché non lo pubblichi di nuovo. Le risposte già date restano.">Ritira il menù</button>' : '')
    . '</div></section>';

if ($menu && $status !== 'bozza') {
    $k = kitchen_data($v, $day, $meal)['count'];
    $tot = max(1, $k['total']);
    $step = static fn (int $n): int => (int) (round($n / $tot * 10) * 10);
    echo '<section class="card"><div class="card-head"><h2>Risposte ricevute</h2></div><div class="stack-s">'
        . '<div class="bar" role="img" aria-label="' . $k['confirmed'] . ' confermati, ' . $k['variants'] . ' varianti, ' . $k['waiting'] . ' senza risposta"><i class="b-ok bar-w' . $step($k['confirmed'] - $k['variants']) . '"></i><i class="b-var bar-w' . $step($k['variants']) . '"></i></div>'
        . '<div class="list-line small"><div class="row-between"><span>Confermati</span><strong>' . $k['confirmed'] . '</strong></div><div class="row-between"><span>Con variante</span><strong>' . $k['variants'] . '</strong></div>'
        . '<div class="row-between"><span>Senza risposta</span><strong>' . $k['waiting'] . '</strong></div></div></div></section>';
}
// Su telefono i pulsanti principali restano in vista in fondo allo schermo mentre si scrivono i piatti.
echo '</aside><div class="action-bar only-phone">'
    . ($status !== 'pubblicato' ? '<button type="submit" name="azione" value="salva" class="btn btn-line">Bozza</button>' : '')
    . '<button type="submit" name="azione" value="pubblica" class="btn btn-dark">' . ($status === 'pubblicato' ? 'Salva le modifiche' : 'Pubblica' . ($waiting ? ' e avvisa ' . $waiting : '')) . '</button>'
    . '</div></form>';
ui_shell_end();
