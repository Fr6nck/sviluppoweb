<?php
/** Site access: the preview gate, on or off, and its code. */
$env = $access->env();
$closed = $access->closed();
?>
<p class="intro">Finché il sito è in preparazione puoi chiuderlo con un codice: chi lo apre vede solo una pagina che chiede il codice, e Google non lo indicizza. La gestione, il collegamento con Booking.com e Airbnb e le notifiche dei pagamenti continuano a funzionare.</p>
<section class="card" aria-labelledby="state-title">
  <div class="card__head"><h2 id="state-title">Stato</h2><span class="status <?= $closed ? 'status--new' : 'status--confirmed' ?>"><?= $closed ? 'Chiuso dal codice' : 'Aperto a tutti' ?></span></div>
  <?php if ($env !== null): ?>
  <p><?= $env === 'off'
      ? 'Il file <code>.env</code> tiene il sito aperto (<code>SITE_ACCESS_CODE=off</code>): le scelte di questa pagina non hanno effetto finché quella riga resta.'
      : 'Il codice è scritto nel file <code>.env</code> (<code>SITE_ACCESS_CODE</code>) e vale quello: per cambiarlo o per aprire il sito vai in <a href="' . e($base) . '/configurazione">Configurazione</a>. Qui non viene mostrato.' ?></p>
  <?php elseif ($closed): ?>
  <p>Codice da dare a chi deve vedere il sito: <strong class="code-big"><?= e($access->code()) ?></strong></p>
  <p class="help">Vale finché non lo cambi. Chi è entrato nella gestione vede il sito senza codice.</p>
  <?php else: ?>
  <p class="muted">Chiunque abbia l’indirizzo vede il sito.</p>
  <?php endif; ?>
</section>
<?php if ($env === null): ?>
<section class="card" aria-labelledby="change-title">
  <h2 id="change-title">Cambia</h2>
  <?php if ($error): ?><div class="alert alert--error" role="alert"><?= e($error) ?></div><?php endif; ?>
  <form class="stack" method="post" action="<?= e($base) ?>/accesso">
    <input type="hidden" name="_token" value="<?= e(App\Support\Csrf::token()) ?>">
    <fieldset class="choice">
      <legend>Il sito è</legend>
      <label class="check"><input type="radio" name="stato" value="off"<?= $draft['on'] ? '' : ' checked' ?>> Aperto a tutti</label>
      <label class="check"><input type="radio" name="stato" value="on"<?= $draft['on'] ? ' checked' : '' ?>> Chiuso: si entra solo con il codice</label>
    </fieldset>
    <div><label for="codice">Codice di accesso</label>
      <input id="codice" type="text" name="codice" value="<?= e($draft['code']) ?>" maxlength="<?= App\Support\Access::MAX ?>" autocomplete="off" spellcheck="false" aria-describedby="codice-help"<?= $error ? ' aria-invalid="true"' : '' ?>>
      <p class="help" id="codice-help">Da <?= App\Support\Access::MIN ?> a <?= App\Support\Access::MAX ?> lettere, numeri o trattini. Maiuscole e minuscole non contano. Non usare una password che usi altrove: questo codice si legge in chiaro qui e viene dato ad altri.</p></div>
    <div class="actions">
      <button class="btn" type="submit" name="azione" value="salva">Salva</button>
      <button class="btn btn--ghost" type="submit" name="azione" value="genera">Proponi un codice nuovo</button>
    </div>
  </form>
</section>
<?php endif; ?>
<section class="card" aria-labelledby="notes-title">
  <h2 id="notes-title">Da sapere</h2>
  <ul class="checklist">
    <li>Dopo 10 codici sbagliati dalla stessa connessione, la pagina si blocca per 15 minuti.</li>
    <li>Cambiare il codice chiude di nuovo il sito a chi era entrato con quello vecchio.</li>
    <li>Il codice protegge le pagine. Le foto restano file pubblici: chi ne conosce l’indirizzo esatto può aprirle.</li>
    <li>Per forzare l’apertura senza entrare qui: <code>SITE_ACCESS_CODE=off</code> nel file <code>.env</code>.</li>
  </ul>
</section>
