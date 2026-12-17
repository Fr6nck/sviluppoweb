<?php
/**
 * Piattaforma ChiMangia — regole del dominio: società, ospiti, menù, prenotazioni,
 * richieste, avvisi, notti e camere, riepiloghi.
 * Ogni funzione riceve l'id del locale: i dati di un locale non si mescolano mai con quelli di un altro.
 */
declare(strict_types=1);

defined('CM_ROOT') || exit;

/* =====================================================================
 * Società
 * ===================================================================== */

function companies_all(int $venueId): array
{
    return q(
        'SELECT c.*, (SELECT COUNT(*) FROM ' . t('guests') . ' g WHERE g.company_id = c.id) AS guests
         FROM ' . t('companies') . ' c WHERE c.venue_id = ? ORDER BY c.name',
        [$venueId]
    )->fetchAll();
}

function company_get(int $venueId, int $id): ?array
{
    return q_one('SELECT * FROM ' . t('companies') . ' WHERE venue_id = ? AND id = ?', [$venueId, $id]);
}

/** Nome ridotto all'osso per riconoscere i doppioni ("Edilrossi srl" ≈ "Edil Rossi Costruzioni"). */
function company_norm(string $name): string
{
    $s = mb_strtolower($name);
    $s = strtr($s, ['à' => 'a', 'è' => 'e', 'é' => 'e', 'ì' => 'i', 'ò' => 'o', 'ù' => 'u']);
    $s = preg_replace('/\b(s\.?r\.?l\.?s?|s\.?p\.?a|s\.?n\.?c|s\.?a\.?s|societa|ditta|impresa|costruzioni|group|gruppo)\b\.?/u', ' ', $s) ?? $s;
    return preg_replace('/[^a-z0-9]/', '', $s) ?? '';
}

/** Una società già presente con nome molto simile (diversa da $excludeId). */
function company_similar(int $venueId, string $name, int $excludeId = 0): ?array
{
    $n = company_norm($name);
    if (strlen($n) < 3) {
        return null;
    }
    foreach (companies_all($venueId) as $c) {
        if ((int) $c['id'] === $excludeId) {
            continue;
        }
        $m = company_norm((string) $c['name']);
        if ($m === '') {
            continue;
        }
        $close = $m === $n || levenshtein($m, $n) <= 2
            || (min(strlen($m), strlen($n)) >= 5 && (str_contains($m, $n) || str_contains($n, $m)));
        if ($close) {
            return $c;
        }
    }
    return null;
}

/** Trova la società per nome (senza distinguere maiuscole) o la crea. Stringa vuota → null. */
function company_resolve(int $venueId, string $name, bool $verified): ?int
{
    $name = clean_text($name, 160);
    if (mb_strlen($name) < 2) {
        return null;
    }
    $row = q_one('SELECT id FROM ' . t('companies') . ' WHERE venue_id = ? AND LOWER(name) = LOWER(?)', [$venueId, $name]);
    if ($row) {
        return (int) $row['id'];
    }
    q('INSERT INTO ' . t('companies') . ' (venue_id, name, verified, created_at) VALUES (?, ?, ?, ?)', [$venueId, $name, $verified ? 1 : 0, now()]);
    return (int) db()->lastInsertId();
}

/** Unisce un doppione: gli ospiti passano alla società di destinazione, il doppione viene eliminato. */
function company_merge(int $venueId, int $fromId, int $intoId): bool
{
    if ($fromId === $intoId || !company_get($venueId, $fromId) || !company_get($venueId, $intoId)) {
        return false;
    }
    q('UPDATE ' . t('guests') . ' SET company_id = ? WHERE venue_id = ? AND company_id = ?', [$intoId, $venueId, $fromId]);
    // Un doppione è la stessa società scritta in due modi: anche lo storico passa a quella giusta.
    foreach (['bookings', 'nights'] as $table) {
        q('UPDATE ' . t($table) . ' SET company_id = ? WHERE venue_id = ? AND company_id = ?', [$intoId, $venueId, $fromId]);
    }
    q('DELETE FROM ' . t('companies') . ' WHERE venue_id = ? AND id = ?', [$venueId, $fromId]);
    return true;
}

/** La società ha pasti o notti nello storico? (Se sì non si elimina: il riepilogo dei mesi passati la usa.) */
function company_has_history(int $venueId, int $id): bool
{
    return (bool) q_value('SELECT 1 FROM ' . t('bookings') . ' WHERE venue_id = ? AND company_id = ? LIMIT 1', [$venueId, $id])
        || (bool) q_value('SELECT 1 FROM ' . t('nights') . ' WHERE venue_id = ? AND company_id = ? LIMIT 1', [$venueId, $id]);
}

/**
 * Cambia la società dell'ospite. Pasti e notti da oggi in poi passano alla nuova società;
 * quelli dei giorni passati restano alla società che l'ospite aveva allora.
 * Restituisce true se la società è cambiata davvero.
 */
function guest_company_set(int $venueId, int $guestId, ?int $companyId): bool
{
    $g = q_one('SELECT company_id FROM ' . t('guests') . ' WHERE id = ? AND venue_id = ?', [$guestId, $venueId]);
    if (!$g || ($g['company_id'] === null ? null : (int) $g['company_id']) === $companyId) {
        return false;
    }
    q('UPDATE ' . t('guests') . ' SET company_id = ?, updated_at = ? WHERE id = ? AND venue_id = ?', [$companyId, now(), $guestId, $venueId]);
    foreach (['bookings', 'nights'] as $table) {
        q('UPDATE ' . t($table) . ' SET company_id = ? WHERE venue_id = ? AND guest_id = ? AND day >= ?', [$companyId, $venueId, $guestId, today()]);
    }
    return true;
}

/** Allinea pasti e notti del locale alla società attuale di ogni ospite (dati dimostrativi e importazioni). */
function company_snapshot_sync(int $venueId): void
{
    foreach (['bookings', 'nights'] as $table) {
        q('UPDATE ' . t($table) . ' x JOIN ' . t('guests') . ' g ON g.id = x.guest_id SET x.company_id = g.company_id WHERE x.venue_id = ?', [$venueId]);
    }
}

/* =====================================================================
 * Ospiti
 * ===================================================================== */

function guest_name(array $g): string
{
    return trim(($g['first_name'] ?? '') . ' ' . ($g['last_name'] ?? ''));
}

function guest_get(int $venueId, int $id): ?array
{
    return q_one(
        'SELECT g.*, c.name AS company, c.verified AS company_verified FROM ' . t('guests') . ' g
         LEFT JOIN ' . t('companies') . ' c ON c.id = g.company_id WHERE g.venue_id = ? AND g.id = ?',
        [$venueId, $id]
    );
}

function guest_password_problem(string $p): ?string
{
    return mb_strlen($p) < 6 ? 'La password deve avere almeno 6 caratteri.' : (mb_strlen($p) > 200 ? 'La password è troppo lunga.' : null);
}

/**
 * Password provvisoria da consegnare a un ospite: 8 caratteri tra lettere minuscole e cifre, senza quelli che si confondono
 * (l/1, o/0). Circa 40 bit: non si indovina provando, a differenza di sei cifre.
 */
function guest_temp_password(): string
{
    $abc = 'abcdefghjkmnpqrstuvwxyz23456789';
    $out = '';
    for ($i = 0; $i < 8; $i++) {
        $out .= $abc[random_int(0, strlen($abc) - 1)];
    }
    return $out;
}

/** Diete dell'ospite come elenco di etichette. */
function guest_diets(array $g): array
{
    return array_values(array_filter(array_map('trim', explode('|', (string) ($g['diets'] ?? '')))));
}

/** Etichette da mostrare in cucina: diete (in evidenza), esigenze scritte dall'ospite e nota per la cucina. */
function guest_tags(array $g): array
{
    $tags = [];
    foreach (guest_diets($g) as $d) {
        $tags[] = ['label' => $d, 'type' => 'diet'];
    }
    if (trim((string) ($g['needs'] ?? '')) !== '') {
        $tags[] = ['label' => (string) $g['needs'], 'type' => 'diet'];
    }
    if (trim((string) ($g['kitchen_note'] ?? '')) !== '') {
        $tags[] = ['label' => (string) $g['kitchen_note'], 'type' => 'note'];
    }
    return $tags;
}

/**
 * Tiene solo le diete previste dal locale, più quelle che l'ospite aveva già ($keep):
 * se il locale rinomina o toglie una voce, l'etichetta di chi l'aveva resta finché non viene tolta a mano.
 */
function diets_clean(array $venue, mixed $input, array $keep = []): string
{
    $allowed = diets_options($venue, $keep);
    $picked = array_values(array_intersect($allowed, is_array($input) ? array_map('strval', $input) : []));
    return implode('|', $picked);
}

/** Voci da proporre nel modulo: quelle del locale più quelle che l'ospite ha già. */
function diets_options(array $venue, array $keep = []): array
{
    $all = array_merge(array_map('strval', (array) ($venue['settings']['diets'] ?? [])), array_map('strval', $keep));
    return array_values(array_unique(array_filter(array_map('trim', $all), static fn ($d) => $d !== '' && !str_contains($d, '|'))));
}

/**
 * Crea un ospite. $d: first_name, last_name, phone, email, password, company, diets (array), needs, consent (bool).
 * $byStaff: inserito dalla reception (già confermato, società verificata).
 * Restituisce [id, null] oppure [null, messaggio d'errore].
 */
