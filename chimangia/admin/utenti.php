<?php
/**
 * Utenti della console: creazione, modifica, ruolo, disattivazione.
 * L'amministratore del sito gestisce i redattori; amministratori e fornitori li crea e li modifica solo il fornitore.
 */
declare(strict_types=1);

require dirname(__DIR__) . '/app/admin.php';

$me = require_role('admin');
$editId = (int) (is_post() ? post('id') : get_param('id'));
$isNew = get_param('nuovo') === '1' || (is_post() && $editId === 0);
$errors = [];
$form = ['name' => '', 'email' => '', 'role' => 'editor', 'active' => true];
$provider = is_provider($me);
// Ruoli che chi sta usando la pagina può assegnare.
// Chi non è Fornitore assegna solo ruoli sotto il proprio (un amministratore crea redattori, non altri amministratori).
$roleOptions = $provider ? CM_ROLES : array_filter(CM_ROLES, static fn ($k) => role_rank($k) < role_rank($me['role'] ?? ''), ARRAY_FILTER_USE_KEY);
if ($editId === (int) $me['id']) {
    $roleOptions[$me['role']] = CM_ROLES[$me['role']];      // la propria scheda mostra il proprio ruolo (che non si cambia da soli)
}

if ($editId > 0) {
    $u = q_one('SELECT * FROM ' . t('users') . ' WHERE id = ?', [$editId]);
    if (!$u) {
        admin_message_page('Utente non trovato', 'L\'utente richiesto non esiste.');
    }
    if (!$provider && (int) $u['id'] !== (int) $me['id'] && role_rank($u['role']) >= role_rank($me['role'] ?? '')) {
        http_response_code(403);
        admin_message_page('Accesso non consentito', 'Gli utenti con un ruolo uguale o più alto del tuo li modifica solo il Fornitore.');
    }
    $form = ['name' => $u['name'], 'email' => $u['email'], 'role' => $u['role'], 'active' => (bool) $u['active']];
}

if (is_post()) {
    csrf_check();
    $form = [
        'name' => clean_text(post('name'), 120),
        'email' => mb_strtolower(clean_text(post('email'), 190)),
        'role' => isset($roleOptions[post('role')]) ? post('role') : 'editor',
        'active' => post('active') === '1',
    ];
    $pass = (string) ($_POST['password'] ?? '');
    if ($form['name'] === '') {
        $errors['name'] = 'Scrivi il nome.';
    }
    if (!filter_var($form['email'], FILTER_VALIDATE_EMAIL)) {
        $errors['email'] = 'Indirizzo email non valido.';
    } elseif ((int) q_value('SELECT COUNT(*) FROM ' . t('users') . ' WHERE email = ? AND id <> ?', [$form['email'], $editId]) > 0) {
        $errors['email'] = 'Esiste già un utente con questa email.';
    }
    if ($editId === 0 || $pass !== '') {
        if ($p = password_problem($pass)) {
            $errors['password'] = $p;
        }
    }
    if ($editId === (int) $me['id'] && ($form['role'] !== $me['role'] || !$form['active'])) {
        $errors['role'] = 'Non puoi cambiare il tuo ruolo né disattivarti: lo fa ' . ($provider ? 'un altro Fornitore.' : 'il Fornitore.');
        $form['role'] = (string) $me['role'];
        $form['active'] = true;
    }
    if ($editId > 0 && ($u['role'] ?? '') === 'fornitore' && ($form['role'] !== 'fornitore' || !$form['active'])) {
        $others = (int) q_value('SELECT COUNT(*) FROM ' . t('users') . " WHERE role = 'fornitore' AND active = 1 AND id <> ?", [$editId]);
        if ($others === 0) {
            $errors['role'] = 'Deve restare almeno un Fornitore attivo: è l\'unico ruolo che gestisce i clienti e il sistema.';
        }
    }

    if (!$errors) {
        if ($editId === 0) {
            q(
                'INSERT INTO ' . t('users') . ' (name, email, password_hash, role, active, created_at, updated_at) VALUES (?, ?, ?, ?, ?, ?, ?)',
                [$form['name'], $form['email'], password_hash($pass, PASSWORD_DEFAULT), $form['role'], $form['active'] ? 1 : 0, now(), now()]
            );
            audit('utente_creato', $form['email'] . ' (' . CM_ROLES[$form['role']] . ')');
            flash('ok', 'Utente creato. Comunicagli email e password in modo sicuro: potrà cambiarla dal suo profilo.');
        } else {
            q('UPDATE ' . t('users') . ' SET name = ?, email = ?, role = ?, active = ?, updated_at = ? WHERE id = ?', [$form['name'], $form['email'], $form['role'], $form['active'] ? 1 : 0, now(), $editId]);
            if ($pass !== '') {
                q('UPDATE ' . t('users') . ' SET password_hash = ? WHERE id = ?', [password_hash($pass, PASSWORD_DEFAULT), $editId]);
            }
            audit('utente_modificato', $form['email'] . ': ' . CM_ROLES[$form['role']] . ', ' . ($form['active'] ? 'attivo' : 'disattivato') . ($pass !== '' ? ', password cambiata' : ''));
            flash('ok', 'Utente aggiornato.');
        }
        redirect('utenti.php');
    }
    flash('error', 'Controlla i campi evidenziati.');
}

