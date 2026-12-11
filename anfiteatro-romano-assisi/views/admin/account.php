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
