<?php
/**
 * Super admin · Configurazione di un cliente: dati e stato, funzioni attive, permessi dei ruoli,
 * utilizzo, staff, registro, ingresso nel pannello per assistenza, esportazione ed eliminazione.
 */
declare(strict_types=1);

require dirname(__DIR__) . '/app/platform/core.php';
require_once CM_APP . '/platform/maint.php';
pf_boot('super', '../');
require __DIR__ . '/_guard.php';

$id = (int) (is_post() ? post('id', get_param('id')) : get_param('id'));
$v = venue_get($id);
if (!$v) {
    http_response_code(404);
    ui_plain_page('Cliente non trovato', '<p class="lead">Questo locale non esiste oppure è stato eliminato.</p><p><a class="btn btn-line" href="index.php">' . icon('back', 16) . 'Torna ai clienti</a></p>');
    exit;
}
$self = 'cliente.php?id=' . $id;
// La scheda è divisa in cinque parti: una sola alla volta, così su telefono non è una pagina infinita.
$tabs = ['dati' => 'Dati e stato', 'funzioni' => 'Funzioni e permessi', 'staff' => 'Staff', 'attivita' => 'Attività', 'privacy' => 'Dati e privacy'];
$tab = isset($tabs[get_param('t')]) ? get_param('t') : 'dati';
$to = static fn (string $t): string => $self . ($t !== 'dati' ? '&t=' . $t : '');
$plans = pf_plans();
$form = [
    'name' => (string) $v['name'], 'kind' => (string) $v['kind'], 'email' => (string) $v['email'], 'phone' => (string) $v['phone'],
    'address' => (string) $v['address'], 'vat' => (string) $v['vat'], 'plan' => (string) $v['plan'], 'billing' => (string) $v['billing'],
    'status' => (string) $v['status'], 'trial' => $v['trial_ends_at'] ? substr((string) $v['trial_ends_at'], 0, 10) : '', 'notes' => (string) $v['notes'],
    'paid' => (string) ($v['paid_until'] ?? ''),
];
$error = '';

