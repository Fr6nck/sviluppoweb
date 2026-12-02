<?php
/* 9Y · La scheda di un articolo negli elenchi del blog e nei «Da leggere anche». Tutta la scheda si apre col titolo
   (il link si allarga con ::after); la foto è decorativa (alt vuoto: il titolo dice già tutto). $s: Blog::scheda; $grande: la prima. */
use function MHW\b;
use MHW\Support;
$en = ($s['lingua'] ?? 'it') === 'en';
$h = $livello ?? 'h2';
$grande = !empty($grande); ?>
<article class="scheda-blog<?= $grande ? ' scheda-blog--grande' : '' ?>">
  <?php if ($s['immagine']): $m = $s['immagine']; ?>
    <img class="scheda-blog__foto" src="<?= Support::e($grande ? $m['url'] : $m['url_piccola']) ?>" alt="" loading="<?= $grande ? 'eager' : 'lazy' ?>" decoding="async"
         <?= $m['larghezza'] ? 'width="' . ($grande ? $m['larghezza'] : $m['larghezza_piccola']) . '" height="' . (int) round(($grande ? $m['larghezza'] : $m['larghezza_piccola']) * $m['altezza'] / max(1, $m['larghezza'])) . '"' : '' ?>>
  <?php else: ?>
    <span class="scheda-blog__foto scheda-blog__foto--vuota" aria-hidden="true"><?= MHW\Icon::brand(38) ?></span>
  <?php endif; ?>
  <div class="scheda-blog__corpo">
    <p class="scheda-blog__sopra"><?php if ($s['in_evidenza'] && $grande): ?><span class="badge badge--ochre"><?= $en ? 'Featured' : 'In evidenza' ?></span> <?php endif; ?>
      <?= $s['categoria'] ? Support::e($s['categoria']['nome']) . ' · ' : '' ?><time datetime="<?= Support::e(substr($s['pubblicato_il'], 0, 10)) ?>"><?= Support::e($s['data']) ?></time>
      · <?= (int) $s['minuti'] ?> min</p>
    <<?= $h ?> class="scheda-blog__titolo"><a href="<?= b() . Support::e($s['percorso']) ?>"><?= Support::e($s['titolo']) ?></a></<?= $h ?>>
    <?php if ($s['riassunto'] !== ''): ?><p class="scheda-blog__riassunto"><?= Support::e($s['riassunto']) ?></p><?php endif; ?>
  </div>
</article>
