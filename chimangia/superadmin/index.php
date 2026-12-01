<?php
/** Super admin · Clienti: numeri d'insieme, elenco dei locali e creazione di un nuovo cliente. */
declare(strict_types=1);

require dirname(__DIR__) . '/app/platform/core.php';
require_once CM_APP . '/platform/maint.php';
require_once CM_APP . '/platform/demo.php';
pf_boot('super', '../');
require __DIR__ . '/_guard.php';

$new = ['venue' => '', 'kind' => 'ristorante', 'owner' => '', 'email' => '', 'status' => 'prova', 'hotel' => false];
$error = '';

if (is_post()) {
    pf_csrf_check();
    if (post('azione') === 'demo_crea') {
        try {
            $demo = demo_create();
            pf_event($demo['venue_id'], 'demo_creata', 'locale dimostrativo con le date di oggi');
            audit('piattaforma_demo_creata', 'Locanda Demo');
            pf_flash('ok', 'Locale demo pronto, con le date di oggi. Password di tutti gli accessi dimostrativi: ' . $demo['password']);
        } catch (Throwable $e) {
            log_message('Demo non creata: ' . $e->getMessage());
            pf_flash('error', $e instanceof RuntimeException ? $e->getMessage() : 'Non è stato possibile creare il locale demo. Il dettaglio è nel registro errori.');
        }
        redirect('index.php#demo');
    }
    if (post('azione') === 'demo_elimina') {
        $n = demo_delete();
        audit('piattaforma_demo_eliminata', (string) $n);
        pf_flash('info', $n > 0 ? 'Locale demo eliminato con tutti i suoi dati.' : 'Non c\'era nessun locale demo da eliminare.');
        redirect('index.php#demo');
    }
    if (post('azione') === 'nuovo') {
        $new = [
            'venue' => clean_text(post('venue'), 160), 'kind' => post('kind'), 'owner' => clean_text(post('owner'), 120),
            'email' => mb_strtolower(post('email')), 'status' => post('status') === 'attivo' ? 'attivo' : 'prova', 'hotel' => post('hotel') === '1',
        ];
        if (mb_strlen($new['venue']) < 2) {
            $error = 'Scrivi il nome del locale.';
        } elseif (!isset(pf_kinds()[$new['kind']])) {
            $error = 'Scegli il tipo di locale.';
        } elseif (mb_strlen($new['owner']) < 2) {
            $error = 'Scrivi nome e cognome del titolare.';
        } elseif (!filter_var($new['email'], FILTER_VALIDATE_EMAIL) || strlen($new['email']) > 190) {
            $error = 'L\'indirizzo email del titolare non è valido.';
        } elseif (q_value('SELECT 1 FROM ' . t('staff') . ' WHERE email = ?', [$new['email']])) {
            $error = 'Con questa email esiste già un utente di un locale.';
        } else {
            [$venueId, $staffId] = venue_create([
                'name' => $new['venue'], 'kind' => $new['kind'], 'email' => $new['email'], 'owner_name' => $new['owner'],
                'password' => random_token(24), 'hotel' => $new['hotel'] || $new['kind'] === 'hotel',
                'status' => $new['status'], 'trial_days' => (int) setting('pf_trial_days', PF_TRIAL_DAYS),
            ]);
            // L'indirizzo lo ha inserito il fornitore: non serve la conferma via email.
            q('UPDATE ' . t('venues') . ' SET email_verified_at = ? WHERE id = ?', [now(), $venueId]);
            $venue = venue_get($venueId, true);
            $staff = q_one('SELECT * FROM ' . t('staff') . ' WHERE id = ?', [$staffId]);
            if ($venue && $staff) {
                super_welcome_send($staff, $venue);
            }
            pf_event($venueId, 'locale_creato', $new['venue'] . ' · ' . pf_kinds()[$new['kind']] . ' · dal fornitore');
            audit('piattaforma_locale_creato', $new['venue'] . ' (' . $new['email'] . ')');
            pf_flash('ok', 'Locale creato. Il titolare riceve un\'email con il collegamento per scegliere la password (vale tre giorni).');
            redirect('cliente.php?id=' . $venueId);
        }
    }
}

