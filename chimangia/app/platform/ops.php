<?php
/**
 * Piattaforma ChiMangia — strumenti di lavoro (dalla 5.4): posti massimi, coperti senza registrazione,
 * chiusure straordinarie, prenotazioni in blocco, importazione degli ospiti, promemoria, riepiloghi per email,
 * dati personali dell'ospite, abbonamenti dei locali.
 */
declare(strict_types=1);

defined('CM_ROOT') || exit;

/* =====================================================================
 * Posti massimi per pasto
 * ===================================================================== */

/** Coperti massimi del pasto (0 = nessun limite). */
function meal_capacity(array $venue, string $meal): int
{
    return max(0, (int) ($venue['settings']['capacity_' . $meal] ?? 0));
}

/** Coperti già presi: prenotazioni attive (anche di chi aspetta la conferma) più i coperti senza registrazione. */
function meal_taken(int $venueId, string $day, string $meal): int
{
    return (int) q_value(
        'SELECT COUNT(*) FROM ' . t('bookings') . " WHERE venue_id = ? AND day = ? AND meal = ? AND status IN ('prenotato', 'confermato')",
        [$venueId, $day, $meal]
    ) + extras_count($venueId, $day, $meal);
}

/** Il pasto ha già tutti i posti occupati? Sempre no se il locale non ha un limite. */
function meal_full(array $venue, string $day, string $meal): bool
{
    $cap = meal_capacity($venue, $meal);
    return $cap > 0 && meal_taken((int) $venue['id'], $day, $meal) >= $cap;
}

/** Posti liberi (null se non c'è limite). */
function meal_free(array $venue, string $day, string $meal): ?int
{
    $cap = meal_capacity($venue, $meal);
    return $cap > 0 ? $cap - meal_taken((int) $venue['id'], $day, $meal) : null;
}

/* =====================================================================
 * Coperti senza registrazione (visitatori, esterni, ospiti di un giorno)
 * ===================================================================== */

function extras_list(int $venueId, string $day, string $meal): array
{
    return q(
        'SELECT x.*, c.name AS company FROM ' . t('extras') . ' x LEFT JOIN ' . t('companies') . ' c ON c.id = x.company_id
         WHERE x.venue_id = ? AND x.day = ? AND x.meal = ? ORDER BY x.id',
        [$venueId, $day, $meal]
    )->fetchAll();
}

function extras_count(int $venueId, string $day, string $meal): int
{
    return (int) q_value('SELECT COALESCE(SUM(qty), 0) FROM ' . t('extras') . ' WHERE venue_id = ? AND day = ? AND meal = ?', [$venueId, $day, $meal]);
}

/** Aggiunge dei coperti senza registrazione. $amount: importo per coperto (null = da definire). */
function extra_add(array $venue, string $day, string $meal, int $qty, string $label, ?int $companyId, ?float $amount, int $staffId): int
{
    if ($companyId !== null && !company_get((int) $venue['id'], $companyId)) {
        $companyId = null;
    }
    q(
        'INSERT INTO ' . t('extras') . ' (venue_id, day, meal, qty, label, company_id, amount, created_by, created_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)',
        [$venue['id'], $day, $meal, max(1, min(500, $qty)), clean_text($label, 120), $companyId, $amount !== null ? round(max(0, $amount), 2) : null, $staffId, now()]
    );
    return (int) db()->lastInsertId();
}

/** Importo da proporre per un coperto senza registrazione: prezzo del menù in foto, altrimenti la prima formula. */
function extra_default_amount(array $venue, string $day, string $meal): ?float
{
    if ((string) $venue['settings']['price_mode'] === 'nessuno') {
        return null;
    }
    $menu = menu_get((int) $venue['id'], $day, $meal);
    if ($p = meal_default_amount($venue, $menu)) {
        return $p;
    }
    $f = $menu && $menu['mode'] === 'scelta' ? ($menu['data']['formulas'][0] ?? null) : (((array) $venue['settings']['formulas'])[0] ?? null);
    $p = (float) ($f['price'] ?? 0);
    return $p > 0 ? $p : null;
}

/* =====================================================================
 * Chiusure straordinarie (per data)
 * ===================================================================== */

/** Giorni di chiusura straordinaria raggruppati in intervalli: [[dal, al], ...], dal più vicino. */
function closed_ranges(array $venue): array
{
    $days = array_values(array_unique(array_filter((array) ($venue['settings']['closed_dates'] ?? []), 'valid_day')));
    sort($days);
    $out = [];
    foreach ($days as $d) {
        $last = count($out) - 1;
        if ($last >= 0 && day_add($out[$last][1], 1) === $d) {
            $out[$last][1] = $d;
        } else {
            $out[] = [$d, $d];
        }
    }
    return $out;
}

/**
 * Chiude il locale dal giorno $from al giorno $to (compresi). I pasti già prenotati in quei giorni vengono disdetti
 * e ogni ospite riceve un solo avviso. Restituisce ['days' => giorni aggiunti, 'meals' => pasti disdetti, 'guests' => ospiti avvisati].
 */
