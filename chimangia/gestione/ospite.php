<?php
/** Pannello del locale — Scheda di un ospite: dati, diete, pasti e notti inseriti per suo conto. */
declare(strict_types=1);

require dirname(__DIR__) . '/app/platform/core.php';
require __DIR__ . '/_parts.php';
pf_boot('staff', '../');
$me = staff_require('conferma');
$v = $me['venue'];
$vid = (int) $v['id'];
$id = (int) (is_post() ? post('id') : get_param('id'));
$g = guest_get($vid, $id);
if (!$g) {
    ui_die('Ospite non trovato', 'Forse è stato eliminato.', 404);
}
$hotel = feature('hotel', $v);
$days = [];
for ($i = 0; $i < 10; $i++) {
    $days[] = day_add(today(), $i);
}
$meals = array_values(array_intersect(array_keys(PF_MEALS), (array) $v['settings']['meals']));

if (is_post()) {
    pf_csrf_check();
    // Dopo l'azione si torna alla parte della scheda da cui è partita.
    $back = ['pasti' => 'pasti', 'notti' => 'notti', 'togli_notte' => 'notti', 'pasti_passati' => 'storico&m=' . substr(post('mese'), 0, 7)][post('azione')] ?? 'dati';
    $self = 'ospite.php?id=' . $id . '&t=' . $back;
    switch (post('azione')) {
        case 'salva':
            $first = clean_text(post('first_name'), 80);
            $last = clean_text(post('last_name'), 80);
            $phone = phone_normalize(post('phone'));
            $email = mb_strtolower(post('email'));
            if ($first === '' || $last === '' || $phone === '') {
                pf_flash('error', 'Servono nome, cognome e un cellulare valido.');
            } elseif ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
                pf_flash('error', 'L\'indirizzo email non è valido.');
            } elseif (q_value('SELECT 1 FROM ' . t('guests') . ' WHERE venue_id = ? AND phone = ? AND id <> ?', [$vid, $phone, $id])) {
                pf_flash('error', 'Un altro ospite usa già questo cellulare.');
            } else {
                $sets = ['first_name = ?', 'last_name = ?', 'phone = ?', 'email = ?', 'updated_at = ?'];
                $args = [$first, $last, $phone, $email, now()];
                if (can('note', $me)) {
                    array_push($sets, 'diets = ?', 'needs = ?', 'kitchen_note = ?', 'staff_note = ?');
                    array_push($args, diets_clean($v, $_POST['diets'] ?? [], guest_diets($g)), clean_text(post('needs'), 500), clean_text(post('kitchen_note'), 160), clean_lines(post('staff_note'), 2000));
                }
                $args[] = $id;
                q('UPDATE ' . t('guests') . ' SET ' . implode(', ', $sets) . ' WHERE id = ?', $args);
                pf_event($vid, 'ospite_modificato', $first . ' ' . $last);
                $moved = feature('societa', $v) && guest_company_set($vid, $id, company_resolve($vid, post('company'), true));
                if ($moved) {
                    pf_event($vid, 'ospite_cambio_societa', $first . ' ' . $last . ': ' . ((string) ($g['company'] ?? '') !== '' ? $g['company'] : 'nessuna') . ' → ' . (clean_text(post('company'), 160) ?: 'nessuna'));
                }
                pf_flash('ok', 'Dati salvati.' . ($moved ? ' La nuova società vale per i pasti e le notti da oggi in poi: quelli dei giorni passati restano nel riepilogo della società di prima.' : ''));
            }
            break;
        case 'conferma':
            if (guest_confirm($v, $id)) {
                pf_event($vid, 'ospite_confermato', guest_name($g));
                pf_flash('ok', 'Ospite confermato.');
            }
            break;
        case 'sospendi':
        case 'riattiva':
            if (post('azione') === 'sospendi') {
                $n = guest_suspend($vid, $id);
                $gone = array_filter([$n['meals'] ? ($n['meals'] === 1 ? '1 pasto' : $n['meals'] . ' pasti') : '', $n['nights'] ? ($n['nights'] === 1 ? '1 notte' : $n['nights'] . ' notti') : '']);
                pf_event($vid, 'ospite_sospendi', guest_name($g) . ($gone ? ' · disdetti ' . implode(' e ', $gone) : ''));
                pf_flash('ok', 'Accesso sospeso: l\'ospite non può più entrare né prenotare. '
                    . ($gone ? 'Da domani in poi ho disdetto ' . implode(' e ', $gone) . '. ' : '') . 'I pasti di oggi e lo storico restano nei conti.');
            } else {
                q('UPDATE ' . t('guests') . " SET status = 'confermato', updated_at = ? WHERE id = ? AND venue_id = ?", [now(), $id, $vid]);
                pf_event($vid, 'ospite_riattiva', guest_name($g));
                pf_flash('ok', 'Accesso riattivato. I pasti disdetti con la sospensione non tornano da soli: segnali di nuovo qui sotto.');
            }
            break;
        case 'password':
            $pw = guest_temp_password();
            q('UPDATE ' . t('guests') . ' SET password_hash = ?, updated_at = ? WHERE id = ?', [password_hash($pw, PASSWORD_DEFAULT), now(), $id]);
            login_clear('g:' . $vid . ':' . $g['phone'], 'g:*:' . $g['phone']);      // gli errori di prima non lo tengono fuori
            pf_event($vid, 'password_ospite_reimpostata', guest_name($g));
            pf_flash('ok', 'Nuova password provvisoria per ' . guest_name($g) . ': ' . $pw . '. Comunicagliela: potrà cambiarla dal suo profilo.');
            break;
        case 'elimina':
            // Con pasti o notti già passati l'eliminazione cambia i riepiloghi chiusi: la fa solo chi vede prezzi e riepiloghi.
            $past = (int) q_value('SELECT COUNT(*) FROM ' . t('bookings') . " WHERE guest_id = ? AND venue_id = ? AND day < ? AND status IN ('prenotato', 'confermato')", [$id, $vid, today()])
                + (int) q_value('SELECT COUNT(*) FROM ' . t('nights') . " WHERE guest_id = ? AND venue_id = ? AND day < ? AND status = 'confermata'", [$id, $vid, today()]);
            if ($past > 0 && !can('prezzi', $me)) {
                pf_flash('error', 'Questo ospite ha pasti o notti nei riepiloghi: lo elimina chi vede prezzi e riepiloghi. Puoi sospenderlo.');
                break;
            }
            foreach (['bookings', 'nights', 'requests', 'notices'] as $tb) {
                q('DELETE FROM ' . t($tb) . ' WHERE guest_id = ? AND venue_id = ?', [$id, $vid]);
            }
            q('DELETE FROM ' . t('guests') . ' WHERE id = ? AND venue_id = ?', [$id, $vid]);
            pf_event($vid, 'ospite_eliminato', guest_name($g));
            pf_flash('info', guest_name($g) . ' è stato eliminato con tutte le sue prenotazioni: non compare più nei riepiloghi.');
            redirect('ospiti.php');
            // no break
        case 'pasti':
            $want = is_array($_POST['pasto'] ?? null) ? $_POST['pasto'] : [];
            $was = is_array($_POST['era'] ?? null) ? $_POST['era'] : [];      // com'era ogni casella quando la pagina è stata aperta
            $n = 0;
            foreach ($days as $d) {
                foreach ($meals as $m) {
                    $k = $d . '|' . $m;
                    // Si applica solo ciò che è stato cambiato qui: un pasto segnato nel frattempo dall'ospite non viene toccato.
                    if (!isset($was[$k]) || isset($want[$k]) === ((string) $was[$k] === '1')) {
                        continue;
                    }
                    if (booking_toggle($v, $g, $d, $m, isset($want[$k]), true) === 'ok') {
                        $n++;
                    }
                }
            }
            if ($n > 0) {
                pf_event($vid, 'pasti_modificati_dallo_staff', guest_name($g) . ': ' . $n);
            }
            pf_flash('ok', $n > 0 ? 'Pasti aggiornati (' . $n . ($n === 1 ? ' modifica' : ' modifiche') . ').' : 'Nessuna modifica.');
            break;
        case 'pasti_passati':
            // Chi ha mangiato senza prenotare, chi aveva prenotato e non è venuto: si corregge il mese in corso e quello prima.
            $ym = preg_match('/^\d{4}-\d{2}$/', post('mese')) ? post('mese') : '';
            if (!can('prezzi', $me) || !in_array($ym, [date('Y-m'), date('Y-m', strtotime(date('Y-m-01') . ' -1 month'))], true)) {
                pf_flash('error', 'Si possono correggere solo il mese in corso e quello prima, con il permesso di vedere prezzi e riepiloghi.');
                break;
            }
            $want = is_array($_POST['passato'] ?? null) ? $_POST['passato'] : [];
            $was = is_array($_POST['era'] ?? null) ? $_POST['era'] : [];
            $changed = [];
            foreach ($was as $k => $before) {
                [$d, $m] = array_pad(explode('|', (string) $k), 2, '');
                if (!valid_day($d) || !isset(PF_MEALS[$m]) || substr($d, 0, 7) !== $ym || $d >= today() || isset($want[$k]) === ((string) $before === '1')) {
                    continue;
                }
                if (booking_toggle($v, $g, $d, $m, isset($want[$k]), true) === 'ok') {
                    $changed[] = (isset($want[$k]) ? '+' : '−') . ' ' . PF_MEALS[$m] . ' ' . day_it($d, 'short');
                }
            }
            if ($changed) {
                pf_event($vid, 'pasti_passati_corretti', guest_name($g) . ': ' . implode(', ', $changed));
            }
            pf_flash('ok', $changed ? 'Corretti ' . (count($changed) === 1 ? '1 pasto' : count($changed) . ' pasti') . ': il riepilogo del mese è aggiornato.' : 'Nessuna modifica.');
            break;
        case 'notti':
            if ($hotel && can('camere', $me) && valid_day(post('dal')) && valid_day(post('al')) && post('al') >= post('dal')) {
                for ($d = post('dal'), $i = 0; $d <= post('al') && $i < 62; $d = day_add($d, 1), $i++) {
                    night_toggle($v, $g, $d, true, true);
                }
                [, $full] = nights_assign_checked($vid, $id, post('camera') !== '' ? (int) post('camera') : null);
                pf_event($vid, 'notti_assegnate', guest_name($g) . ' ' . post('dal') . ' → ' . post('al'));
                pf_flash('ok', 'Notti salvate.');
                if ($full) {
                    pf_flash('warn', room_full_text($vid, (int) post('camera'), $full));
                }
            } else {
                pf_flash('error', 'Controlla le date: la partenza non può venire prima dell\'arrivo.');
            }
            break;
        case 'togli_notte':
            if ($hotel && can('camere', $me) && valid_day(post('giorno'))) {
                night_toggle($v, $g, post('giorno'), false, true);
                pf_flash('ok', 'Notte tolta.');
            }
            break;
    }
    redirect($self);
}