admin_header($editId > 0 ? 'Modifica *utente*' : ($isNew ? 'Nuovo *utente*' : 'Utenti della *console*'), 'utenti.php', $editId > 0 || $isNew
    ? ['narrow' => true, 'back' => 'utenti.php', 'back_label' => 'Utenti']
    : ['lead' => 'Chi entra nella console e con quale ruolo. Solo il Fornitore vede i clienti, i loro dati e i backup del database.', 'actions' => '<a class="btn btn-small btn-dark" href="utenti.php?nuovo=1">' . icon('plus', 16) . 'Nuovo utente</a>']);

if ($editId > 0 || $isNew): ?>
  <form method="post" action="utenti.php" class="form panel" novalidate data-dirty-check>
    <?= csrf_field() ?>
    <input type="hidden" name="id" value="<?= (int) $editId ?>">
    <h2><?= $editId > 0 ? 'Modifica utente' : 'Nuovo utente' ?></h2>
    <?= field('name', 'Nome', $form['name'], ['required' => true, 'error' => $errors['name'] ?? '']) ?>
    <?= field('email', 'Email', $form['email'], ['type' => 'email', 'required' => true, 'error' => $errors['email'] ?? '']) ?>
    <?= field('role', 'Ruolo', $form['role'], ['type' => 'select', 'options' => $roleOptions, 'error' => $errors['role'] ?? '',
        'hint' => ($provider ? 'Fornitore: tutto, compresi i clienti della piattaforma, il sistema e i backup del database. ' : '')
            . 'Amministratore del sito: contenuti, utenti, email e impostazioni del sito, senza accesso ai locali. Redattore: contenuti, prezzi, domande frequenti, richieste.']) ?>
    <?= field('active', 'Utente attivo (può accedere)', $form['active'], ['type' => 'switch']) ?>
    <?= field('password', $editId > 0 ? 'Nuova password (lascia vuoto per non cambiarla)' : 'Password', '', ['type' => 'password', 'required' => $editId === 0,
        'hint' => 'Almeno 10 caratteri, con lettere e numeri.', 'error' => $errors['password'] ?? '', 'attrs' => 'autocomplete="new-password"']) ?>
    <div class="row"><button type="submit" class="btn btn-dark">Salva</button><a class="btn btn-line" href="utenti.php">Annulla</a></div>
  </form>
<?php else:
    $rows = q('SELECT * FROM ' . t('users') . ' ORDER BY active DESC, name')->fetchAll(); ?>
  <section class="card">
  <div class="table-wrap"><table class="table stack-sm">
    <thead><tr><th scope="col">Utente</th><th scope="col">Ruolo</th><th scope="col">Stato</th><th scope="col">Ultimo accesso</th><th scope="col"><span class="sr-only">Azioni</span></th></tr></thead>
    <tbody>
    <?php foreach ($rows as $r): ?>
      <tr>
        <td data-th="Utente"><span class="person-cell"><?= ui_avatar((string) $r['name']) ?><span><strong><?= e($r['name']) ?></strong><?= (int) $r['id'] === (int) $me['id'] ? ' (tu)' : '' ?><span class="sub"><?= e($r['email']) ?></span></span></span></td>
        <td data-th="Ruolo"><?= ui_tag(CM_ROLES[$r['role']] ?? $r['role'], ['fornitore' => 'zaff', 'admin' => 'diet'][$r['role']] ?? '') ?></td>
        <td data-th="Stato"><?= (int) $r['active'] ? ui_tag('Attivo', 'ok') : ui_tag('Disattivato', 'err') ?></td>
        <td data-th="Ultimo accesso" class="nowrap"><?= e(data_it($r['last_login_at'])) ?></td>
        <td class="actions"><?php if ($r['role'] !== 'fornitore' || $provider): ?><a class="btn btn-line btn-small" href="utenti.php?id=<?= (int) $r['id'] ?>"><?= icon('edit', 16) ?>Modifica<span class="sr-only"> <?= e($r['name']) ?></span></a><?php endif; ?></td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table></div>
  </section>
<?php endif;
admin_footer();
