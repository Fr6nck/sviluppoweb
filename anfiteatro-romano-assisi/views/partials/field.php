<?php
/** One labelled form field: label above, helper text, inline error linked with aria-describedby. */
$type ??= 'text';
$required ??= true;
$error = $errors[$name] ?? null;
$help ??= null;
$describedby = trim(($help ? "$name-help " : '') . ($error ? "$name-error" : ''));
$attrs = 'id="' . e($name) . '" name="' . e($name) . '"' . ($required ? ' required' : '')
    . ($error ? ' aria-invalid="true"' : '') . ($describedby ? ' aria-describedby="' . e($describedby) . '"' : '')
    . (isset($autocomplete) ? ' autocomplete="' . e($autocomplete) . '"' : '');
?>
<div class="field<?= $error ? ' field--error' : '' ?><?= $type === 'textarea' ? ' field--full' : '' ?>">
  <label for="<?= e($name) ?>"><?= e($label) ?><?php if (!$required): ?> <span class="field__opt">(<?= e(t('form.optional')) ?>)</span><?php endif; ?></label>
  <?php if ($type === 'textarea'): ?>
  <textarea <?= $attrs ?> rows="6" maxlength="<?= (int) ($max ?? 4000) ?>"><?= e($old[$name] ?? '') ?></textarea>
  <?php elseif ($type === 'select'): ?>
  <select <?= $attrs ?>>
    <option value=""><?= e(t('form.choose')) ?></option>
    <?php foreach ($options as $value => $text): ?><option value="<?= e($value) ?>"<?= ($old[$name] ?? '') === (string) $value ? ' selected' : '' ?>><?= e($text) ?></option><?php endforeach; ?>
  </select>
  <?php else: ?>
  <input type="<?= e($type) ?>" <?= $attrs ?> value="<?= e($old[$name] ?? '') ?>" maxlength="<?= (int) ($max ?? 190) ?>">
  <?php endif; ?>
  <?php if ($help): ?><p class="field__help" id="<?= e($name) ?>-help"><?= e($help) ?></p><?php endif; ?>
  <?php if ($error): ?><p class="field__error" id="<?= e($name) ?>-error"><?= e($error) ?></p><?php endif; ?>
</div>
