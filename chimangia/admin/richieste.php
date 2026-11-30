<?php
/** Elenco delle richieste dal modulo contatti, con ricerca, filtri ed esportazione CSV. */
declare(strict_types=1);

require dirname(__DIR__) . '/app/admin.php';

$user = require_role('editor');
$filters = ['q' => mb_substr(get_param('q'), 0, 100), 'stato' => get_param('stato'), 'dal' => get_param('dal'), 'al' => get_param('al')];
[$where, $params] = leads_where($filters);

/* ---------- Esportazione CSV (separatore ;, UTF-8 con BOM per Excel) ---------- */
if (get_param('export') === 'csv') {
    $rows = q('SELECT * FROM ' . t('leads') . $where . ' ORDER BY id DESC', $params)->fetchAll();
    audit('richieste_esportate', count($rows) . ' righe');
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="richieste-chimangia-' . date('Y-m-d') . '.csv"');
    $out = fopen('php://output', 'w');
    fwrite($out, "\xEF\xBB\xBF");
    $cell = static function (string $v): string {
        // Evita che Excel interpreti i valori come formule.
        return preg_match('/^[=+\-@\t\r]/', $v) ? "'" . $v : $v;
    };
    fputcsv($out, ['ID', 'Data', 'Stato', 'Nome', 'Attività', 'Email', 'Telefono', 'Clienti', 'Messaggio', 'Note interne', 'Consenso privacy'], ';', '"', '');
    foreach ($rows as $r) {
        fputcsv($out, array_map($cell, [
            (string) $r['id'], data_it($r['created_at']), lead_statuses()[$r['status']] ?? $r['status'], $r['name'], $r['business'],
            $r['email'], $r['phone'], $r['clients'], $r['message'], $r['notes'], data_it($r['consent_at']),
        ]), ';', '"', '');
    }
    fclose($out);
    exit;
}

$perPage = 25;
$total = (int) q_value('SELECT COUNT(*) FROM ' . t('leads') . $where, $params);
$pages = max(1, (int) ceil($total / $perPage));
$page = min($pages, max(1, (int) get_param('pagina', '1')));
$rows = q('SELECT id, name, business, email, phone, clients, status, created_at FROM ' . t('leads') . $where
    . ' ORDER BY id DESC LIMIT ' . $perPage . ' OFFSET ' . (($page - 1) * $perPage), $params)->fetchAll();
$qs = static fn (array $extra) => http_build_query(array_filter(array_merge($filters, $extra), static fn ($v) => $v !== '' && $v !== null));

admin_header('Richieste dal *sito*', 'richieste.php', ['lead' => 'Chi ha scritto dal modulo contatti della home.', 'actions' => '<a class="btn btn-small btn-line" href="richieste.php?' . e($qs(['export' => 'csv'])) . '">' . icon('download', 16) . 'Esporta CSV</a>']);
?>
<?php
$statusSeg = [['richieste.php?' . $qs(['stato' => '', 'pagina' => null]), 'Tutte', $filters['stato'] === '']];
foreach (lead_statuses() as $k => $lab) {
    $statusSeg[] = ['richieste.php?' . $qs(['stato' => $k, 'pagina' => null]), $lab, $filters['stato'] === $k];
}
echo ui_seg($statusSeg, 'Stato delle richieste');
?>
<details class="card card-cream fold"<?= $filters['q'] !== '' || $filters['dal'] !== '' || $filters['al'] !== '' ? ' open' : '' ?>>
  <summary>Cerca e filtra</summary>
  <form method="get" action="richieste.php" class="form" role="search" aria-label="Filtra le richieste">
    <?= field('q', 'Cerca', $filters['q'], ['type' => 'search', 'hint' => 'Nome, attività, email, telefono o messaggio']) ?>
    <div class="form-grid-3">
      <?= field('stato', 'Stato', $filters['stato'], ['type' => 'select', 'options' => ['' => 'Tutti'] + lead_statuses()]) ?>
      <?= field('dal', 'Dal', $filters['dal'], ['type' => 'date']) ?>
      <?= field('al', 'Al', $filters['al'], ['type' => 'date']) ?>
    </div>
    <div class="row">
      <button type="submit" class="btn btn-dark"><?= icon('search', 18) ?>Filtra</button>
      <a class="btn btn-line" href="richieste.php">Azzera</a>
    </div>
  </form>
</details>

<section class="card">
  <div class="card-head"><h2>Elenco</h2><p aria-live="polite"><?= $total === 1 ? '1 richiesta trovata' : (int) $total . ' richieste trovate' ?></p></div>
<?php if ($rows): ?>
<div class="table-wrap"><table class="table stack-sm">
  <caption class="sr-only">Richieste dal modulo contatti</caption>
  <thead><tr><th scope="col">Chi</th><th scope="col">Contatti</th><th scope="col">Clienti</th><th scope="col">Ricevuta</th><th scope="col">Stato</th></tr></thead>
  <tbody>
  <?php foreach ($rows as $r): ?>
    <tr>
      <td data-th="Chi"><span class="person-cell"><?= ui_avatar((string) $r['name']) ?><span><a href="richiesta.php?id=<?= (int) $r['id'] ?>"><?= e($r['name']) ?></a><span class="sub"><?= e($r['business'] ?: '—') ?></span></span></span></td>
      <td data-th="Contatti"><a href="mailto:<?= e($r['email']) ?>"><?= e($r['email']) ?></a><?= $r['phone'] !== '' ? '<span class="sub">' . e($r['phone']) . '</span>' : '' ?></td>
      <td data-th="Clienti"><?= e($r['clients'] ?: '—') ?></td>
      <td data-th="Ricevuta" class="nowrap"><?= e(data_it($r['created_at'])) ?></td>
      <td data-th="Stato"><span class="status status-<?= e($r['status']) ?>"><?= e(lead_statuses()[$r['status']] ?? $r['status']) ?></span></td>
    </tr>
  <?php endforeach; ?>
  </tbody>
</table></div>
<?php if ($pages > 1): ?>
  <nav class="pager" aria-label="Pagine">
    <span>Pagina <?= $page ?> di <?= $pages ?></span>
    <span class="row">
    <?php if ($page > 1): ?><a class="btn btn-line btn-small" href="richieste.php?<?= e($qs(['pagina' => $page - 1])) ?>"><?= icon('chev-left', 16) ?>Precedenti</a><?php endif; ?>
    <?php if ($page < $pages): ?><a class="btn btn-line btn-small" href="richieste.php?<?= e($qs(['pagina' => $page + 1])) ?>">Successive<?= icon('chev-right', 16) ?></a><?php endif; ?>
    </span>
  </nav>
<?php endif; ?>
<?php else: ?>
  <?= ui_empty('Nessuna richiesta corrisponde ai filtri.', 'inbox') ?>
<?php endif; ?>
</section>
<p class="hint">Le richieste con stato "Chiusa" vengono cancellate in automatico dopo <?= (int) setting('retention_months', 12) ?> mesi (impostabile dall'amministratore).</p>
<?php
admin_footer();