$statusTag = ui_tag(['confermato' => 'Confermato', 'attesa' => 'Da confermare', 'bloccato' => 'Sospeso', 'eliminato' => 'Account eliminato dall\'ospite'][$g['status']] ?? '', ['confermato' => 'ok', 'attesa' => 'zaff', 'bloccato' => 'err'][$g['status']] ?? '');
// Quattro parti, una alla volta: su telefono la scheda era una pagina sola lunga più di cinquemila pixel.
$tabs = ['pasti' => 'Pasti', 'dati' => 'Dati e accesso'] + ($hotel ? ['notti' => 'Notti'] : []) + ['storico' => 'Storico'];
$tab = isset($tabs[get_param('t')]) ? get_param('t') : ($g['status'] === 'attesa' ? 'dati' : 'pasti');
$contact = (feature('whatsapp', $v) ? '<a class="btn btn-line" target="_blank" rel="noopener" href="' . e(phone_wa((string) $g['phone'])) . '">' . icon('message', 18) . 'WhatsApp</a>' : '')
    . '<a class="btn btn-line" href="tel:' . e((string) $g['phone']) . '">' . icon('phone', 18) . 'Chiama</a>';
ui_staff_start(guest_name($g), 'ospiti.php', ['eyebrow' => 'Scheda ospite' . ($g['company'] ? ' · ' . $g['company'] : ''), 'back' => 'ospiti.php', 'back_label' => 'Ospiti', 'actions' => $contact, 'narrow' => true]);
echo '<div class="row">' . ui_avatar(guest_name($g), 'avatar-lg') . $statusTag . '<span class="muted small">Registrato il ' . e(data_it((string) $g['created_at'], false)) . ' · ultimo accesso: ' . e($g['last_login_at'] ? data_it((string) $g['last_login_at']) : 'mai') . '</span></div>';
$seg = [];
foreach ($tabs as $k => $label) {
    $seg[] = ['ospite.php?id=' . $id . '&t=' . $k, $label, $k === $tab];
}
echo '<div class="tabs-scroll">' . ui_seg($seg, 'Parti della scheda') . '</div>';
if ($g['status'] === 'attesa' && $tab !== 'dati') {
    echo '<div class="info-line">' . icon('clock') . '<span>Registrazione da confermare: finché non la confermi i suoi pasti non arrivano in cucina. ' . ui_post_btn('ospite.php', ['azione' => 'conferma', 'id' => $id], 'Conferma', 'btn btn-small btn-dark') . '</span></div>';
}

