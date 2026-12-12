<?php $labels = App\Controller\AdminController::STATUS; ?>
<form class="filters" method="get" action="<?= e($base) ?>/richieste">
  <div class="field"><label for="q">Cerca</label><input id="q" type="search" name="q" value="<?= e($q) ?>" placeholder="Nome, e-mail, riferimento"></div>
  <div class="field"><label for="stato">Stato</label>
    <select id="stato" name="stato"><option value="">Tutti</option>
      <?php foreach ($labels as $key => $label): ?><option value="<?= e($key) ?>"<?= $status === $key ? ' selected' : '' ?>><?= e($label) ?></option><?php endforeach; ?>
    </select></div>
  <button class="btn" type="submit">Filtra</button>
</form>
<?php if (!$rows): ?>
<div class="card"><p class="muted">Nessuna richiesta<?= $q !== '' || $status !== '' ? ' con questi filtri' : ' ancora' ?>.</p></div>
<?php else: ?>
<div class="card card--flush">
  <table class="table">
    <caption class="sr-only">Richieste e messaggi</caption>
    <thead><tr><th scope="col">Da</th><th scope="col">Tipo</th><th scope="col">Date del soggiorno</th><th scope="col">Ricevuta</th><th scope="col">Stato</th></tr></thead>
    <tbody>
    <?php foreach ($rows as $row): $booking = $row['type'] === 'booking'; ?>
      <tr<?= $row['status'] === 'new' && $payments->counts($row) ? ' class="is-new"' : '' ?>>
        <th scope="row"><a href="<?= e($base) ?>/richieste/<?= e($row['id']) ?>"><?= e($booking ? trim($row['first_name'] . ' ' . $row['last_name']) : $row['name']) ?></a><br><span class="muted"><?= e($row['email']) ?></span></th>
        <td><?= $booking ? 'Soggiorno<br><span class="muted">' . e($row['ref']) . '</span>' : 'Messaggio' ?></td>
        <td><?= $booking ? e(date('d/m/Y', strtotime($row['arrivo'])) . ' → ' . date('d/m/Y', strtotime($row['partenza']))) : '—' ?></td>
        <td><?= e(date('d/m/Y H:i', strtotime($row['created']))) ?></td>
        <td><span class="status status--<?= e($row['status']) ?>"><?= e($labels[$row['status']]) ?></span><?php if ($state = App\Payment\Payments::state($row)): ?><br><span class="muted"><?= e(App\Payment\Payments::LABELS[$state]) ?><?= $row['payment']['mode'] === 'test' ? ' · prova' : '' ?></span><?php endif; ?></td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table>
</div>
<?php endif; ?>
<p class="help">Richieste e messaggi vengono cancellati automaticamente dopo 24 mesi, come dice la pagina Privacy del sito.</p>
