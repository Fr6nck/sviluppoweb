<?php
/** One photo: what it shows, its description, the point that must stay in view, a new file. */
$token = App\Support\Csrf::token();
$action = e($base . $home . '/' . $photo['id']);
$src = e($app->basePath . $photo['src']);
$focal = trim(($photo['fx'] !== 50 ? 'fx-' . $photo['fx'] : '') . ' ' . ($photo['fy'] !== 50 ? 'fy-' . $photo['fy'] : ''));
?>
<p><a href="<?= e($base . $home) ?>#foto">← Tutte le foto</a></p>
<div class="grid-2 grid-2--wide">
<div class="stack">
  <section class="card" aria-labelledby="desc-title">
    <h2 id="desc-title">Descrizione e inquadratura</h2>
    <form class="stack" method="post" action="<?= $action ?>">
      <input type="hidden" name="_token" value="<?= e($token) ?>"><input type="hidden" name="azione" value="descrivi">
      <div class="langs-row">
      <?php foreach ($app->locales() as $locale): ?>
        <div><label for="alt-<?= e($locale) ?>">Descrizione · <?= e($app->translator()->raw("languages.$locale")) ?></label>
          <textarea id="alt-<?= e($locale) ?>" name="alt[<?= e($locale) ?>]" rows="3" lang="<?= e($locale) ?>" maxlength="200" required><?= e($photo['alt'][$locale] ?? '') ?></textarea></div>
      <?php endforeach; ?>
      </div>
      <p class="help">Che cosa si vede, in una frase. Solo ciò che c’è davvero nella foto.</p>
      <?php if (!$ownerPage): ?>
      <div><label for="credito">Autore della foto <span class="muted">(facoltativo)</span></label>
        <input id="credito" type="text" name="credito" value="<?= e($photo['credit']) ?>" maxlength="120" aria-describedby="credito-help">
        <p class="help" id="credito-help">Se lo scrivi, compare sotto la foto nella galleria (“Foto di …”). Lascia vuoto se le foto sono del cliente.</p></div>
      <?php endif; ?>
      <fieldset class="focal">
        <legend>Punto da tenere in vista</legend>
        <p class="help">Dove la foto viene ritagliata (in apertura di pagina, nei riquadri), il sito tiene in vista questo punto. Le due anteprime qui accanto mostrano il risultato.</p>
        <div class="langs-row">
          <div><label for="fx">Da sinistra (0) a destra (100)</label><input id="fx" type="range" name="fx" min="0" max="100" step="10" value="<?= (int) $photo['fx'] ?>" data-focal="fx"></div>
          <div><label for="fy">Dall’alto (0) al basso (100)</label><input id="fy" type="range" name="fy" min="0" max="100" step="10" value="<?= (int) $photo['fy'] ?>" data-focal="fy"></div>
        </div>
      </fieldset>
      <div class="actions"><button class="btn" type="submit">Salva</button></div>
    </form>
  </section>

  <section class="card" aria-labelledby="file-title">
    <h2 id="file-title">Sostituisci il file</h2>
    <p class="help">La foto nuova prende il posto di questa in tutti i punti in cui compare. JPG, PNG o WebP, fino a <?= e(rtrim(rtrim(number_format($limit / 1048576, 1, ',', ''), '0'), ',')) ?> MB. Dopo, controlla che la descrizione sia ancora giusta.</p>
    <form class="stack" method="post" action="<?= $action ?>" enctype="multipart/form-data">
      <input type="hidden" name="_token" value="<?= e($token) ?>"><input type="hidden" name="azione" value="sostituisci">
      <div><label for="new-file">File della foto</label><input id="new-file" type="file" name="foto" accept="image/jpeg,image/png,image/webp" required></div>
      <div class="actions"><button class="btn btn--ghost" type="submit">Sostituisci</button></div>
    </form>
  </section>

  <?php if (($photo['shipped'] && $photo['changed']) || !$photo['shipped']): ?>
  <section class="card" aria-labelledby="undo-title">
    <h2 id="undo-title"><?= $photo['shipped'] ? 'Torna all’originale' : 'Elimina' ?></h2>
    <form class="stack" method="post" action="<?= $action ?>">
      <input type="hidden" name="_token" value="<?= e($token) ?>">
      <?php if ($photo['shipped']): ?>
      <p class="help">Rimette la foto, la descrizione e l’inquadratura con cui il sito è stato consegnato.</p>
      <div class="actions"><button class="btn btn--ghost" type="submit" name="azione" value="ripristina">Ripristina l’originale</button></div>
      <?php else: ?>
      <p class="help">La foto sparisce dal sito e dalla galleria. Dalla Cronologia l’agenzia può ancora recuperarla.</p>
      <div class="actions"><button class="btn btn--danger" type="submit" name="azione" value="elimina">Elimina la foto</button></div>
      <?php endif; ?>
    </form>
  </section>
  <?php endif; ?>
</div>

<div class="stack">
  <section class="card" aria-labelledby="see-title">
    <h2 id="see-title">La foto</h2>
    <img class="media-full" src="<?= $src ?>-1440.jpg" width="<?= (int) $photo['w'] ?>" height="<?= (int) $photo['h'] ?>" alt="<?= e($photo['alt'][$app->defaultLocale()] ?? '') ?>">
    <p class="muted"><?= (int) $photo['w'] ?> × <?= (int) $photo['h'] ?> pixel · <?= !$photo['shipped'] ? 'caricata da qui' : (str_contains($photo['src'], '/media/') ? 'originale sostituita' : 'originale del sito') ?></p>
    <h3>Come viene ritagliata</h3>
    <div class="focal-previews" data-focal-preview>
      <figure><div class="crop crop--wide"><img class="<?= e($focal) ?>" src="<?= $src ?>-720.jpg" alt=""></div><figcaption>In apertura di pagina</figcaption></figure>
      <figure><div class="crop crop--tall"><img class="<?= e($focal) ?>" src="<?= $src ?>-720.jpg" alt=""></div><figcaption>Nei riquadri verticali</figcaption></figure>
    </div>
  </section>
  <section class="card" aria-labelledby="used-title">
    <h2 id="used-title">Dove compare</h2>
    <?php if ($used): ?><ul class="plain"><?php foreach ($used as $place): ?><li><?= e($place) ?></li><?php endforeach; ?></ul>
    <?php else: ?><p class="muted">In nessun punto del sito, per ora. Sceglila in “Dove compaiono” o aggiungila alla galleria.</p><?php endif; ?>
  </section>
</div>
</div>
