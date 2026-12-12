<?php
$labels = App\Controller\AdminController::STATUS;
$booking = $row['type'] === 'booking';
$token = App\Support\Csrf::token();
$subjects = $app->translator()->raw('contact.subjects');
$nights = $booking ? (int) (new DateTimeImmutable($row['arrivo']))->diff(new DateTimeImmutable($row['partenza']))->format('%a') : 0;
$data = $booking ? [
    'Riferimento' => $row['ref'], 'Arrivo' => date('d/m/Y', strtotime($row['arrivo'])), 'Partenza' => date('d/m/Y', strtotime($row['partenza'])),
    'Notti' => $nights, 'Ospiti' => $row['ospiti'], 'Nome' => trim($row['first_name'] . ' ' . $row['last_name']),
    'E-mail' => $row['email'], 'Telefono' => $row['phone'], 'Paese' => $row['country'], 'Note' => $row['notes'] ?: '—',
] : [
    'Argomento' => $subjects[$row['subject']] ?? $row['subject'], 'Nome' => $row['name'], 'E-mail' => $row['email'],
    'Telefono' => $row['phone'] ?: '—', 'Messaggio' => $row['message'],
];
?>
<p><a href="<?= e($base) ?>/richieste">← Tutte le richieste</a></p>
<div class="grid-2 grid-2--wide">
  <section class="card" aria-labelledby="data-title">
    <div class="card__head"><h2 id="data-title"><?= $booking ? 'Richiesta di soggiorno' : 'Messaggio dal sito' ?></h2><span class="status status--<?= e($row['status']) ?>"><?= e($labels[$row['status']]) ?></span></div>
    <dl class="data">
      <?php foreach ($data as $label => $value): ?><div><dt><?= e($label) ?></dt><dd><?= nl2br(e($value)) ?></dd></div><?php endforeach; ?>
      <div><dt>Ricevuta</dt><dd><?= e(date('d/m/Y H:i', strtotime($row['created']))) ?></dd></div>
      <div><dt>Lingua dell’ospite</dt><dd><?= e($app->translator()->raw('languages.' . $row['lang']) ?? $row['lang']) ?></dd></div>
    </dl>
    <p><a class="btn" href="mailto:<?= e($row['email']) ?>">Rispondi per e-mail</a></p>
  </section>
  <div class="stack">
    <section class="card" aria-labelledby="status-title">
      <h2 id="status-title">Stato</h2>
      <form class="stack" method="post" action="<?= e($base) ?>/richieste/<?= e($row['id']) ?>">
        <input type="hidden" name="_token" value="<?= e($token) ?>">
        <div class="field"><label for="stato">Segna come</label>
          <select id="stato" name="stato"><?php foreach ($labels as $key => $label): ?><option value="<?= e($key) ?>"<?= $row['status'] === $key ? ' selected' : '' ?>><?= e($label) ?></option><?php endforeach; ?></select></div>
        <?php if ($booking && $row['status'] !== 'confirmed'): ?>
        <label class="check"><input type="checkbox" name="avvisa" value="1" checked> <span>Quando confermo, invia all’ospite l’e-mail di conferma con «aggiungi al calendario»</span></label>
        <?php endif; ?>
        <button class="btn" type="submit">Salva lo stato</button>
        <?php if ($booking): ?><p class="help">«Confermata» chiude queste notti sul sito e nel calendario inviato a Booking.com. L’e-mail di conferma parte una sola volta, nella lingua dell’ospite, e solo se la casella è spuntata.</p><?php endif; ?>
        <?php if (!empty($row['confirmation_sent'])): ?><p class="help"><strong>E-mail di conferma inviata all’ospite il <?= e(date('d/m/Y \\a\\l\\l\\e H:i', strtotime($row['confirmation_sent']))) ?>.</strong></p><?php endif; ?>
      </form>
    </section>
    <section class="card card--danger" aria-labelledby="delete-title">
      <h2 id="delete-title">Elimina</h2>
      <form class="stack" method="post" action="<?= e($base) ?>/richieste/<?= e($row['id']) ?>">
        <input type="hidden" name="_token" value="<?= e($token) ?>">
        <input type="hidden" name="azione" value="elimina">
        <label class="check"><input type="checkbox" name="conferma" value="1" required> <span>Confermo: elimina per sempre questa richiesta e i suoi dati.</span></label>
        <button class="btn btn--danger" type="submit">Elimina</button>
      </form>
    </section>
  </div>
</div>