/* ---------- Numeri d'insieme ---------- */
$now = now();
$soon = date('Y-m-d H:i:s', time() + 3 * 86400);
// Il locale demo resta fuori dai numeri d'insieme.
$demoId = demo_venue_id();
$count = static fn (string $where, array $args = []): int => (int) q_value('SELECT COUNT(*) FROM ' . t('venues') . ' WHERE id <> ' . $demoId . ' AND ' . $where, $args);
$active = $count("status = 'attivo'");
$trial = $count("status = 'prova' AND (trial_ends_at IS NULL OR trial_ends_at > ?)", [$now]);
$expiring = $count("status = 'prova' AND trial_ends_at > ? AND trial_ends_at <= ?", [$now, $soon]);
$requests = $count('request_at IS NOT NULL');
$renew = $count("status = 'attivo' AND paid_until IS NOT NULL AND paid_until <= ?", [day_add(today(), 15)]);
$expired = $count("status = 'prova' AND trial_ends_at IS NOT NULL AND trial_ends_at <= ?", [$now]);
$meals = (int) q_value(
    'SELECT COUNT(*) FROM ' . t('bookings') . " WHERE venue_id <> " . $demoId . " AND day BETWEEN ? AND ? AND status IN ('prenotato', 'confermato')",
    [day_add(today(), -30), today()]
);

