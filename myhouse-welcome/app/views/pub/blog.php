<?php
/*
 * 9Y · Il Blog: l'elenco degli articoli (tutti, una categoria, un tag, un mese, una ricerca), a pagine.
 * A lato (sotto, sul telefono): cerca, categorie, tag, archivio per mese e il feed RSS.
 * Riceve $lingua, $tipo, $h1, $sopra, $intro, $q, $elenco, $percorso, $categorie, $tagUsati, $mesi.
 */
use function MHW\b;
use MHW\{Blog, Icon, Support};
$en = $lingua === 'en';
$title = $h1;
$t = fn(string $it, string $eng) => $en ? $eng : $it;
$articoli = $elenco['articoli'];
$primo = $tipo === 'tutti' && $elenco['pagina'] === 1 && $articoli ? array_shift($articoli) : null;
$link = fn(int $n) => b() . Support::e($percorso) . ($n > 1 || $q !== '' ? '?' . http_build_query(array_filter(['q' => $q, 'pagina' => $n > 1 ? $n : null])) : ''); ?>
<div class="blog">
  <header class="blog__testa">
    <nav class="briciole" aria-label="<?= $t('Sei qui', 'You are here') ?>">
      <a href="<?= b() . ($en ? '/en' : '/') ?>">Home</a>
      <?php if ($tipo !== 'tutti'): ?><span aria-hidden="true">›</span><a href="<?= b() . Blog::base($lingua) ?>"><?= Support::e(Blog::imp($en ? 'titolo_en' : 'titolo')) ?></a><?php endif; ?>
      <span aria-hidden="true">›</span><span aria-current="page"><?= Support::e($tipo === 'tutti' ? Blog::imp($en ? 'titolo_en' : 'titolo') : $h1) ?></span>
    </nav>
    <?php if ($sopra !== ''): ?><span class="kicker"><?= Support::e($sopra) ?></span><?php endif; ?>
    <h1 class="blog__titolo"><?= Support::e($h1) ?></h1>
    <?php if ($intro !== ''): ?><p class="lead blog__intro"><?= Support::e($intro) ?></p><?php endif; ?>
  </header>

  <div class="blog__struttura">
    <div class="blog__elenco">
      <?php if ($tipo === 'cerca'): ?>
        <p class="small muted" role="status"><?= $elenco['totale'] === 0 ? $t('Nessun articolo trovato. Prova con un\'altra parola.', 'No posts found. Try another word.')
              : ($elenco['totale'] === 1 ? $t('1 articolo trovato.', '1 post found.') : $elenco['totale'] . $t(' articoli trovati.', ' posts found.')) ?></p>
      <?php elseif (!$elenco['totale']): ?>
        <p class="note note--quiet"><?= $t('Presto i primi articoli.', 'The first posts are coming soon.') ?></p>
      <?php endif; ?>

      <?php if ($primo): ?>
        <?php $s = $primo; $grande = true; $livello = 'h2'; include __DIR__ . '/_blog_scheda.php'; $grande = false; ?>
      <?php endif; ?>
      <?php if ($articoli): ?>
        <div class="blog__griglia">
          <?php foreach ($articoli as $s): $livello = 'h2'; include __DIR__ . '/_blog_scheda.php'; endforeach; ?>
        </div>
      <?php endif; ?>

      <?php if ($elenco['pagine'] > 1): ?>
        <nav class="blog__pagine" aria-label="<?= $t('Pagine', 'Pages') ?>">
          <?php if ($elenco['pagina'] > 1): ?><a class="btn btn--ghost btn--sm" href="<?= $link($elenco['pagina'] - 1) ?>" rel="prev"><?= Icon::svg('back', 16, 2) ?><?= $t('Più recenti', 'Newer') ?></a><?php endif; ?>
          <span class="blog__numeri">
            <?php for ($n = 1; $n <= $elenco['pagine']; $n++): ?>
              <a class="btn btn--sm<?= $n === $elenco['pagina'] ? '' : ' btn--ghost' ?>" href="<?= $link($n) ?>"<?= $n === $elenco['pagina'] ? ' aria-current="page"' : '' ?>><span class="sr-only"><?= $t('Pagina', 'Page') ?> </span><?= $n ?></a>
            <?php endfor; ?>
          </span>
          <?php if ($elenco['pagina'] < $elenco['pagine']): ?><a class="btn btn--ghost btn--sm" href="<?= $link($elenco['pagina'] + 1) ?>" rel="next"><?= $t('Meno recenti', 'Older') ?><?= Icon::svg('arrow', 16, 2) ?></a><?php endif; ?>
        </nav>
      <?php endif; ?>
    </div>

    <aside class="blog__lato" aria-label="<?= $t('Esplora il blog', 'Explore the blog') ?>">
      <form method="get" action="<?= b() . Blog::base($lingua) ?>" role="search" class="blog__cerca">
        <label for="blog-cerca" class="lato-blog__titolo"><?= $t('Cerca nel blog', 'Search the blog') ?></label>
        <div class="row" style="gap:8px;flex-wrap:nowrap">
          <input id="blog-cerca" name="q" type="search" value="<?= Support::e($q) ?>" maxlength="100" autocomplete="off">
          <button class="icon-btn icon-btn--accent" aria-label="<?= $t('Cerca', 'Search') ?>"><?= Icon::svg('search', 18, 2) ?></button>
        </div>
      </form>
      <?php if ($categorie): ?>
        <nav aria-labelledby="blog-cat-t"><h2 id="blog-cat-t" class="lato-blog__titolo"><?= $t('Categorie', 'Categories') ?></h2>
          <ul class="blog__voci"><?php foreach ($categorie as $c): ?><li><a href="<?= b() . Support::e($c['percorso']) ?>"<?= $tipo === 'categoria' && $c['nome'] === $h1 ? ' aria-current="page"' : '' ?>><?= Support::e($c['nome']) ?></a> <span class="muted">(<?= (int) $c['n'] ?>)</span></li><?php endforeach; ?></ul></nav>
      <?php endif; ?>
      <?php if ($tagUsati): ?>
        <nav aria-labelledby="blog-tag-t"><h2 id="blog-tag-t" class="lato-blog__titolo">Tag</h2>
          <p class="blog__tag"><?php foreach ($tagUsati as $g): ?><a href="<?= b() . Support::e($g['percorso']) ?>" class="tag-blog">#<?= Support::e($g['nome']) ?></a> <?php endforeach; ?></p></nav>
      <?php endif; ?>
      <?php if ($mesi): ?>
        <nav aria-labelledby="blog-mesi-t"><h2 id="blog-mesi-t" class="lato-blog__titolo"><?= $t('Archivio', 'Archive') ?></h2>
          <ul class="blog__voci"><?php foreach (array_slice($mesi, 0, 12) as $m): ?><li><a href="<?= b() . Support::e($m['percorso']) ?>"><?= Support::e($m['nome']) ?></a> <span class="muted">(<?= (int) $m['n'] ?>)</span></li><?php endforeach; ?></ul></nav>
      <?php endif; ?>
      <p class="small"><a href="<?= b() . Blog::feed($lingua) ?>"><?= Icon::svg('list', 15) ?> <?= $t('Feed RSS: ricevi i nuovi articoli', 'RSS feed: get new posts') ?></a></p>
    </aside>
  </div>
</div>