if (is_post()) {
    pf_csrf_check();
    $setStatus = static function (string $status, ?string $trialEnd = null) use ($id, $v): void {
        if ($trialEnd !== null) {
            q('UPDATE ' . t('venues') . ' SET status = ?, trial_ends_at = ?, updated_at = ? WHERE id = ?', [$status, $trialEnd, now(), $id]);
        } else {
            q('UPDATE ' . t('venues') . ' SET status = ?, updated_at = ? WHERE id = ?', [$status, now(), $id]);
        }
        $labels = pf_statuses();
        pf_event($id, 'stato_cambiato', ($labels[$v['status']] ?? $v['status']) . ' → ' . ($labels[$status] ?? $status) . ($trialEnd !== null ? ' · prova fino al ' . data_it($trialEnd, false) : ''));
        audit('piattaforma_stato', $v['name'] . ': ' . $v['status'] . ' → ' . $status);
    };
    switch (post('azione')) {
        case 'dati':
            $form = [
                'name' => clean_text(post('name'), 160), 'kind' => post('kind'), 'email' => mb_strtolower(post('email')), 'phone' => clean_text(post('phone'), 40),
                'address' => clean_text(post('address'), 255), 'vat' => clean_text(post('vat'), 40), 'plan' => post('plan'), 'billing' => post('billing'),
                'status' => post('status'), 'trial' => post('trial'), 'notes' => clean_lines(post('notes'), 5000), 'paid' => post('paid'),
            ];
            if (mb_strlen($form['name']) < 2) {
                $error = 'Scrivi il nome del locale.';
            } elseif (!isset(pf_kinds()[$form['kind']]) || !isset($plans[$form['plan']]) || !isset(pf_statuses()[$form['status']]) || !in_array($form['billing'], ['mensile', 'annuale'], true)) {
                $error = 'Controlla tipo, piano, fatturazione e stato.';
            } elseif (!filter_var($form['email'], FILTER_VALIDATE_EMAIL) || strlen($form['email']) > 190) {
                $error = 'L\'indirizzo email del locale non è valido.';
            } elseif ($form['paid'] !== '' && !valid_day($form['paid'])) {
                $error = 'La data «Pagato fino al» non è valida.';
            } elseif ($form['trial'] !== '' && !valid_day($form['trial'])) {
                $error = 'La data di fine prova non è valida.';
            } elseif ($form['status'] === 'prova' && $form['trial'] === '') {
                $error = 'Per un locale in prova indica la data di fine prova.';
            } else {
                q(
                    'UPDATE ' . t('venues') . ' SET name = ?, kind = ?, email = ?, phone = ?, address = ?, vat = ?, plan = ?, billing = ?, status = ?, trial_ends_at = ?, notes = ?, updated_at = ? WHERE id = ?',
                    [
                        $form['name'], $form['kind'], $form['email'], $form['phone'], $form['address'], $form['vat'], $form['plan'], $form['billing'],
                        $form['status'], $form['trial'] !== '' ? $form['trial'] . ' 23:59:59' : null, $form['notes'], now(), $id,
                    ]
                );
                q('UPDATE ' . t('venues') . ' SET paid_until = ? WHERE id = ?', [$form['paid'] !== '' ? $form['paid'] : null, $id]);
                $changes = [];
                if ($form['paid'] !== (string) ($v['paid_until'] ?? '')) {
                    $changes[] = 'pagato fino al: ' . ($form['paid'] !== '' ? data_it($form['paid'], false) : 'nessuna data');
                }
                foreach (['name' => 'nome', 'status' => 'stato', 'plan' => 'piano', 'billing' => 'fatturazione'] as $k => $label) {
                    if ($form[$k] !== (string) $v[$k]) {
                        $changes[] = $label . ': ' . $v[$k] . ' → ' . $form[$k];
                    }
                }
                pf_event($id, 'dati_aggiornati', $changes ? implode(' · ', $changes) : 'dati del locale');
                if ($form['status'] !== (string) $v['status']) {
                    audit('piattaforma_stato', $form['name'] . ': ' . $v['status'] . ' → ' . $form['status']);
                }
                pf_flash('ok', 'Dati salvati.');
                redirect($self);
            }
            break;

        case 'prova7':
            if ($v['status'] !== 'prova') {
                pf_flash('error', 'Il locale non è in prova: per riportarlo in prova usa "Dati e stato".');
            } else {
                $base = max(time(), $v['trial_ends_at'] ? (int) strtotime((string) $v['trial_ends_at']) : 0);
                $setStatus('prova', date('Y-m-d 23:59:59', $base + 7 * 86400));
                pf_flash('ok', 'Prova prolungata di 7 giorni.');
            }
            redirect($self);
            // no break
        case 'attiva':
            // Con una richiesta in attesa: piano e pagamento scelti dal titolare, scadenza dal pagamento.
            $plan = $v['request_at'] !== null && isset($plans[$v['request_plan']]) ? (string) $v['request_plan'] : (string) $v['plan'];
            $billing = $v['request_at'] !== null && in_array($v['request_billing'], ['mensile', 'annuale'], true) ? (string) $v['request_billing'] : (string) $v['billing'];
            $paid = post('con_scadenza') === '1' ? paid_until_next($v, $billing) : ($v['paid_until'] ?? null);
            q('UPDATE ' . t('venues') . " SET plan = ?, billing = ?, paid_until = ?, request_plan = '', request_billing = '', request_note = '', request_at = NULL WHERE id = ?", [$plan, $billing, $paid, $id]);
            $setStatus('attivo');
            venue_owner_mail($v, 'Il tuo piano ChiMangia è attivo', 'il piano di ' . $v['name'] . ' è attivo: ' . ($plans[$plan][0] ?? $plan) . ', pagamento ' . $billing . '.'
                . ($paid ? ' Il prossimo rinnovo è il ' . data_it((string) $paid, false) . '.' : '') . "\nPuoi lavorare senza interruzioni: " . site_url('gestione/'));
            pf_flash('ok', 'Locale attivo (' . ($plans[$plan][0] ?? $plan) . ', ' . $billing . ($paid ? ', pagato fino al ' . data_it((string) $paid, false) : '') . '). Il titolare ha ricevuto un\'email.');
            redirect($self);
            // no break
        case 'rinnova':
            $paid = paid_until_next($v, (string) $v['billing']);
            q('UPDATE ' . t('venues') . " SET paid_until = ?, request_plan = '', request_billing = '', request_note = '', request_at = NULL, updated_at = ? WHERE id = ?", [$paid, now(), $id]);
            pf_event($id, 'piano_rinnovato', 'fino al ' . data_it($paid, false));
            audit('piattaforma_rinnovo', $v['name'] . ' fino al ' . $paid);
            venue_owner_mail($v, 'Rinnovo del piano ChiMangia', 'abbiamo rinnovato il piano di ' . $v['name'] . ' fino al ' . data_it($paid, false) . '. Grazie!');
            pf_flash('ok', 'Rinnovato fino al ' . data_it($paid, false) . '. Il titolare ha ricevuto un\'email.');
            redirect($self);
            // no break
        case 'richiesta_annulla':
            q('UPDATE ' . t('venues') . " SET request_plan = '', request_billing = '', request_note = '', request_at = NULL WHERE id = ?", [$id]);
            pf_event($id, 'richiesta_attivazione_chiusa', 'senza attivare');
            pf_flash('ok', 'Richiesta tolta dall\'elenco.');
            redirect($self);
            // no break
        case 'sospendi':
            $setStatus('sospeso');
            pf_flash('ok', 'Locale sospeso: lo staff vede solo la pagina dell\'abbonamento, gli ospiti un avviso.');
            redirect($self);
            // no break
        case 'verifica_email':
            q('UPDATE ' . t('venues') . ' SET email_verified_at = COALESCE(email_verified_at, ?) WHERE id = ?', [now(), $id]);
            pf_event($id, 'email_confermata', 'segnata dal fornitore');
            pf_flash('ok', 'Email segnata come confermata.');
            redirect($self);
            // no break
        case 'entra':
            // Il token porta il fornitore che entra: la sessione di assistenza resta valida solo finché lui è attivo.
            $token = pf_token_create('entra' . $id, (int) current_user()['id'], 60);
            audit('piattaforma_ingresso', $v['name']);
            redirect('../gestione/entra.php?v=' . $id . '&t=' . rawurlencode($token));
            // no break
        case 'funzioni':
            $features = super_read_features();
            venue_patch($id, 'features', $features);
            $on = array_keys(array_filter($features));
            pf_event($id, 'funzioni_aggiornate', count($on) . ' su ' . count($features) . ' accese: ' . implode(', ', $on));
            pf_flash('ok', 'Funzioni aggiornate: ' . count($on) . ' su ' . count($features) . ' accese.');
            redirect($to('funzioni'));
            // no break
        case 'permessi':
            venue_patch($id, 'perms', super_read_perms());
            pf_event($id, 'permessi_aggiornati', 'matrice dei ruoli');
            pf_flash('ok', 'Permessi dei ruoli aggiornati.');
            redirect($to('funzioni') . '#permessi');
            // no break
        case 'password':
            $s = q_one('SELECT * FROM ' . t('staff') . ' WHERE id = ? AND venue_id = ? AND active = 1', [(int) post('staff'), $id]);
            if ($s) {
                staff_reset_send($s);
                pf_event($id, 'collegamento_password', (string) $s['email']);
                pf_flash('ok', 'Collegamento per la nuova password inviato a ' . $s['email'] . ' (vale un\'ora).');
            } else {
                pf_flash('error', 'Utente non trovato o disattivato.');
            }
            redirect($to('staff'));
            // no break
        case 'staff_email':
            // L'email è il nome utente dello staff: se è stata scritta male alla registrazione, o cambia, la corregge il fornitore.
            $s = q_one('SELECT * FROM ' . t('staff') . ' WHERE id = ? AND venue_id = ?', [(int) post('staff'), $id]);
            $new = mb_strtolower(clean_text(post('email'), 190));
            if (!$s) {
                pf_flash('error', 'Utente non trovato.');
            } elseif (!filter_var($new, FILTER_VALIDATE_EMAIL)) {
                pf_flash('error', 'L\'indirizzo email non è valido.');
            } elseif ($new === (string) $s['email']) {
                pf_flash('info', 'L\'email è già questa.');
            } elseif (q_value('SELECT 1 FROM ' . t('staff') . ' WHERE email = ? AND id <> ?', [$new, $s['id']])) {
                pf_flash('error', 'Questa email è già usata da un altro utente dello staff (di questo o di un altro locale).');
            } else {
                q('UPDATE ' . t('staff') . ' SET email = ?, updated_at = ? WHERE id = ?', [$new, now(), $s['id']]);
                pf_tokens_drop('staff_reset', (int) $s['id']);      // i collegamenti mandati al vecchio indirizzo non valgono più
                login_clear('s:' . $s['email'], 's:' . $new);
                pf_event($id, 'email_di_accesso_cambiata', $s['name'] . ': ' . $s['email'] . ' → ' . $new);
                audit('piattaforma_staff_email', $v['name'] . ' · ' . $s['email'] . ' → ' . $new);
                pf_flash('ok', $s['name'] . ' ora entra con ' . $new . '. La password resta la stessa: se serve, mandagli il collegamento per sceglierne una nuova.');
            }
            redirect($to('staff'));
            // no break
        case 'titolare':
            // Passaggio di titolarità (cessione del locale, titolare registrato con l'account sbagliato).
            $s = q_one('SELECT * FROM ' . t('staff') . ' WHERE id = ? AND venue_id = ? AND active = 1', [(int) post('staff'), $id]);
            if (!$s || (int) $s['is_owner'] === 1) {
                pf_flash('error', 'Scegli un utente attivo che non sia già il titolare.');
            } else {
                $old = (string) q_value('SELECT name FROM ' . t('staff') . ' WHERE venue_id = ? AND is_owner = 1', [$id]);
                db()->beginTransaction();
                q('UPDATE ' . t('staff') . " SET is_owner = 0, role = 'admin', updated_at = ? WHERE venue_id = ? AND is_owner = 1", [now(), $id]);
                q('UPDATE ' . t('staff') . ' SET is_owner = 1, updated_at = ? WHERE id = ?', [now(), $s['id']]);
                db()->commit();
                pf_event($id, 'titolare_cambiato', ($old !== '' ? $old : '—') . ' → ' . $s['name']);
                audit('piattaforma_titolare', $v['name'] . ' · ' . ($old !== '' ? $old : '—') . ' → ' . $s['name']);
                pf_flash('ok', $s['name'] . ' è il nuovo titolare: ha tutti i permessi. ' . ($old !== '' ? $old . ' resta nello staff come Amministrazione.' : ''));
            }
            redirect($to('staff'));
            // no break
        case 'esporta':
            $data = venue_export($id);
            pf_event($id, 'dati_esportati', 'esportazione JSON');
            audit('piattaforma_esportazione', $v['name']);
            if (session_status() === PHP_SESSION_ACTIVE) {
                session_write_close();
            }
            header('Content-Type: application/json; charset=utf-8');
            header('Content-Disposition: attachment; filename="chimangia-' . $v['slug'] . '-' . date('Ymd-Hi') . '.json"');
            echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT);
            exit;

        case 'elimina':
            if (post('conferma') !== (string) $v['name']) {
                pf_flash('error', 'Il nome scritto non corrisponde: il locale non è stato eliminato.');
                redirect($to('privacy') . '#elimina');
            }
            venue_delete($id);
            pf_event(null, 'locale_eliminato', $v['name'] . ' (' . $v['slug'] . ')');
            audit('piattaforma_locale_eliminato', $v['name'] . ' (' . $v['slug'] . ', ' . $v['email'] . ')');
            pf_flash('ok', 'Il locale «' . $v['name'] . '» è stato eliminato con tutti i suoi dati.');
            redirect('index.php');
            // no break
        default:
            redirect($self);
    }
}