function closure_add(array $venue, string $from, string $to, string $note = ''): array
{
    $vid = (int) $venue['id'];
    $days = [];
    for ($d = $from, $i = 0; $d <= $to && $i < 92; $d = day_add($d, 1), $i++) {
        $days[] = $d;
    }
    $all = array_values(array_unique(array_merge((array) ($venue['settings']['closed_dates'] ?? []), $days)));
    sort($all);
    // Si tengono solo le chiusure da oggi in poi (più un mese di storia), al massimo un anno.
    $all = array_slice(array_values(array_filter($all, static fn ($d) => $d >= day_add(today(), -31))), 0, 366);
    venue_patch($vid, 'settings', ['closed_dates' => $all]);
    $rows = q(
        'SELECT b.id, b.guest_id, b.day, b.meal FROM ' . t('bookings') . " b WHERE b.venue_id = ? AND b.day BETWEEN ? AND ? AND b.day >= ? AND b.status IN ('prenotato', 'confermato')",
        [$vid, $from, $to, today()]
    )->fetchAll();
    $byGuest = [];
    foreach ($rows as $r) {
        q('UPDATE ' . t('bookings') . " SET status = 'disdetto', updated_at = ? WHERE id = ?", [now(), $r['id']]);
        q('UPDATE ' . t('requests') . " SET status = 'rifiutata', staff_note = 'Locale chiuso', handled_at = ? WHERE booking_id = ? AND status = 'attesa'", [now(), $r['id']]);
        $byGuest[(int) $r['guest_id']] = true;
    }
    $when = $from === $to ? 'il ' . mb_strtolower(day_it($from)) : 'dal ' . mb_strtolower(day_it($from)) . ' al ' . mb_strtolower(day_it($to));
    foreach (array_keys($byGuest) as $gid) {
        if ($g = q_one('SELECT * FROM ' . t('guests') . ' WHERE id = ?', [$gid])) {
            notice_add($venue, $g, 'Locale chiuso ' . $when, 'I pasti che avevi prenotato in quei giorni sono stati disdetti.' . ($note !== '' ? ' ' . $note : ''), 'pasti.php');
        }
    }
    return ['days' => count($days), 'meals' => count($rows), 'guests' => count($byGuest)];
}

/** Riapre i giorni di una chiusura straordinaria (i pasti disdetti non tornano da soli). */
function closure_remove(array $venue, string $from, string $to): void
{
    $keep = array_values(array_filter((array) ($venue['settings']['closed_dates'] ?? []), static fn ($d) => $d < $from || $d > $to));
    venue_patch((int) $venue['id'], 'settings', ['closed_dates' => $keep]);
}

/* =====================================================================
 * Prenotazioni in blocco (reception)
 * ===================================================================== */

/**
 * Segna ($on) o toglie i pasti indicati a più ospiti per un intervallo di giorni.
 * $guests: righe di ospiti; $weekdays: 1 = lunedì … 7 = domenica; $meals: pranzo/cena.
 * Restituisce ['done' => cambiati, 'same' => già così, 'closed' => giorni di chiusura saltati, 'full' => [giorno|pasto oltre i posti]].
 */
function bookings_bulk(array $venue, array $guests, string $from, string $to, array $weekdays, array $meals, bool $on): array
{
    $out = ['done' => 0, 'same' => 0, 'closed' => 0, 'full' => []];
    $days = [];
    for ($d = $from, $i = 0; $d <= $to && $i < 93; $d = day_add($d, 1), $i++) {
        if (in_array((int) date('N', (int) strtotime($d)), $weekdays, true)) {
            $days[] = $d;
        }
    }
    $pdo = db();
    $pdo->beginTransaction();
    try {
        foreach ($days as $d) {
            foreach ($meals as $m) {
                if (!meal_served($venue, $d, $m)) {
                    $out['closed'] += count($guests);
                    continue;
                }
                foreach ($guests as $g) {
                    $r = booking_toggle($venue, $g, $d, $m, $on, true);
                    $out[$r === 'ok' ? 'done' : 'same']++;
                }
                if ($on && meal_full($venue, $d, $m) && meal_taken((int) $venue['id'], $d, $m) > meal_capacity($venue, $m)) {
                    $out['full'][] = $d . '|' . $m;
                }
            }
        }
        $pdo->commit();
    } catch (Throwable $e) {
        $pdo->rollBack();
        throw $e;
    }
    return $out;
}

/* =====================================================================
 * Camere: posti liberi
 * ===================================================================== */

/**
 * Giorni in cui la camera non ha più posto per l'ospite: le sue notti da oggi in poi, contro gli altri ospiti
 * già in quella camera e i letti della camera. Vuoto = la camera va bene.
 */
