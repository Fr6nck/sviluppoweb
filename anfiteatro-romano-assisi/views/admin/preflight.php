<?php
/** Go-live checks: the same list as tools/preflight.php. */
$labels = ['ok' => 'A posto', 'info' => 'Nota', 'warn' => 'Da valutare', 'block' => 'Blocca'];
$classes = ['ok' => 'status--confirmed', 'info' => 'status--archived', 'warn' => 'status--read', 'block' => 'status--new'];
$groups = [];
foreach ($rows as $row) {
    $groups[$row['group']][] = $row;
}
?>
<p class="intro">Tutto ciò che deve essere a posto prima di aprire il sito al pubblico. L’ambiente è <strong><?= ['production' => 'produzione', 'staging' => 'prova', 'local' => 'sviluppo'][$environment] ?></strong> (<code>APP_ENV</code> nel file <code>.env</code>): in produzione le mancanze gravi bloccano, altrove sono solo da valutare.</p>
<div class="alert <?= $totals['block'] > 0 ? 'alert--error' : 'alert--ok' ?>" role="status">
  <?= $totals['block'] > 0 ? 'Non pubblicare: ' . $totals['block'] . ' ' . ($totals['block'] === 1 ? 'punto blocca' : 'punti bloccano') . ' la pubblicazione' : 'Nessun blocco' ?>, <?= $totals['warn'] ?> <?= $totals['warn'] === 1 ? 'punto' : 'punti' ?> da valutare.
</div>
<form class="actions preflight-run" method="post" action="<?= e($base) ?>/verifica">
  <input type="hidden" name="_token" value="<?= e(App\Support\Csrf::token()) ?>">
  <button class="btn" type="submit">Verifica completa adesso</button>
  <p class="help"><?= $full ? 'Verifica completa: ho riletto i calendari dei canali e provato da fuori i file riservati.' : 'Questa è la verifica veloce. Quella completa rilegge anche i calendari dei canali e prova da fuori che i file riservati non si leggano: richiede qualche secondo.' ?></p>
</form>
<?php foreach ($groups as $group => $items): $slug = 'g-' . substr(md5($group), 0, 6); ?>
<section class="card" aria-labelledby="<?= $slug ?>">
  <h2 id="<?= $slug ?>"><?= e($group) ?></h2>
  <ul class="checks">
    <?php foreach ($items as $row): ?>
    <li><span class="status <?= $classes[$row['status']] ?>"><?= $labels[$row['status']] ?></span>
      <div><strong><?= e($row['label']) ?></strong><?php if ($row['detail'] !== ''): ?><p class="muted"><?= e($row['detail']) ?></p><?php endif; ?></div></li>
    <?php endforeach; ?>
  </ul>
</section>
<?php endforeach; ?>
