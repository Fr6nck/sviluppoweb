<form class="card card--narrow stack" method="post" action="<?= e($base) ?>/<?= $role === 'super' ? 'super' : 'setup' ?>">
  <input type="hidden" name="_token" value="<?= e(App\Support\Csrf::token()) ?>">
  <input type="hidden" name="token" value="<?= e($token) ?>">
  <p>Stai creando l’account <strong><?= $role === 'super' ? 'dell’agenzia (super admin)' : 'del gestore' ?></strong>. Si può fare una volta sola.</p>
  <?php if ($error): ?><div class="alert alert--error" role="alert"><?= e($error) ?></div><?php endif; ?>
  <div class="field"><label for="user">Nome utente</label><input id="user" name="user" type="text" value="<?= e($name) ?>" autocomplete="username" autocapitalize="none" required aria-describedby="user-help"><p class="help" id="user-help">Da 3 a 40 caratteri: lettere minuscole, numeri, punto, trattino.</p></div>
  <div class="field"><label for="password">Password</label><input id="password" name="password" type="password" autocomplete="new-password" required minlength="10" aria-describedby="pw-help"><p class="help" id="pw-help">Almeno 10 caratteri, senza il nome utente dentro.</p></div>
  <div class="field"><label for="repeat">Ripeti la password</label><input id="repeat" name="repeat" type="password" autocomplete="new-password" required minlength="10"></div>
  <button class="btn" type="submit">Crea l’account</button>
</form>
