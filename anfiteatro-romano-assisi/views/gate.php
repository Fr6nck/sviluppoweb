<?php
/**
 * Access-code page. It carries no content of the site: the background is a picture blurred beyond
 * recognition when the site is built (tools/build-gate-image.php), not the real page behind a filter.
 * @var App\App $app
 */
$locale = $app->locale();
$name = $app->setting('name');
?>
<!doctype html>
<html lang="<?= e($locale) ?>">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex, nofollow">
<title><?= e(t('gate.title')) ?> · <?= e($name) ?></title>
<meta name="theme-color" content="#9c3f2a">
<link rel="icon" href="<?= e($app->images()->iconUrl('32') ?? asset('img/favicon.svg')) ?>">
<link rel="stylesheet" href="<?= e(asset('css/site.css')) ?>">
</head>
<body class="gate">
<main class="gate__card">
  <p class="gate__brand"><?= brand_mark() ?><span><?= e($name) ?></span></p>
  <h1><?= e(t('gate.title')) ?></h1>
  <p><?= e(t('gate.text')) ?></p>
  <form method="post" action="<?= e($action) ?>">
    <input type="hidden" name="_token" value="<?= e(App\Support\Csrf::token()) ?>">
    <div class="field">
      <label for="access_code"><?= e(t('gate.label')) ?></label>
      <input id="access_code" type="text" name="access_code" required maxlength="80" autocomplete="off" autocapitalize="characters" spellcheck="false"<?= $error ? ' aria-invalid="true" aria-describedby="access-error"' : '' ?> autofocus>
      <?php if ($error): ?><p class="field__error" id="access-error" role="alert"><?= e($error) ?></p><?php endif; ?>
    </div>
    <button class="gate__button" type="submit"><?= e(t('gate.submit')) ?></button>
  </form>
  <p class="gate__langs"><?php foreach ($app->locales() as $l): ?><a href="<?= e($app->basePath . '/' . $l . '/') ?>" lang="<?= e($l) ?>"<?= $l === $locale ? ' aria-current="true"' : '' ?>><?= e($app->translator()->raw("languages.$l")) ?></a><?php endforeach; ?></p>
</main>
</body>
</html>