/* ---------- Numeri del locale ---------- */
$limit = (int) ($plans[$v['plan']][1] ?? 0);
$used = venue_usage($id);
$guests = q_one('SELECT COUNT(*) AS n, COALESCE(SUM(status = \'attesa\'), 0) AS wait FROM ' . t('guests') . ' WHERE venue_id = ?', [$id]);
$meals = (int) q_value(
    'SELECT COUNT(*) FROM ' . t('bookings') . " WHERE venue_id = ? AND day BETWEEN ? AND ? AND status IN ('prenotato', 'confermato')",
    [$id, day_add(today(), -30), today()]
);
$days = venue_trial_days($v);
$mailFailed = (int) q_value('SELECT COUNT(*) FROM ' . t('outbox') . ' WHERE venue_id = ? AND sent_at IS NULL AND attempts >= 3', [$id]);

$enter = '<form method="post" action="cliente.php" class="inline-form">' . csrf_field() . '<input type="hidden" name="id" value="' . $id . '"><input type="hidden" name="azione" value="entra">'
    . '<button type="submit" class="btn btn-dark">' . icon('eye', 18) . 'Entra nel pannello</button></form>';
ui_super_start($v['name'], 'index.php', [
    'eyebrow' => 'Scheda del cliente · ' . (pf_statuses()[$v['status']] ?? (string) $v['status']),
    'back' => 'index.php', 'back_label' => 'Clienti',
    'actions' => $enter,
]);
$quick = static fn (string $az, string $label, string $class = 'btn btn-small btn-line', string $confirm = ''): string
    => ui_post_btn('cliente.php', ['id' => $id, 'azione' => $az], $label, $class, $confirm);

