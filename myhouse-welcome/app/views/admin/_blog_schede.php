<?php
/* 9Y · Le linguette di Amministrazione → Blog. $qui: articoli, categorie, foto, impostazioni. */
use function MHW\b;
$qui = $qui ?? 'articoli'; ?>
<nav class="linguette-testi" aria-label="Blog">
  <?php foreach (['articoli' => ['/admin/blog', 'Articoli'], 'categorie' => ['/admin/blog/categorie', 'Categorie e tag'], 'foto' => ['/admin/blog/foto', 'Libreria delle foto'],
                  'impostazioni' => ['/admin/blog/impostazioni', 'Impostazioni']] as $k => [$h, $t]): ?>
    <a href="<?= b() . $h ?>"<?= $k === $qui ? ' aria-current="page"' : '' ?>><?= $t ?></a>
  <?php endforeach; ?>
  <?php if (MHW\Blog::nelMenu('it')): ?><a href="<?= b() ?>/blog" target="_blank" rel="noopener">Apri il blog <?= MHW\Icon::svg('external', 14) ?></a><?php endif; ?>
</nav>