if ($tab === 'dati') {
/* ---------- Dati ---------- */
echo '<section class="card"><div class="card-head"><h2>Dati</h2></div><form method="post" action="ospite.php" class="form" novalidate>' . csrf_field()
    . '<input type="hidden" name="azione" value="salva"><input type="hidden" name="id" value="' . $id . '"><div class="form-grid">'
    . ui_field('first_name', 'Nome', (string) $g['first_name'], ['required' => true]) . ui_field('last_name', 'Cognome', (string) $g['last_name'], ['required' => true])
    . ui_field('phone', 'Cellulare', phone_show((string) $g['phone']), ['type' => 'tel', 'required' => true, 'hint' => 'È il suo nome utente.']) . ui_field('email', 'Email', (string) $g['email'], ['type' => 'email'])
    . (feature('societa', $v) ? ui_field('company', 'Società', (string) ($g['company'] ?? ''), ['attrs' => 'list="elenco-societa" autocomplete="off"', 'class' => 'full']) : '') . '</div>';
if (can('note', $me)) {
    $dl = diets_options($v, guest_diets($g));
    echo '<div class="field"><span class="label">Diete o intolleranze</span>' . ui_chips('diets[]', $dl ? array_combine($dl, $dl) : [], guest_diets($g)) . '</div>'
        . ui_field('needs', 'Altre esigenze scritte dall\'ospite', (string) $g['needs'], ['attrs' => 'maxlength="500"'])
        . ui_field('kitchen_note', 'Nota per la cucina', (string) $g['kitchen_note'], ['attrs' => 'maxlength="160"', 'placeholder' => 'Es. porzioni abbondanti', 'hint' => 'Compare accanto al nome in cucina e sul foglio stampato. L\'ospite la ritrova nei dati che scarica dal suo profilo.'])
        . ui_field('staff_note', 'Nota interna', (string) $g['staff_note'], ['type' => 'textarea', 'hint' => 'La vede solo lo staff.']);
}
echo '<div><button type="submit" class="btn btn-dark">Salva i dati</button></div></form></section>';
if (feature('societa', $v)) {
    echo '<datalist id="elenco-societa">';
    foreach (companies_all($vid) as $c) {
        echo '<option value="' . e((string) $c['name']) . '">';
    }
    echo '</datalist>';
}

/* ---------- Azioni ---------- */
$hc = guest_history_count($vid, $id);
$lost = array_filter([$hc['meals'] ? ($hc['meals'] === 1 ? '1 pasto' : $hc['meals'] . ' pasti') : '', $hc['nights'] ? ($hc['nights'] === 1 ? '1 notte' : $hc['nights'] . ' notti') : '']);
$delText = 'Eliminare per sempre ' . guest_name($g) . '?'
    . ($lost ? ' Spariscono anche ' . implode(' e ', $lost) . ' dai riepiloghi, mesi passati compresi. Se vuoi solo che non acceda più, usa «Sospendi l\'accesso»: lo storico resta.' : ' Non si può annullare.');
echo '<section class="card card-cream"><div class="card-head"><h2>Accesso</h2></div><div class="stack-s">';
if ($g['status'] === 'attesa') {
    echo ui_post_btn('ospite.php', ['azione' => 'conferma', 'id' => $id], 'Conferma la registrazione', 'btn btn-dark btn-block');
}
echo ui_post_btn('ospite.php', ['azione' => 'password', 'id' => $id], 'Dai una nuova password', 'btn btn-line btn-block', 'Creare una nuova password provvisoria? Quella attuale smette di funzionare.')
    . ($g['status'] === 'bloccato'
        ? ui_post_btn('ospite.php', ['azione' => 'riattiva', 'id' => $id], 'Riattiva l\'accesso', 'btn btn-line btn-block')
        : ui_post_btn('ospite.php', ['azione' => 'sospendi', 'id' => $id], 'Sospendi l\'accesso', 'btn btn-line btn-block', 'Sospendere l\'accesso di ' . guest_name($g) . '? Non potrà più entrare né prenotare, e i suoi pasti e le sue notti da domani in poi vengono disdetti. Quelli di oggi e lo storico restano.'))
    . ui_post_btn('ospite.php', ['azione' => 'elimina', 'id' => $id], 'Elimina l\'ospite', 'btn btn-danger btn-block', $delText)
    . '</div></section>';

}

