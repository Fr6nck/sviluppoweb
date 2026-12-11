<?php /** Token, honeypot and privacy consent shared by the public forms. */ ?>
<input type="hidden" name="_token" value="<?= e(App\Support\Csrf::token()) ?>">
<div class="hp" aria-hidden="true">
  <label for="website">Website</label>
  <input type="text" id="website" name="website" tabindex="-1" autocomplete="off">
</div>
<div class="field field--full field--check<?= isset($errors['privacy']) ? ' field--error' : '' ?>">
  <input type="checkbox" id="privacy" name="privacy" value="1" required<?= isset($errors['privacy']) ? ' aria-invalid="true" aria-describedby="privacy-error"' : '' ?>>
  <label for="privacy"><?= rich('form.privacy', ['privacy' => route('privacy')]) ?></label>
  <?php if (isset($errors['privacy'])): ?><p class="field__error" id="privacy-error"><?= e($errors['privacy']) ?></p><?php endif; ?>
</div>