function guest_create(array $venue, array $d, bool $byStaff = false): array
{
    $first = clean_text((string) ($d['first_name'] ?? ''), 80);
    $last = clean_text((string) ($d['last_name'] ?? ''), 80);
    $phone = phone_normalize((string) ($d['phone'] ?? ''));
    $email = mb_strtolower(trim((string) ($d['email'] ?? '')));
    $needs = clean_text((string) ($d['needs'] ?? ''), 500);
    $diets = diets_clean($venue, $d['diets'] ?? []);
    if ($first === '' || $last === '') {
        return [null, 'Scrivi nome e cognome.'];
    }
    if ($phone === '') {
        return [null, 'Scrivi un numero di cellulare valido.'];
    }
    if ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
        return [null, 'L\'indirizzo email non è valido.'];
    }
    if ($problem = guest_password_problem((string) ($d['password'] ?? ''))) {
        return [null, $problem];
    }
    if (!$byStaff && ($diets !== '' || $needs !== '') && empty($d['consent'])) {
        return [null, 'Per indicare diete o intolleranze serve il tuo consenso al loro utilizzo.'];
    }
    if (q_value('SELECT 1 FROM ' . t('guests') . ' WHERE venue_id = ? AND phone = ?', [$venue['id'], $phone])) {
        return [null, $byStaff ? 'Esiste già un ospite con questo cellulare.' : 'Con questo cellulare esiste già una registrazione: accedi con la tua password.'];
    }
    $companyId = feature('societa', $venue) ? company_resolve((int) $venue['id'], (string) ($d['company'] ?? ''), $byStaff) : null;
    $status = $byStaff || !empty($venue['settings']['auto_confirm']) ? 'confermato' : 'attesa';
    q(
        'INSERT INTO ' . t('guests') . ' (venue_id, first_name, last_name, phone, email, password_hash, company_id, diets, needs, staff_note, status, consent_at, created_at, updated_at)
         VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
        [
            $venue['id'], $first, $last, $phone, $email, password_hash((string) $d['password'], PASSWORD_DEFAULT), $companyId, $diets, $needs, '',
            $status, ($diets !== '' || $needs !== '') && !$byStaff ? now() : null, now(), now(),
        ]
    );
    return [(int) db()->lastInsertId(), null];
}

function guests_pending_count(int $venueId): int
{
    return (int) q_value('SELECT COUNT(*) FROM ' . t('guests') . " WHERE venue_id = ? AND status = 'attesa'", [$venueId]);
}

/** Conferma la registrazione: l'ospite entra nei conteggi della cucina e viene avvisato. */
function guest_confirm(array $venue, int $guestId): bool
{
    $g = guest_get((int) $venue['id'], $guestId);
    if (!$g || $g['status'] === 'confermato') {
        return false;
    }
    q('UPDATE ' . t('guests') . " SET status = 'confermato', updated_at = ? WHERE id = ?", [now(), $guestId]);
    if ($g['company_id']) {
        q('UPDATE ' . t('companies') . ' SET verified = 1 WHERE id = ? AND venue_id = ?', [$g['company_id'], $venue['id']]);
    }
    notice_add($venue, $g, 'Registrazione confermata', 'Da ora le tue prenotazioni arrivano in cucina.', 'pasti.php');
    return true;
}

/**
 * Sospende l'accesso: l'ospite non entra e non prenota più.
 * I pasti e le notti da domani in poi vengono disdetti; quelli di oggi e tutto lo storico restano,
 * così la cucina di oggi e i riepiloghi dei mesi passati non cambiano.
 * Restituisce ['meals' => pasti disdetti, 'nights' => notti disdette].
 */
function guest_suspend(int $venueId, int $guestId): array
{
    q('UPDATE ' . t('guests') . " SET status = 'bloccato', updated_at = ? WHERE id = ? AND venue_id = ?", [now(), $guestId, $venueId]);
    $meals = q(
        'UPDATE ' . t('bookings') . " SET status = 'disdetto', updated_at = ? WHERE venue_id = ? AND guest_id = ? AND day > ? AND status IN ('prenotato', 'confermato')",
        [now(), $venueId, $guestId, today()]
    )->rowCount();
    $nights = q(
        'UPDATE ' . t('nights') . " SET status = 'disdetta', updated_at = ? WHERE venue_id = ? AND guest_id = ? AND day > ? AND status <> 'disdetta'",
        [now(), $venueId, $guestId, today()]
    )->rowCount();
    q(
        'UPDATE ' . t('requests') . " SET status = 'rifiutata', staff_note = 'Accesso sospeso', handled_at = ? WHERE venue_id = ? AND guest_id = ? AND status = 'attesa'",
        [now(), $venueId, $guestId]
    );
    return ['meals' => $meals, 'nights' => $nights];
}

/** Quanti pasti (non disdetti) e quante notti ha l'ospite in tutto: serve per avvisare prima di eliminarlo. */
function guest_history_count(int $venueId, int $guestId): array
{
    return [
        'meals' => (int) q_value('SELECT COUNT(*) FROM ' . t('bookings') . " WHERE venue_id = ? AND guest_id = ? AND status IN ('prenotato', 'confermato')", [$venueId, $guestId]),
        'nights' => (int) q_value('SELECT COUNT(*) FROM ' . t('nights') . " WHERE venue_id = ? AND guest_id = ? AND status <> 'disdetta'", [$venueId, $guestId]),
    ];
}

/**
 * Condizione SQL per gli ospiti che entrano nei conteggi (cucina, cruscotto, riepilogo):
 * tutti tranne chi aspetta ancora la conferma. Un ospite sospeso resta nei conti di ciò che ha già consumato.
 */
const PF_GUEST_COUNTED = "g.status <> 'attesa'";

/* =====================================================================
 * Menù e orari limite
 * ===================================================================== */

/** Giorno scritto per esteso e in minuscolo ("martedì 1 dicembre"): negli avvisi che restano, «domani» invecchia. */
function day_abs(string $day): string
{
    return mb_strtolower(day_it($day));
}

/** Il locale serve quel pasto in quel giorno? */
function meal_served(array $venue, string $day, string $meal): bool
{
    $s = $venue['settings'];
    return in_array($meal, (array) $s['meals'], true) && !in_array((int) date('N', (int) strtotime($day)), array_map('intval', (array) $s['closed_days']), true)
        && !in_array($day, (array) ($s['closed_dates'] ?? []), true);
}

function menu_decode(array $row): array
{
    $d = json_decode((string) $row['data'], true);
    $d = is_array($d) ? $d : [];
    $row['data'] = [
        'formulas' => array_values((array) ($d['formulas'] ?? [])),
        'courses' => (array) ($d['courses'] ?? []) + ['primo' => [], 'secondo' => [], 'contorno' => []],      // l'ordine è quello salvato (antipasti prima dei primi)
        'drinks' => array_values((array) ($d['drinks'] ?? [])),
        'extras' => array_values((array) ($d['extras'] ?? [])),
        'price' => max(0.0, (float) ($d['price'] ?? 0)),      // prezzo del pasto quando il menù è una foto
        'labels' => (array) ($d['labels'] ?? []),              // nomi delle portate al momento del salvataggio (per le sezioni poi tolte)
    ];
    return $row;
}

/**
 * Importo di un pasto confermato senza scelta dei piatti (menù in foto, pasto segnato dalla reception).
 * Con il menù in foto vale il prezzo indicato sul menù; negli altri casi resta da definire (null).
 */
function meal_default_amount(array $venue, ?array $menu): ?float
{
    if ((string) $venue['settings']['price_mode'] === 'nessuno' || !$menu || $menu['mode'] !== 'foto') {
        return null;
    }
    $p = (float) ($menu['data']['price'] ?? 0);
    return $p > 0 ? round($p, 2) : null;
}

function menu_get(int $venueId, string $day, string $meal, bool $fresh = false): ?array
{
    static $cache = [];
    $k = $venueId . '|' . $day . '|' . $meal;
    if ($fresh || !array_key_exists($k, $cache)) {
        $row = q_one('SELECT * FROM ' . t('menus') . ' WHERE venue_id = ? AND day = ? AND meal = ?', [$venueId, $day, $meal]);
        $cache[$k] = $row ? menu_decode($row) : null;
    }
    return $cache[$k];
}

/** Contenuto iniziale di un menù nuovo: formule, bevande e voci finali dalle impostazioni del locale. */
function menu_blank(array $venue): array
{
    $s = $venue['settings'];
    // Come bevande e voci finali: i piatti del listino delle sezioni «in ogni menù» entrano già, poi si tolgono quelli che mancano.
    $courses = [];
    $defs = venue_courses($venue);
    $priced = $s['price_mode'] === 'piatto';      // senza prezzi i piatti entrano senza importo
    foreach (venue_course_keys($venue) as $k) {
        $courses[$k] = venue_uses_listino($venue) && !empty($defs[$k]['auto'])
            ? array_map(static fn ($x) => ['id' => (string) ($x['id'] ?? substr(bin2hex(random_bytes(5)), 0, 8)), 'name' => (string) $x['name'], 'price' => $priced ? max(0, (float) ($x['price'] ?? 0)) : 0, 'allergens' => array_values((array) ($x['allergens'] ?? []))], $defs[$k]['items'])
            : [];
    }
    return [
        'formulas' => feature('formule', $venue) && $s['price_mode'] === 'formule' ? array_values((array) $s['formulas']) : [],
        'courses' => $courses + ['primo' => [], 'secondo' => [], 'contorno' => []],
        'drinks' => array_values((array) $s['drinks']),
        'extras' => array_values((array) $s['extras']),
        'price' => 0,
    ];
}

/** Prezzo da proporre per un menù in foto: quello dell'ultimo menù in foto dello stesso pasto, altrimenti la prima formula. */
function menu_photo_price_default(array $venue, string $meal): float
{
    $rows = q('SELECT data FROM ' . t('menus') . " WHERE venue_id = ? AND meal = ? AND mode = 'foto' ORDER BY day DESC LIMIT 5", [$venue['id'], $meal])->fetchAll(PDO::FETCH_COLUMN);
    foreach ($rows as $json) {
        $p = (float) (json_decode((string) $json, true)['price'] ?? 0);
        if ($p > 0) {
            return $p;
        }
    }
    $s = $venue['settings'];
    return $s['price_mode'] === 'formule' ? max(0.0, (float) (((array) $s['formulas'])[0]['price'] ?? 0)) : 0.0;
}

/** Quanti giorni prima del pasto scade l'orario limite: 0 lo stesso giorno, 1 il giorno prima, 2 due giorni prima. */
function cutoff_days(array $venue, string $meal): int
{
    return max(0, min(2, (int) ($venue['settings']['cutoff_days_' . $meal] ?? 0)));
}