if ($tab === 'pasti') {
/* ---------- Pasti per suo conto ---------- */
$bk = bookings_of_guest($id, $days[0], $days[count($days) - 1]);
echo '<section class="card"><div class="card-head"><h2>Pasti dei prossimi giorni</h2><p>Per chi prenota per telefono: valgono anche dopo l\'orario limite e non vengono disdetti se l\'ospite non risponde</p></div>'
    . '<form method="post" action="ospite.php">' . csrf_field() . '<input type="hidden" name="azione" value="pasti"><input type="hidden" name="id" value="' . $id . '"><div class="meal-list">';
foreach ($days as $d) {
    echo '<div class="meal-day"><div class="meal-date"><b>' . e(PF_DAYS_SHORT[(int) date('N', (int) strtotime($d))]) . ' ' . (int) date('j', (int) strtotime($d)) . '</b>' . e(mb_substr(PF_MONTHS[(int) date('n', (int) strtotime($d))], 0, 3)) . '</div>';
    $info = '';
    foreach (array_keys(PF_MEALS) as $m) {
        if (!in_array($m, $meals, true)) {
            echo '<span></span>';
            continue;
        }
        $b = $bk[$d . '|' . $m] ?? null;
        $on = booking_active($b);
        $state = $b ? ['confermato' => 'confermato', 'prenotato' => 'prenotato', 'disdetto' => 'disdetto', 'scaduto' => 'senza risposta'][$b['status']] ?? '' : '';
        echo '<input type="hidden" name="era[' . $d . '|' . $m . ']" value="' . ($on ? '1' : '0') . '">'
            . '<label class="mealbox' . ($b && $b['status'] === 'confermato' ? ' answered' : '') . '"><input type="checkbox" name="pasto[' . $d . '|' . $m . ']" value="1"' . ($on ? ' checked' : '') . '>'
            . '<span>' . PF_MEALS[$m] . ($state !== '' ? '<small>' . e($state) . '</small>' : '') . '</span></label>';
        // Sotto il giorno: i piatti scelti, oppure il collegamento per sceglierli al posto dell'ospite.
        $mn = menu_get($vid, $d, $m);
        if ($on && $mn && $mn['status'] !== 'bozza' && $mn['mode'] === 'scelta') {
            $choice = choices_text(choices_decode((string) $b['choices']));
            $info .= '<span>' . PF_MEALS[$m] . ': ' . ($choice !== '' ? e($choice) . ' · ' : '')
                . '<a href="scelta.php?id=' . $id . '&amp;g=' . $d . '&amp;p=' . $m . '">' . ($choice !== '' ? 'Cambia' : 'Scegli i piatti') . '</a></span>';
        }
    }
    echo ($info !== '' ? '<div class="meal-info">' . $info . '</div>' : '') . '</div>';
}
echo '</div><p><button type="submit" class="btn btn-dark">Salva i pasti</button></p></form></section>';

}