$seg = [];
foreach ($tabs as $k => $label) {
    $seg[] = $k === 'attivita' && $mailFailed > 0 ? [$to($k), $label, $k === $tab, $mailFailed] : [$to($k), $label, $k === $tab];
}
echo '<div class="tabs-scroll">' . ui_seg($seg, 'Parti della scheda') . '</div>';

/* =====================================================================
 * Dati e stato
 * ===================================================================== */
if ($tab === 'dati') {
    $lastLogin = (string) (q_value('SELECT MAX(last_login_at) FROM ' . t('staff') . ' WHERE venue_id = ?', [$id]) ?? '');
    echo '<div class="kpis">'
        . ui_kpi('Stato', pf_statuses()[$v['status']] ?? (string) $v['status'], $days !== null ? ($days > 0 ? ($days === 1 ? 'manca 1 giorno' : 'mancano ' . $days . ' giorni') : 'prova scaduta') : ($plans[$v['plan']][0] ?? ''), $v['status'] === 'attivo' ? 'navy' : ($v['status'] === 'prova' ? 'zaff' : ''))
        . ui_kpi('Clienti del mese', $used, 'su ' . $limit . ' compresi nel piano')
        . ui_kpi('Ospiti registrati', (int) $guests['n'], (int) $guests['wait'] > 0 ? (int) $guests['wait'] . ' da confermare' : 'tutti confermati')
        . ui_kpi('Pasti prenotati', number_format($meals, 0, ',', '.'), 'negli ultimi 30 giorni')
        . '</div>';
    ?>
<?php if ($v['request_at'] !== null): ?>
<section class="card card-zaff" id="richiesta">
  <div class="card-head"><h2>Richiesta di attivazione</h2><p>Del <?= e(data_it((string) $v['request_at'])) ?></p></div>
  <p><strong><?= e(($plans[$v['request_plan']][0] ?? $v['request_plan']) . ', pagamento ' . $v['request_billing']) ?></strong><?= (string) $v['request_note'] !== '' ? ' · «' . e((string) $v['request_note']) . '»' : '' ?></p>
  <div class="row">
    <?= ui_post_btn('cliente.php', ['id' => $id, 'azione' => 'attiva', 'con_scadenza' => '1'], icon('check', 16) . 'Attiva con questo piano', 'btn btn-small btn-dark',
        'Attivare ' . $v['name'] . ' con ' . ($plans[$v['request_plan']][0] ?? '') . ', pagamento ' . $v['request_billing'] . '? Il piano vale fino al ' . data_it(paid_until_next($v, (string) $v['request_billing']), false) . ' e il titolare riceve un\'email.') ?>
    <?= ui_post_btn('cliente.php', ['id' => $id, 'azione' => 'richiesta_annulla'], 'Togli la richiesta', 'btn btn-small btn-line', 'Togliere la richiesta dall\'elenco senza attivare?') ?>
  </div>
</section>
<?php endif; ?>
<div class="grid-2">
  <section class="card card-white" id="dati">
    <div class="card-head"><h2>Dati e stato</h2><p>Codice: <?= e($v['slug']) ?></p></div>
    <?php if ($error !== ''): ?><div class="notice notice-error" role="alert"><?= e($error) ?></div><?php endif; ?>
    <form method="post" action="cliente.php" class="form" novalidate>
      <?= csrf_field() ?>
      <input type="hidden" name="id" value="<?= $id ?>">
      <input type="hidden" name="azione" value="dati">
      <div class="form-grid">
        <?= ui_field('name', 'Nome del locale', $form['name'], ['required' => true, 'attrs' => 'maxlength="160"']) ?>
        <?= ui_field('kind', 'Tipo di locale', $form['kind'], ['type' => 'select', 'options' => pf_kinds()]) ?>
        <?= ui_field('email', 'Email del locale', $form['email'], ['type' => 'email', 'required' => true, 'hint' => 'È il contatto del locale. L\'email con cui il titolare entra si cambia nella scheda Staff.']) ?>
        <?= ui_field('phone', 'Telefono', $form['phone'], ['type' => 'tel', 'attrs' => 'maxlength="40"']) ?>
        <?= ui_field('address', 'Indirizzo', $form['address'], ['attrs' => 'maxlength="255"']) ?>
        <?= ui_field('vat', 'Partita IVA', $form['vat'], ['attrs' => 'maxlength="40"']) ?>
        <?= ui_field('plan', 'Piano', $form['plan'], ['type' => 'select', 'options' => array_map(static fn ($p) => $p[0], $plans)]) ?>
        <?= ui_field('billing', 'Fatturazione', $form['billing'], ['type' => 'select', 'options' => ['mensile' => 'Mensile', 'annuale' => 'Annuale']]) ?>
        <?= ui_field('status', 'Stato', $form['status'], ['type' => 'select', 'options' => pf_statuses()]) ?>
        <?= ui_field('trial', 'Fine della prova', $form['trial'], ['type' => 'date', 'hint' => 'Conta solo per i locali in prova.']) ?>
        <?= ui_field('paid', 'Pagato fino al', $form['paid'], ['type' => 'date', 'hint' => 'Per i locali attivi. Vuoto = senza scadenza. Dopo la data restano ' . venue_grace_days() . ' giorni di tolleranza, poi il servizio si sospende.']) ?>
        <?= ui_field('notes', 'Note interne', $form['notes'], ['type' => 'textarea', 'rows' => 4, 'class' => 'full', 'hint' => 'Le vede solo il fornitore, mai il locale: non entrano nemmeno nell\'esportazione dei dati.']) ?>
      </div>
      <div class="row"><button type="submit" class="btn btn-dark">Salva i dati</button></div>
    </form>
  </section>

  <div class="stack">
    <section class="card card-navy">
      <div class="card-head"><h2>Azioni rapide</h2><span><?= super_status_tag($v) ?></span></div>
      <div class="row">
        <?php if ($v['status'] === 'prova'): ?>
          <?= $quick('prova7', icon('clock', 16) . 'Prolunga la prova di 7 giorni', 'btn btn-small btn-zaff') ?>
          <?= $quick('attiva', icon('check', 16) . 'Attiva', 'btn btn-small btn-ghost') ?>
          <?= $quick('sospendi', 'Sospendi', 'btn btn-small btn-ghost', 'Sospendere ' . $v['name'] . '? Staff e ospiti non potranno più usarlo finché non lo riattivi.') ?>
        <?php elseif ($v['status'] === 'attivo'): ?>
          <?= $quick('rinnova', icon('refresh', 16) . 'Rinnova di ' . ($v['billing'] === 'annuale' ? 'un anno' : 'un mese'), 'btn btn-small btn-zaff', 'Rinnovare fino al ' . data_it(paid_until_next($v, (string) $v['billing']), false) . '? Il titolare riceve un\'email.') ?>
          <?= $quick('sospendi', 'Sospendi', 'btn btn-small btn-ghost', 'Sospendere ' . $v['name'] . '? Staff e ospiti non potranno più usarlo finché non lo riattivi.') ?>
        <?php else: ?>
          <?= $quick('attiva', icon('check', 16) . 'Riattiva', 'btn btn-small btn-zaff') ?>
        <?php endif; ?>
        <?php if ($v['email_verified_at'] === null): ?>
          <?= $quick('verifica_email', 'Segna l\'email come confermata', 'btn btn-small btn-ghost') ?>
        <?php endif; ?>
      </div>
      <p class="hint">«Entra nel pannello» apre la gestione del locale come fornitore, per assistenza: ogni ingresso resta nel registro.</p>
    </section>

    <section class="card">
      <div class="card-head"><h2>Utilizzo</h2></div>
      <dl class="dl">
        <dt>Clienti del mese</dt><dd><?= $limit > 0 && $used > $limit ? ui_tag($used . ' su ' . $limit . ': oltre il piano', 'err') : e($used . ' su ' . $limit) ?></dd>
        <dt>Ospiti registrati</dt><dd><?= (int) $guests['n'] ?></dd>
        <dt>Pasti, ultimi 30 giorni</dt><dd><?= number_format($meals, 0, ',', '.') ?></dd>
        <dt>Ultimo accesso dello staff</dt><dd><?= e($lastLogin !== '' ? data_it($lastLogin) : 'mai') ?></dd>
        <dt>Email del titolare</dt><dd><?= $v['email_verified_at'] !== null ? 'confermata il ' . e(data_it((string) $v['email_verified_at'], false)) : 'non ancora confermata' ?></dd>
        <dt>Cliente dal</dt><dd><?= e(data_it((string) $v['created_at'], false)) ?></dd>
      </dl>
      <p class="label">Collegamento per gli ospiti</p>
      <div class="link-box"><code id="guest-link"><?= e(guest_link($v)) ?></code><button type="button" class="btn btn-small btn-line" data-copy="#guest-link">Copia</button></div>
    </section>
  </div>
</div>
    <?php
}

