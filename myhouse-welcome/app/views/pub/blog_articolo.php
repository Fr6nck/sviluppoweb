<?php
/*
 * 9Y · Un articolo del Blog: briciole, categoria, titolo, riassunto, autore, data e minuti di lettura, immagine,
 * indice (dai titoli di sezione), testo, tag, condivisione (link semplici, nessuno script di terzi), chi scrive,
 * l'invito a creare la guida, articolo precedente e successivo, «Da leggere anche».
 * Riceve $a (Blog::completo o Blog::anteprima), $lingua, $anteprima, $correlati, $vicini.
 */
use function MHW\b;
use MHW\{Blog, Icon, Support};
$en = $lingua === 'en';
$t = fn(string $it, string $eng) => $en ? $eng : $it;
$title = $title ?? $a['titolo'];
$url = MHW\Seo::assoluto($a['percorso']);
$aggiornato = substr((string) $a['aggiornato_il'], 0, 10) > substr((string) $a['pubblicato_il'], 0, 10);
$bio = trim(Blog::imp($en ? 'autore_bio_en' : 'autore_bio'));
$img = $a['immagine'];
$condividi = [
    ['WhatsApp', 'https://wa.me/?text=' . rawurlencode($a['titolo'] . ' ' . $url), 'whatsapp'],
    ['Facebook', 'https://www.facebook.com/sharer/sharer.php?u=' . rawurlencode($url), 'facebook'],
    ['LinkedIn', 'https://www.linkedin.com/sharing/share-offsite/?url=' . rawurlencode($url), ''],
    ['X', 'https://x.com/intent/post?url=' . rawurlencode($url) . '&text=' . rawurlencode($a['titolo']), ''],
    ['Email', 'mailto:?subject=' . rawurlencode($a['titolo']) . '&body=' . rawurlencode($url), 'mail'],
]; ?>
<?php if (!empty($anteprima)): ?>
  <p class="note" role="status" style="margin:20px 0 0"><span><b><?= $t('Anteprima', 'Preview') ?>.</b> Così lo vedrà chi legge; <?= $a['stato'] === 'pubblicato' ? 'le modifiche non salvate non sono ancora sul sito.' : 'non è ancora sul sito.' ?>
    Le foto caricate adesso si vedono dopo il salvataggio. Chiudi questa scheda per tornare all'editor.</span></p>