function room_conflicts(int $venueId, int $guestId, int $roomId): array
{
    $beds = (int) q_value('SELECT beds FROM ' . t('rooms') . ' WHERE id = ? AND venue_id = ?', [$roomId, $venueId]);
    if ($beds <= 0) {
        return [];
    }
    return q(
        'SELECT n.day FROM ' . t('nights') . ' n
         WHERE n.venue_id = ? AND n.guest_id = ? AND n.day >= ? AND n.status <> \'disdetta\'
           AND (SELECT COUNT(*) FROM ' . t('nights') . ' o WHERE o.venue_id = n.venue_id AND o.room_id = ? AND o.day = n.day AND o.guest_id <> n.guest_id AND o.status <> \'disdetta\') >= ?
         ORDER BY n.day',
        [$venueId, $guestId, today(), $roomId, $beds]
    )->fetchAll(PDO::FETCH_COLUMN);
}

/**
 * Conferma le notti dell'ospite e, se la camera ha posto in tutte, la assegna.
 * Restituisce [notti confermate, giorni senza posto (camera non assegnata)].
 */
function nights_assign_checked(int $venueId, int $guestId, ?int $roomId): array
{
    if ($roomId !== null && ($full = room_conflicts($venueId, $guestId, $roomId))) {
        $n = q('UPDATE ' . t('nights') . " SET status = 'confermata', updated_at = ? WHERE venue_id = ? AND guest_id = ? AND day >= ? AND status = 'richiesta'", [now(), $venueId, $guestId, today()])->rowCount();
        return [$n, $full];
    }
    return [nights_assign($venueId, $guestId, $roomId), []];
}

/** "Camera 12 piena: 3 dic, 4 dic" per i messaggi. */
function room_full_text(int $venueId, int $roomId, array $days): string
{
    $name = (string) q_value('SELECT name FROM ' . t('rooms') . ' WHERE id = ? AND venue_id = ?', [$roomId, $venueId]);
    $list = array_map(static fn ($d) => day_it((string) $d, 'short'), array_slice($days, 0, 6));
    return 'La camera ' . $name . ' non ha posto ' . (count($days) === 1 ? 'il ' : 'in questi giorni: ') . implode(', ', $list) . (count($days) > 6 ? ' e altri ' . (count($days) - 6) : '')
        . '. Le notti sono confermate senza camera: scegline un\'altra o libera un letto in «Camere».';
}

/* =====================================================================
 * Importazione degli ospiti da un file CSV (Excel)
 * ===================================================================== */

/** Colonne riconosciute nell'intestazione del file. */
function import_columns(): array
{
    return [
        'last_name' => ['cognome', 'cognomi', 'surname', 'last name'],
        'first_name' => ['nome', 'name', 'first name'],
        'phone' => ['cellulare', 'telefono', 'cell', 'tel', 'mobile', 'numero'],
        'email' => ['email', 'e-mail', 'mail', 'posta'],
        'company' => ['societa', 'società', 'azienda', 'ditta', 'impresa', 'company'],
        'diets' => ['diete', 'dieta', 'intolleranze', 'allergie', 'diets'],
        'needs' => ['note', 'esigenze', 'altre esigenze'],
    ];
}

/**
 * Legge il file: separatore (; , tab) e codifica (UTF-8 o quella di Excel) riconosciuti da soli.
 * Restituisce [righe pronte, null] oppure [[], messaggio d'errore]. Ogni riga ha i campi di import_columns()
 * più 'line' (numero di riga nel file) e 'problem' (vuoto se la riga si può importare).
 */
function import_parse(array $venue, string $raw): array
{
    if (trim($raw) === '') {
        return [[], 'Il file è vuoto.'];
    }
    $raw = preg_replace('/^\xEF\xBB\xBF/', '', $raw) ?? $raw;
    if (!mb_check_encoding($raw, 'UTF-8')) {
        $raw = mb_convert_encoding($raw, 'UTF-8', 'Windows-1252');
    }
    $first = strtok($raw, "\r\n") ?: '';
    $sep = ';';
    $best = -1;
    foreach ([';', ',', "\t"] as $c) {
        if (substr_count($first, $c) > $best) {
            $best = substr_count($first, $c);
            $sep = $c;
        }
    }
    $h = fopen('php://temp', 'r+');
    fwrite($h, $raw);
    rewind($h);
    $lines = [];
    while (($row = fgetcsv($h, 0, $sep, '"', '')) !== false) {
        if ($row !== [null] && implode('', array_map('trim', array_map('strval', $row))) !== '') {
            $lines[] = array_map(static fn ($x) => trim((string) $x), $row);
        }
        if (count($lines) > 1001) {
            break;
        }
    }
    fclose($h);
    if (!$lines) {
        return [[], 'Il file non contiene righe.'];
    }
    // Intestazione: se la prima riga ha nomi di colonna conosciuti si usano quelli, altrimenti l'ordine del modello.
    $map = [];
    $norm = static fn (string $x): string => trim(strtr(mb_strtolower($x), ['à' => 'a', 'è' => 'e', 'é' => 'e', 'ì' => 'i', 'ò' => 'o', 'ù' => 'u', '_' => ' ', '.' => '']));
    foreach ($lines[0] as $i => $label) {
        foreach (import_columns() as $key => $names) {
            if (!isset($map[$key]) && in_array($norm($label), array_map($norm, $names), true)) {
                $map[$key] = $i;
            }
        }
    }
    if (isset($map['phone']) && (isset($map['last_name']) || isset($map['first_name']))) {
        array_shift($lines);
        $start = 2;
    } else {
        $map = array_flip(['last_name', 'first_name', 'phone', 'email', 'company', 'diets', 'needs']);
        $start = 1;
    }
    if (count($lines) > 1000) {
        return [[], 'Il file ha più di 1000 righe: dividilo in più parti.'];
    }
    $allowed = array_map('strval', (array) $venue['settings']['diets']);
    $lower = array_combine(array_map('mb_strtolower', $allowed), $allowed) ?: [];
    $seen = [];
    $out = [];
    foreach ($lines as $n => $l) {
        $get = static fn (string $k): string => isset($map[$k]) ? clean_text((string) ($l[$map[$k]] ?? ''), $k === 'needs' ? 500 : 190) : '';
        $r = ['line' => $n + $start, 'first_name' => mb_substr($get('first_name'), 0, 80), 'last_name' => mb_substr($get('last_name'), 0, 80), 'phone' => phone_normalize($get('phone')),
            'phone_raw' => $get('phone'), 'email' => mb_strtolower($get('email')), 'company' => mb_substr($get('company'), 0, 160), 'diets' => [], 'needs' => $get('needs'), 'problem' => ''];
        // Diete: le voci del locale diventano etichette, il resto finisce nelle esigenze scritte.
        $free = [];
        foreach (preg_split('/[,|\/]+/', $get('diets')) ?: [] as $d) {
            $d = trim($d);
            if ($d === '') {
                continue;
            }
            if (isset($lower[mb_strtolower($d)])) {
                $r['diets'][] = $lower[mb_strtolower($d)];
            } else {
                $free[] = $d;
            }
        }
        if ($free) {
            $r['needs'] = trim(implode(', ', $free) . ($r['needs'] !== '' ? '. ' . $r['needs'] : ''));
        }
        if ($r['first_name'] === '' || $r['last_name'] === '') {
            $r['problem'] = 'mancano nome o cognome';
        } elseif ($r['phone'] === '') {
            $r['problem'] = $r['phone_raw'] === '' ? 'manca il cellulare' : 'cellulare non valido';
        } elseif ($r['email'] !== '' && !filter_var($r['email'], FILTER_VALIDATE_EMAIL)) {
            $r['problem'] = 'email non valida';
        } elseif (isset($seen[$r['phone']])) {
            $r['problem'] = 'cellulare ripetuto alla riga ' . $seen[$r['phone']];
        } elseif (q_value('SELECT 1 FROM ' . t('guests') . ' WHERE venue_id = ? AND phone = ?', [$venue['id'], $r['phone']])) {
            $r['problem'] = 'già registrato';
        }
        $seen[$r['phone']] ??= $r['line'];
        $out[] = $r;
    }
    return [$out, null];
}

/* =====================================================================
 * Riepilogo per email allo staff: registrazioni e richieste nuove
 * ===================================================================== */

/**
 * Per chi l'ha chiesto nel suo profilo: al massimo un'email ogni 15 minuti con le registrazioni e le richieste
 * arrivate dall'ultima. Solo ciò che il suo ruolo può gestire. Restituisce quante email sono state messe in coda.
 */
function staff_digest_due(): int
{
    $sent = 0;
    $rows = q('SELECT * FROM ' . t('staff') . ' WHERE notify = 1 AND active = 1 AND (notify_at IS NULL OR notify_at < ?)', [date('Y-m-d H:i:s', time() - 900)])->fetchAll();
    foreach ($rows as $s) {
        $v = venue_get((int) $s['venue_id']);
        if (!$v || !venue_live($v)) {
            continue;
        }
        $me = $s + ['venue' => $v];
        $since = (string) ($s['notify_at'] ?? date('Y-m-d H:i:s', time() - 86400));
        $regs = can('conferma', $me) ? (int) q_value('SELECT COUNT(*) FROM ' . t('guests') . " WHERE venue_id = ? AND status = 'attesa' AND created_at > ?", [$v['id'], $since]) : 0;
        $reqs = can('richieste', $me) ? (int) q_value('SELECT COUNT(*) FROM ' . t('requests') . " WHERE venue_id = ? AND status = 'attesa' AND created_at > ?", [$v['id'], $since]) : 0;
        if ($regs + $reqs === 0) {
            continue;
        }
        $lines = array_filter([
            $regs ? ($regs === 1 ? '· 1 nuova registrazione da confermare' : '· ' . $regs . ' nuove registrazioni da confermare') . ': ' . site_url('gestione/registrazioni.php') : '',
            $reqs ? ($reqs === 1 ? '· 1 nuova richiesta da approvare' : '· ' . $reqs . ' nuove richieste da approvare') . ': ' . site_url('gestione/richieste.php') : '',
        ]);
        pf_mail_queue((int) $v['id'], (string) $s['email'], $v['name'] . ': ' . ($regs + $reqs === 1 ? 'una novità da gestire' : ($regs + $reqs) . ' novità da gestire'),
            'Ciao ' . $s['name'] . ",\n\nnel pannello di " . $v['name'] . " ti aspettano:\n" . implode("\n", $lines)
            . "\n\nRicevi questa email perché l'hai chiesto nel tuo profilo; si spegne da lì.\n\nChiMangia");
        q('UPDATE ' . t('staff') . ' SET notify_at = ? WHERE id = ?', [now(), $s['id']]);
        $sent++;
    }
    return $sent;
}

/* =====================================================================
 * Promemoria a chi non ha ancora scelto
 * ===================================================================== */

/**
 * Prima dell'orario limite (quanto prima lo decide il locale) un avviso a chi ha prenotato e non ha ancora risposto.
 * Una volta sola per menù; niente promemoria se il menù è uscito quando mancava già meno di quel tempo
 * (l'avviso «menù pronto» è appena arrivato). Restituisce quanti ospiti sono stati avvisati.
 */
function menus_remind_due(): int
{
    $n = 0;
    $rows = q('SELECT * FROM ' . t('menus') . " WHERE status = 'pubblicato' AND reminded_at IS NULL AND day BETWEEN ? AND ?", [today(), day_add(today(), 3)])->fetchAll();
    foreach ($rows as $m) {
        $venue = venue_get((int) $m['venue_id']);
        $min = $venue ? (int) ($venue['settings']['reminder_minutes'] ?? 0) : 0;
        if (!$venue || $min <= 0 || !venue_live($venue)) {
            continue;
        }
        $day = (string) $m['day'];
        $meal = (string) $m['meal'];
        $cut = meal_cutoff($venue, $day, $meal, $m);
        if (time() < $cut - $min * 60 || time() >= $cut) {
            continue;
        }
        if (q('UPDATE ' . t('menus') . ' SET reminded_at = ? WHERE id = ? AND reminded_at IS NULL', [now(), $m['id']])->rowCount() !== 1) {
            continue;    // già fatto da un'altra richiesta
        }
        if ($m['published_at'] !== null && strtotime((string) $m['published_at']) > $cut - $min * 60) {
            continue;    // pubblicato a ridosso dell'orario: l'avviso del menù basta
        }
        $guests = q(
            'SELECT g.* FROM ' . t('bookings') . ' b JOIN ' . t('guests') . " g ON g.id = b.guest_id
             WHERE b.venue_id = ? AND b.day = ? AND b.meal = ? AND b.status = 'prenotato' AND b.source <> 'staff' AND g.status = 'confermato'",
            [$venue['id'], $day, $meal]
        )->fetchAll();
        $left = (int) max(1, round(($cut - time()) / 60));
        $leftText = $left >= 90 ? 'circa ' . (int) round($left / 60) . ' ore' : ($left >= 55 ? 'circa un\'ora' : $left . ' minuti');
        foreach ($guests as $g) {
            notice_add(
                $venue,
                $g,
                'Promemoria: scegli ' . ($meal === 'pranzo' ? 'il pranzo' : 'la cena') . ' di ' . day_abs($day),
                'Mancano ' . $leftText . ': rispondi entro le ' . cutoff_hm($venue, $day, $meal, $m) . (!empty($venue['settings']['auto_cancel']) ? ', dopo il pasto viene disdetto.' : '.'),
                'menu.php?g=' . $day . '&p=' . $meal
            );
        }
        $n += count($guests);
    }
    return $n;
}

/* =====================================================================
 * Menù: allergeni, piatti già usati, settimana
 * ===================================================================== */

/** I 14 allergeni da dichiarare (regolamento UE 1169/2011). */
const PF_ALLERGENS = ['Glutine', 'Crostacei', 'Uova', 'Pesce', 'Arachidi', 'Soia', 'Latte', 'Frutta a guscio', 'Sedano', 'Senape', 'Sesamo', 'Solfiti', 'Lupini', 'Molluschi'];

/**
 * Allergeni scritti a mano ("glutine, latte e uova") → elenco pulito. I nomi riconosciuti prendono la forma ufficiale,
 * con qualche sinonimo comune; il resto si tiene com'è (al massimo 30 caratteri a voce).
 */
function allergens_clean(string $text): array
{
    $syn = ['frutta secca' => 'Frutta a guscio', 'noci' => 'Frutta a guscio', 'nocciole' => 'Frutta a guscio', 'mandorle' => 'Frutta a guscio', 'lattosio' => 'Latte',
        'latticini' => 'Latte', 'arachide' => 'Arachidi', 'uovo' => 'Uova', 'mollusco' => 'Molluschi', 'crostaceo' => 'Crostacei', 'lupino' => 'Lupini', 'solfito' => 'Solfiti', 'anidride solforosa' => 'Solfiti'];
    $out = [];
    foreach (preg_split('/[,;\/]+|\s+e\s+/u', mb_strtolower($text)) ?: [] as $t) {
        $t = trim(clean_text($t, 30));
        if ($t === '') {
            continue;
        }
        $hit = $syn[$t] ?? null;
        foreach (PF_ALLERGENS as $a) {
            if ($hit === null && (mb_strtolower($a) === $t || (mb_strlen($t) >= 4 && str_starts_with(mb_strtolower($a), $t)))) {
                $hit = $a;
            }
        }
        $out[] = $hit ?? mb_strtoupper(mb_substr($t, 0, 1)) . mb_substr($t, 1);
    }
    return array_slice(array_values(array_unique($out)), 0, 14);
}

/** Piatti usati nei menù degli ultimi quattro mesi, per portata: [portata => [nome => [prezzo, allergeni]]], i più recenti prima. */
function dishes_used(int $venueId): array
{
    $out = ['primo' => [], 'secondo' => [], 'contorno' => []];
    $rows = q('SELECT data FROM ' . t('menus') . " WHERE venue_id = ? AND mode = 'scelta' AND day >= ? ORDER BY day DESC LIMIT 240", [$venueId, day_add(today(), -120)])->fetchAll(PDO::FETCH_COLUMN);
    foreach ($rows as $json) {
        $d = json_decode((string) $json, true);
        foreach ((array) ($d['courses'] ?? []) as $course => $list) {
            if (!preg_match('/^[a-z0-9]{2,16}$/', (string) $course)) {
                continue;
            }
            $out[$course] ??= [];      // anche antipasti e sezioni aggiunte dal locale
            foreach ((array) $list as $x) {
                $name = trim((string) ($x['name'] ?? ''));
                if ($name !== '' && !isset($out[$course][$name]) && count($out[$course]) < 150) {
                    $out[$course][$name] = [(float) ($x['price'] ?? 0), (array) ($x['allergens'] ?? [])];
                }
            }
        }
    }
    return $out;
}

/** Lunedì della settimana del giorno dato. */
function week_monday(string $day): string
{
    return day_add($day, 1 - (int) date('N', (int) strtotime($day)));
}

/** Cosa manca per pubblicare un menù (null se si può pubblicare). */
function menu_publish_problem(array $venue, array $menu): ?string
{
    $day = (string) $menu['day'];
    $meal = (string) $menu['meal'];
    if ($day < today()) {
        return 'giorno passato';
    }
    if (!meal_served($venue, $day, $meal)) {
        return 'locale chiuso';
    }
    if ($menu['mode'] === 'foto') {
        if ((string) $menu['photo'] === '') {
            return 'manca la foto';
        }
    } elseif (array_sum(array_map('count', $menu['data']['courses'])) === 0) {
        return 'nessun piatto';
    } elseif (feature('formule', $venue) && $venue['settings']['price_mode'] === 'formule' && !$menu['data']['formulas']) {
        return 'nessuna formula';
    }
    $time = $menu['cutoff'] ? hm((string) $menu['cutoff']) : (string) $venue['settings']['cutoff_' . $meal];
    if (cutoff_at($venue, $day, $meal, $time) <= time()) {
        return 'orario limite passato';
    }
    return null;
}

/* =====================================================================
 * Dati personali dell'ospite: copia scaricabile ed eliminazione
 * ===================================================================== */

/** Tutto quello che il locale conserva sull'ospite, in chiaro (senza password). */
function guest_export(array $venue, int $guestId): array
{
    $g = guest_get((int) $venue['id'], $guestId) ?? [];
    unset($g['password_hash'], $g['staff_note']);
    $meals = [];
    foreach (q('SELECT * FROM ' . t('bookings') . ' WHERE venue_id = ? AND guest_id = ? ORDER BY day, meal DESC', [$venue['id'], $guestId])->fetchAll() as $b) {
        $meals[] = ['giorno' => $b['day'], 'pasto' => $b['meal'], 'stato' => $b['status'], 'scelte' => choices_text(choices_decode((string) $b['choices'])),
            'variante' => $b['variant'], 'importo' => $b['amount'] !== null ? (float) $b['amount'] : null];
    }
    return [
        'locale' => $venue['name'], 'esportato_il' => now(),
        'ospite' => ['nome' => $g['first_name'] ?? '', 'cognome' => $g['last_name'] ?? '', 'cellulare' => $g['phone'] ?? '', 'email' => $g['email'] ?? '',
            'societa' => $g['company'] ?? null, 'diete' => guest_diets($g), 'esigenze' => $g['needs'] ?? '', 'nota_per_la_cucina' => $g['kitchen_note'] ?? '',
            'consenso_diete_il' => $g['consent_at'] ?? null, 'registrato_il' => $g['created_at'] ?? null, 'ultimo_accesso' => $g['last_login_at'] ?? null],
        'pasti' => $meals,
        'notti' => q('SELECT day AS giorno, status AS stato FROM ' . t('nights') . ' WHERE venue_id = ? AND guest_id = ? ORDER BY day', [$venue['id'], $guestId])->fetchAll(),
        'richieste' => q('SELECT kind AS tipo, day AS giorno, meal AS pasto, body AS testo, status AS stato, created_at AS inviata_il FROM ' . t('requests') . ' WHERE venue_id = ? AND guest_id = ? ORDER BY id', [$venue['id'], $guestId])->fetchAll(),
        'avvisi' => q('SELECT title AS titolo, body AS testo, created_at AS il FROM ' . t('notices') . ' WHERE venue_id = ? AND guest_id = ? ORDER BY id', [$venue['id'], $guestId])->fetchAll(),
    ];
}

/**
 * L'ospite elimina il suo account. Nome, contatti, diete e note vengono cancellati; i pasti già consumati restano
 * (senza nome) perché il locale li ha serviti e li deve contare nel riepilogo del mese; quelli futuri vengono disdetti.
 */
function guest_anonymize(array $venue, int $guestId): void
{
    $vid = (int) $venue['id'];
    $g = q_one('SELECT * FROM ' . t('guests') . ' WHERE id = ? AND venue_id = ?', [$guestId, $vid]);
    if (!$g) {
        return;
    }
    $pdo = db();
    $pdo->beginTransaction();
    try {
        q(
            'UPDATE ' . t('guests') . " SET first_name = 'Ospite', last_name = 'eliminato', phone = ?, email = '', password_hash = ?, diets = '', needs = '', kitchen_note = '',
             staff_note = '', consent_at = NULL, status = 'eliminato', updated_at = ? WHERE id = ?",
            ['x' . $guestId, password_hash(random_token(16), PASSWORD_DEFAULT), now(), $guestId]
        );
        q('UPDATE ' . t('bookings') . " SET status = 'disdetto', updated_at = ? WHERE guest_id = ? AND day > ? AND status IN ('prenotato', 'confermato')", [now(), $guestId, today()]);
        q('UPDATE ' . t('nights') . " SET status = 'disdetta', updated_at = ? WHERE guest_id = ? AND day > ? AND status <> 'disdetta'", [now(), $guestId, today()]);
        q('UPDATE ' . t('requests') . " SET status = 'rifiutata', staff_note = 'Account eliminato', handled_at = ? WHERE guest_id = ? AND status = 'attesa'", [now(), $guestId]);
        q('UPDATE ' . t('requests') . " SET body = '' WHERE guest_id = ? AND kind = 'variante'", [$guestId]);
        q('UPDATE ' . t('bookings') . " SET variant = '' WHERE guest_id = ?", [$guestId]);
        q('DELETE FROM ' . t('notices') . ' WHERE guest_id = ?', [$guestId]);
        q("UPDATE " . t('events') . " SET actor_name = 'Ospite eliminato' WHERE venue_id = ? AND actor = 'ospite' AND actor_id = ?", [$vid, $guestId]);
        if ((string) $g['email'] !== '') {
            q('DELETE FROM ' . t('outbox') . ' WHERE to_email = ? AND venue_id = ?', [$g['email'], $vid]);
        }
        $pdo->commit();
    } catch (Throwable $e) {
        $pdo->rollBack();
        throw $e;
    }
    login_clear('g:' . $vid . ':' . $g['phone'], 'g:*:' . $g['phone']);
    pf_event($vid, 'ospite_account_eliminato', 'dall\'ospite', 'sistema');
}

/* =====================================================================
 * Abbonamenti: pagato fino a, richieste di attivazione, promemoria
 * ===================================================================== */

/** Giorni di tolleranza dopo la scadenza del piano prima che il servizio si fermi. */
function venue_grace_days(): int
{
    return max(0, min(60, (int) setting('pf_grace_days', 7)));
}

/** Giorni al rinnovo del piano attivo (negativi se è già scaduto); null senza una data. */
function venue_paid_days(array $v): ?int
{
    $p = (string) ($v['paid_until'] ?? '');
    if ($v['status'] !== 'attivo' || !valid_day($p)) {
        return null;
    }
    return (int) round((strtotime($p) - strtotime(today())) / 86400);
}

/** Il piano attivo è scaduto da più giorni della tolleranza: il servizio si ferma finché non si rinnova. */
function venue_lapsed(array $v): bool
{
    $d = venue_paid_days($v);
    return $d !== null && $d < -venue_grace_days();
}

/** Nuova scadenza a partire da oggi o dalla scadenza attuale, se è più avanti. */
function paid_until_next(array $v, string $billing): string
{
    $p = (string) ($v['paid_until'] ?? '');
    $base = valid_day($p) && $p > today() ? $p : today();
    return date('Y-m-d', (int) strtotime($base . ($billing === 'annuale' ? ' +1 year' : ' +1 month')));
}

/** Il titolare (o, se manca, il primo dello staff attivo). */
function venue_owner(int $venueId): ?array
{
    return q_one('SELECT * FROM ' . t('staff') . ' WHERE venue_id = ? AND active = 1 ORDER BY is_owner DESC, id LIMIT 1', [$venueId]);
}

/** Email al titolare del locale (salta i locali dimostrativi). */
function venue_owner_mail(array $v, string $subject, string $text): void
{
    $o = venue_owner((int) $v['id']);
    if ($o) {
        pf_mail_queue((int) $v['id'], (string) $o['email'], $subject, 'Ciao ' . $o['name'] . ",\n\n" . $text . "\n\nPer qualsiasi domanda rispondi a questa email.\n\nChiMangia");
    }
}

/** Chiavi dei promemoria già mandati a un locale (per non ripeterli). */
function venue_reminder_sent(array $v, string $key): bool
{
    return in_array($key, explode(',', (string) ($v['reminders'] ?? '')), true);
}

function venue_reminder_mark(array $v, string $key): void
{
    $keys = array_values(array_filter(explode(',', (string) ($v['reminders'] ?? ''))));
    $keys[] = $key;
    q('UPDATE ' . t('venues') . ' SET reminders = ? WHERE id = ?', [implode(',', array_slice(array_unique($keys), -20)), $v['id']]);
}

/**
 * Promemoria di fine prova e di rinnovo, al titolare e (alla scadenza) al fornitore.
 * Ognuno parte una volta sola; se un giorno salta (nessuna visita), parte il giorno dopo.
 * Restituisce quante email sono state messe in coda.
 */
function venue_reminders_due(): int
{
    $n = 0;
    $demo = defined('DEMO_MARK') ? DEMO_MARK : '[demo]';
    $rows = q('SELECT * FROM ' . t('venues') . " WHERE status IN ('prova', 'attivo') AND (trial_ends_at IS NOT NULL OR paid_until IS NOT NULL)")->fetchAll();
    foreach ($rows as $row) {
        $v = venue_decode($row);
        if (str_contains((string) $v['notes'], $demo)) {
            continue;
        }
        $link = site_url('gestione/abbonamento.php');
        if ($v['status'] === 'prova' && $v['trial_ends_at'] !== null) {
            $end = substr((string) $v['trial_ends_at'], 0, 10);
            $left = (int) round((strtotime($end) - strtotime(today())) / 86400);
            $plan = [
                ['trialend:' . $end, $left < 0, 'La prova di ChiMangia è terminata', "la prova gratuita di {$v['name']} è terminata il " . data_it($end, false) . ".\nI dati restano al sicuro. Per riattivare il servizio invia la richiesta da qui:\n$link"],
                ['trial1:' . $end, $left >= 0 && $left <= 1, 'La prova di ChiMangia finisce ' . ($left === 0 ? 'oggi' : 'domani'), "la prova gratuita di {$v['name']} finisce " . ($left === 0 ? 'oggi' : 'domani') . ".\nPer continuare senza interruzioni invia la richiesta di attivazione:\n$link"],
                ['trial3:' . $end, $left >= 2 && $left <= 3, 'Mancano ' . $left . ' giorni alla fine della prova', "mancano $left giorni alla fine della prova gratuita di {$v['name']} (" . data_it($end, false) . ").\nSe ChiMangia ti è utile, invia la richiesta di attivazione:\n$link"],
            ];
        } elseif ($v['status'] === 'attivo' && valid_day((string) $v['paid_until'])) {
            $end = (string) $v['paid_until'];
            $left = (int) venue_paid_days($v);
            $stop = day_add($end, venue_grace_days());
            $plan = [
                ['lapsed:' . $end, venue_lapsed($v), 'Servizio ChiMangia sospeso', "il piano di {$v['name']} è scaduto il " . data_it($end, false) . " e il servizio è sospeso. I dati restano al sicuro: per riattivarlo rinnova da qui:\n$link"],
                ['paidend:' . $end, $left < 0 && !venue_lapsed($v), 'Il piano ChiMangia è scaduto', "il piano di {$v['name']} è scaduto il " . data_it($end, false) . ". Il servizio continua fino al " . data_it($stop, false) . ", poi si sospende.\nPer rinnovare:\n$link"],
                ['paid1:' . $end, $left >= 0 && $left <= 1, 'Il piano ChiMangia scade ' . ($left === 0 ? 'oggi' : 'domani'), "il piano di {$v['name']} scade " . ($left === 0 ? 'oggi' : 'domani') . ".\nPer rinnovare:\n$link"],
                ['paid10:' . $end, $left >= 2 && $left <= 10, 'Il piano ChiMangia scade il ' . data_it($end, false), "il piano di {$v['name']} scade il " . data_it($end, false) . ".\nPer rinnovare:\n$link"],
            ];
        } else {
            continue;
        }
        foreach ($plan as [$key, $due, $subject, $text]) {
            if (!$due || venue_reminder_sent($v, $key)) {
                continue;
            }
            venue_owner_mail($v, $subject, $text);
            if (str_starts_with($key, 'trialend') || str_starts_with($key, 'paidend') || str_starts_with($key, 'lapsed')) {
                foreach (notify_recipients() as $to) {
                    pf_mail_queue(null, $to, $subject . ': ' . $v['name'], $v['name'] . ' (' . $v['slug'] . ")\n" . $text . "\n\nScheda: " . site_url('superadmin/cliente.php?id=' . $v['id']));
                }
            }
            venue_reminder_mark($v, $key);
            $v['reminders'] = (string) q_value('SELECT reminders FROM ' . t('venues') . ' WHERE id = ?', [$v['id']]);
            pf_event((int) $v['id'], 'promemoria_abbonamento', $subject, 'sistema');
            $n++;
            break;      // un solo promemoria al giorno per locale
        }
    }
    return $n;
}

/* =====================================================================
 * Riepilogo del giorno per il fornitore
 * ===================================================================== */

/**
 * Una email al mattino, solo se c'è qualcosa da guardare: backup, email non partite, errori nuovi del server,
 * aggiornamento del database, prove in scadenza, richieste di attivazione, rinnovi. Restituisce le righe inviate.
 */
function provider_digest(): array
{
    require_once CM_APP . '/platform/maint.php';
    $lines = [];
    $ba = backup_auto_status();
    if ($ba['state'] === 'bad') {
        $lines[] = 'Backup automatico: ' . $ba['text'] . '.';
    }
    $failed = (int) q_value('SELECT COUNT(*) FROM ' . t('outbox') . ' WHERE sent_at IS NULL AND attempts >= 3');
    if ($failed) {
        $lines[] = ($failed === 1 ? 'Un\'email non è partita' : $failed . ' email non sono partite') . ' (Sistema → Email).';
    }
    if (is_array($err = setting('db_update_error', null))) {
        $lines[] = 'Aggiornamento del database non riuscito: ' . $err['msg'];
    }
    $log = error_log_file();
    $size = is_file($log) ? (int) filesize($log) : 0;
    $from = (int) setting('pf_log_offset', 0);
    if ($size < $from) {
        $from = 0;     // il registro è stato svuotato
    }
    if ($size > $from) {
        $chunk = (string) file_get_contents($log, false, null, max($from, $size - 200000));
        $errs = array_values(array_filter(explode("\n", $chunk), static fn ($l) => trim($l) !== ''));
        if ($errs) {
            $lines[] = (count($errs) === 1 ? 'Un errore nuovo' : count($errs) . ' errori nuovi') . ' nel registro del server. Gli ultimi:' . "\n   " . implode("\n   ", array_map(static fn ($l) => mb_substr($l, 0, 220), array_slice($errs, -3)));
        }
    }
    setting_set('pf_log_offset', $size);
    $req = q('SELECT name FROM ' . t('venues') . ' WHERE request_at IS NOT NULL ORDER BY request_at')->fetchAll(PDO::FETCH_COLUMN);
    if ($req) {
        $lines[] = 'Richieste di attivazione da gestire: ' . implode(', ', $req) . '.';
    }
    $trials = q('SELECT name FROM ' . t('venues') . " WHERE status = 'prova' AND trial_ends_at BETWEEN ? AND ? AND notes NOT LIKE ?", [today() . ' 00:00:00', day_add(today(), 1) . ' 23:59:59', '%[demo]%'])->fetchAll(PDO::FETCH_COLUMN);
    if ($trials) {
        $lines[] = 'Prove che finiscono oggi o domani: ' . implode(', ', $trials) . '.';
    }
    $renew = q('SELECT name FROM ' . t('venues') . " WHERE status = 'attivo' AND paid_until IS NOT NULL AND paid_until <= ?", [day_add(today(), 7)])->fetchAll(PDO::FETCH_COLUMN);
    if ($renew) {
        $lines[] = 'Piani da rinnovare entro una settimana o già scaduti: ' . implode(', ', $renew) . '.';
    }
    if ($lines && setting('pf_digest', true)) {
        $body = "Buongiorno,\n\nda guardare oggi su ChiMangia:\n\n- " . implode("\n\n- ", $lines) . "\n\nConsole: " . site_url('superadmin/') . "\n\nQuesto riepilogo si spegne da Sistema.";
        foreach (notify_recipients() as $to) {
            pf_mail_queue(null, $to, 'ChiMangia: ' . (count($lines) === 1 ? 'una cosa da guardare' : count($lines) . ' cose da guardare'), $body);
        }
    }
    return $lines;
}

/** Lavori del mattino (dalle 7): promemoria di abbonamento e riepilogo al fornitore, una volta al giorno. */
function pf_morning(bool $force = false): void
{
    if (!$force && ((int) date('G') < 7 || (string) setting('pf_morning_at', '') === today())) {
        return;
    }
    setting_set('pf_morning_at', today());
    venue_reminders_due();
    provider_digest();
}