/* =====================================================================
 * Funzioni e permessi
 * ===================================================================== */
if ($tab === 'funzioni') {
    $featuresOn = count(array_filter($v['features']));
    ?>
<section class="card card-white" id="funzioni">
  <div class="card-head"><h2>Funzioni attive</h2><p><?= $featuresOn ?> su <?= count(pf_features()) ?> accese</p></div>
  <form method="post" action="cliente.php" class="form">
    <?= csrf_field() ?>
    <input type="hidden" name="id" value="<?= $id ?>">
    <input type="hidden" name="azione" value="funzioni">
    <?= super_feature_switches($v['features']) ?>
    <div class="row"><button type="submit" class="btn btn-dark">Salva le funzioni</button></div>
  </form>
</section>

<section class="card card-white" id="permessi">
  <div class="card-head"><h2>Permessi dei ruoli</h2><p>Spunta una casella per dare il permesso, toglila per negarlo</p></div>
  <form method="post" action="cliente.php" class="form">
    <?= csrf_field() ?>
    <input type="hidden" name="id" value="<?= $id ?>">
    <input type="hidden" name="azione" value="permessi">
    <?= super_perm_matrix($v['perms']) ?>
    <p class="hint">Il titolare ha sempre tutti i permessi, qualunque cosa sia scritta qui. Dalla 5.3 può regolare questa tabella anche lui, da «Staff e permessi» nel suo pannello.</p>
    <div class="row"><button type="submit" class="btn btn-dark">Salva i permessi</button></div>
  </form>
</section>
    <?php
}

