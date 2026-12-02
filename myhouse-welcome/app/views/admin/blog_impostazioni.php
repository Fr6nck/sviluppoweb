<?php
/* 9Y · Amministrazione → Blog → Impostazioni: il blog acceso o spento, titolo e introduzione (due lingue), l'autore
   (un solo nome: scrive solo l'amministrazione), il giorno e l'ora delle uscite settimanali, articoli per pagina. */
use function MHW\b;
use MHW\{Blog, Csrf, Support};
$title = 'Blog · Impostazioni';
$val = fn(string $k) => Support::e($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST[$k]) && is_string($_POST[$k]) ? $_POST[$k] : Blog::imp($k));
$si = fn(string $k) => ($_SERVER['REQUEST_METHOD'] === 'POST' ? !empty($_POST[$k]) : Blog::imp($k) === '1') ? ' checked' : ''; ?>
<div class="stack stack--lg" style="max-width:820px">
  <div class="stack stack--sm">
    <h1>Impostazioni del blog.</h1>
    <p class="muted">Titolo e descrizione della pagina del blog nei motori di ricerca si cambiano in <a href="<?= b() ?>/admin/seo#seo-p-blog">SEO e GEO</a>;
      quelli di ogni articolo nell'editor.</p>
  </div>
  <?php $qui = 'impostazioni'; include __DIR__ . '/_blog_schede.php'; ?>
  <form method="post" action="<?= b() ?>/admin/blog/impostazioni" class="stack stack--lg"><?= Csrf::field() ?>
    <section class="panel stack" aria-labelledby="bi-sito">
      <h2 id="bi-sito" style="font-size:22px">Sul sito</h2>
      <input type="hidden" name="attivo" value="0">
      <label class="interruttore-check"><input type="checkbox" role="switch" name="attivo" value="1"<?= $si('attivo') ?>>
        <span class="interruttore-check__testo">Blog acceso</span></label>
      <p class="help">Acceso, il link «Blog» compare nel menu e nel piè di pagina appena c'è un articolo pubblicato. Spento, il blog non si vede (tu sì, da amministratore).</p>
      <div class="grid grid-2 campi-allineati">
        <div class="field" style="margin:0"><label for="bi-titolo">Titolo</label><input id="bi-titolo" name="titolo" type="text" maxlength="60" value="<?= $val('titolo') ?>"></div>
        <div class="field" style="margin:0" lang="en"><label for="bi-titolo-en">Title <span class="muted" lang="it">(in inglese)</span></label><input id="bi-titolo-en" name="titolo_en" type="text" maxlength="60" value="<?= $val('titolo_en') ?>"></div>
        <div class="field" style="margin:0"><label for="bi-intro">Introduzione <span class="muted">(sotto il titolo e nel feed)</span></label><textarea id="bi-intro" name="intro" rows="3" maxlength="300"><?= $val('intro') ?></textarea></div>
        <div class="field" style="margin:0" lang="en"><label for="bi-intro-en">Introduction <span class="muted" lang="it">(in inglese)</span></label><textarea id="bi-intro-en" name="intro_en" rows="3" maxlength="300"><?= $val('intro_en') ?></textarea></div>
      </div>
      <div class="field" style="margin:0"><label for="bi-pp">Articoli per pagina</label>
        <input id="bi-pp" name="per_pagina" type="number" min="3" max="30" value="<?= $val('per_pagina') ?>" style="max-width:8rem"></div>
      <label class="check"><input type="checkbox" name="cta" value="1"<?= $si('cta') ?>> <span>In fondo a ogni articolo l'invito «Crea la tua guida gratis»</span></label>
    </section>

    <section class="panel stack" aria-labelledby="bi-autore">
      <h2 id="bi-autore" style="font-size:22px">Autore</h2>
      <p class="help" style="margin:0">Scrive solo l'amministrazione: un nome per tutti gli articoli, sotto il titolo e nei dati per Google.</p>
      <div class="field" style="margin:0"><label for="bi-aut">Nome</label><input id="bi-aut" name="autore" type="text" maxlength="80" required value="<?= $val('autore') ?>"></div>
      <div class="grid grid-2 campi-allineati">
        <div class="field" style="margin:0"><label for="bi-bio">Due righe su chi scrive <span class="muted">(facoltative, in fondo all'articolo)</span></label><textarea id="bi-bio" name="autore_bio" rows="3" maxlength="400"><?= $val('autore_bio') ?></textarea></div>
        <div class="field" style="margin:0" lang="en"><label for="bi-bio-en">About the author <span class="muted" lang="it">(in inglese)</span></label><textarea id="bi-bio-en" name="autore_bio_en" rows="3" maxlength="400"><?= $val('autore_bio_en') ?></textarea></div>
      </div>
    </section>

    <section class="panel stack" aria-labelledby="bi-uscite">
      <h2 id="bi-uscite" style="font-size:22px">Uscite settimanali</h2>
      <p class="help" style="margin:0">Il giorno e l'ora proposti dall'editor («Prossima uscita libera») e dal calendario dell'elenco. Puoi sempre scegliere un'altra data.</p>
      <div class="row">
        <div class="field" style="margin:0"><label for="bi-giorno">Giorno</label>
          <select id="bi-giorno" name="giorno"><?php foreach (Blog::GIORNI as $n => $g): ?><option value="<?= $n ?>"<?= (string) $n === Blog::imp('giorno') ? ' selected' : '' ?>><?= ucfirst($g) ?></option><?php endforeach; ?></select></div>
        <div class="field" style="margin:0"><label for="bi-ora">Ora <span class="muted">(italiana)</span></label>
          <input id="bi-ora" name="ora" type="time" value="<?= $val('ora') ?>" step="300"></div>
      </div>
      <input type="hidden" name="indexnow" value="0">
      <label class="check"><input type="checkbox" name="indexnow" value="1"<?= $si('indexnow') ?>> <span>Quando un articolo esce, avvisa Bing e gli altri motori IndexNow <span class="muted">(serve il dominio con https:// in SEO e GEO)</span></span></label>
    </section>
    <div class="actions"><button class="btn">Salva le impostazioni</button></div>
  </form>
</div>
