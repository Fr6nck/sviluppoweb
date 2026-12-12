<?php $token = App\Support\Csrf::token(); ?>
<?php if ($user['must_change']): ?><div class="alert alert--error" role="alert">La tua password è stata reimpostata dall’agenzia. Prima di continuare scegline una tua.</div><?php endif; ?>
<div class="grid-2">
  <section class="card" aria-labelledby="own-title">
    <h2 id="own-title">Cambia la tua password</h2>
    <p class="help">Account: <strong><?= e($user['user']) ?></strong> (<?= $user['role'] === 'super' ? 'agenzia' : 'gestore' ?>). Cambiandola, le altre sessioni aperte vengono chiuse.</p>
    <?php if (isset($errors['own'])): ?><div class="alert alert--error" role="alert"><?= e($errors['own']) ?></div><?php endif; ?>
    <form class="stack" method="post" action="<?= e($base) ?>/account">
      <input type="hidden" name="_token" value="<?= e($token) ?>">
      <div class="field"><label for="current">Password attuale</label><input id="current" name="current" type="password" autocomplete="current-password" required></div>
      <div class="field"><label for="new">Nuova password</label><input id="new" name="new" type="password" autocomplete="new-password" required minlength="10" aria-describedby="new-help"><p class="help" id="new-help">Almeno 10 caratteri, senza il nome utente dentro.</p></div>
      <div class="field"><label for="repeat">Ripeti la nuova password</label><input id="repeat" name="repeat" type="password" autocomplete="new-password" required minlength="10"></div>
      <button class="btn" type="submit">Cambia password</button>
    </form>
  </section>
  <?php if ($user['role'] === 'super'): ?>
  <section class="card" aria-labelledby="reset-title">
    <h2 id="reset-title">Reimposta la password del gestore</h2>
    <?php if ($manager === null): ?><p class="muted">L’account del gestore non è ancora stato creato.</p><?php else: ?>
    <p class="help">Account: <strong><?= e($manager) ?></strong>. Al prossimo accesso dovrà scegliere una password sua.</p>
    <?php if (isset($errors['reset'])): ?><div class="alert alert--error" role="alert"><?= e($errors['reset']) ?></div><?php endif; ?>
    <form class="stack" method="post" action="<?= e($base) ?>/account">
      <input type="hidden" name="_token" value="<?= e($token) ?>"><input type="hidden" name="azione" value="reset">
      <div class="field"><label for="reset-new">Password provvisoria per il gestore</label><input id="reset-new" name="new" type="password" autocomplete="new-password" required minlength="10"></div>
      <div class="field"><label for="reset-current">La tua password, per conferma</label><input id="reset-current" name="current" type="password" autocomplete="current-password" required></div>
      <button class="btn" type="submit">Reimposta</button>
    </form>
    <?php endif; ?>
  </section>
  <?php endif; ?>
</div>

