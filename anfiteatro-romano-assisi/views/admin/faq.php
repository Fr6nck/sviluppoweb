<?php
$token = App\Support\Csrf::token();
$locales = $app->locales();
$fields = static function (string $prefix, array $item) use ($locales, $app): string {
    $html = '';
    foreach ($locales as $locale) {
        $name = e($app->translator()->raw("languages.$locale"));
        $html .= '<div class="langs-row"><div><label for="' . "$prefix-q-$locale" . '">Domanda · ' . $name . '</label><input id="' . "$prefix-q-$locale" . '" type="text" name="q[' . $locale . ']" value="' . e($item['q'][$locale] ?? '') . '" lang="' . $locale . '" maxlength="200" required></div>'
            . '<div><label for="' . "$prefix-a-$locale" . '">Risposta · ' . $name . '</label><textarea id="' . "$prefix-a-$locale" . '" name="a[' . $locale . ']" rows="3" lang="' . $locale . '" maxlength="1500" required>' . e($item['a'][$locale] ?? '') . '</textarea></div></div>';
    }
    return $html;
};
?>
<p class="intro">Le domande compaiono nella home e nella pagina Informazioni, in questo ordine. Scrivi solo cose vere e confermate.</p>
<?php foreach ($list as $i => $item): $shown = isset($errors[$i]) ? $draft : $item; ?>
<section class="card" aria-labelledby="faq-<?= $i ?>-title">
  <div class="card__head"><h2 id="faq-<?= $i ?>-title"><?= $i + 1 ?>. <?= e($item['q'][$app->defaultLocale()] ?? '') ?></h2></div>
  <?php if (isset($errors[$i])): ?><div class="alert alert--error" role="alert"><?= e($errors[$i]) ?></div><?php endif; ?>
  <form class="stack" method="post" action="<?= e($base) ?>/faq">
    <input type="hidden" name="_token" value="<?= e($token) ?>"><input type="hidden" name="i" value="<?= $i ?>">
    <?= $fields("faq-$i", $shown) ?>
    <div class="actions">
      <button class="btn" type="submit" name="azione" value="salva">Salva</button>
      <button class="btn btn--ghost" type="submit" name="azione" value="su" formnovalidate<?= $i === 0 ? ' disabled' : '' ?>>Sposta su<span class="sr-only">: domanda <?= $i + 1 ?></span></button>
      <button class="btn btn--ghost" type="submit" name="azione" value="giu" formnovalidate<?= $i === count($list) - 1 ? ' disabled' : '' ?>>Sposta giù<span class="sr-only">: domanda <?= $i + 1 ?></span></button>
      <button class="btn btn--danger" type="submit" name="azione" value="elimina" formnovalidate>Elimina<span class="sr-only">: domanda <?= $i + 1 ?></span></button>
    </div>
  </form>
</section>
<?php endforeach; ?>
<section class="card" aria-labelledby="faq-new-title">
  <h2 id="faq-new-title">Nuova domanda</h2>
  <?php if (isset($errors['new'])): ?><div class="alert alert--error" role="alert"><?= e($errors['new']) ?></div><?php endif; ?>
  <form class="stack" method="post" action="<?= e($base) ?>/faq">
    <input type="hidden" name="_token" value="<?= e($token) ?>">
    <?= $fields('faq-new', isset($errors['new']) ? $draft : ['q' => [], 'a' => []]) ?>
    <div class="actions"><button class="btn" type="submit" name="azione" value="aggiungi">Aggiungi</button></div>
  </form>
</section>
<?php if ($changed): ?>
<form method="post" action="<?= e($base) ?>/faq">
  <input type="hidden" name="_token" value="<?= e($token) ?>">
  <button class="btn btn--ghost" type="submit" name="azione" value="ripristina">Ripristina le domande originali</button>
</form>
<?php endif; ?>
