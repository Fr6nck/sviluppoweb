<?php
/** Generic schema form (La casa, Alloggio e tariffe). */
use App\Admin\Form;
use App\Storage\ContentOverrides;
$locales = $app->locales();
$current = static fn (string $path) => $values !== null ? ($values[$path] ?? null) : ContentOverrides::get($source, $path);
$inputTypes = ['tel' => 'tel', 'email' => 'email', 'url' => 'url', 'time' => 'time'];
$modes = ['int' => 'numeric', 'digits' => 'numeric', 'money' => 'decimal', 'coord' => 'decimal'];
?>
<p class="intro"><?= e($intro) ?></p>
<?php if ($errors): ?><div class="alert alert--error" role="alert">Non ho salvato: controlla i <?= count($errors) === 1 ? 'il campo segnalato' : count($errors) . ' campi segnalati' ?> qui sotto.</div><?php endif; ?>
<form method="post" action="<?= e($base . $action) ?>" novalidate>
  <input type="hidden" name="_token" value="<?= e(App\Support\Csrf::token()) ?>">
  <?php foreach ($sections as $section): ?>
  <section class="card" id="<?= e($section['id']) ?>" aria-labelledby="<?= e($section['id']) ?>-title" tabindex="-1">
    <h2 id="<?= e($section['id']) ?>-title"><?= e($section['title']) ?></h2>
    <?php if (!$section['fields']): ?><p class="muted"><?= e($section['empty'] ?? '') ?></p><?php endif; ?>
    <div class="fields">
    <?php foreach ($section['fields'] as $field):
        $path = $field['path'];
        $id = 'f-' . str_replace('.', '-', $path);
        $value = $current($path);
        $error = $errors[$path] ?? null;
        $help = $field['help'] ?? null;
        $describedby = trim(($help ? "$id-help " : '') . ($error ? "$id-error" : ''));
        $aria = ($error ? ' aria-invalid="true"' : '') . ($describedby ? ' aria-describedby="' . e($describedby) . '"' : '');
        $multi = in_array($field['type'], ['ltext', 'lprose'], true);
    ?>
      <?php if ($multi): ?>
      <fieldset class="field field--wide<?= $error ? ' field--error' : '' ?>"<?= $describedby ? ' aria-describedby="' . e($describedby) . '"' : '' ?>>
        <legend><?= e($field['label']) ?><?= !empty($field['optional']) ? ' <span class="opt">(facoltativo)</span>' : '' ?></legend>
        <div class="langs-row">
        <?php foreach ($locales as $locale): $text = is_array($value) ? ($value[$locale] ?? '') : ''; ?>
          <div><label for="<?= e("$id-$locale") ?>"><?= e($app->translator()->raw("languages.$locale")) ?></label>
          <?php if ($field['type'] === 'lprose'): ?><textarea id="<?= e("$id-$locale") ?>" name="f[<?= e($path) ?>][<?= e($locale) ?>]" rows="4" lang="<?= e($locale) ?>"<?= $error ? ' aria-invalid="true"' : '' ?>><?= e($text) ?></textarea>
          <?php else: ?><input id="<?= e("$id-$locale") ?>" type="text" name="f[<?= e($path) ?>][<?= e($locale) ?>]" value="<?= e($text) ?>" lang="<?= e($locale) ?>" maxlength="200"<?= $error ? ' aria-invalid="true"' : '' ?>><?php endif; ?></div>
        <?php endforeach; ?>
        </div>
      <?php else: ?>
      <div class="field<?= $error ? ' field--error' : '' ?>">
        <label for="<?= e($id) ?>"><?= e($field['label']) ?><?= !empty($field['optional']) ? ' <span class="opt">(facoltativo)</span>' : '' ?></label>
        <input id="<?= e($id) ?>" type="<?= $inputTypes[$field['type']] ?? 'text' ?>" name="f[<?= e($path) ?>]" value="<?= e(Form::display($value)) ?>"<?= isset($modes[$field['type']]) ? ' inputmode="' . $modes[$field['type']] . '"' : '' ?><?= $aria ?>>
      <?php endif; ?>
        <?php if ($help): ?><p class="help" id="<?= e($id) ?>-help"><?= e($help) ?></p><?php endif; ?>
        <?php if ($error): ?><p class="error" id="<?= e($id) ?>-error"><?= e($error) ?></p><?php endif; ?>
      <?= $multi ? '</fieldset>' : '</div>' ?>
    <?php endforeach; ?>
    </div>
  </section>
  <?php endforeach; ?>
  <div class="savebar"><button class="btn" type="submit">Salva le modifiche</button> <span class="help">Riscrivere il valore originale toglie la modifica. Ogni salvataggio resta nella cronologia.</span></div>
</form>
