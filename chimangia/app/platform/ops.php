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
