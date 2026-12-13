<?php
/** Configuration: the .env editor. A secret is never printed here, not even after a failed save. */
use App\Admin\Environment;
$token = App\Support\Csrf::token();
$writable = $environment->writable();
$byGroup = [];
foreach ($fields as $key => $field) {
    $byGroup[$field['group']][$key] = $field;
}
$fieldErrors = array_diff_key($errors, ['password' => 1, 'restore' => 1]);
$backups = $environment->backups();
$log = array_slice($environment->log(), 0, 20);
$others = $environment->otherKeys();
$when = static fn (string $iso): string => date('d/m/Y H:i:s', (int) strtotime($iso));
?>
<p class="intro">I valori del file <code>.env</code>: indirizzo del sito, pagamento, posta, codici. Ogni salvataggio chiede la tua password, cambia solo le righe toccate e tiene una copia del file di prima. Password e chiavi non vengono mai mostrate: vedi solo se sono impostate.</p>

<?php if (!$writable): ?>
<div class="alert alert--notice" role="status"><strong>Sola lettura.</strong> Il sito non ha il permesso di scrivere il file <code>.env</code> (o la cartella delle copie): qui puoi solo leggere. Per cambiare un valore modifica il file sul server, oppure dai al sito il permesso di scrittura.</div>
<?php endif; ?>

<section class="card" aria-labelledby="look-title">
  <div class="card__head"><h2 id="look-title">Da guardare</h2><span class="status <?= $warnings ? 'status--new' : 'status--confirmed' ?>"><?= $warnings ? count($warnings) . ' ' . (count($warnings) === 1 ? 'punto' : 'punti') : 'Niente da segnalare' ?></span></div>
  <?php if ($warnings): ?>
  <ul class="checklist"><?php foreach ($warnings as $warning): ?><li><?= e($warning) ?></li><?php endforeach; ?></ul>
  <?php else: ?><p class="muted">Nessuna combinazione pericolosa tra i valori in uso.</p><?php endif; ?>
  <p class="help">Il controllo completo prima della pubblicazione è nella pagina <a href="<?= e($base) ?>/verifica">Verifica</a>.</p>
</section>

<?php if ($fieldErrors): ?><div class="alert alert--error" role="alert">Non ho salvato: controlla <?= count($fieldErrors) === 1 ? 'il campo segnalato' : 'i ' . count($fieldErrors) . ' campi segnalati' ?> qui sotto. Le password e le chiavi che avevi scritto vanno riscritte.</div><?php endif; ?>
<form method="post" action="<?= e($base) ?>/configurazione" novalidate autocomplete="off">
  <input type="hidden" name="_token" value="<?= e($token) ?>">
  <input type="hidden" name="azione" value="salva">
  <?php foreach (Environment::GROUPS as $group => $title): ?>
  <section class="card" aria-labelledby="g-<?= $group ?>">
    <h2 id="g-<?= $group ?>"><?= e($title) ?></h2>
    <div class="fields">
    <?php foreach ($byGroup[$group] ?? [] as $key => $field):
        $now = $state[$key];
        $id = 'c-' . strtolower($key);
        $error = $fieldErrors[$key] ?? null;
        $locked = $now['host'] || !$writable;
        $secret = $field['type'] === 'secret';
        // After a refused save the page shows what was typed, except secrets.
        $value = !$secret && !$locked && isset($draft[$key]) ? $draft[$key] : $now['value'];
        $describedby = "$id-help" . ($secret ? " $id-state" : '') . ($error ? " $id-error" : '');
        $attrs = ' id="' . $id . '" name="v[' . $key . ']" aria-describedby="' . $describedby . '"' . ($error ? ' aria-invalid="true"' : '') . ($locked ? ' disabled' : '');
    ?>
      <div class="field<?= $error ? ' field--error' : '' ?>">
        <label for="<?= $id ?>"><?= e($field['label']) ?> <code class="envkey"><?= $key ?></code></label>
        <?php if ($secret): ?>
        <p class="envstate" id="<?= $id ?>-state"><span class="status <?= $now['set'] ? 'status--confirmed' : 'status--archived' ?>"><?= $now['set'] ? 'Impostato, ' . $now['length'] . ' caratteri' : 'Non impostato' ?></span><?= $now['host'] ? ' dall’hosting' : '' ?></p>
        <?php // Plain text on purpose: a password field invites the browser to fill in the admin's own password. ?>
        <input type="text"<?= $attrs ?> value="" maxlength="500" spellcheck="false" autocapitalize="off" autocomplete="off" placeholder="<?= $locked ? '' : ($now['set'] ? 'Lascia vuoto per non cambiarlo' : 'Scrivi il valore') ?>">
        <?php if ($now['set'] && !$locked): ?><label class="check envclear"><input type="checkbox" name="svuota[<?= $key ?>]" value="1"> Svuota questo valore</label><?php endif; ?>
        <?php elseif ($field['type'] === 'bool' || $field['type'] === 'select'):
            $options = $field['type'] === 'bool' ? ['1' => 'Sì', '0' => 'No'] : $field['options'];
            // A value written by hand in the file that is not among the choices stays visible instead of silently becoming another.
            if (!array_key_exists($value, $options)) { $options = [$value => $value . ' (valore attuale, non valido)'] + $options; } ?>
        <select<?= $attrs ?>><?php foreach ($options as $option => $label): ?><option value="<?= e((string) $option) ?>"<?= (string) $option === $value ? ' selected' : '' ?>><?= e($label) ?></option><?php endforeach; ?></select>
        <?php else: ?>
        <input type="text"<?= $attrs ?> value="<?= e($value) ?>" maxlength="500" spellcheck="false" autocapitalize="off" autocomplete="off"<?= $field['type'] === 'int' ? ' inputmode="numeric"' : '' ?>>
        <?php endif; ?>
        <p class="help" id="<?= $id ?>-help"><?= e($field['help']) ?><?= $now['host'] ? ' Impostato dall’hosting: vale quello, da qui non si cambia.' : '' ?></p>
        <?php if ($error): ?><p class="error" id="<?= $id ?>-error"><?= e($error) ?></p><?php endif; ?>
      </div>
    <?php endforeach; ?>
    </div>
  </section>
  <?php endforeach; ?>
  <?php if ($others): ?>
  <section class="card" aria-labelledby="g-others">
    <h2 id="g-others">Altre righe del file</h2>
    <p class="muted">Queste righe non si modificano da qui e non vengono toccate dai salvataggi: <?php foreach ($others as $n => $other): ?><?= $n ? ', ' : '' ?><code><?= e($other) ?></code><?php endforeach; ?>.</p>
  </section>
  <?php endif; ?>
  <?php if ($writable): ?>
  <section class="card" aria-labelledby="save-title">
    <h2 id="save-title">Salva</h2>
    <?php if (isset($errors['password'])): ?><div class="alert alert--error" role="alert"><?= e($errors['password']) ?></div><?php endif; ?>
    <div class="fields">
      <div class="field<?= isset($errors['password']) ? ' field--error' : '' ?>"><label for="c-password">La tua password, per conferma</label>
        <input id="c-password" name="password" type="password" autocomplete="current-password" required aria-describedby="c-password-help"<?= isset($errors['password']) ? ' aria-invalid="true"' : '' ?>>
        <p class="help" id="c-password-help">Un valore sbagliato qui può fermare la posta o i pagamenti: per questo ogni salvataggio la chiede. Dopo 5 password sbagliate la sessione viene chiusa.</p></div>
    </div>
    <div class="actions"><button class="btn" type="submit">Salva la configurazione</button></div>
  </section>
  <?php endif; ?>
