<?php
/** E-mail: who receives the requests, how mail leaves, and a test message. Agency only. */
$token = App\Support\Csrf::token();
$self = $base . '/email';
$transports = ['log' => 'Sviluppo («log»): salvati sul server, non inviati', 'mail' => 'Funzione mail() del server', 'smtp' => 'SMTP'];
$encryptions = ['ssl' => 'TLS dalla connessione (porta 465)', 'tls' => 'STARTTLS (porta 587)', 'none' => 'Nessuna'];
$max = App\Mail\Outbox::MAX_RECIPIENTS;
?>
<p class="intro">Quando un ospite invia una richiesta o un messaggio, il sito lo salva in «Richieste» e avvisa per e-mail questi indirizzi. L’ospite riceve «richiesta ricevuta» e, quando confermi, la conferma con il calendario.</p>

<?php if ($warnings): ?>
<section class="card" aria-labelledby="warn-title">
  <h2 id="warn-title">Da sistemare</h2>
  <ul class="rows rows--plain">
    <?php foreach ($warnings as $warning): ?><li><?= e($warning) ?></li><?php endforeach; ?>
  </ul>
</section>
<?php endif; ?>

<div class="grid-2">
<section class="card" aria-labelledby="dest-title">
  <h2 id="dest-title">Chi riceve le richieste</h2>
  <form class="stack" method="post" action="<?= e($self) ?>" novalidate>
    <input type="hidden" name="_token" value="<?= e($token) ?>"><input type="hidden" name="azione" value="destinatari">
    <?php for ($i = 0; $i < $max; $i++): $error = $errors[$i] ?? null; ?>
    <div class="field<?= $error ? ' field--error' : '' ?>">
      <label for="dest-<?= $i ?>">Indirizzo <?= $i + 1 ?><?= $i > 0 ? ' <span class="muted">(facoltativo)</span>' : '' ?></label>
      <input id="dest-<?= $i ?>" type="email" name="destinatari[]" value="<?= e($saved[$i] ?? '') ?>" autocomplete="off" maxlength="190"<?= $error ? ' aria-invalid="true" aria-describedby="dest-' . $i . '-error"' : '' ?>>
      <?php if ($error): ?><p class="error" id="dest-<?= $i ?>-error"><?= e($error) ?></p><?php endif; ?>
    </div>
    <?php endfor; ?>
    <p class="help">Fino a <?= $max ?> indirizzi. Le risposte dell’ospite alle e-mail automatiche arrivano al primo.<?php if (!$saved && $active): ?> Ora vale l’indirizzo di riserva del file .env: <?= e(implode(', ', $active)) ?>.<?php endif; ?></p>
    <div><button class="btn" type="submit">Salva i destinatari</button></div>
  </form>
</section>

<div class="stack">
<section class="card" aria-labelledby="how-title">
  <h2 id="how-title">Come partono le e-mail</h2>
  <dl class="data">
    <div><dt>Metodo</dt><dd><?= e($transports[$summary['transport']]) ?></dd></div>
    <?php if ($summary['transport'] === 'smtp'): ?>
    <div><dt>Server</dt><dd><?= $summary['host'] !== '' ? e($summary['host']) : 'non impostato' ?></dd></div>
    <div><dt>Porta</dt><dd><?= (int) $summary['port'] ?></dd></div>
    <div><dt>Cifratura</dt><dd><?= e($encryptions[$summary['encryption']]) ?></dd></div>
    <div><dt>Casella di accesso</dt><dd><?= $summary['user'] !== '' ? e($summary['user']) : ($summary['hasPassword'] ? 'vuota: si accede con l’indirizzo del mittente' : 'non impostata') ?></dd></div>
    <div><dt>Password</dt><dd><?= $summary['hasPassword'] ? 'impostata (non viene mai mostrata)' : 'non impostata' ?></dd></div>
    <?php endif; ?>
    <div><dt>Mittente</dt><dd><?= $summary['from'] !== '' ? e($summary['fromName'] . ' <' . $summary['from'] . '>') : 'non impostato' ?></dd></div>
  </dl>
  <p class="help">Questi dati stanno nel file .env sul server (MAIL_…), non in questa pagina.</p>
</section>

<section class="card" id="prova" aria-labelledby="prova-title" tabindex="-1">
  <h2 id="prova-title">Prova di invio</h2>
  <p class="help">Invia un messaggio di prova a chi riceve le richieste. Se non parte, qui compare il punto esatto in cui si è fermato e la risposta del server di posta.</p>
  <form class="form-top" method="post" action="<?= e($self) ?>">
    <input type="hidden" name="_token" value="<?= e($token) ?>"><input type="hidden" name="azione" value="prova">
    <button class="btn btn--ghost" type="submit"<?= $active ? '' : ' disabled' ?>>Invia un messaggio di prova</button>
  </form>
  <?php if (!$active): ?><p class="help">Prima salva almeno un destinatario.</p><?php endif; ?>
  <?php if ($lastError): ?>
  <dl class="data form-top">
    <div><dt>Ultimo invio non riuscito</dt><dd><?= e(date('d/m/Y H:i', strtotime($lastError['at']))) ?><br><?= e($lastError['text']) ?></dd></div>
  </dl>
  <?php endif; ?>
</section>
</div>
</div>