/* ---------- Elenco con ricerca e filtro ---------- */
$text = clean_text(get_param('q'), 80);
$state = get_param('stato');
$page = max(1, (int) get_param('p', '1'));
$per = 50;
$where = ['1 = 1'];
$args = [];
if ($text !== '') {
    $like = '%' . addcslashes($text, '%_\\') . '%';
    $where[] = '(v.name LIKE ? OR v.slug LIKE ? OR v.email LIKE ?)';
    array_push($args, $like, $like, $like);
}
if (isset(pf_statuses()[$state])) {
    $where[] = 'v.status = ?';
    $args[] = $state;
} elseif ($state === 'scadute') {
    $where[] = "v.status = 'prova' AND v.trial_ends_at IS NOT NULL AND v.trial_ends_at <= ?";
    $args[] = $now;
} elseif ($state === 'richieste') {
    $where[] = 'v.request_at IS NOT NULL';
} elseif ($state === 'rinnovi') {
    $where[] = "v.status = 'attivo' AND v.paid_until IS NOT NULL AND v.paid_until <= ?";
    $args[] = day_add(today(), 15);
} else {
    $state = '';
}
$sqlWhere = implode(' AND ', $where);
$total = (int) q_value('SELECT COUNT(*) FROM ' . t('venues') . ' v WHERE ' . $sqlWhere, $args);
$pages = max(1, (int) ceil($total / $per));
$page = min($page, $pages);
$rows = q(
    'SELECT v.*, (SELECT COUNT(*) FROM ' . t('guests') . ' g WHERE g.venue_id = v.id) AS guests
     FROM ' . t('venues') . ' v WHERE ' . $sqlWhere . ' ORDER BY v.created_at DESC, v.id DESC LIMIT ' . $per . ' OFFSET ' . (($page - 1) * $per),
    $args
)->fetchAll();
// Assistenza: la stessa ricerca trova anche chi lavora nei locali e gli ospiti, ovunque siano registrati.
$staffHits = [];
$guestHits = [];
if (mb_strlen($text) >= 3) {
    $staffHits = q(
        'SELECT s.id, s.name, s.email, s.is_owner, s.venue_id, v.name AS venue FROM ' . t('staff') . ' s JOIN ' . t('venues') . ' v ON v.id = s.venue_id
         WHERE s.name LIKE ? OR s.email LIKE ? ORDER BY s.name LIMIT 20',
        [$like, $like]
    )->fetchAll();
    $cond = ["CONCAT(g.first_name, ' ', g.last_name) LIKE ?", "CONCAT(g.last_name, ' ', g.first_name) LIKE ?", 'g.email LIKE ?'];
    $vals = [$like, $like, $like];
    $digits = preg_replace('/\D/', '', $text) ?? '';
    if (strlen($digits) >= 4) {
        $cond[] = 'g.phone LIKE ?';
        $vals[] = '%' . (strlen($digits) >= 11 && str_starts_with($digits, '39') ? substr($digits, 2) : $digits) . '%';
    }
    $guestHits = q(
        'SELECT g.id, g.first_name, g.last_name, g.phone, g.status, g.venue_id, v.name AS venue FROM ' . t('guests') . ' g JOIN ' . t('venues') . ' v ON v.id = g.venue_id
         WHERE ' . implode(' OR ', $cond) . ' ORDER BY g.last_name, g.first_name LIMIT 20',
        $vals
    )->fetchAll();
}
$plans = pf_plans();
if (get_param('csv') === '1') {
    $all = q('SELECT v.*, (SELECT COUNT(*) FROM ' . t('guests') . ' g WHERE g.venue_id = v.id) AS guests,
                     (SELECT s.name FROM ' . t('staff') . ' s WHERE s.venue_id = v.id AND s.is_owner = 1 LIMIT 1) AS owner,
                     (SELECT s.email FROM ' . t('staff') . ' s WHERE s.venue_id = v.id AND s.is_owner = 1 LIMIT 1) AS owner_email
              FROM ' . t('venues') . ' v WHERE ' . $sqlWhere . ' AND v.notes NOT LIKE ? ORDER BY v.name', [...$args, '%' . DEMO_MARK . '%'])->fetchAll();     // il locale demo non è un cliente
    $out = [];
    foreach ($all as $r) {
        $out[] = [$r['name'], $r['slug'], pf_kinds()[$r['kind']] ?? $r['kind'], pf_statuses()[$r['status']] ?? $r['status'], $plans[$r['plan']][0] ?? $r['plan'], $r['billing'],
            $r['trial_ends_at'] ? data_it((string) $r['trial_ends_at'], false) : '', $r['paid_until'] ? data_it((string) $r['paid_until'], false) : '',
            (string) $r['owner'], (string) $r['owner_email'], $r['email'], $r['phone'], $r['vat'], (int) $r['guests'], venue_usage((int) $r['id']), data_it((string) $r['created_at'], false)];
    }
    audit('piattaforma_clienti_esportati', count($out) . ' locali');
    csv_download('clienti-chimangia-' . date('Ymd') . '.csv', ['Locale', 'Codice', 'Tipo', 'Stato', 'Piano', 'Fatturazione', 'Fine prova', 'Pagato fino al', 'Titolare', 'Email del titolare', 'Email del locale', 'Telefono', 'Partita IVA', 'Ospiti', 'Clienti del mese', 'Cliente dal'], $out);
}
$qs = static fn (int $p): string => 'index.php?' . http_build_query(array_filter(['q' => $text, 'stato' => $state, 'p' => $p > 1 ? $p : null], static fn ($x) => $x !== null && $x !== ''));

ui_super_start('I tuoi *clienti*', 'index.php', ['eyebrow' => day_it(today(), 'full'), 'lead' => 'Ogni locale ha le sue funzioni, i suoi permessi e i suoi dati separati.']);
// Un backup che non riesce va visto subito, non solo da chi apre la pagina «Sistema».
$ba = backup_auto_status();
if ($ba['state'] === 'bad') {
    echo '<div class="notice notice-error" role="alert"><strong>Il backup automatico non sta funzionando:</strong> ' . e($ba['text']) . '. <a href="backup.php">Apri i backup</a></div>';
}

echo '<div class="kpis">'
    . ui_kpi('Locali attivi', $active, 'con il piano avviato', 'navy')
    . ui_kpi('In prova', $trial, $expiring > 0 ? $expiring . ' in scadenza entro 3 giorni' : ($expired > 0 ? $expired . ($expired === 1 ? ' prova scaduta' : ' prove scadute') : 'nessuna in scadenza'), $expiring > 0 ? 'zaff' : '')
    . '<a class="kpi-link" href="index.php?stato=richieste">' . ui_kpi('Richieste di attivazione', $requests, $requests ? 'da gestire' : 'nessuna in attesa', $requests ? 'zaff' : '') . '</a>'
    . '<a class="kpi-link" href="index.php?stato=rinnovi">' . ui_kpi('Da rinnovare', $renew, 'entro 15 giorni o scaduti', $renew ? 'zaff' : '') . '</a>'
    . '</div>';

?>
<details class="card card-cream fold"<?= $error !== '' ? ' open' : '' ?>>
  <summary>Nuovo cliente</summary>
  <?php if ($error !== ''): ?><div class="notice notice-error" role="alert"><?= e($error) ?></div><?php endif; ?>
  <form method="post" action="index.php" class="form" novalidate data-once>
    <?= csrf_field() ?>
    <input type="hidden" name="azione" value="nuovo">
    <div class="form-grid">
      <?= ui_field('venue', 'Nome del locale', $new['venue'], ['required' => true, 'attrs' => 'maxlength="160"']) ?>
      <?= ui_field('kind', 'Tipo di locale', $new['kind'], ['type' => 'select', 'options' => pf_kinds()]) ?>
      <?= ui_field('owner', 'Nome e cognome del titolare', $new['owner'], ['required' => true, 'attrs' => 'maxlength="120"']) ?>
      <?= ui_field('email', 'Email del titolare', $new['email'], ['type' => 'email', 'required' => true, 'hint' => 'Riceve il collegamento per scegliere la password.']) ?>
      <?= ui_field('status', 'Parte come', $new['status'], ['type' => 'select', 'options' => ['prova' => 'In prova (' . (int) setting('pf_trial_days', PF_TRIAL_DAYS) . ' giorni)', 'attivo' => 'Attivo da subito']]) ?>
      <?= ui_switch('hotel', 'Modulo Hotel', $new['hotel'], 'Notti di pernotto e camere') ?>
    </div>
    <div class="row"><button type="submit" class="btn btn-dark"><?= icon('plus', 18) ?>Crea il locale</button></div>
  </form>
</details>

<section class="card card-white">
  <div class="card-head">
    <h2>Locali</h2>
    <p><?= $total ?> <?= $total === 1 ? 'locale' : 'locali' ?><?= $text !== '' || $state !== '' ? ' con questi filtri' : '' ?></p>
  </div>
  <form method="get" action="index.php" class="row filters" role="search">
    <label class="sr-only" for="q">Cerca un locale, una persona dello staff o un ospite</label>
    <input class="grow" type="search" id="q" name="q" value="<?= e($text) ?>" placeholder="Locale, email dello staff, nome o cellulare di un ospite">
    <label class="sr-only" for="stato">Stato</label>
    <select class="grow" id="stato" name="stato" data-autosubmit>
      <option value="">Tutti gli stati</option>
      <?php foreach (pf_statuses() + ['scadute' => 'Prove scadute', 'richieste' => 'Richieste di attivazione', 'rinnovi' => 'Da rinnovare entro 15 giorni'] as $k => $label): ?>
      <option value="<?= e($k) ?>"<?= $state === $k ? ' selected' : '' ?>><?= e($label) ?></option>
      <?php endforeach; ?>
    </select>
    <button type="submit" class="btn btn-line"><?= icon('search', 18) ?>Cerca</button>
    <?php if ($text !== '' || $state !== ''): ?><a class="btn btn-small btn-line" href="index.php">Togli i filtri</a><?php endif; ?>
    <a class="btn btn-small btn-line" href="index.php?<?= e(http_build_query(array_filter(['q' => $text, 'stato' => $state, 'csv' => '1'], static fn ($x) => $x !== ''))) ?>"><?= icon('download', 16) ?>Esporta CSV</a>
  </form>
  <?php if ($staffHits || $guestHits): ?>
  <div class="found" id="persone">
    <p class="label">Persone trovate</p>
    <div class="list-line">
      <?php foreach ($staffHits as $h): ?>
      <div class="row-between"><span><strong><?= e($h['name']) ?></strong> <span class="muted small"><?= e($h['email']) ?></span></span>
        <span class="tags"><?= ui_tag((int) $h['is_owner'] === 1 ? 'Titolare' : 'Staff', (int) $h['is_owner'] === 1 ? 'zaff' : '') ?><a href="cliente.php?id=<?= (int) $h['venue_id'] ?>&amp;t=staff#s<?= (int) $h['id'] ?>"><?= e($h['venue']) ?></a></span></div>
      <?php endforeach; ?>
      <?php foreach ($guestHits as $h): ?>
      <div class="row-between"><span><strong><?= e(guest_name($h)) ?></strong> <span class="muted small"><?= e(phone_show((string) $h['phone'])) ?></span></span>
        <span class="tags"><?= ui_tag(['confermato' => 'Ospite', 'attesa' => 'Ospite da confermare', 'bloccato' => 'Ospite sospeso', 'eliminato' => 'Ospite eliminato'][$h['status']] ?? 'Ospite', 'soft') ?><a href="cliente.php?id=<?= (int) $h['venue_id'] ?>"><?= e($h['venue']) ?></a></span></div>
      <?php endforeach; ?>
    </div>
    <p class="hint">Fino a 20 persone dello staff e 20 ospiti. Per aprire la scheda di un ospite entra nel pannello del suo locale.</p>
  </div>
  <?php endif; ?>
  <?php if (!$rows): ?>
    <?= ui_empty($text !== '' || $state !== '' ? 'Nessun locale corrisponde a questi filtri.' : 'Non ci sono ancora locali. Creane uno qui sopra, oppure aspetta la prima registrazione dal sito.', 'building') ?>
  <?php else: ?>
  <div class="table-wrap">
    <table class="table stack-sm compact-sm">
      <thead><tr><th scope="col">Locale</th><th scope="col">Tipo</th><th scope="col">Stato</th><th scope="col">Piano</th><th scope="col">Prova</th><th scope="col" class="num">Clienti del mese</th><th scope="col" class="num">Ospiti</th><th scope="col">Creato</th></tr></thead>
      <tbody>
      <?php foreach ($rows as $v):
          $limit = (int) ($plans[$v['plan']][1] ?? 0);
          $used = venue_usage((int) $v['id']);
          $days = venue_trial_days($v);
          ?>
        <tr>
          <td data-th="Locale"><a href="cliente.php?id=<?= (int) $v['id'] ?>"><strong><?= e($v['name']) ?></strong></a><?= venue_is_demo($v) ? ' ' . ui_tag('Demo', 'zaff') : '' ?><span class="sub"><?= e($v['slug']) ?><?= $v['email_verified_at'] === null ? ' · email da confermare' : '' ?></span></td>
          <td data-th="Tipo" class="hide-sm"><?= e(pf_kinds()[$v['kind']] ?? $v['kind']) ?></td>
          <td data-th="Stato"><?= super_status_tag($v) ?></td>
          <td data-th="Piano" class="hide-sm"><?= e($plans[$v['plan']][0] ?? $v['plan']) ?><span class="sub"><?= e($v['billing']) ?><?= $v['paid_until'] ? ' · fino al ' . e(data_it((string) $v['paid_until'], false)) : '' ?></span><?= $v['request_at'] !== null ? ui_tag('Richiesta di attivazione', 'zaff') : '' ?></td>
          <td data-th="Prova" class="hide-sm"><?php if ($v['status'] === 'prova' && $v['trial_ends_at'] !== null): ?><?= e(data_it((string) $v['trial_ends_at'], false)) ?><span class="sub"><?= $days > 0 ? ($days === 1 ? 'manca 1 giorno' : 'mancano ' . $days . ' giorni') : 'scaduta' ?></span><?php else: ?>—<?php endif; ?></td>
          <td data-th="Clienti del mese" class="num hide-sm"><?= $limit > 0 && $used > $limit ? ui_tag($used . ' su ' . $limit, 'err') : e($used . ' su ' . $limit) ?></td>
          <td data-th="Ospiti" class="num hide-sm"><?= (int) $v['guests'] ?></td>
          <td data-th="Creato" class="nowrap hide-sm"><?= e(data_it((string) $v['created_at'], false)) ?></td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
  </div>
  <?= ui_pager($page, $pages, 'index.php?' . http_build_query(array_filter(['q' => $text, 'stato' => $state], static fn ($x) => $x !== '')) . ($text !== '' || $state !== '' ? '&' : '') . 'p=') ?>
  <?php endif; ?>
</section>
<?php
/* ---------- Locale demo ---------- */
$demo = demo_info();
echo '<section class="card card-navy" id="demo" aria-labelledby="demo-t"><div class="card-head"><h2 id="demo-t">Locale demo</h2><p>'
    . ($demo ? 'Creato il ' . e(data_it($demo['created_at'])) : 'Per provare la piattaforma con dati realistici') . '</p></div>';
if ($demo) {
    $dv = $demo['venue'];
    $pw = $demo['password'];
    $row = static fn (string $who, string $login, string $where): string => '<tr><td data-th="Chi">' . $who . '</td><td data-th="Accesso"><code>' . e($login) . '</code></td><td data-th="Da dove">' . $where . '</td></tr>';
    echo '<div class="stack-s"><p class="small muted">«' . e($dv['name']) . '» è un albergo con ristorante: 12 ospiti di 4 società, 6 camere, tre settimane di pasti, i menù di oggi e di domani, due registrazioni da confermare e alcune richieste in attesa. Le date seguono il giorno in cui lo crei: ricrealo quando vuoi ripartire da capo.</p>'
        . '<div class="demo-pass"><span class="small">Password per tutti gli accessi</span><code id="demo-pw">' . e($pw !== '' ? $pw : 'non disponibile: ricrea il locale') . '</code>'
        . ($pw !== '' ? '<button type="button" class="btn btn-small btn-zaff" data-copy="#demo-pw">Copia</button>' : '') . '</div>'
        . '<div class="table-wrap"><table class="table stack-sm demo-table"><thead><tr><th scope="col">Chi</th><th scope="col">Accesso</th><th scope="col">Da dove</th></tr></thead><tbody>'
        . $row('Titolare · ' . e(DEMO_STAFF['admin'][1]), demo_email('titolare'), '<a href="../accedi/" target="_blank" rel="noopener">Pannello del locale</a>')
        . $row('Reception · ' . e(DEMO_STAFF['reception'][1]), demo_email('reception'), '<a href="../accedi/" target="_blank" rel="noopener">Pannello del locale</a>')
        . $row('Cucina · ' . e(DEMO_STAFF['cucina'][1]), demo_email('cucina'), '<a href="../accedi/" target="_blank" rel="noopener">Pannello del locale</a> (vede solo la cucina)')
        . $row('Ospite · Marco Bianchi', '300 000 0001', '<a href="../accedi/" target="_blank" rel="noopener">Accedi</a> con il cellulare, oppure <a href="../ospiti/?l=' . e(rawurlencode((string) $dv['slug'])) . '" target="_blank" rel="noopener">area ospiti</a> (codice ' . e((string) $dv['slug']) . ')')
        . $row('Ospite · Luca Ferri', '300 000 0005', 'Area ospiti · vegetariano, variante rifiutata ieri')
        . '</tbody></table></div>'
        . '<p class="small muted">Le email finiscono in @demo.invalid: nessun messaggio parte davvero. Gli altri ospiti hanno i numeri da 300 000 0001 a 300 000 0012, con la stessa password.</p>'
        . '<div class="row"><a class="btn btn-small btn-ghost" href="cliente.php?id=' . (int) $dv['id'] . '">Scheda del locale</a>'
        . ui_post_btn('index.php', ['azione' => 'demo_crea'], icon('refresh', 16) . 'Ricrea con le date di oggi', 'btn btn-small btn-zaff', 'Ricreare il locale demo? I dati attuali della demo vengono cancellati e la password cambia.')
        . ui_post_btn('index.php', ['azione' => 'demo_elimina'], icon('trash', 16) . 'Elimina il locale demo', 'btn btn-small btn-ghost', 'Eliminare il locale demo con tutti i suoi dati?')
        . '</div></div>';
} else {
    echo '<div class="stack-s"><p class="muted">Crea un albergo con ristorante già pieno di dati di prova: ospiti, società, camere, menù, prenotazioni, varianti e richieste da approvare. '
        . 'Hai gli accessi da titolare, reception, cucina e ospite per provare ogni area. Resta fuori dai numeri qui sopra e si elimina con un tocco.</p>'
        . '<div>' . ui_post_btn('index.php', ['azione' => 'demo_crea'], icon('plus', 16) . 'Crea il locale demo', 'btn btn-zaff') . '</div></div>';
}
echo '</section>';
ui_shell_end();