/* =====================================================================
 * Staff: accessi, email di accesso, titolare
 * ===================================================================== */
if ($tab === 'staff') {
    $staff = q('SELECT id, name, email, role, is_owner, active, last_login_at FROM ' . t('staff') . ' WHERE venue_id = ? ORDER BY is_owner DESC, active DESC, name', [$id])->fetchAll();
    echo '<section class="card card-white" id="staff"><div class="card-head"><h2>Staff del locale</h2><p>' . count($staff) . (count($staff) === 1 ? ' utente' : ' utenti') . '</p></div>';
    if (!$staff) {
        echo ui_empty('Questo locale non ha utenti.', 'users');
    }
    echo '<div class="list-line">';
    foreach ($staff as $s) {
        $sid = (int) $s['id'];
        $owner = (int) $s['is_owner'] === 1;
        $on = (int) $s['active'] === 1;
        echo '<div class="staff-row" id="s' . $sid . '"><div class="row-between"><div class="person-cell">' . ui_avatar((string) $s['name']) . '<div><strong>' . e($s['name']) . '</strong>'
            . '<span class="sub">' . e($s['email']) . ' · ultimo accesso: ' . e($s['last_login_at'] ? data_it((string) $s['last_login_at']) : 'mai') . '</span></div></div>'
            . '<span class="tags">' . ($owner ? ui_tag('Titolare', 'zaff') : ui_tag(pf_roles()[$s['role']] ?? (string) $s['role'])) . ($on ? '' : ui_tag('Disattivato', 'soft')) . '</span></div>'
            . '<details class="fold-inline"><summary>Assistenza</summary><div class="stack-s">'
            . '<form method="post" action="cliente.php" class="row">' . csrf_field() . '<input type="hidden" name="id" value="' . $id . '"><input type="hidden" name="azione" value="staff_email"><input type="hidden" name="staff" value="' . $sid . '">'
            . '<label class="sr-only" for="em' . $sid . '">Email di accesso di ' . e($s['name']) . '</label><input class="grow" type="email" id="em' . $sid . '" name="email" value="' . e($s['email']) . '" required maxlength="190" autocomplete="off">'
            . '<button type="submit" class="btn btn-small btn-line">Cambia l\'email di accesso</button></form><div class="row">'
            . ($on ? ui_post_btn('cliente.php', ['id' => $id, 'azione' => 'password', 'staff' => $sid], icon('key', 16) . 'Invia il collegamento per la password') : '')
            . ($on && !$owner ? ui_post_btn('cliente.php', ['id' => $id, 'azione' => 'titolare', 'staff' => $sid], 'Rendi titolare', 'btn btn-small btn-line',
                'Rendere ' . $s['name'] . ' titolare di ' . $v['name'] . '? Avrà tutti i permessi; il titolare di adesso resta nello staff come Amministrazione.') : '')
            . '</div></div></details></div>';
    }
    echo '</div><p class="hint">L\'email è il nome con cui ogni persona entra. Cambiarla non cambia la password. Per aggiungere o togliere persone si entra nel pannello del locale, in «Staff e permessi».</p></section>';
}

