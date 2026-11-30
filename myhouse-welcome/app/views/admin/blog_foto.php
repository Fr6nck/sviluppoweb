<?php
/* 9Y · Amministrazione → Blog → Libreria delle foto: carica, scrivi il testo alternativo (italiano e inglese), elimina
   quelle che nessun articolo usa. Le foto stanno nello storage del sito (cartella «blog»), con una copia ridotta per le schede. */
use function MHW\b;
use MHW\{Csrf, Media, Support};
$title = 'Blog · Libreria delle foto'; ?>
<div class="stack stack--lg">
  <div class="stack stack--sm" style="max-width:760px">
    <h1>Libreria delle foto.</h1>
    <p class="muted">Le foto degli articoli: immagine in evidenza e foto dentro il testo. Usa solo foto tue o con la licenza per il web.
      Il testo alternativo descrive la foto a chi non la vede (e a Google): scrivilo per ognuna.</p>
  </div>
  <?php $qui = 'foto'; include __DIR__ . '/_blog_schede.php'; ?>

  <form method="post" action="<?= b() ?>/admin/blog/foto" enctype="multipart/form-data" class="panel stack" style="gap:12px;max-width:760px"><?= Csrf::field() ?>
    <h2 style="font-size:22px">Carica una foto</h2>
    <div class="field" style="margin:0"><label for="bf-file">Foto <span class="muted">(JPG, PNG o WebP, al massimo <?= Support::e(Media::mb(Media::limiteCaricamento())) ?>)</span></label>
      <input id="bf-file" name="foto" type="file" accept="image/jpeg,image/png,image/webp" required></div>
    <div class="grid grid-2">
      <div class="field" style="margin:0"><label for="bf-alt">Testo alternativo</label>
        <input id="bf-alt" name="alt" type="text" maxlength="250" placeholder="Es. Chiavi sul tavolo di una cucina luminosa"></div>
      <div class="field" style="margin:0" lang="en"><label for="bf-alt-en">Alt text <span class="muted" lang="it">(in inglese)</span></label>
        <input id="bf-alt-en" name="alt_en" type="text" maxlength="250"></div>
    </div>
    <div class="actions"><button class="btn btn--sm">Carica</button></div>
  </form>

  <?php if (!$foto): ?>
    <p class="note note--quiet">La libreria è vuota.</p>
  <?php else: ?>
  <ul class="libreria-blog">
    <?php foreach ($foto as $m): $mid = (int) $m['id']; ?>
      <li class="panel libreria-blog__foto" id="foto-<?= $mid ?>">
        <img src="<?= Support::e($m['url_piccola']) ?>" alt="" loading="lazy" width="<?= (int) $m['larghezza'] ?>" height="<?= (int) $m['altezza'] ?>">
        <div class="stack" style="gap:8px;min-width:0">
          <p class="small" style="margin:0;overflow-wrap:anywhere"><b><?= Support::e($m['nome']) ?></b><br>
            <span class="muted"><?= (int) $m['larghezza'] ?> × <?= (int) $m['altezza'] ?> px · <?= Support::e(Media::mb((int) $m['byte'])) ?> · <?= Support::e(Support::date($m['creato_il'])) ?></span></p>
          <form method="post" action="<?= b() ?>/admin/blog/foto/<?= $mid ?>" class="stack" style="gap:8px"><?= Csrf::field() ?>
            <label class="small" for="alt-<?= $mid ?>">Testo alternativo</label>
            <input id="alt-<?= $mid ?>" name="alt" type="text" maxlength="250" value="<?= Support::e($m['alt_it']) ?>"<?= $m['alt_it'] === '' ? ' aria-describedby="alt-manca-' . $mid . '"' : '' ?>>
            <?php if ($m['alt_it'] === ''): ?><span class="tiny" id="alt-manca-<?= $mid ?>" style="color:var(--alert)">Manca: scrivilo.</span><?php endif; ?>
            <label class="small" for="alt-en-<?= $mid ?>">In inglese</label>
            <input id="alt-en-<?= $mid ?>" name="alt_en" type="text" maxlength="250" value="<?= Support::e($m['alt_en']) ?>" lang="en">
            <button class="btn btn--ghost btn--sm">Salva</button>
          </form>
          <?php if ($m['usi']): ?>
            <p class="tiny muted" style="margin:0">Usata in: <?php foreach ($m['usi'] as $i => $u): ?><?= $i ? ', ' : '' ?><a href="<?= b() ?>/admin/blog/<?= (int) $u['id'] ?>"><?= Support::e($u['titolo'] ?: '#' . $u['id']) ?></a><?php endforeach; ?></p>
          <?php else: ?>
            <form method="post" action="<?= b() ?>/admin/blog/foto/<?= $mid ?>/elimina" onsubmit="return confirm('Eliminare la foto?')"><?= Csrf::field() ?>
              <button class="btn btn--quiet btn--sm" style="padding:0;color:var(--alert)">Elimina (non è usata)</button></form>
          <?php endif; ?>
        </div>
      </li>
    <?php endforeach; ?>
  </ul>
  <?php endif; ?>
</div>