<section class="card" id="notifiche" aria-labelledby="push-title" tabindex="-1">
  <h2 id="push-title">Notifiche sul telefono</h2>
  <p class="help">Una notifica quando arriva una richiesta di soggiorno, una prenotazione pagata, un pagamento da verificare o un messaggio dal sito. Il numero sull’icona dell’app dice quante richieste sono da leggere.</p>
  <h3>Questo dispositivo</h3>
  <?php // Filled in by the script: only the browser knows whether it is subscribed. ?>
  <p id="push-state" data-push-state aria-live="polite">Controllo in corso…</p>
  <p class="appbar__error" data-push-error role="alert" hidden></p>
  <p class="appbar__actions">
    <button class="btn" type="button" data-push-on hidden>Attiva le notifiche qui</button>
    <button class="btn btn--ghost" type="button" data-push-off hidden>Disattiva su questo dispositivo</button>
  </p>
  <noscript><p class="help">Per le notifiche serve JavaScript attivo nel browser.</p></noscript>

  <h3>Dispositivi di questo account</h3>
  <?php if (!$devices): ?><p class="muted">Nessun dispositivo riceve le notifiche per questo account.</p><?php else: ?>
  <ul class="rows rows--plain">
    <?php foreach ($devices as $device): ?>
    <li data-device="<?= e($device['id']) ?>">
      <span><strong><?= e($device['label']) ?></strong><span data-this-device hidden> · questo dispositivo</span> <span class="muted">· attivo dal <?= e(date('d/m/Y', strtotime($device['created']))) ?></span><br>
        <?php if ($device['last'] === null): ?><span class="muted">Nessuna notifica inviata finora.</span>
        <?php elseif ($device['last']['ok']): ?><span class="muted">Ultima notifica consegnata il <?= e(date('d/m/Y H:i', strtotime($device['last']['at']))) ?>.</span>
        <?php else: ?><strong>Ultima notifica non consegnata</strong> (<?= e(date('d/m/Y H:i', strtotime($device['last']['at']))) ?>): il servizio ha risposto <?= e($device['last']['status'] ?: 'niente') ?><?= $device['last']['reply'] !== '' ? ' «' . e($device['last']['reply']) . '»' : '' ?>.<?php endif; ?></span>
      <form method="post" action="<?= e($base) ?>/notifiche">
        <input type="hidden" name="_token" value="<?= e($token) ?>"><input type="hidden" name="azione" value="rimuovi"><input type="hidden" name="id" value="<?= e($device['id']) ?>">
        <button class="btn btn--small btn--ghost" type="submit">Togli<span class="sr-only"> <?= e($device['label']) ?></span></button>
      </form>
    </li>
    <?php endforeach; ?>
  </ul>
  <?php endif; ?>
  <form class="form-top" method="post" action="<?= e($base) ?>/notifiche">
    <input type="hidden" name="_token" value="<?= e($token) ?>"><input type="hidden" name="azione" value="prova">
    <button class="btn btn--ghost" type="submit"<?= $devices ? '' : ' disabled' ?>>Invia una notifica di prova</button>
  </form>
  <p class="help">La prova va ai dispositivi di questo account (fino a <?= App\Push\Notifications::PER_ACCOUNT ?>). Le notifiche vere vanno a tutti i dispositivi, del gestore e dell’agenzia: ora sono <?= (int) $allDevices ?>.</p>

  <h3>Ultima notifica dal sito</h3>
  <?php if ($lastPush === null): ?><p class="muted">Il sito non ha ancora inviato notifiche.</p><?php else: ?>
  <p><?= e($lastPush['what']) ?><br><span class="muted"><?= e(date('d/m/Y H:i', strtotime($lastPush['at']))) ?> · consegnata a <?= (int) $lastPush['delivered'] ?> di <?= (int) $lastPush['total'] ?> dispositivi</span></p>
  <?php endif; ?>
  <p class="help">Con il pagamento online attivo, la notifica parte quando il pagamento è confermato, non quando l’ospite apre la pagina di pagamento.</p>

  <h3>Se le notifiche non arrivano</h3>
  <div class="grid-2">
    <div>
      <p><strong>Android</strong></p>
      <ul class="checklist">
        <li>Installa la gestione dal menu di Chrome («Installa app») e aprila dall’icona.</li>
        <li>Impostazioni del telefono → App → Gestione (o Chrome) → Notifiche: devono essere consentite.</li>
        <li>Togli il risparmio energetico per Chrome: può ritardare le notifiche.</li>
        <li>Se qui sopra leggi «bloccate», tocca il lucchetto accanto all’indirizzo e consenti le notifiche.</li>
      </ul>
    </div>
    <div>
      <p><strong>iPhone</strong></p>
      <ul class="checklist">
        <li>Serve iOS 16.4 o più recente.</li>
        <li>Le notifiche funzionano solo nell’app installata: Safari → Condividi → Aggiungi alla schermata Home, poi apri dall’icona.</li>
        <li>L’app installata ha un accesso suo: entra di nuovo con nome utente e password, poi attiva le notifiche lì.</li>
        <li>Impostazioni → Notifiche → Gestione: «Consenti notifiche» attivo. Controlla anche le modalità Full immersion.</li>
      </ul>
    </div>
  </div>
</section>
