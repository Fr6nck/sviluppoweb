<?php
/** Registro delle azioni: accessi, pubblicazioni, modifiche a prezzi e utenti. Solo Amministratore. */
declare(strict_types=1);

require dirname(__DIR__) . '/app/admin.php';

require_role('admin');

$labels = [
    'accesso' => 'Accesso', 'accesso_fallito' => 'Accesso non riuscito', 'accesso_bloccato' => 'Accesso bloccato', 'uscita' => 'Uscita',
    'recupero_richiesto' => 'Recupero password richiesto', 'password_reimpostata' => 'Password reimpostata', 'profilo_modificato' => 'Profilo modificato',
    'pubblicazione' => 'Pubblicazione', 'bozza_salvata' => 'Bozza salvata', 'ripristino_in_bozza' => 'Ripristino in bozza', 'prezzi_modificati' => 'Prezzi modificati',
    'utente_creato' => 'Utente creato', 'utente_modificato' => 'Utente modificato', 'impostazioni' => 'Impostazioni modificate',
    'richiesta_stato' => 'Stato richiesta', 'richiesta_eliminata' => 'Richiesta eliminata', 'richieste_esportate' => 'Richieste esportate',
    'richieste_eliminate_automaticamente' => 'Pulizia automatica richieste', 'media_caricato' => 'Immagine caricata', 'media_eliminato' => 'Immagine eliminata',
    'backup_scaricato' => 'Backup scaricato', 'backup_caricato' => 'Backup ricaricato', 'installazione' => 'Installazione', 'email_prova' => 'Email di prova',
];
$type = get_param('tipo');
$where = '';
$params = [];
if (isset($labels[$type])) {
    $where = ' WHERE a.action = ?';
    $params[] = $type;
}
$rows = q('SELECT a.*, u.name FROM ' . t('audit_log') . ' a LEFT JOIN ' . t('users') . ' u ON u.id = a.user_id' . $where . ' ORDER BY a.id DESC LIMIT 300', $params)->fetchAll();

admin_header('Registro *azioni*', 'registro.php', ['lead' => 'Ultime 300 azioni. Gli indirizzi IP sono conservati solo in forma cifrata (hash).']);
?>
<form method="get" action="registro.php" class="row" role="search">
  <label class="sr-only" for="f-tipo">Tipo di azione</label>
  <select class="grow" id="f-tipo" name="tipo" data-autosubmit>
    <?php foreach (['' => 'Tutte le azioni'] + $labels as $k => $lab): ?><option value="<?= e((string) $k) ?>"<?= (string) $k === $type ? ' selected' : '' ?>><?= e($lab) ?></option><?php endforeach; ?>
  </select>
  <button type="submit" class="btn btn-line"><?= icon('search', 18) ?>Filtra</button>
</form>
<section class="card">
<?php if (!$rows): ?>
  <?= ui_empty('Nessuna azione registrata con questo filtro.', 'history') ?>
<?php else: ?>
<div class="table-wrap"><table class="table stack-sm">
  <thead><tr><th scope="col">Data</th><th scope="col">Utente</th><th scope="col">Azione</th><th scope="col">Dettagli</th></tr></thead>
  <tbody>
  <?php foreach ($rows as $r): ?>
    <tr><td data-th="Data" class="nowrap"><?= e(data_it($r['created_at'])) ?></td><td data-th="Utente"><?= e($r['name'] ?? '—') ?></td>
      <td data-th="Azione"><?= e($labels[$r['action']] ?? $r['action']) ?></td><td data-th="Dettagli"><?= e(str_limit((string) $r['details'], 200)) ?></td></tr>
  <?php endforeach; ?>
  </tbody>
</table></div>
<?php endif; ?>
</section>
<?php
admin_footer();