/** Momento dell'orario limite per un'ora data ("HH:MM"), tenendo conto dei giorni di anticipo del locale. */
function cutoff_at(array $venue, string $day, string $meal, string $time): int
{
    if (!valid_time($time)) {
        $time = $meal === 'pranzo' ? '10:30' : '16:30';
    }
    return (int) strtotime(day_add($day, -cutoff_days($venue, $meal)) . ' ' . $time . ':00');
}

/** Orario limite per rispondere (timestamp). Se il menù pubblicato ne indica uno, vale quello. */
function meal_cutoff(array $venue, string $day, string $meal, ?array $menu = null): int
{
    $menu ??= menu_get((int) $venue['id'], $day, $meal);
    $time = $menu && $menu['cutoff'] && $menu['status'] !== 'bozza' ? hm((string) $menu['cutoff']) : (string) ($venue['settings']['cutoff_' . $meal] ?? '');
    return cutoff_at($venue, $day, $meal, $time);
}

/**
 * Orario limite da scrivere dopo «entro le»: "10:30" se è lo stesso giorno del pasto,
 * altrimenti con il giorno, "18:00 di oggi" oppure "18:00 di lunedì 7 dicembre".
 */
function cutoff_hm(array $venue, string $day, string $meal, ?array $menu = null): string
{
    $ts = meal_cutoff($venue, $day, $meal, $menu);
    $d = date('Y-m-d', $ts);
    return date('H:i', $ts) . ($d === $day ? '' : ' di ' . day_it($d, 'rel'));
}

/** Regola generale del locale, senza un giorno preciso: "10:30", "18:00 del giorno prima". */
function cutoff_rule(array $venue, string $meal): string
{
    $n = cutoff_days($venue, $meal);
    return hm((string) $venue['settings']['cutoff_' . $meal]) . ($n === 1 ? ' del giorno prima' : ($n === 2 ? ' di due giorni prima' : ''));
}

function meal_open(array $venue, string $day, string $meal, ?array $menu = null): bool
{
    return time() < meal_cutoff($venue, $day, $meal, $menu);
}

/**
 * Salva il menù (bozza o già pubblicato). $f: mode, cutoff, show_prices, note, data, photo.
 * Restituisce l'id.
 */