/* =====================================================================
 * Attività: eventi ed email del locale
 * ===================================================================== */
if ($tab === 'attivita') {
    $events = q('SELECT * FROM ' . t('events') . ' WHERE venue_id = ? ORDER BY id DESC LIMIT 30', [$id])->fetchAll();
    $mails = q('SELECT * FROM ' . t('outbox') . ' WHERE venue_id = ? ORDER BY id DESC LIMIT 30', [$id])->fetchAll();
    ?>
<section class="card" id="email">
  <div class="card-head"><h2>Email del locale</h2><p>Le ultime 30 · restano 30 giorni</p></div>
  <?php if (!$mails): ?>
    <?= ui_empty('Nessuna email in coda o spedita di recente per questo locale.', 'message') ?>
  <?php else: ?>
  <div class="table-wrap">
    <table class="table stack-sm">
      <thead><tr><th scope="col">Quando</th><th scope="col">A</th><th scope="col">Oggetto</th><th scope="col">Esito</th></tr></thead>
      <tbody>
      <?php foreach ($mails as $m): ?>
        <tr>
          <td data-th="Quando" class="nowrap"><?= e(data_it((string) $m['created_at'])) ?></td>
          <td data-th="A"><?= e((string) $m['to_email']) ?></td>
          <td data-th="Oggetto"><?= e((string) $m['subject']) ?></td>
          <td data-th="Esito"><?= $m['sent_at'] !== null ? ui_tag('Spedita alle ' . date('H:i', (int) strtotime((string) $m['sent_at'])), 'ok')
              : ((int) $m['attempts'] >= 3 ? ui_tag('Non riuscita', 'err') . '<span class="sub">' . e((string) $m['error']) . '</span>' : ui_tag('In coda', 'zaff') . ((string) $m['error'] !== '' ? '<span class="sub">' . e((string) $m['error']) . '</span>' : '')) ?></td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
  </div>
  <?php if ($mailFailed > 0): ?><p class="hint">Le email non riuscite si rimettono in coda da <a href="sistema.php#email">Sistema</a>.</p><?php endif; ?>
  <?php endif; ?>
</section>

<section class="card" id="registro">
  <div class="card-head"><h2>Ultimi eventi</h2><p><a href="registro.php?locale=<?= $id ?>">Vedi tutto il registro</a></p></div>
  <?php if (!$events): ?>
    <?= ui_empty('Ancora nessun evento registrato.', 'history') ?>
  <?php else: ?>
  <div class="table-wrap">
    <table class="table stack-sm">
      <thead><tr><th scope="col">Quando</th><th scope="col">Chi</th><th scope="col">Azione</th><th scope="col">Dettagli</th></tr></thead>
      <tbody>
      <?php foreach ($events as $ev): ?>
        <tr>
          <td data-th="Quando" class="nowrap"><?= e(data_it((string) $ev['created_at'])) ?></td>
          <td data-th="Chi"><?= e(super_actor_label($ev)) ?></td>
          <td data-th="Azione"><?= e(super_action_label((string) $ev['action'])) ?></td>
          <td data-th="Dettagli"><?= e((string) $ev['details']) ?></td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
  </div>
  <?php endif; ?>
</section>
    <?php
}