if ($tab === 'notti') {
/* ---------- Notti ---------- */
if ($hotel) {
    $nights = q('SELECT n.*, r.name AS room FROM ' . t('nights') . ' n LEFT JOIN ' . t('rooms') . " r ON r.id = n.room_id WHERE n.guest_id = ? AND n.day >= ? AND n.status <> 'disdetta' ORDER BY n.day", [$id, today()])->fetchAll();
    echo '<section class="card"><div class="card-head"><h2>Notti</h2><p>Da oggi in poi</p></div>';
    if ($nights) {
        echo '<div class="tags">';
        foreach ($nights as $n) {
            $label = day_it((string) $n['day'], 'short') . ($n['room'] ? ' · cam. ' . $n['room'] : '') . ($n['status'] === 'richiesta' ? ' · da confermare' : '');
            echo can('camere', $me)
                ? ui_post_btn('ospite.php', ['azione' => 'togli_notte', 'id' => $id, 'giorno' => $n['day']], e($label) . ' ' . icon('x', 14), 'tag ' . ($n['status'] === 'richiesta' ? 'tag-zaff' : 'tag-diet') . ' link-tag', 'Togliere la notte di ' . day_it((string) $n['day'], 'short') . '?')
                : ui_tag($label, $n['status'] === 'richiesta' ? 'zaff' : 'diet');
        }
        echo '</div>';
    } else {
        echo '<p class="muted small">Nessuna notte in programma.</p>';
    }
    if (can('camere', $me)) {
        echo '<form method="post" action="ospite.php" class="form">' . csrf_field() . '<input type="hidden" name="azione" value="notti"><input type="hidden" name="id" value="' . $id . '"><div class="form-grid">'
            . ui_field('dal', 'Prima notte', today(), ['type' => 'date', 'required' => true]) . ui_field('al', 'Ultima notte', today(), ['type' => 'date', 'required' => true]);
        $opts = ['' => '— da assegnare'];
        foreach (rooms_all($vid) as $room) {
            $opts[(string) $room['id']] = (string) $room['name'] . ' (' . (int) $room['beds'] . ((int) $room['beds'] === 1 ? ' posto' : ' posti') . ')';
        }
        echo ui_field('camera', 'Camera', (string) ($nights[0]['room_id'] ?? ''), ['type' => 'select', 'options' => $opts, 'class' => 'full', 'hint' => 'Vale per tutte le notti da oggi in poi.'])
            . '</div><div><button type="submit" class="btn btn-dark">Salva notti e camera</button></div></form>';
    }
    echo '</section>';
}

}

