<form class="card card--narrow stack" method="post" action="<?= e($base) ?>/login">
  <input type="hidden" name="_token" value="<?= e(App\Support\Csrf::token()) ?>">
  <?php if ($error): ?><div class="alert alert--error" role="alert"><?= e($error) ?></div><?php endif; ?>
  <div class="field"><label for="user">Nome utente</label><input id="user" name="user" type="text" autocomplete="username" autocapitalize="none" required></div>
  <div class="field"><label for="password">Password</label><input id="password" name="password" type="password" autocomplete="current-password" required></div>
  <button class="btn" type="submit">Entra</button>
</form>
