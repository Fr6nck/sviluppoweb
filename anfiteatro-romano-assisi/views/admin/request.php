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
    <?php if (!empty($row['billing'])): $b = $row['billing']; ?>
    <h3>Dati di fatturazione</h3>
    <dl class="data">
      <?php foreach (['Azienda' => $b['bill_company_name'], 'Indirizzo' => $b['bill_address'], 'CAP e città' => trim($b['bill_postcode'] . ' ' . $b['bill_city']), 'Paese' => $b['bill_country'],
          'Codice fiscale' => $b['bill_tax_code'], 'Partita IVA' => $b['bill_vat'], 'Codice destinatario' => $b['bill_sdi']] as $label => $value): if ($value === '') { continue; } ?>
      <div><dt><?= e($label) ?></dt><dd><?= e($value) ?></dd></div>
      <?php endforeach; ?>
    </dl>
    <?php endif; ?>
    <p><a class="btn" href="mailto:<?= e($row['email']) ?>">Rispondi per e-mail</a></p>
  </section>
  <div class="stack">
    <?php if (isset($row['payment'])): $pay = $row['payment']; $state = App\Payment\Payments::state($row); ?>
    <section class="card" id="pagamento" aria-labelledby="pay-title">
      <div class="card__head"><h2 id="pay-title">Pagamento online</h2><?php if ($pay['mode'] === 'test'): ?><span class="status status--test">Prova</span><?php endif; ?></div>
      <dl class="data">
        <div><dt>Stato</dt><dd><strong><?= e(App\Payment\Payments::LABELS[$state]) ?></strong></dd></div>
        <div><dt>Importo atteso</dt><dd><?= e(money($pay['expected'], 'it')) ?><?php if (isset($row['rate'])): ?> <span class="muted">(<?= e(money($row['rate'], 'it')) ?> a notte)</span><?php endif; ?></dd></div>
        <?php if (isset($pay['received'])): ?><div><dt>Importo ricevuto</dt><dd><?= e(money($pay['received'], 'it')) ?> il <?= e(date('d/m/Y H:i', strtotime($pay['paid_at']))) ?></dd></div><?php endif; ?>
        <div><dt>Pagine di pagamento aperte</dt><dd><?= count($pay['attempts']) ?> di <?= App\Payment\Payments::MAX_PAGES ?></dd></div>
      </dl>
      <?php if ($state === 'check'): ?><p class="help"><strong><?= ($pay['reason'] ?? '') === 'amount' ? 'L’importo ricevuto è diverso da quello atteso.' : 'Il pagamento è arrivato a pagina scaduta e nel frattempo queste notti sono state occupate.' ?></strong> L’ospite non ha ricevuto nessuna conferma. Controlla nel conto <?= e($payments->providerName()) ?>: se va bene segna «Confermata», altrimenti scrivi all’ospite e rimborsa dal conto.</p><?php endif; ?>
      <?php if ($state === 'abandoned'): ?><p class="help">L’ospite ha aperto la pagina di pagamento ma non risulta che abbia pagato. Le notti sono libere e questa riga non conta tra le richieste.</p><?php endif; ?>
      <?php if ($state === 'pending'): ?><p class="help">Pagina di pagamento aperta da meno di <?= App\Payment\Payments::HOLD_MINUTES ?> minuti: le notti sono tenute per questo ospite.</p><?php endif; ?>
      <?php if ($payments->ghost($row)): ?><p class="help">Prenotazione di prova: ora che i pagamenti sono reali non blocca notti e non entra nei conteggi.</p><?php endif; ?>
      <?php if ($pay['status'] === 'pending' && $pay['attempts']): ?>
      <form method="post" action="<?= e($base) ?>/richieste/<?= e($row['id']) ?>">
        <input type="hidden" name="_token" value="<?= e($token) ?>"><input type="hidden" name="azione" value="verifica">
        <button class="btn btn--ghost" type="submit">Verifica con <?= e($payments->providerName()) ?></button>
      </form>
      <?php endif; ?>
    </section>
    <?php endif; ?>
    <section class="card" aria-labelledby="status-title">
      <h2 id="status-title">Stato</h2>
      <form class="stack" method="post" action="<?= e($base) ?>/richieste/<?= e($row['id']) ?>">
        <input type="hidden" name="_token" value="<?= e($token) ?>">
        <div class="field"><label for="stato">Segna come</label>
          <select id="stato" name="stato"><?php foreach ($labels as $key => $label): ?><option value="<?= e($key) ?>"<?= $row['status'] === $key ? ' selected' : '' ?>><?= e($label) ?></option><?php endforeach; ?></select></div>
        <?php if ($booking && $row['status'] !== 'confirmed' && empty($row['confirmation_sent'])): ?>
        <label class="check"><input type="checkbox" name="avvisa" value="1" checked> <span>Quando confermo, invia all’ospite l’e-mail di conferma con «aggiungi al calendario»</span></label>
        <?php endif; ?>
        <button class="btn" type="submit">Salva lo stato</button>
        <?php if ($booking): ?><p class="help">«Confermata» chiude queste notti sul sito e nei calendari inviati a Booking.com e Airbnb. L’e-mail di conferma parte una sola volta, nella lingua dell’ospite, e solo se la casella è spuntata.</p><?php endif; ?>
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