<?php endif; ?>
<article class="articolo" lang="<?= $en ? 'en' : 'it' ?>">
  <header class="articolo__testa">
    <nav class="briciole" aria-label="<?= $t('Sei qui', 'You are here') ?>">
      <a href="<?= b() . ($en ? '/en' : '/') ?>">Home</a><span aria-hidden="true">›</span>
      <a href="<?= b() . Blog::base($lingua) ?>"><?= Support::e(Blog::imp($en ? 'titolo_en' : 'titolo')) ?></a>
      <?php if ($a['categoria']): ?><span aria-hidden="true">›</span><a href="<?= b() . Support::e($a['categoria']['percorso']) ?>"><?= Support::e($a['categoria']['nome']) ?></a><?php endif; ?>
    </nav>
    <h1 class="articolo__titolo"><?= Support::e($a['titolo']) ?></h1>
    <?php if ($a['riassunto'] !== ''): ?><p class="lead articolo__riassunto"><?= Support::e($a['riassunto']) ?></p><?php endif; ?>
    <p class="articolo__meta small">
      <span><?= $t('Di', 'By') ?> <b><?= Support::e(Blog::imp('autore')) ?></b></span>
      <span><time datetime="<?= Support::e($a['pubblicato_il']) ?>"><?= Support::e($a['data']) ?></time></span>
      <?php if ($aggiornato): ?><span><?= $t('Aggiornato il', 'Updated on') ?> <time datetime="<?= Support::e($a['aggiornato_il']) ?>"><?= Support::e(Blog::data($a['aggiornato_il'], $lingua)) ?></time></span><?php endif; ?>
      <span><?= (int) $a['minuti'] ?> <?= $t('min di lettura', 'min read') ?></span>
    </p>
  </header>

  <?php if ($img): ?>
    <figure class="articolo__copertina">
      <img src="<?= Support::e($img['url']) ?>"<?= $img['url_piccola'] !== $img['url'] && $img['larghezza'] ? ' srcset="' . Support::e($img['url_piccola']) . ' ' . $img['larghezza_piccola'] . 'w, ' . Support::e($img['url']) . ' ' . $img['larghezza'] . 'w" sizes="(max-width: 900px) 100vw, 900px"' : '' ?>
           alt="<?= Support::e($img['alt']) ?>"<?= $img['larghezza'] ? ' width="' . $img['larghezza'] . '" height="' . $img['altezza'] . '"' : '' ?> fetchpriority="high" decoding="async">
    </figure>
  <?php endif; ?>

  <div class="articolo__colonna">
    <?php if (count($a['indice']) >= 3): ?>
      <nav class="articolo__indice" aria-labelledby="indice-titolo">
        <details open>
          <summary id="indice-titolo"><?= $t('In questo articolo', 'In this post') ?></summary>
          <ol><?php foreach ($a['indice'] as $x): ?><li><a href="#<?= Support::e($x['id']) ?>"><?= Support::e($x['testo']) ?></a></li><?php endforeach; ?></ol>
        </details>
      </nav>
    <?php endif; ?>

    <div class="articolo__corpo">
      <?= $a['html'] /* già pulito: Blog::html fa l'escape di ogni testo */ ?>
    </div>

    <footer class="articolo__piede stack">
      <?php if ($a['tag']): ?>
        <p class="blog__tag"><span class="sr-only">Tag: </span><?php foreach ($a['tag'] as $g): ?><a href="<?= b() . Support::e($g['percorso']) ?>" class="tag-blog">#<?= Support::e($g['nome']) ?></a> <?php endforeach; ?></p>
      <?php endif; ?>

      <?php if (empty($anteprima)): ?>
      <div class="condividi-blog" role="group" aria-labelledby="condividi-t">
        <span id="condividi-t" class="small"><b><?= $t('Condividi', 'Share') ?></b></span>
        <?php foreach ($condividi as [$nome, $href, $ic]): ?>
          <a class="condividi-blog__link" href="<?= Support::e($href) ?>"<?= str_starts_with($href, 'mailto:') ? '' : ' target="_blank" rel="noopener"' ?>><?= $ic !== '' ? Icon::svg($ic, 16) : '' ?><?= $nome ?></a>
        <?php endforeach; ?>
        <button type="button" class="condividi-blog__link" data-copia-link="<?= Support::e($url) ?>" hidden><?= Icon::svg('copy', 16) ?><?= $t('Copia il link', 'Copy link') ?></button>
        <span class="tiny muted" data-copiato aria-live="polite"></span>
      </div>
      <?php endif; ?>

      <?php if ($bio !== ''): ?>
        <section class="autore-blog" aria-label="<?= $t('Chi scrive', 'About the author') ?>">
          <span class="autore-blog__segno" aria-hidden="true"><?= Icon::brand(28) ?></span>
          <p class="small" style="margin:0"><b><?= Support::e(Blog::imp('autore')) ?></b><br><?= Support::e($bio) ?></p>
        </section>
      <?php endif; ?>

      <?php if (Blog::imp('cta') === '1'): ?>
        <section class="invito-blog" aria-labelledby="invito-t">
          <h2 id="invito-t" class="invito-blog__titolo"><?= $t('La guida digitale della tua casa, pronta in un pomeriggio.', 'Your property\'s digital guide, ready in an afternoon.') ?></h2>
          <p><?= $t('Check-in, Wi-Fi, regole e consigli della zona in un link e un QR Code. Gratis finché non pubblichi.', 'Check-in, Wi-Fi, house rules and local tips in one link and QR code. Free until you publish.') ?></p>
          <a class="btn" href="<?= b() . ($en ? '/en/register' : '/registrati') ?>"><?= $t('Crea la tua guida gratis', 'Create your guide for free') ?></a>
        </section>
      <?php endif; ?>

      <?php [$prima, $dopo] = $vicini; if ($prima || $dopo): ?>
        <nav class="vicini-blog" aria-label="<?= $t('Altri articoli', 'More posts') ?>">
          <?php if ($prima): ?><a href="<?= b() . Support::e($prima['percorso']) ?>" rel="prev" class="vicini-blog__link"><span class="tiny muted"><?= $t('← Articolo precedente', '← Previous post') ?></span><b><?= Support::e($prima['titolo']) ?></b></a><?php endif; ?>
          <?php if ($dopo): ?><a href="<?= b() . Support::e($dopo['percorso']) ?>" rel="next" class="vicini-blog__link vicini-blog__link--dopo"><span class="tiny muted"><?= $t('Articolo successivo →', 'Next post →') ?></span><b><?= Support::e($dopo['titolo']) ?></b></a><?php endif; ?>
        </nav>
      <?php endif; ?>
    </footer>
  </div>
</article>

<?php if ($correlati): ?>
  <section class="blog__correlati" aria-labelledby="correlati-t">
    <h2 id="correlati-t"><?= $t('Da leggere anche', 'Keep reading') ?></h2>
    <div class="blog__griglia">
      <?php foreach ($correlati as $s): $livello = 'h3'; $grande = false; include __DIR__ . '/_blog_scheda.php'; endforeach; ?>
    </div>
  </section>
<?php endif; ?>
<script>
/* «Copia il link»: solo dove il browser lo permette (altrimenti restano i link di condivisione). */
(function () {
  var b = document.querySelector('[data-copia-link]'); if (!b || !navigator.clipboard) return;
  b.hidden = false;
  b.addEventListener('click', function () {
    navigator.clipboard.writeText(b.getAttribute('data-copia-link')).then(function () {
      var e = document.querySelector('[data-copiato]'); if (e) e.textContent = <?= json_encode($t('Link copiato.', 'Link copied.')) ?>;
    });
  });
})();
</script>