if ($tab === 'storico' && can('prezzi', $me)) {
    // Correzioni: un mese per volta, solo il mese in corso e quello prima, fino a ieri.
    $ym = in_array(get_param('m'), [date('Y-m'), date('Y-m', strtotime(date('Y-m-01') . ' -1 month'))], true) ? get_param('m') : date('Y-m');
    $prevYm = date('Y-m', strtotime(date('Y-m-01') . ' -1 month'));
    $first = $ym . '-01';
    $last = min(date('Y-m-t', (int) strtotime($first)), day_add(today(), -1));
    if ($last >= $first) {
        $pb = bookings_of_guest($id, $first, $last);
        echo '<details class="card"' . (get_param('m') !== '' ? ' open' : '') . '><summary class="card-head"><h2>Correggi i giorni passati</h2><p>Chi ha mangiato senza prenotare, chi non è venuto</p></summary>'
            . '<div class="row">' . ui_seg([['ospite.php?id=' . $id . '&t=storico&m=' . $prevYm, ucfirst(month_it($prevYm)), $ym === $prevYm], ['ospite.php?id=' . $id . '&t=storico&m=' . date('Y-m'), ucfirst(month_it(date('Y-m'))), $ym === date('Y-m')]], 'Mese') . '</div>'
            . '<form method="post" action="ospite.php" data-confirm="Salvare le correzioni? Cambiano il riepilogo del mese.">' . csrf_field()
            . '<input type="hidden" name="azione" value="pasti_passati"><input type="hidden" name="id" value="' . $id . '"><input type="hidden" name="mese" value="' . e($ym) . '"><div class="meal-list">';
        for ($d = $last; $d >= $first; $d = day_add($d, -1)) {
            echo '<div class="meal-day"><div class="meal-date"><b>' . e(PF_DAYS_SHORT[(int) date('N', (int) strtotime($d))]) . ' ' . (int) date('j', (int) strtotime($d)) . '</b>' . e(mb_substr(PF_MONTHS[(int) date('n', (int) strtotime($d))], 0, 3)) . '</div>';
            foreach (array_keys(PF_MEALS) as $m) {
                if (!in_array($m, $meals, true)) {
                    echo '<span></span>';
                    continue;
                }
                $b = $pb[$d . '|' . $m] ?? null;
                $on = booking_active($b);
                echo '<input type="hidden" name="era[' . $d . '|' . $m . ']" value="' . ($on ? '1' : '0') . '"><label class="mealbox' . ($on ? ' answered' : '') . '"><input type="checkbox" name="passato[' . $d . '|' . $m . ']" value="1"' . ($on ? ' checked' : '') . '>'
                    . '<span>' . PF_MEALS[$m] . ($b && !$on ? '<small>' . e(['disdetto' => 'disdetto', 'scaduto' => 'senza risposta'][$b['status']] ?? '') . '</small>' : '') . '</span></label>';
            }
            echo '</div>';
        }
        echo '</div><p class="hint">Un pasto aggiunto qui non ha piatti: se il menù era a scelta, completalo con «Scegli i piatti» qui sotto. Ogni correzione resta nel registro attività.</p>'
            . '<p><button type="submit" class="btn btn-dark">Salva le correzioni</button></p></form></details>';
    }
}

