<?php
declare(strict_types=1);

require dirname(__DIR__) . '/app/admin.php';

$user = require_login();
leads_retention_cleanup(); // al massimo una volta al giorno

$hasLeads = function_exists('leads_count_new');
$newLeads = $hasLeads ? leads_count_new() : 0;
$lastLeads = $hasLeads ? leads_latest(5) : [];
$lastPublish = (string) setting('last_publish_at', '');
$lastPublisher = q_one(
    'SELECT u.name FROM ' . t('versions') . ' v LEFT JOIN ' . t('users') . ' u ON u.id = v.user_id ORDER BY v.id DESC LIMIT 1'
);
$pending = content_unpublished_areas();
$areas = content_areas();
$pubTs = $lastPublish !== '' ? strtotime($lastPublish) : false;
$hour = (int) date('G');

admin_header(($hour < 13 ? 'Buongiorno' : ($hour < 18 ? 'Buon pomeriggio' : 'Buonasera')) . ', *' . (explode(' ', trim((string) $user['name']))[0] ?: 'ciao') . '*', 'index.php', [
    'eyebrow' => 'Cruscotto del sito',
]);
?>
<div class="kpis">
  <?= ui_kpi('Richieste nuove', (int) $newLeads, $newLeads ? 'dal modulo contatti' : 'nessuna da leggere', $newLeads ? 'zaff' : '') ?>
  <?= ui_kpi('Bozze in sospeso', count($pending), $pending ? 'da pubblicare' : 'il sito è aggiornato', $pending ? 'navy' : '') ?>
  <div class="kpi"><p class="kpi-label">Ultima pubblicazione</p><p class="kpi-num kpi-date"><?= $pubTs ? e(date('d/m', $pubTs)) : '—' ?></p>
    <p class="kpi-sub"><?= $pubTs ? 'alle ' . e(date('H:i', $pubTs)) . (!empty($lastPublisher['name']) ? ' · ' . e($lastPublisher['name']) : '') : 'mai' ?></p></div>
  <div class="kpi"><p class="kpi-label">Il sito</p><p class="kpi-num kpi-date"><?= setting('maintenance', false) ? 'Pausa' : 'Online' ?></p>
    <p class="kpi-sub"><a href="../" target="_blank" rel="noopener">Apri il sito<span class="sr-only"> (nuova scheda)</span></a></p></div>
</div>

<div class="grid-2">
  <div class="stack">
    <section class="card" aria-labelledby="h-draft">
      <div class="card-head"><h2 id="h-draft">Bozze non pubblicate</h2><p><?= $pending ? 'Modifiche salvate, non ancora visibili sul sito' : 'Il sito mostra la versione più recente' ?></p></div>
      <?php if (!$pending): ?>
        <?= ui_empty('Nessuna bozza in sospeso.') ?>
      <?php else: ?>
        <div class="stack-s">
          <ul class="list-inline">
            <?php foreach ($pending as $a): ?>
              <li><a href="<?= e($areas[$a]['page'] ?? 'index.php') ?>"><?= icon('edit', 16) ?><?= e($areas[$a]['label'] ?? $a) ?></a></li>
            <?php endforeach; ?>
          </ul>
          <form method="post" action="pubblica.php" class="row">
            <?= csrf_field() ?>
            <a class="btn btn-line" href="../anteprima.php" target="_blank" rel="noopener"><?= icon('eye', 18) ?>Anteprima della bozza<span class="sr-only"> (nuova scheda)</span></a>
            <button type="submit" class="btn btn-dark">Pubblica tutto<?= icon('arrow', 18) ?></button>
          </form>
        </div>
      <?php endif; ?>
    </section>

    <?php if ($hasLeads): ?>
    <section class="card" aria-labelledby="h-leads">
      <div class="card-head"><h2 id="h-leads">Ultime richieste</h2><?php if (is_file(__DIR__ . '/richieste.php')): ?><p><a href="richieste.php">Vedi tutte</a></p><?php endif; ?></div>
      <?php if (!$lastLeads): ?>
        <?= ui_empty('Non sono ancora arrivate richieste dal modulo contatti.', 'inbox') ?>
      <?php else: ?>
        <div class="table-wrap"><table class="table stack-sm">
          <thead><tr><th scope="col">Chi</th><th scope="col">Attività</th><th scope="col">Ricevuta</th><th scope="col">Stato</th></tr></thead>
          <tbody>
          <?php foreach ($lastLeads as $l): ?>
            <tr>
              <td data-th="Chi"><span class="person-cell"><?= ui_avatar((string) $l['name']) ?><a href="richiesta.php?id=<?= (int) $l['id'] ?>"><?= e($l['name']) ?></a></span></td>
              <td data-th="Attività"><?= e($l['business'] ?: '—') ?></td>
              <td data-th="Ricevuta" class="nowrap"><?= e(data_it($l['created_at'])) ?></td>
              <td data-th="Stato"><span class="status status-<?= e($l['status']) ?>"><?= e(lead_statuses()[$l['status']] ?? $l['status']) ?></span></td>
            </tr>
          <?php endforeach; ?>
          </tbody>
        </table></div>
      <?php endif; ?>
    </section>
    <?php endif; ?>
  </div>

  <aside class="stack">
    <?php
    $company = content_get('azienda', 'published');
    if (str_contains((string) $company['email'], '[')): ?>
      <div class="notice notice-warn" role="status">L'email del sito è ancora un segnaposto (<?= e($company['email']) ?>). Aggiornala in <?= is_file(__DIR__ . '/azienda.php') ? '<a href="azienda.php">Dati aziendali</a>' : 'Dati aziendali' ?>.</div>
    <?php endif; ?>
    <section class="card card-cream" aria-labelledby="h-quick">
      <div class="card-head"><h2 id="h-quick">Modifica il sito</h2></div>
      <ul class="rows">
        <?php foreach ([['sezione.php?s=hero', 'Apertura', 'sun'], ['prezzi.php', 'Prezzi', 'card'], ['faq.php', 'Domande frequenti', 'message'], ['azienda.php', 'Dati aziendali', 'building'], ['media.php', 'Media', 'camera']] as [$href, $label, $ic]):
            if (!is_file(__DIR__ . '/' . strtok($href, '?'))) {
                continue;
            } ?>
          <li><a class="row-link" href="<?= e($href) ?>"><span class="row-ico"><?= icon($ic) ?></span><span class="row-text"><?= e($label) ?></span><?= icon('chev-right', 18) ?></a></li>
        <?php endforeach; ?>
      </ul>
    </section>
  </aside>
</div>
<?php
admin_footer();