/* =====================================================================
 * Dati e privacy: esportazione ed eliminazione
 * ===================================================================== */
if ($tab === 'privacy') {
    ?>
<div class="grid-even">
  <section class="card">
    <div class="card-head"><h2>Esporta i dati</h2></div>
    <p class="small muted">Un file JSON con tutto ciò che riguarda il locale: staff, ospiti, società, camere, menù, prenotazioni, richieste e registro. Le password e le tue note interne non sono comprese: lo puoi consegnare al cliente così com'è.</p>
    <div class="row actions-row"><?= $quick('esporta', icon('download', 16) . 'Scarica il file JSON') ?></div>
  </section>
  <section class="card danger" id="elimina">
    <div class="card-head"><h2>Elimina il locale</h2></div>
    <p class="small">Cancella per sempre il locale con staff, ospiti, menù, prenotazioni e foto. Non si può annullare: prima scarica i dati. Le copie nei backup già fatti restano finché quei backup non vengono eliminati.</p>
    <form method="post" action="cliente.php" class="form" data-confirm="Eliminare per sempre <?= e($v['name']) ?> con tutti i suoi dati?">
      <?= csrf_field() ?>
      <input type="hidden" name="id" value="<?= $id ?>">
      <input type="hidden" name="azione" value="elimina">
      <?= ui_field('conferma', 'Per confermare scrivi il nome esatto del locale', '', ['required' => true, 'autocomplete' => 'off', 'placeholder' => $v['name']]) ?>
      <div class="row"><button type="submit" class="btn btn-danger"><?= icon('trash', 18) ?>Elimina per sempre</button></div>
    </form>
  </section>
</div>
    <?php
}
ui_shell_end();