</form>

<section class="card" id="copie" aria-labelledby="copies-title" tabindex="-1">
  <h2 id="copies-title">Copie di sicurezza</h2>
  <p class="help">Prima di ogni modifica il file viene copiato: restano le ultime <?= Environment::KEEP ?>. Ripristinare rimette il file com’era <em>prima</em> di quella modifica; anche il file attuale viene copiato.</p>
  <?php if (isset($errors['restore'])): ?><div class="alert alert--error" role="alert"><?= e($errors['restore']) ?></div><?php endif; ?>
  <?php if (!$backups): ?><p class="muted">Ancora nessuna copia: nessuna modifica è stata fatta da questa pagina.</p>
  <?php elseif (!$writable): ?><p class="muted"><?= count($backups) ?> <?= count($backups) === 1 ? 'copia conservata' : 'copie conservate' ?>. Il ripristino torna disponibile quando il sito può scrivere il file.</p>
  <?php else: ?>
  <form class="stack" method="post" action="<?= e($base) ?>/configurazione#copie" autocomplete="off">
    <input type="hidden" name="_token" value="<?= e($token) ?>">
    <input type="hidden" name="azione" value="ripristina">
    <fieldset class="choice">
      <legend>Torna a com’era prima di</legend>
      <?php foreach ($backups as $n => $backup): ?>
      <label class="check"><input type="radio" name="copia" value="<?= e($backup['id']) ?>"<?= $n === 0 ? ' checked' : '' ?>> <span><?= $backup['action'] === 'restore' ? 'ripristino' : 'modifica' ?> del <?= e($when($backup['at'])) ?> di <?= e($backup['user']) ?> <span class="muted">(<?= e(implode(', ', $backup['keys'])) ?>)</span></span></label>
      <?php endforeach; ?>
    </fieldset>
    <div class="fields"><div class="field"><label for="r-password">La tua password, per conferma</label><input id="r-password" name="password" type="password" autocomplete="current-password" required></div></div>
    <div class="actions"><button class="btn btn--ghost" type="submit">Ripristina questa copia</button></div>
  </form>
  <?php endif; ?>
</section>

<section aria-labelledby="log-title">
  <h2 id="log-title" class="section-title">Registro delle modifiche</h2>
  <?php if (!$log): ?><div class="card"><p class="muted">Nessuna modifica registrata.</p></div><?php else: ?>
  <div class="card card--flush"><table class="table">
    <caption class="sr-only">Chi ha cambiato quali righe. I valori non vengono registrati.</caption>
    <thead><tr><th scope="col">Quando</th><th scope="col">Chi</th><th scope="col">Cosa</th><th scope="col">Righe</th></tr></thead>
    <tbody>
    <?php foreach ($log as $entry): ?>
      <tr><th scope="row"><?= e($when($entry['at'])) ?></th><td><?= e($entry['user']) ?></td><td><?= $entry['action'] === 'restore' ? 'Ripristino' : 'Modifica' ?></td><td class="envkeys"><?= e(implode(', ', $entry['keys'])) ?></td></tr>
    <?php endforeach; ?>
    </tbody>
  </table></div>
  <?php endif; ?>
</section>