function menu_save(array $venue, string $day, string $meal, array $f): int
{
    $cur = menu_get((int) $venue['id'], $day, $meal, true);
    // Nomi delle portate usate: se poi una sezione del listino viene tolta, il menù (e la cucina) li ritrova qui.
    $labels = [];
    foreach ((array) ($f['data']['courses'] ?? []) as $k => $list) {
        if ($list) {
            $labels[(string) $k] = [course_label($venue, $cur ?? ['data' => $f['data']], (string) $k), course_label($venue, $cur ?? ['data' => $f['data']], (string) $k, true)];
        }
    }
    $f['data']['labels'] = $labels;
    $json = json_encode($f['data'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    if ($cur) {
        q(
            'UPDATE ' . t('menus') . ' SET mode = ?, cutoff = ?, show_prices = ?, note = ?, data = ?, photo = ?, updated_at = ? WHERE id = ?',
            [$f['mode'], $f['cutoff'], $f['show_prices'] ? 1 : 0, $f['note'], $json, $f['photo'], now(), $cur['id']]
        );
        $id = (int) $cur['id'];
    } else {
        q(
            'INSERT INTO ' . t('menus') . ' (venue_id, day, meal, status, mode, cutoff, show_prices, note, data, photo, created_at, updated_at)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
            [$venue['id'], $day, $meal, 'bozza', $f['mode'], $f['cutoff'], $f['show_prices'] ? 1 : 0, $f['note'], $json, $f['photo'], now(), now()]
        );
        $id = (int) db()->lastInsertId();
    }
    menu_get((int) $venue['id'], $day, $meal, true);
    return $id;
}

/** Pubblica il menù e avvisa chi ha prenotato quel pasto. Restituisce quanti ospiti sono stati avvisati. */
function menu_publish(array $venue, string $day, string $meal): int
{
    $menu = menu_get((int) $venue['id'], $day, $meal, true);
    if (!$menu) {
        return 0;
    }
    $was = (string) $menu['status'];
    q('UPDATE ' . t('menus') . " SET status = 'pubblicato', published_at = COALESCE(published_at, ?), closed_at = NULL, updated_at = ? WHERE id = ?", [now(), now(), $menu['id']]);
    $menu = menu_get((int) $venue['id'], $day, $meal, true);
    $limit = cutoff_hm($venue, $day, $meal, $menu);
    $mealOf = $meal === 'pranzo' ? 'del pranzo' : 'della cena';
    $href = 'menu.php?g=' . $day . '&p=' . $meal;
    if ($was === 'chiuso') {
        // Riapertura: chi era stato disdetto per non aver risposto torna prenotato e viene avvisato.
        $back = q(
            'SELECT g.*, b.id AS booking_id FROM ' . t('bookings') . ' b JOIN ' . t('guests') . " g ON g.id = b.guest_id
             WHERE b.venue_id = ? AND b.day = ? AND b.meal = ? AND b.status = 'scaduto'",
            [$venue['id'], $day, $meal]
        )->fetchAll();
        foreach ($back as $g) {
            q('UPDATE ' . t('bookings') . " SET status = 'prenotato', updated_at = ? WHERE id = ? AND status = 'scaduto'", [now(), $g['booking_id']]);
            if ($g['status'] === 'confermato') {
                notice_add($venue, $g, 'Puoi ancora rispondere: menù ' . $mealOf . ' di ' . day_abs($day), 'Le risposte sono di nuovo aperte fino alle ' . $limit . '.', $href);
            }
        }
        return count($back);
    }
    if ($was !== 'bozza') {
        return 0;
    }
    $guests = q(
        'SELECT g.* FROM ' . t('bookings') . ' b JOIN ' . t('guests') . " g ON g.id = b.guest_id
         WHERE b.venue_id = ? AND b.day = ? AND b.meal = ? AND b.status = 'prenotato' AND g.status = 'confermato'",
        [$venue['id'], $day, $meal]
    )->fetchAll();
    foreach ($guests as $g) {
        notice_add(
            $venue,
            $g,
            'È pronto il menù ' . $mealOf . ' di ' . day_abs($day),
            'Guardalo e rispondi entro le ' . $limit . (!empty($venue['settings']['auto_cancel']) ? ': dopo, il pasto viene disdetto.' : '.'),
            $href
        );
    }
    return count($guests);
}

/**
 * Dopo la modifica di un menù già uscito, rimette in pari le scelte fatte dagli ospiti.
 *  - piatto o formula rinominati, o con un prezzo diverso: la scelta e l'importo si aggiornano da soli;
 *  - piatto o formula tolti: se si può ancora rispondere, l'ospite torna «prenotato» e riceve l'avviso di scegliere di nuovo;
 *    a risposte chiuse la scelta di prima resta com'è (e viene contata in 'stale').
 * Restituisce ['reset' => , 'updated' => , 'stale' => ].
 */
function menu_reconcile(array $venue, array $menu): array
{
    $out = ['reset' => 0, 'updated' => 0, 'stale' => 0];
    if ($menu['status'] === 'bozza') {
        return $out;
    }
    $day = (string) $menu['day'];
    $meal = (string) $menu['meal'];
    if ($menu['mode'] !== 'scelta') {
        // Menù in foto: i pasti confermati prendono il prezzo del pasto indicato sul menù.
        $price = meal_default_amount($venue, $menu);
        if ($price !== null) {
            $out['updated'] = q(
                'UPDATE ' . t('bookings') . " SET amount = ?, updated_at = ? WHERE venue_id = ? AND day = ? AND meal = ? AND status = 'confermato' AND (amount IS NULL OR amount <> ?)",
                [$price, now(), $venue['id'], $day, $meal, $price]
            )->rowCount();
        }
        return $out;
    }
    $data = $menu['data'];
    $open = $menu['status'] === 'pubblicato' && meal_open($venue, $day, $meal, $menu);
    $limit = cutoff_hm($venue, $day, $meal, $menu);
    $rows = q(
        'SELECT g.*, b.id AS booking_id, b.choices, b.amount FROM ' . t('bookings') . ' b JOIN ' . t('guests') . " g ON g.id = b.guest_id
         WHERE b.venue_id = ? AND b.day = ? AND b.meal = ? AND b.status = 'confermato' AND b.choices <> ''",
        [$venue['id'], $day, $meal]
    )->fetchAll();
    foreach ($rows as $r) {
        $c = choices_decode((string) $r['choices']);
        $n = $c;
        $gone = false;
        if ($c['formula']) {
            $f = find_by_id($data['formulas'], (string) $c['formula']['id']);
            $gone = !$f;
            if ($f) {
                $n['formula'] = ['id' => (string) $f['id'], 'name' => (string) $f['name'], 'price' => (float) ($f['price'] ?? 0)];
            }
        }
        foreach ((array) $c['dishes'] as $course => $d) {
            $x = find_by_id((array) ($data['courses'][$course] ?? []), (string) ($d['id'] ?? ''));
            if (!$x) {
                $gone = true;
                continue;
            }
            $n['dishes'][$course] = ['id' => (string) $x['id'], 'name' => (string) $x['name'], 'price' => (float) ($x['price'] ?? 0)];
        }
        if ($gone) {
            if (!$open) {
                $out['stale']++;
                continue;
            }
            q('UPDATE ' . t('bookings') . " SET status = 'prenotato', choices = '', amount = NULL, answered_at = NULL, updated_at = ? WHERE id = ?", [now(), $r['booking_id']]);
            if ($r['status'] === 'confermato') {
                notice_add(
                    $venue,
                    $r,
                    'Il menù ' . ($meal === 'pranzo' ? 'del pranzo' : 'della cena') . ' di ' . day_abs($day) . ' è cambiato',
                    'Un piatto che avevi scelto non c\'è più: scegli di nuovo entro le ' . $limit . '.',
                    'menu.php?g=' . $day . '&p=' . $meal
                );
            }
            $out['reset']++;
            continue;
        }
        // Bevande ed extra tolti dal menù si perdono senza chiedere di nuovo: non cambiano il piatto.
        $n['drink'] = $c['drink'] && find_by_id($data['drinks'], (string) $c['drink']['id']) ? $c['drink'] : null;
        $n['extras'] = array_values(array_filter((array) $c['extras'], static fn ($x) => (bool) find_by_id($data['extras'], (string) ($x['id'] ?? ''))));
        $amount = choices_amount($venue, $n, $menu);
        $same = $n == $c && ($amount === null ? $r['amount'] === null : $r['amount'] !== null && abs((float) $r['amount'] - $amount) < 0.005);
        if (!$same) {
            q('UPDATE ' . t('bookings') . ' SET choices = ?, amount = ?, updated_at = ? WHERE id = ?', [json_encode($n, JSON_UNESCAPED_UNICODE), $amount, now(), $r['booking_id']]);
            $out['updated']++;
        }
    }
    return $out;
}

/** Chiude i menù arrivati all'orario limite e, se previsto, disdice chi non ha risposto. */
function menus_close_due(?int $venueId): void
{
    $sql = 'SELECT * FROM ' . t('menus') . " WHERE status = 'pubblicato' AND day <= ?" . ($venueId !== null ? ' AND venue_id = ?' : '');
    $until = day_add(today(), 2);      // con l'orario limite il giorno prima, si chiudono anche i menù dei giorni dopo
    $rows = q($sql, $venueId !== null ? [$until, $venueId] : [$until])->fetchAll();
    foreach ($rows as $m) {
        $venue = venue_get((int) $m['venue_id']);
        if (!$venue || time() < meal_cutoff($venue, (string) $m['day'], (string) $m['meal'], $m)) {
            continue;
        }
        if (q('UPDATE ' . t('menus') . " SET status = 'chiuso', closed_at = ? WHERE id = ? AND status = 'pubblicato'", [now(), $m['id']])->rowCount() !== 1) {
            continue;   // già chiuso da un'altra richiesta
        }
        $closed = menu_get((int) $venue['id'], (string) $m['day'], (string) $m['meal'], true);
        // I pasti segnati dalla reception (ospite al telefono, senza smartphone) non aspettano una risposta:
        // all'orario limite passano tra i confermati, non tra i disdetti.
        q(
            'UPDATE ' . t('bookings') . " SET status = 'confermato', amount = COALESCE(amount, ?), updated_at = ?
             WHERE venue_id = ? AND day = ? AND meal = ? AND status = 'prenotato' AND source = 'staff'",
            [meal_default_amount($venue, $closed), now(), $venue['id'], $m['day'], $m['meal']]
        );
        if (empty($venue['settings']['auto_cancel'])) {
            continue;
        }
        $late = q(
            'SELECT g.*, b.id AS booking_id FROM ' . t('bookings') . ' b JOIN ' . t('guests') . " g ON g.id = b.guest_id
             WHERE b.venue_id = ? AND b.day = ? AND b.meal = ? AND b.status = 'prenotato'",
            [$venue['id'], $m['day'], $m['meal']]
        )->fetchAll();
        foreach ($late as $g) {
            q('UPDATE ' . t('bookings') . " SET status = 'scaduto', updated_at = ? WHERE id = ? AND status = 'prenotato'", [now(), $g['booking_id']]);
            notice_add(
                $venue,
                $g,
                ($m['meal'] === 'pranzo' ? 'Pranzo di ' . day_abs((string) $m['day']) . ' disdetto' : 'Cena di ' . day_abs((string) $m['day']) . ' disdetta'),
                'Non hai risposto entro l\'orario. Se vuoi mangiare, chiama la reception.',
                'pasti.php'
            );
        }
        if ($late) {
            pf_event((int) $venue['id'], 'disdette_automatiche', PF_MEALS[$m['meal']] . ' ' . $m['day'] . ': ' . count($late), 'sistema');
        }
    }
}

/** Allinea il locale all'ora corrente (una sola volta per richiesta). */
function venue_sync(array $venue): void
{
    static $done = [];
    if (!isset($done[$venue['id']])) {
        $done[$venue['id']] = true;
        menus_close_due((int) $venue['id']);
    }
}

/* =====================================================================
 * Prenotazioni dei pasti
 * ===================================================================== */

function booking_get(int $guestId, string $day, string $meal): ?array
{
    return q_one('SELECT * FROM ' . t('bookings') . ' WHERE guest_id = ? AND day = ? AND meal = ?', [$guestId, $day, $meal]);
}

/** Prenotazioni dell'ospite nel periodo, con chiave "giorno|pasto". */
function bookings_of_guest(int $guestId, string $from, string $to): array
{
    $out = [];
    foreach (q('SELECT * FROM ' . t('bookings') . ' WHERE guest_id = ? AND day BETWEEN ? AND ? ORDER BY day, meal DESC', [$guestId, $from, $to])->fetchAll() as $b) {
        $out[$b['day'] . '|' . $b['meal']] = $b;
    }
    return $out;
}

function booking_active(?array $b): bool
{
    return $b !== null && in_array($b['status'], ['prenotato', 'confermato'], true);
}

/**
 * Segna o toglie la presenza a un pasto.
 * Esiti: 'ok' fatto · 'same' nessun cambiamento · 'richiesta' serve l'approvazione (orario scaduto) · 'no' non consentito
 * · 'pieno' posti esauriti (solo per l'ospite: la reception può sempre aggiungere).
 */
function booking_toggle(array $venue, array $guest, string $day, string $meal, bool $on, bool $byStaff = false): string
{
    if (!valid_day($day) || !isset(PF_MEALS[$meal])) {
        return 'no';
    }
    $b = booking_get((int) $guest['id'], $day, $meal);
    if ($on === booking_active($b)) {
        return 'same';
    }
    $menu = menu_get((int) $venue['id'], $day, $meal);
    $open = meal_open($venue, $day, $meal, $menu);
    if (!$byStaff) {
        if ($day < today() || $day > day_add(today(), (int) $venue['settings']['horizon']) || !meal_served($venue, $day, $meal)) {
            return 'no';
        }
        if ($on && $open && meal_full($venue, $day, $meal)) {
            return 'pieno';
        }
        if (!$open) {
            $kind = $on ? 'aggiunta' : 'disdetta';
            $pending = q_value(
                'SELECT id FROM ' . t('requests') . " WHERE guest_id = ? AND day = ? AND meal = ? AND kind = ? AND status = 'attesa'",
                [$guest['id'], $day, $meal, $kind]
            );
            if (!$pending) {
                request_add((int) $venue['id'], (int) $guest['id'], $kind, $b ? (int) $b['id'] : null, $day, $meal, '');
            }
            return 'richiesta';
        }
    }
    if ($on) {
        // La reception che aggiunge un pasto a menù già uscito lo conferma direttamente.
        $status = $byStaff && (!$open || ($menu && $menu['status'] !== 'bozza')) ? 'confermato' : 'prenotato';
        $id = booking_write((int) $venue['id'], (int) $guest['id'], $day, $meal, $status, $byStaff ? 'staff' : 'ospite');
        if ($status === 'confermato' && ($amount = meal_default_amount($venue, $menu)) !== null) {
            q('UPDATE ' . t('bookings') . ' SET amount = ? WHERE id = ?', [$amount, $id]);
        }
    } else {
        q('UPDATE ' . t('bookings') . " SET status = 'disdetto', updated_at = ? WHERE id = ?", [now(), $b['id']]);
        q('UPDATE ' . t('requests') . " SET status = 'rifiutata', staff_note = 'Pasto disdetto', handled_at = ? WHERE booking_id = ? AND status = 'attesa'", [now(), $b['id']]);
    }
    return 'ok';
}

/** Crea o riporta in vita la prenotazione (azzera scelte e varianti). */
function booking_write(int $venueId, int $guestId, string $day, string $meal, string $status, string $source): int
{
    // La società è quella che l'ospite ha in questo momento: il riepilogo del mese la legge da qui.
    $companyId = q_value('SELECT company_id FROM ' . t('guests') . ' WHERE id = ? AND venue_id = ?', [$guestId, $venueId]);
    q(
        'INSERT INTO ' . t('bookings') . " (venue_id, guest_id, company_id, day, meal, status, choices, source, created_at, updated_at) VALUES (?, ?, ?, ?, ?, ?, '', ?, ?, ?)
         ON DUPLICATE KEY UPDATE status = VALUES(status), company_id = VALUES(company_id), choices = '', amount = NULL, variant = '', variant_status = '', answered_at = NULL, source = VALUES(source), updated_at = VALUES(updated_at)",
        [$venueId, $guestId, $companyId !== null ? (int) $companyId : null, $day, $meal, $status, $source, now(), now()]
    );
    return (int) q_value('SELECT id FROM ' . t('bookings') . ' WHERE guest_id = ? AND day = ? AND meal = ?', [$guestId, $day, $meal]);
}

/** Il locale usa le formule a prezzo fisso per questo menù? */
function menu_uses_formulas(array $venue, array $menu): bool
{
    return $menu['mode'] === 'scelta' && feature('formule', $venue) && $venue['settings']['price_mode'] === 'formule' && count($menu['data']['formulas']) > 0;
}

/** Portate del menù che hanno almeno un piatto. */
function menu_courses(array $menu): array
{
    return array_keys(array_filter($menu['data']['courses'], static fn ($list) => is_array($list) && count($list) > 0));
}

/**
 * Sezioni del listino del locale, in ordine: antipasti, primi, secondi, contorni, poi quelle aggiunte dal locale.
 * Ognuna: label (sezione), one (un piatto), auto (i piatti entrano in ogni menù nuovo), items (piatti con prezzo e allergeni), custom.
 */
function venue_courses(array $venue): array
{
    static $cache = [];
    $raw = (array) ($venue['settings']['courses'] ?? []);
    $ck = (int) ($venue['id'] ?? 0) . '|' . md5((string) json_encode($raw));
    if (isset($cache[$ck])) {
        return $cache[$ck];
    }
    $saved = [];
    foreach ($raw as $c) {
        if (is_array($c) && preg_match('/^[a-z0-9]{2,16}$/', (string) ($c['key'] ?? ''))) {
            $saved[(string) $c['key']] = $c;
        }
    }
    $items = static fn (array $c): array => array_values(array_filter((array) ($c['items'] ?? []), static fn ($x) => is_array($x) && trim((string) ($x['name'] ?? '')) !== ''));
    $out = [];
    foreach (PF_COURSE_BUILTIN as $k => [$label, $one]) {
        $c = $saved[$k] ?? [];
        $out[$k] = ['label' => $label, 'one' => $one, 'auto' => (bool) ($c['auto'] ?? true), 'items' => $items($c), 'custom' => false];
    }
    foreach ($saved as $k => $c) {
        $label = trim((string) ($c['label'] ?? ''));
        if (!isset(PF_COURSE_BUILTIN[$k]) && $label !== '') {
            $out[$k] = ['label' => $label, 'one' => $label, 'auto' => (bool) ($c['auto'] ?? true), 'items' => $items($c), 'custom' => true];
        }
    }
    return $cache[$ck] = $out;
}

/** Il locale usa il listino a categorie? Con il prezzo per piatto e senza prezzi sì; con le formule no (le formule contano primo, secondo e contorno). */
function venue_uses_listino(array $venue): bool
{
    return in_array((string) $venue['settings']['price_mode'], ['piatto', 'nessuno'], true);
}

/**
 * Portate che si compongono nei menù. Con il prezzo per piatto o senza prezzi: tutte le categorie del listino
 * (antipasti e quelle del locale comprese); con le formule restano primo, secondo e contorno, come prima.
 */
function venue_course_keys(array $venue): array
{
    return venue_uses_listino($venue) ? array_keys(venue_courses($venue)) : array_keys(PF_COURSES);
}

/** Nome di una portata: dal listino del locale, altrimenti dal menù (sezione poi tolta), altrimenti la chiave. */
function course_label(array $venue, ?array $menu, string $key, bool $one = false): string
{
    $all = venue_courses($venue);
    if (isset($all[$key])) {
        return (string) $all[$key][$one ? 'one' : 'label'];
    }
    $snap = $menu['data']['labels'][$key] ?? null;
    if (is_array($snap) && (string) ($snap[0] ?? '') !== '') {
        return (string) ($one ? ($snap[1] ?? $snap[0]) : $snap[0]);
    }
    return mb_convert_case($key, MB_CASE_TITLE);
}

function find_by_id(array $list, string $id): ?array
{
    foreach ($list as $item) {
        if (is_array($item) && (string) ($item['id'] ?? '') === $id) {
            return $item;
        }
    }
    return null;
}

/**
 * Legge e controlla le scelte dell'ospite ($in: formula, path, dish[portata], drink, extras[]).
 * Restituisce [scelte, null] oppure [null, messaggio d'errore].
 */
function choices_read(array $venue, array $menu, array $in): array
{
    $data = $menu['data'];
    $c = ['formula' => null, 'path' => 0, 'dishes' => [], 'drink' => null, 'extras' => []];
    if ($menu['mode'] !== 'scelta') {
        return [$c, null];
    }
    $courses = menu_courses($menu);
    $need = $courses;
    $required = false;
    if (menu_uses_formulas($venue, $menu)) {
        $f = find_by_id($data['formulas'], (string) ($in['formula'] ?? ''));
        if (!$f) {
            return [null, 'Scegli la formula.'];
        }
        $paths = pf_formula_types()[(string) ($f['type'] ?? 'completo')][1] ?? [['primo', 'secondo', 'contorno']];
        $pi = count($paths) > 1 ? (int) ($in['path'] ?? -1) : 0;
        if (!isset($paths[$pi])) {
            return [null, 'Indica se prendi il primo oppure secondo e contorno.'];
        }
        $c['formula'] = ['id' => (string) $f['id'], 'name' => (string) $f['name'], 'price' => (float) ($f['price'] ?? 0)];
        $c['path'] = $pi;
        $need = array_values(array_intersect($paths[$pi], $courses));
        $required = true;
    }
    $dish = is_array($in['dish'] ?? null) ? $in['dish'] : [];
    foreach ($need as $course) {
        $d = find_by_id($data['courses'][$course], (string) ($dish[$course] ?? ''));
        if ($d) {
            $c['dishes'][$course] = ['id' => (string) $d['id'], 'name' => (string) $d['name'], 'price' => (float) ($d['price'] ?? 0)];
        } elseif ($required) {
            return [null, 'Scegli un piatto per: ' . mb_strtolower(course_label($venue, $menu, $course, true)) . '.'];
        }
    }
    if (!$c['dishes'] && $courses) {
        return [null, 'Scegli almeno un piatto.'];
    }
    if ($d = find_by_id($data['drinks'], (string) ($in['drink'] ?? ''))) {
        $c['drink'] = ['id' => (string) $d['id'], 'label' => (string) $d['label'], 'price' => (float) ($d['price'] ?? 0)];
    }
    foreach ((array) ($in['extras'] ?? []) as $id) {
        if (is_string($id) && ($x = find_by_id($data['extras'], $id))) {
            $c['extras'][] = ['id' => (string) $x['id'], 'label' => (string) $x['label'], 'price' => (float) ($x['price'] ?? 0)];
        }
    }
    return [$c, null];
}

/**
 * Importo del pasto secondo il modo di prezzo del locale (null se il locale non usa prezzi).
 * Con il menù in foto non ci sono piatti da sommare: vale il prezzo del pasto indicato sul menù.
 */
function choices_amount(array $venue, array $c, ?array $menu = null): ?float
{
    $mode = (string) $venue['settings']['price_mode'];
    if ($mode === 'nessuno') {
        return null;
    }
    if ($menu && $menu['mode'] === 'foto') {
        return meal_default_amount($venue, $menu);
    }
    $sum = 0.0;
    if ($mode === 'formule' && $c['formula']) {
        $sum += (float) $c['formula']['price'];
    } else {
        foreach ($c['dishes'] as $d) {
            $sum += (float) $d['price'];
        }
    }
    $sum += (float) ($c['drink']['price'] ?? 0);
    foreach ($c['extras'] as $x) {
        $sum += (float) $x['price'];
    }
    return round($sum, 2);
}

function choices_decode(?string $json): array
{
    $c = json_decode((string) $json, true);
    return is_array($c) ? $c + ['formula' => null, 'path' => 0, 'dishes' => [], 'drink' => null, 'extras' => []] : ['formula' => null, 'path' => 0, 'dishes' => [], 'drink' => null, 'extras' => []];
}

/** Riassunto leggibile delle scelte: "Penne all'arrabbiata · Patate al forno · Caffè". */
function choices_text(array $c): string
{
    $parts = [];
    foreach ((array) $c['dishes'] as $dish) {      // nell'ordine delle portate del menù
        if (!empty($dish['name'])) {
            $parts[] = (string) $dish['name'];
        }
    }
    if (!empty($c['drink']['label'])) {
        $parts[] = (string) $c['drink']['label'];
    }
    foreach ((array) $c['extras'] as $x) {
        $parts[] = (string) $x['label'];
    }
    return implode(' · ', $parts);
}

/**
 * Conferma il pasto con le scelte. Restituisce null oppure il messaggio d'errore.
 * $variant: testo della variante richiesta (facoltativo).
 * $dropVariant: toglie la variante che c'era. Senza questo, una variante già chiesta o approvata resta
 *   anche quando l'ospite cambia i piatti e conferma di nuovo.
 * $byStaff: la reception risponde per conto dell'ospite, anche dopo l'orario limite; la sua variante è già approvata.
 */
function booking_answer(array $venue, array $guest, array $menu, array $in, string $variant = '', bool $dropVariant = false, bool $byStaff = false): ?string
{
    $day = (string) $menu['day'];
    $meal = (string) $menu['meal'];
    if ($byStaff) {
        if ($menu['status'] === 'bozza') {
            return 'Il menù di questo pasto non è ancora pubblicato.';
        }
    } elseif ($menu['status'] !== 'pubblicato' || !meal_open($venue, $day, $meal, $menu)) {
        return 'L\'orario per rispondere è passato. Per cambiare chiama la reception.';
    }
    [$c, $err] = choices_read($venue, $menu, $in);
    if ($err !== null) {
        return $err;
    }
    $variant = feature('varianti', $venue) ? clean_text($variant, 500) : '';
    $prev = booking_get((int) $guest['id'], $day, $meal);
    if (!$byStaff && !booking_active($prev) && meal_full($venue, $day, $meal)) {
        return 'Posti esauriti per questo pasto. Se vuoi mangiare lo stesso chiama la reception.';
    }
    $had = $prev && booking_active($prev) && (string) $prev['variant'] !== '' && in_array($prev['variant_status'], ['attesa', 'approvata'], true);
    // Resta la variante di prima se non ne arriva una nuova (o arriva identica) e nessuno ha chiesto di toglierla.
    $keep = $had && !$dropVariant && ($variant === '' || $variant === (string) $prev['variant']);
    if ($keep) {
        [$variant, $vStatus] = [(string) $prev['variant'], (string) $prev['variant_status']];
    } else {
        $vStatus = $variant === '' ? '' : ($byStaff ? 'approvata' : 'attesa');
    }
    $id = booking_write((int) $venue['id'], (int) $guest['id'], $day, $meal, 'confermato', $byStaff ? 'staff' : 'ospite');
    q(
        'UPDATE ' . t('bookings') . ' SET choices = ?, amount = ?, variant = ?, variant_status = ?, answered_at = ? WHERE id = ?',
        [json_encode($c, JSON_UNESCAPED_UNICODE), choices_amount($venue, $c, $menu), $variant, $vStatus, now(), $id]
    );
    if (!$keep) {
        q(
            'UPDATE ' . t('requests') . " SET status = 'rifiutata', staff_note = ?, handled_at = ? WHERE booking_id = ? AND kind = 'variante' AND status = 'attesa'",
            [$variant === '' ? 'Variante tolta' : 'Sostituita da una nuova scelta', now(), $id]
        );
        if ($variant !== '' && !$byStaff) {
            request_add((int) $venue['id'], (int) $guest['id'], 'variante', $id, $day, $meal, $variant);
        }
    }
    // Una richiesta di aggiunta o disdetta rimasta in sospeso non ha più senso: il pasto ora è confermato.
    q(
        'UPDATE ' . t('requests') . " SET status = 'approvata', staff_note = 'Pasto confermato', handled_at = ? WHERE guest_id = ? AND day = ? AND meal = ? AND kind = 'aggiunta' AND status = 'attesa'",
        [now(), $guest['id'], $day, $meal]
    );
    return null;
}

/**
 * Dati per la cucina: totali per piatto e presenti divisi per società.
 * Conta chi è stato confermato dalla reception (anche se poi sospeso): resta fuori solo chi aspetta la conferma.
 * count['nochoice']: pasti confermati senza piatti scelti (segnati dalla reception, aggiunte approvate).
 */
function kitchen_data(array $venue, string $day, string $meal): array
{
    $rows = q(
        'SELECT b.*, g.first_name, g.last_name, g.phone, g.diets, g.needs, g.kitchen_note, c.name AS company, c.note AS company_note
         FROM ' . t('bookings') . ' b JOIN ' . t('guests') . ' g ON g.id = b.guest_id
         LEFT JOIN ' . t('companies') . " c ON c.id = b.company_id
         WHERE b.venue_id = ? AND b.day = ? AND b.meal = ? AND b.status IN ('prenotato', 'confermato') AND " . PF_GUEST_COUNTED . '
         ORDER BY (c.name IS NULL), c.name, g.last_name, g.first_name',
        [$venue['id'], $day, $meal]
    )->fetchAll();
    $totals = [];
    $groups = [];
    $menu = menu_get((int) $venue['id'], $day, $meal);
    $count = ['total' => 0, 'confirmed' => 0, 'waiting' => 0, 'diets' => 0, 'variants' => 0, 'nochoice' => 0];
    $bump = static function (array &$totals, string $section, string $name): void {
        $totals[$section][$name] = ($totals[$section][$name] ?? 0) + 1;
    };
    foreach ($rows as $r) {
        $c = choices_decode((string) $r['choices']);
        $tags = guest_tags($r);
        $count['total']++;
        $count[$r['status'] === 'confermato' ? 'confirmed' : 'waiting']++;
        if ($r['status'] === 'confermato' && !$c['dishes']) {
            $count['nochoice']++;
        }
        if (array_filter($tags, static fn ($t) => $t['type'] === 'diet')) {
            $count['diets']++;
        }
        if ($r['variant'] !== '' && $r['variant_status'] !== 'rifiutata') {
            $count['variants']++;
        }
        $picked = [];      // sezione => piatto, per mettere le note accanto al piatto giusto
        foreach ((array) $c['dishes'] as $course => $dish) {
            if (!empty($dish['name'])) {
                $label = course_label($venue, $menu, (string) $course);
                $bump($totals, $label, (string) $dish['name']);
                $picked[$label] = (string) $dish['name'];
            }
        }
        if (!empty($c['drink']['label']) && (float) ($c['drink']['price'] ?? 0) > 0) {
            $bump($totals, 'Bevande', (string) $c['drink']['label']);
        }
        foreach ((array) $c['extras'] as $x) {
            $bump($totals, 'Per finire', (string) $x['label']);
        }
        $key = (string) ($r['company'] ?? '');
        $groups[$key] ??= ['company' => $key !== '' ? $key : 'Senza società', 'note' => (string) ($r['company_note'] ?? ''), 'people' => []];
        $groups[$key]['people'][] = [
            'booking_id' => (int) $r['id'], 'guest_id' => (int) $r['guest_id'], 'name' => guest_name($r), 'phone' => (string) $r['phone'],
            'status' => (string) $r['status'], 'tags' => $tags, 'choice' => choices_text($c), 'formula' => (string) ($c['formula']['name'] ?? ''),
            'variant' => (string) $r['variant'], 'variant_status' => (string) $r['variant_status'], 'wa_sent' => $r['wa_sent_at'] !== null,
            'nochoice' => $r['status'] === 'confermato' && !$c['dishes'], 'source' => (string) $r['source'],
            'dishes' => $picked, 'diets' => guest_diets($r), 'needs' => trim((string) $r['needs']), 'knote' => trim((string) $r['kitchen_note']),
        ];
    }
    // Coperti senza registrazione (visitatori, esterni): contano nei coperti, senza piatti scelti.
    $extras = extras_list((int) $venue['id'], $day, $meal);
    $count['extra'] = array_sum(array_map(static fn ($x) => (int) $x['qty'], $extras));
    $count['total'] += $count['extra'];
    $count['confirmed'] += $count['extra'];
    $order = array_map(static fn ($k) => course_label($venue, $menu, $k), array_merge(array_keys(venue_courses($venue)), $menu ? array_keys($menu['data']['courses']) : []));
    $order = array_values(array_unique(array_merge($order, array_keys($totals), ['Bevande', 'Per finire'])));
    $order = array_merge(array_values(array_diff($order, ['Bevande', 'Per finire'])), ['Bevande', 'Per finire']);
    $sorted = [];
    foreach ($order as $section) {
        if (!empty($totals[$section])) {
            arsort($totals[$section]);
            $sorted[$section] = $totals[$section];
        }
    }
    return ['totals' => $sorted, 'groups' => array_values($groups), 'count' => $count, 'extras' => $extras];
}

/* =====================================================================
 * Richieste da approvare
 * ===================================================================== */

function request_add(int $venueId, int $guestId, string $kind, ?int $bookingId, ?string $day, string $meal, string $body): int
{
    q(
        'INSERT INTO ' . t('requests') . ' (venue_id, guest_id, kind, booking_id, day, meal, body, created_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?)',
        [$venueId, $guestId, $kind, $bookingId, $day, $meal, mb_substr($body, 0, 500), now()]
    );
    return (int) db()->lastInsertId();
}

function requests_pending_count(int $venueId): int
{
    return (int) q_value('SELECT COUNT(*) FROM ' . t('requests') . " WHERE venue_id = ? AND status = 'attesa'", [$venueId]);
}

function requests_list(int $venueId, string $status = 'attesa', int $limit = 100): array
{
    $where = $status === 'attesa' ? "r.status = 'attesa'" : "r.status <> 'attesa'";
    return q(
        'SELECT r.*, g.first_name, g.last_name, g.phone, c.name AS company, s.name AS staff_name
         FROM ' . t('requests') . ' r JOIN ' . t('guests') . ' g ON g.id = r.guest_id
         LEFT JOIN ' . t('companies') . ' c ON c.id = g.company_id LEFT JOIN ' . t('staff') . ' s ON s.id = r.handled_by
         WHERE r.venue_id = ? AND ' . $where . ' ORDER BY ' . ($status === 'attesa' ? 'r.day, r.created_at' : 'r.handled_at DESC') . ' LIMIT ' . max(1, $limit),
        [$venueId]
    )->fetchAll();
}

function request_kinds(): array
{
    return ['disdetta' => 'Disdetta', 'aggiunta' => 'Aggiunta', 'variante' => 'Variante', 'notte' => 'Notte'];
}

/** Frase che descrive la richiesta: "disdice la cena di mer 25 nov". */
function request_text(array $r): string
{
    $when = $r['day'] ? day_it((string) $r['day'], 'short') : '';
    $meal = $r['meal'] === 'pranzo' ? 'il pranzo' : ($r['meal'] === 'cena' ? 'la cena' : '');
    return match ((string) $r['kind']) {
        'disdetta' => 'disdice ' . $meal . ' di ' . $when . ' dopo l\'orario limite',
        'aggiunta' => 'chiede di aggiungere ' . $meal . ' di ' . $when . ' dopo l\'orario limite',
        'variante' => ($meal !== '' ? mb_substr($meal, 3) : 'pasto') . ' di ' . $when . ': ' . $r['body'],
        'notte' => 'disdice la notte di ' . $when,
        default => (string) $r['body'],
    };
}

/** Approva o rifiuta una richiesta, applica l'effetto e avvisa l'ospite. */
function request_handle(array $venue, int $id, bool $approve, string $note, int $staffId): bool
{
    $r = q_one('SELECT * FROM ' . t('requests') . " WHERE id = ? AND venue_id = ? AND status = 'attesa'", [$id, $venue['id']]);
    if (!$r) {
        return false;
    }
    q(
        'UPDATE ' . t('requests') . ' SET status = ?, staff_note = ?, handled_by = ?, handled_at = ? WHERE id = ?',
        [$approve ? 'approvata' : 'rifiutata', clean_text($note, 255), $staffId, now(), $id]
    );
    $guest = guest_get((int) $venue['id'], (int) $r['guest_id']);
    $day = (string) $r['day'];
    $meal = (string) $r['meal'];
    $what = ($meal === 'pranzo' ? 'pranzo' : 'cena') . ' di ' . day_abs($day);
    $title = '';
    switch ((string) $r['kind']) {
        case 'variante':
            q('UPDATE ' . t('bookings') . ' SET variant_status = ?, updated_at = ? WHERE id = ?', [$approve ? 'approvata' : 'rifiutata', now(), $r['booking_id']]);
            $title = 'Variante ' . ($approve ? 'approvata' : 'non disponibile') . ': ' . $what;
            break;
        case 'disdetta':
            if ($approve) {
                q('UPDATE ' . t('bookings') . " SET status = 'disdetto', updated_at = ? WHERE guest_id = ? AND day = ? AND meal = ?", [now(), $r['guest_id'], $day, $meal]);
            }
            $title = 'Disdetta ' . ($approve ? 'accettata' : 'non accettata') . ': ' . $what;
            break;
        case 'aggiunta':
            if ($approve) {
                $bid = booking_write((int) $venue['id'], (int) $r['guest_id'], $day, $meal, 'confermato', 'staff');
                if (($amount = meal_default_amount($venue, menu_get((int) $venue['id'], $day, $meal))) !== null) {
                    q('UPDATE ' . t('bookings') . ' SET amount = ? WHERE id = ?', [$amount, $bid]);
                }
            }
            $title = ($approve ? 'Ti aspettiamo: ' : 'Non riusciamo ad aggiungere: ') . $what;
            break;
        case 'notte':
            if ($approve) {
                q('UPDATE ' . t('nights') . " SET status = 'disdetta', updated_at = ? WHERE guest_id = ? AND day = ?", [now(), $r['guest_id'], $day]);
            }
            $title = 'Disdetta della notte di ' . day_abs($day) . ($approve ? ' accettata' : ' non accettata');
            break;
    }
    if ($guest && $title !== '') {
        notice_add($venue, $guest, $title, $approve ? '' : 'Per chiarimenti chiama la reception.', 'pasti.php');
    }
    return true;
}

/* =====================================================================
 * Avvisi agli ospiti
 * ===================================================================== */

/** Avviso nell'area ospiti e, se attivo e l'ospite ha un'email, anche per posta. */
function notice_add(array $venue, array $guest, string $title, string $body = '', string $href = ''): void
{
    q(
        'INSERT INTO ' . t('notices') . ' (venue_id, guest_id, title, body, href, created_at) VALUES (?, ?, ?, ?, ?, ?)',
        [$venue['id'], $guest['id'], mb_substr($title, 0, 160), mb_substr($body, 0, 500), mb_substr($href, 0, 190), now()]
    );
    if (feature('email', $venue) && (string) ($guest['email'] ?? '') !== '') {
        $text = 'Ciao ' . ($guest['first_name'] ?? '') . ",\n\n" . $title . ($body !== '' ? "\n" . $body : '')
            . "\n\nApri la tua area: " . guest_link($venue) . "\n\n" . $venue['name'];
        pf_mail_queue((int) $venue['id'], (string) $guest['email'], $venue['name'] . ': ' . $title, $text);
    }
}

function notices_unread(int $guestId): int
{
    return (int) q_value('SELECT COUNT(*) FROM ' . t('notices') . ' WHERE guest_id = ? AND read_at IS NULL', [$guestId]);
}

/* =====================================================================
 * Notti e camere (modulo Hotel)
 * ===================================================================== */

function nights_of_guest(int $guestId, string $from, string $to): array
{
    $out = [];
    foreach (q('SELECT n.*, r.name AS room FROM ' . t('nights') . ' n LEFT JOIN ' . t('rooms') . ' r ON r.id = n.room_id WHERE n.guest_id = ? AND n.day BETWEEN ? AND ?', [$guestId, $from, $to])->fetchAll() as $n) {
        $out[$n['day']] = $n;
    }
    return $out;
}

/**
 * L'ospite chiede o toglie una notte. Le notti già confermate si disdicono solo con l'approvazione della reception.
 * Esiti: 'ok' · 'same' · 'richiesta' · 'no'.
 */
function night_toggle(array $venue, array $guest, string $day, bool $on, bool $byStaff = false): string
{
    if (!valid_day($day) || (!$byStaff && ($day < today() || $day > day_add(today(), (int) $venue['settings']['horizon'])))) {
        return 'no';
    }
    $n = q_one('SELECT * FROM ' . t('nights') . ' WHERE guest_id = ? AND day = ?', [$guest['id'], $day]);
    $active = $n && $n['status'] !== 'disdetta';
    if ($on === $active) {
        return 'same';
    }
    if ($on) {
        q(
            'INSERT INTO ' . t('nights') . " (venue_id, guest_id, company_id, day, status, created_at, updated_at) VALUES (?, ?, ?, ?, ?, ?, ?)
             ON DUPLICATE KEY UPDATE status = VALUES(status), company_id = VALUES(company_id), room_id = NULL, updated_at = VALUES(updated_at)",
            [$venue['id'], $guest['id'], ($cid = q_value('SELECT company_id FROM ' . t('guests') . ' WHERE id = ?', [$guest['id']])) !== null ? (int) $cid : null, $day, $byStaff ? 'confermata' : 'richiesta', now(), now()]
        );
        return 'ok';
    }
    if ($n['status'] === 'confermata' && !$byStaff) {
        $pending = q_value('SELECT id FROM ' . t('requests') . " WHERE guest_id = ? AND day = ? AND kind = 'notte' AND status = 'attesa'", [$guest['id'], $day]);
        if (!$pending) {
            request_add((int) $venue['id'], (int) $guest['id'], 'notte', null, $day, '', '');
        }
        return 'richiesta';
    }
    q('DELETE FROM ' . t('nights') . ' WHERE id = ?', [$n['id']]);
    return 'ok';
}

function rooms_all(int $venueId, bool $activeOnly = true): array
{
    $rows = q('SELECT * FROM ' . t('rooms') . ' WHERE venue_id = ?' . ($activeOnly ? ' AND active = 1' : ''), [$venueId])->fetchAll();
    usort($rows, static fn ($a, $b) => strnatcasecmp((string) $a['name'], (string) $b['name']));
    return $rows;
}

/** Conferma le notti richieste dell'ospite (da oggi in poi) e assegna la camera. */
function nights_assign(int $venueId, int $guestId, ?int $roomId): int
{
    if ($roomId !== null && !q_value('SELECT 1 FROM ' . t('rooms') . ' WHERE id = ? AND venue_id = ?', [$roomId, $venueId])) {
        $roomId = null;
    }
    return q(
        'UPDATE ' . t('nights') . " SET status = 'confermata', room_id = ?, updated_at = ? WHERE venue_id = ? AND guest_id = ? AND day >= ? AND status <> 'disdetta'",
        [$roomId, now(), $venueId, $guestId, today()]
    )->rowCount();
}

/** Riassunto delle notti di un ospite da oggi: ['from' => , 'to' => , 'count' => , 'room_id' => ]. */
function nights_summary(int $guestId): array
{
    $rows = q('SELECT day, room_id FROM ' . t('nights') . " WHERE guest_id = ? AND day >= ? AND status <> 'disdetta' ORDER BY day", [$guestId, today()])->fetchAll();
    return ['from' => $rows[0]['day'] ?? null, 'to' => $rows ? $rows[count($rows) - 1]['day'] : null, 'count' => count($rows), 'room_id' => $rows[0]['room_id'] ?? null];
}

/** Occupazione: [id camera (0 = da assegnare)][giorno] => elenco di ospiti. */
function room_occupancy(int $venueId, string $from, string $to): array
{
    $out = [];
    $rows = q(
        'SELECT n.day, n.room_id, n.status, g.id AS guest_id, g.first_name, g.last_name FROM ' . t('nights') . ' n JOIN ' . t('guests') . " g ON g.id = n.guest_id
         WHERE n.venue_id = ? AND n.day BETWEEN ? AND ? AND n.status <> 'disdetta' ORDER BY g.last_name",
        [$venueId, $from, $to]
    )->fetchAll();
    foreach ($rows as $r) {
        $out[(int) ($r['room_id'] ?? 0)][$r['day']][] = $r;
    }
    return $out;
}

/* =====================================================================
 * Numeri e riepiloghi
 * ===================================================================== */

/** Clienti del mese: ospiti con almeno un pasto prenotato e non disdetto (è la misura dei piani). */
function venue_usage(int $venueId, ?string $ym = null): int
{
    $ym ??= date('Y-m');
    return (int) q_value(
        'SELECT COUNT(DISTINCT guest_id) FROM ' . t('bookings') . " WHERE venue_id = ? AND day BETWEEN ? AND ? AND status IN ('prenotato', 'confermato')",
        [$venueId, $ym . '-01', date('Y-m-t', (int) strtotime($ym . '-01'))]
    );
}

/** Numeri della giornata per il cruscotto. */
function day_stats(array $venue, string $day): array
{
    $id = (int) $venue['id'];
    $meal = static function (string $meal) use ($id, $day): array {
        $r = q_one(
            'SELECT COALESCE(SUM(b.status = \'confermato\'), 0) AS ok, COALESCE(SUM(b.status = \'prenotato\'), 0) AS wait FROM ' . t('bookings') . ' b
             JOIN ' . t('guests') . ' g ON g.id = b.guest_id WHERE b.venue_id = ? AND b.day = ? AND b.meal = ? AND ' . PF_GUEST_COUNTED,
            [$id, $day, $meal]
        );
        return ['ok' => (int) ($r['ok'] ?? 0) + extras_count($id, $day, $meal), 'wait' => (int) ($r['wait'] ?? 0)];
    };
    $night = q_one(
        'SELECT COUNT(*) AS guests, COUNT(DISTINCT n.room_id) AS rooms, COUNT(DISTINCT n.company_id) AS companies FROM ' . t('nights') . ' n
         JOIN ' . t('guests') . " g ON g.id = n.guest_id WHERE n.venue_id = ? AND n.day = ? AND n.status <> 'disdetta' AND " . PF_GUEST_COUNTED,
        [$id, $day]
    );
    return [
        'pranzo' => $meal('pranzo'), 'cena' => $meal('cena'),
        'nights' => ['guests' => (int) ($night['guests'] ?? 0), 'rooms' => (int) ($night['rooms'] ?? 0), 'companies' => (int) ($night['companies'] ?? 0)],
        'pending' => guests_pending_count($id), 'requests' => requests_pending_count($id),
    ];
}

/**
 * Riepilogo del mese per società e per ospite.
 * Contano i pasti confermati e quelli prenotati non disdetti, fino a oggi compreso, e le notti confermate.
 * La società è quella registrata su ogni pasto e su ogni notte: se un ospite cambia società a metà mese
 * compare sotto tutte e due, ciascuna con i suoi pasti. Chi è stato sospeso resta nel riepilogo.
 * 'senza' = pasti senza importo (segnati dalla reception o senza risposta): l'importo del mese è incompleto.
 */
function report_month(int $venueId, string $ym): array
{
    $from = $ym . '-01';
    $to = min(date('Y-m-t', (int) strtotime($from)), today());
    $names = [];
    foreach (q('SELECT id, name FROM ' . t('companies') . ' WHERE venue_id = ?', [$venueId])->fetchAll() as $c) {
        $names[(int) $c['id']] = (string) $c['name'];
    }
    $lines = [];     // "società|ospite" => riga
    $line = static function (array $r) use (&$lines, $names): string {
        $cid = isset($names[(int) ($r['company_id'] ?? 0)]) ? (int) $r['company_id'] : 0;
        $k = $cid . '|' . (int) $r['guest_id'];
        $lines[$k] ??= [
            'company_id' => $cid, 'id' => (int) $r['guest_id'], 'name' => guest_name($r), 'sort' => mb_strtolower($r['last_name'] . ' ' . $r['first_name']),
            'pranzi' => 0, 'cene' => 0, 'pasti' => 0, 'notti' => 0, 'totale' => 0.0, 'senza' => 0,
        ];
        return $k;
    };
    $meals = q(
        'SELECT g.id AS guest_id, g.first_name, g.last_name, b.company_id,
                SUM(b.meal = \'pranzo\') AS pranzi, SUM(b.meal = \'cena\') AS cene, COUNT(*) AS pasti, COALESCE(SUM(b.amount), 0) AS totale, SUM(b.amount IS NULL) AS senza
         FROM ' . t('bookings') . ' b JOIN ' . t('guests') . " g ON g.id = b.guest_id
         WHERE b.venue_id = ? AND b.day BETWEEN ? AND ? AND b.status IN ('prenotato', 'confermato') AND " . PF_GUEST_COUNTED . '
         GROUP BY g.id, g.first_name, g.last_name, b.company_id',
        [$venueId, $from, $to]
    )->fetchAll();
    foreach ($meals as $r) {
        $k = $line($r);
        foreach (['pranzi', 'cene', 'pasti', 'senza'] as $f) {
            $lines[$k][$f] += (int) $r[$f];
        }
        $lines[$k]['totale'] += (float) $r['totale'];
    }
    $nights = q(
        'SELECT g.id AS guest_id, g.first_name, g.last_name, n.company_id, COUNT(*) AS notti
         FROM ' . t('nights') . ' n JOIN ' . t('guests') . " g ON g.id = n.guest_id
         WHERE n.venue_id = ? AND n.day BETWEEN ? AND ? AND n.status = 'confermata' AND " . PF_GUEST_COUNTED . '
         GROUP BY g.id, g.first_name, g.last_name, n.company_id',
        [$venueId, $from, $to]
    )->fetchAll();
    foreach ($nights as $r) {
        $lines[$line($r)]['notti'] += (int) $r['notti'];     // anche chi dorme soltanto, senza pasti
    }
    $extras = q(
        'SELECT company_id, SUM(qty * (meal = \'pranzo\')) AS pranzi, SUM(qty * (meal = \'cena\')) AS cene, SUM(qty) AS pasti,
                COALESCE(SUM(qty * amount), 0) AS totale, SUM(qty * (amount IS NULL)) AS senza
         FROM ' . t('extras') . ' WHERE venue_id = ? AND day BETWEEN ? AND ? GROUP BY company_id',
        [$venueId, $from, $to]
    )->fetchAll();
    foreach ($extras as $r) {
        $cid = isset($names[(int) ($r['company_id'] ?? 0)]) ? (int) $r['company_id'] : 0;
        $k = $cid . '|extra';
        $lines[$k] ??= ['company_id' => $cid, 'id' => 0, 'name' => 'Coperti senza registrazione', 'sort' => "\u{10FFFF}", 'pranzi' => 0, 'cene' => 0, 'pasti' => 0, 'notti' => 0, 'totale' => 0.0, 'senza' => 0];
        foreach (['pranzi', 'cene', 'pasti', 'senza'] as $f) {
            $lines[$k][$f] += (int) $r[$f];
        }
        $lines[$k]['totale'] += (float) $r['totale'];
    }
    $companies = [];
    $grand = ['pranzi' => 0, 'cene' => 0, 'pasti' => 0, 'notti' => 0, 'totale' => 0.0, 'senza' => 0, 'ospiti' => 0];
    $people = [];
    foreach ($lines as $g) {
        $key = $g['company_id'];
        $companies[$key] ??= ['id' => $key, 'name' => $key ? $names[$key] : 'Senza società', 'pranzi' => 0, 'cene' => 0, 'pasti' => 0, 'notti' => 0, 'totale' => 0.0, 'senza' => 0, 'guests' => []];
        $companies[$key]['guests'][] = $g;
        foreach (['pranzi', 'cene', 'pasti', 'notti', 'totale', 'senza'] as $f) {
            $companies[$key][$f] += $g[$f];
            $grand[$f] += $g[$f];
        }
        if ($g['id'] > 0) {
            $people[$g['id']] = true;
        }
    }
    $grand['ospiti'] = count($people);
    foreach ($companies as &$c) {
        usort($c['guests'], static fn ($a, $b) => strcmp($a['sort'], $b['sort']));
    }
    unset($c);
    // Società in ordine di nome, «Senza società» in fondo.
    uasort($companies, static fn ($a, $b) => [$a['id'] === 0, mb_strtolower($a['name'])] <=> [$b['id'] === 0, mb_strtolower($b['name'])]);
    return ['from' => $from, 'to' => $to, 'companies' => array_values($companies), 'total' => $grand];
}

/* =====================================================================
 * Immagini caricate dallo staff (foto del menù)
 * ===================================================================== */

/**
 * Salva un'immagine in uploads/ con nome casuale. Controlla il tipo reale, la ricodifica
 * (via i metadati) e la riduce a 1600 px. Restituisce [nome file, null] oppure [null, errore].
 */
function pf_image_upload(array $file, string $tag = 'm'): array
{
    if (($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK || !is_uploaded_file((string) ($file['tmp_name'] ?? ''))) {
        return [null, ($file['error'] ?? 0) === UPLOAD_ERR_INI_SIZE ? 'La foto è troppo grande per questo server.' : 'Caricamento non riuscito. Riprova.'];
    }
    if ((int) $file['size'] > 8 * 1024 * 1024) {
        return [null, 'La foto supera gli 8 MB.'];
    }
    $info = @getimagesize((string) $file['tmp_name']);
    $types = [IMAGETYPE_JPEG => 'jpg', IMAGETYPE_PNG => 'png', IMAGETYPE_WEBP => 'webp'];
    if (!$info || !isset($types[$info[2]])) {
        return [null, 'Servono immagini JPG, PNG o WebP.'];
    }
    if ($info[0] < 1 || $info[1] < 1 || $info[0] * $info[1] > 40_000_000) {
        return [null, 'La foto è troppo grande (oltre 40 megapixel): riducila e riprova.'];      // prima di aprirla: un file piccolo può dichiarare misure enormi
    }
    $dir = CM_ROOT . '/uploads';
    if (!is_dir($dir) || !is_writable($dir)) {
        return [null, 'La cartella delle immagini non è scrivibile.'];
    }
    $name = $tag . '-' . bin2hex(random_bytes(10));
    if (function_exists('imagecreatefromstring') && ($src = @imagecreatefromstring((string) file_get_contents((string) $file['tmp_name'])))) {
        [$w, $h] = [imagesx($src), imagesy($src)];
        if ($info[2] === IMAGETYPE_JPEG && function_exists('exif_read_data')) {
            $o = (int) (@exif_read_data((string) $file['tmp_name'])['Orientation'] ?? 1);
            $deg = [3 => 180, 6 => -90, 8 => 90][$o] ?? 0;
            if ($deg !== 0 && ($rot = imagerotate($src, $deg, 0))) {
                $src = $rot;
                [$w, $h] = [imagesx($src), imagesy($src)];
            }
        }
        $scale = min(1, 1600 / max($w, $h));
        $dst = imagecreatetruecolor(max(1, (int) round($w * $scale)), max(1, (int) round($h * $scale)));
        imagefill($dst, 0, 0, (int) imagecolorallocate($dst, 255, 255, 255));
        imagecopyresampled($dst, $src, 0, 0, 0, 0, imagesx($dst), imagesy($dst), $w, $h);
        $ok = imagejpeg($dst, $dir . '/' . $name . '.jpg', 84);
        return $ok ? [$name . '.jpg', null] : [null, 'Salvataggio della foto non riuscito.'];
    }
    if (function_exists('imagecreatefromstring')) {
        return [null, 'Questa immagine non si apre: salvala di nuovo come JPG e riprova.'];      // mai salvare un file che non è un'immagine vera
    }
    $full = $name . '.' . $types[$info[2]];
    return move_uploaded_file((string) $file['tmp_name'], $dir . '/' . $full) ? [$full, null] : [null, 'Salvataggio della foto non riuscito.'];
}

function pf_image_delete(string $name): void
{
    if (preg_match('/^[a-z0-9-]+\.(jpg|png|webp)$/', $name)) {
        @unlink(CM_ROOT . '/uploads/' . $name);
    }
}

/* =====================================================================
 * Email di servizio per lo staff
 * ===================================================================== */

/** Invia al titolare il collegamento per confermare l'email (valido 7 giorni). */
function venue_verify_send(int $venueId, string $email, string $name): void
{
    $token = pf_token_create('verifica', $venueId, 7 * 86400);
    pf_mail_queue(
        $venueId,
        $email,
        'Conferma la tua email · ChiMangia',
        "Ciao $name,\n\ngrazie per aver provato ChiMangia. Per confermare questa email apri il collegamento:\n"
        . site_url('accedi/verifica.php?t=' . $token) . "\n\nIl collegamento vale 7 giorni. Se non hai creato tu l'account, ignora questo messaggio.\n\nChiMangia"
    );
}

/** Invia allo staff il collegamento per scegliere una nuova password (valido un'ora). */
function staff_reset_send(array $staff): void
{
    $token = pf_token_create('staff_reset', (int) $staff['id'], 3600);
    pf_mail_queue(
        (int) $staff['venue_id'],
        (string) $staff['email'],
        'Nuova password · ChiMangia',
        'Ciao ' . $staff['name'] . ",\n\nper scegliere una nuova password apri il collegamento:\n" . site_url('accedi/reimposta.php?t=' . $token)
        . "\n\nVale un'ora e si può usare una sola volta. Se non l'hai chiesto tu, ignora questo messaggio.\n\nChiMangia"
    );
}