if ($tab === 'storico') {
/* ---------- Storico ---------- */
$money = (string) $v['settings']['price_mode'] !== 'nessuno';
$hist = q('SELECT * FROM ' . t('bookings') . ' WHERE guest_id = ? AND day < ? ORDER BY day DESC, meal LIMIT 90', [$id, today()])->fetchAll();
echo '<section class="card"><div class="card-head"><h2>Pasti passati</h2><p>Gli ultimi 90</p></div>';
if ($hist) {
    echo '<div class="list-line">';
    foreach ($hist as $b) {
        $c = choices_decode((string) $b['choices']);
        echo '<div><div class="row-between"><strong>' . e(day_it((string) $b['day'], 'short')) . ' · ' . PF_MEALS[$b['meal']] . '</strong>'
            . ui_tag(['confermato' => 'Confermato', 'prenotato' => 'Prenotato', 'disdetto' => 'Disdetto', 'scaduto' => 'Senza risposta'][$b['status']] ?? '', in_array($b['status'], ['confermato', 'prenotato'], true) ? 'ok' : 'soft') . '</div>'
            . (choices_text($c) !== '' ? '<p class="small muted">' . e(choices_text($c)) . '</p>' : '')
            . ($b['amount'] !== null && can('prezzi', $me) && booking_active($b) ? '<p class="small">' . e(euro((float) $b['amount'])) . '</p>' : '');
        // Pasto contato ma senza piatti (segnato dalla reception, aggiunta approvata): si può completare anche dopo.
        $hm = booking_active($b) && !$c['dishes'] ? menu_get($vid, (string) $b['day'], (string) $b['meal']) : null;
        if ($hm && $hm['status'] !== 'bozza' && $hm['mode'] === 'scelta') {
            echo '<p class="small">' . ($money && $b['amount'] === null && can('prezzi', $me) ? 'Senza importo · ' : '') . '<a href="scelta.php?id=' . $id . '&amp;g=' . e((string) $b['day']) . '&amp;p=' . e((string) $b['meal']) . '">Scegli i piatti</a></p>';
        }
        echo '</div>';
    }
    echo '</div>';
} else {
    echo '<p class="muted small">Ancora nessun pasto passato.</p>';
}
echo '</section>';
}
ui_shell_end();
