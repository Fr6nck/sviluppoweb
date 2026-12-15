<?php
/* 9Y · Amministrazione → Blog → Categorie e tag. Una categoria per articolo (nome e indirizzo anche in inglese);
   i tag nascono dall'editor e qui si rinominano, si traducono o si tolgono. */
use function MHW\b;
use MHW\{Blog, Csrf, Support};
$title = 'Blog · Categorie e tag';
$modulo = function (array $c) {
    $id = (int) ($c['id'] ?? 0); $p = 'cat' . $id; ob_start(); ?>
  <form method="post" action="<?= b() ?>/admin/blog/categorie" class="stack" style="gap:12px"><?= Csrf::field() ?>
    <input type="hidden" name="id" value="<?= $id ?>">
    <div class="grid grid-2 campi-allineati">
      <div class="field" style="margin:0"><label for="<?= $p ?>-nome">Nome</label>
        <input id="<?= $p ?>-nome" name="nome" type="text" required maxlength="80" value="<?= Support::e($c['nome'] ?? '') ?>"></div>
      <div class="field" style="margin:0" lang="en"><label for="<?= $p ?>-nome-en">Name <span class="muted" lang="it">(in inglese, facoltativo)</span></label>
        <input id="<?= $p ?>-nome-en" name="nome_en" type="text" maxlength="80" value="<?= Support::e($c['nome_en'] ?? '') ?>"></div>
      <div class="field" style="margin:0"><label for="<?= $p ?>-slug">Indirizzo <span class="muted">(vuoto = dal nome)</span></label>
        <input id="<?= $p ?>-slug" name="slug" type="text" maxlength="80" value="<?= Support::e($c['slug'] ?? '') ?>" spellcheck="false"></div>
      <div class="field" style="margin:0"><label for="<?= $p ?>-slug-en">Indirizzo in inglese <span class="muted">(vuoto = dal nome inglese)</span></label>
        <input id="<?= $p ?>-slug-en" name="slug_en" type="text" maxlength="80" value="<?= Support::e($c['slug_en'] ?? '') ?>" spellcheck="false"></div>
      <div class="field" style="margin:0"><label for="<?= $p ?>-descr">Descrizione <span class="muted">(in cima alla pagina della categoria)</span></label>
        <textarea id="<?= $p ?>-descr" name="descrizione" rows="2" maxlength="500"><?= Support::e($c['descrizione'] ?? '') ?></textarea></div>
      <div class="field" style="margin:0"><label for="<?= $p ?>-descr-en">Descrizione in inglese</label>
        <textarea id="<?= $p ?>-descr-en" name="descrizione_en" rows="2" maxlength="500"><?= Support::e($c['descrizione_en'] ?? '') ?></textarea></div>
    </div>
    <div class="row">
      <div class="field" style="margin:0"><label for="<?= $p ?>-pos">Ordine</label>
        <input id="<?= $p ?>-pos" name="posizione" type="number" min="0" max="999" value="<?= (int) ($c['posizione'] ?? 0) ?>" style="max-width:8rem"></div>
      <button class="btn btn--sm" style="align-self:flex-end"><?= $id ? 'Salva la categoria' : 'Aggiungi la categoria' ?></button>
    </div>
  </form>
<?php return (string) ob_get_clean(); }; ?>
<div class="stack stack--lg" style="max-width:920px">
  <div class="stack stack--sm">
    <h1>Categorie e tag.</h1>
    <p class="muted">Le categorie sono gli argomenti grandi (una per articolo) e hanno una pagina loro, che va nei motori di ricerca.
      I tag sono le parole chiave più piccole: si scrivono nell'editor, qui si sistemano.</p>
  </div>
  <?php $qui = 'categorie'; include __DIR__ . '/_blog_schede.php'; ?>

  <section class="stack" aria-labelledby="cat-titolo">
    <h2 id="cat-titolo" style="font-size:24px">Categorie</h2>
    <?php if (!$categorie): ?><p class="note note--quiet">Ancora nessuna categoria. Due o tre bastano, per esempio per argomento: accoglienza, gestione, novità.</p><?php endif; ?>
    <?php foreach ($categorie as $c): ?>
      <details class="panel" id="categoria-<?= (int) $c['id'] ?>">
        <summary class="row" style="gap:10px"><b><?= Support::e($c['nome']) ?></b><?php if ($c['nome_en'] !== ''): ?><span class="small muted" lang="en">· <?= Support::e($c['nome_en']) ?></span><?php endif; ?>
          <span class="badge badge--paper"><?= (int) $c['n'] === 1 ? '1 articolo' : (int) $c['n'] . ' articoli' ?></span>
          <span class="tiny muted">/blog/categoria/<?= Support::e($c['slug']) ?></span></summary>
        <div class="stack" style="margin-top:14px;gap:12px">
          <?= $modulo($c) ?>
          <form method="post" action="<?= b() ?>/admin/blog/categorie/<?= (int) $c['id'] ?>/elimina" onsubmit="return confirm('Eliminare la categoria? I suoi articoli restano, senza categoria.')"><?= Csrf::field() ?>
            <button class="btn btn--quiet btn--sm" style="padding:0;color:var(--alert)">Elimina la categoria</button></form>
        </div>
      </details>
    <?php endforeach; ?>
    <div class="panel stack" style="gap:12px">
      <h3 style="font-size:20px">Nuova categoria</h3>
      <?= $modulo([]) ?>
    </div>
  </section>

  <section class="stack" aria-labelledby="tag-titolo" id="tag">
    <h2 id="tag-titolo" style="font-size:24px">Tag</h2>
    <?php if (!$tag): ?><p class="note note--quiet">Nessun tag: si aggiungono nell'editor di un articolo (campo «Tag», separati da virgole).</p>
    <?php else: ?>
    <div class="tablewrap"><table class="data">
      <caption class="sr-only">Tag del blog</caption>
      <thead><tr><th scope="col">Nome</th><th scope="col">In inglese</th><th scope="col">Articoli</th><th scope="col"><span class="sr-only">Azioni</span></th></tr></thead>
      <tbody>
      <?php foreach ($tag as $t): $tid = (int) $t['id']; ?>
        <tr>
          <td><input form="tag-<?= $tid ?>" name="nome" type="text" maxlength="60" value="<?= Support::e($t['nome']) ?>" aria-label="Nome del tag" required></td>
          <td><input form="tag-<?= $tid ?>" name="nome_en" type="text" maxlength="60" value="<?= Support::e($t['nome_en']) ?>" aria-label="Nome del tag in inglese" lang="en"></td>
          <td><?= (int) $t['n'] ?></td>
          <td class="row" style="gap:6px;flex-wrap:nowrap">
            <form method="post" action="<?= b() ?>/admin/blog/tag/<?= $tid ?>" id="tag-<?= $tid ?>"><?= Csrf::field() ?><button class="btn btn--ghost btn--sm">Salva</button></form>
            <form method="post" action="<?= b() ?>/admin/blog/tag/<?= $tid ?>/elimina" onsubmit="return confirm('Togliere il tag da tutti gli articoli?')"><?= Csrf::field() ?><button class="btn btn--quiet btn--sm" style="color:var(--alert)">Elimina</button></form>
          </td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table></div>
    <?php endif; ?>
  </section>
</div>
