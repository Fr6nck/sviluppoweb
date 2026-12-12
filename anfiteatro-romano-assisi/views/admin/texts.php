<?php
/** Site texts: one group of sentences at a time, the page that shows them next to the form. */
$token = App\Support\Csrf::token();
$url = static fn (string $g, string $l): string => e($base . '/testi?' . http_build_query(['pagina' => $g, 'lingua' => $l]));
$langName = static fn (string $l): string => (string) ($app->translator()->raw("languages.$l") ?? $l);
$changedHere = $counts[$group] ?? 0;
?>
<p class="intro">Tutte le frasi del sito e delle e-mail, una pagina alla volta. Cambia ciò che serve e salva: per tornare al testo originale svuota il campo oppure usa “Ripristina”. Scrivi solo cose vere e confermate dal cliente.</p>
<nav class="tabs" aria-label="Lingua dei testi">
  <?php foreach ($app->locales() as $l): ?><a href="<?= $url($group, $l) ?>"<?= $l === $locale ? ' aria-current="true"' : '' ?>><?= e($langName($l)) ?></a><?php endforeach; ?>
</nav>
<nav class="tabs tabs--pages" aria-label="Pagina dei testi">
  <?php foreach ($groups as $g => [$label]): ?><a href="<?= $url($g, $locale) ?>"<?= $g === $group ? ' aria-current="page"' : '' ?>><?= e($label) ?><?php if (!empty($counts[$g])): ?> <span class="count"><?= (int) $counts[$g] ?><span class="sr-only"> <?= $counts[$g] === 1 ? 'testo modificato' : 'testi modificati' ?></span></span><?php endif; ?></a><?php endforeach; ?>
</nav>

<div class="texts<?= $preview ? ' texts--preview' : '' ?>">
<form class="texts__form" method="post" action="<?= e($base . $here) ?>" novalidate>
  <input type="hidden" name="_token" value="<?= e($token) ?>">
  <?php if ($errors): ?><div class="alert alert--error" role="alert">Niente è stato salvato: <?= count($errors) === 1 ? 'c’è un testo da correggere' : 'ci sono ' . count($errors) . ' testi da correggere' ?>, segnati qui sotto.</div><?php endif; ?>
  <?php foreach ($families as $family => $rows): [$familyLabel, $familyHelp] = App\Admin\Texts::FAMILIES[$family]; ?>
  <section class="card" aria-labelledby="fam-<?= e($family) ?>">
    <h2 id="fam-<?= e($family) ?>"><?= e($familyLabel) ?> <span class="muted">· <?= count($rows) ?></span></h2>
    <p class="help"><?= e($familyHelp) ?></p>
    <?php foreach ($rows as $row): $id = 't-' . preg_replace('/[^a-z0-9]+/i', '-', $row['key']); $value = $draft[$row['key']] ?? $row['value']; $error = $errors[$row['key']] ?? null;
        $rowsCount = max(1, min(8, (int) ceil(mb_strlen($value) / 60))); ?>
    <div class="text-row<?= $row['changed'] ? ' is-changed' : '' ?>">
      <label for="<?= e($id) ?>"><code><?= e($row['key']) ?></code><?php if ($row['changed']): ?> <span class="status status--read">Modificato</span><?php endif; ?></label>
      <textarea id="<?= e($id) ?>" name="t[<?= e($row['key']) ?>]" rows="<?= $rowsCount ?>" lang="<?= e($locale) ?>" maxlength="<?= App\Admin\Texts::MAX ?>" data-text data-shown="<?= e($row['value']) ?>"<?= $error ? ' aria-invalid="true" aria-describedby="' . e($id) . '-err"' : ($row['changed'] ? ' aria-describedby="' . e($id) . '-orig"' : '') ?>><?= e($value) ?></textarea>
      <?php if ($error): ?><p class="field-error" id="<?= e($id) ?>-err"><?= e($error) ?></p><?php endif; ?>
      <?php if ($row['changed']): ?>
      <p class="original" id="<?= e($id) ?>-orig"><span class="muted">Originale:</span> <span lang="<?= e($locale) ?>"><?= e($row['original']) ?></span>
        <button class="btn btn--small btn--ghost" type="submit" name="ripristina" value="<?= e($row['key']) ?>">Ripristina<span class="sr-only"> l’originale di <?= e($row['key']) ?></span></button></p>
      <?php endif; ?>
    </div>
    <?php endforeach; ?>
  </section>
  <?php endforeach; ?>
  <div class="savebar">
    <button class="btn" type="submit">Salva i testi</button>
    <?php if ($changedHere > 0): ?><button class="btn btn--ghost" type="submit" name="ripristina" value="<?= e($group) ?>">Ripristina tutti gli originali di questa pagina</button><?php endif; ?>
    <p class="help">Le parole che iniziano con i due punti (come <code>:name</code>) e i link tra parentesi quadre (<code>[testo|pagina]</code>) vengono riempiti dal sito: lasciali come sono.</p>
  </div>
</form>
<?php if ($preview): ?>
<aside class="texts__preview" aria-labelledby="preview-title">
  <h2 id="preview-title">Anteprima</h2>
  <p class="help" data-preview-status role="status">Clicca in un campo: la frase viene evidenziata nella pagina e cambia mentre scrivi. Sul sito cambia solo dopo “Salva i testi”.</p>
  <iframe src="<?= e($preview) ?>" title="Anteprima della pagina <?= e($groups[$group][0]) ?> in <?= e($langName($locale)) ?>" data-preview></iframe>
  <p class="help"><a href="<?= e($preview) ?>" target="_blank" rel="noopener">Apri la pagina in una nuova scheda</a></p>
</aside>
<?php else: ?>
<aside class="texts__preview texts__preview--none"><p class="help">Queste frasi non hanno una pagina di anteprima: compaiono nelle e-mail, nei risultati di Google o solo in certi momenti (un errore, un pagamento).</p></aside>
<?php endif; ?>
</div>
