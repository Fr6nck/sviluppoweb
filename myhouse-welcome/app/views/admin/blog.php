<?php
/* 9Y · Amministrazione → Blog: il calendario delle uscite settimanali e l'elenco degli articoli
   (linguette per stato, ricerca, filtri, azioni su più articoli). */
use function MHW\b;
use MHW\{Blog, Csrf, Icon, Support};
$title = 'Blog';
$qs = function (array $cambia) use ($f): string {
    $q = array_filter(array_merge(['stato' => $f['stato'], 'categoria' => $f['categoria'] ?: '', 'mese' => $f['mese'], 'q' => $f['q']], $cambia), fn($x) => $x !== '' && $x !== null && $x !== 0);
    return $q ? '?' . http_build_query($q) : '';
};
$tono = ['bozza' => 'paper', 'programmato' => 'sea', 'pubblicato' => 'pine', 'cestino' => 'alert'];
$cestino = $f['stato'] === 'cestino';
$giorno = Blog::GIORNI[(int) Blog::imp('giorno')] ?? 'martedì';
$nessuno = $conta['tutti'] + $conta['cestino'] === 0; ?>
<div class="stack stack--lg">
  <div class="spread">
    <div class="stack stack--sm">
      <h1>Blog.</h1>
      <p class="muted" style="max-width:640px">Un articolo a settimana, in italiano e (se vuoi) in inglese. Scrivi, programma il giorno e l'ora: esce da solo,
        entra nella sitemap e avvisa i motori di ricerca. Nessuno può commentare.</p>
    </div>
    <a class="btn" href="<?= b() ?>/admin/blog/nuovo"><?= Icon::svg('plus', 18, 2) ?>Scrivi un articolo</a>
  </div>
  <?php $qui = 'articoli'; include __DIR__ . '/_blog_schede.php'; ?>

  <section class="panel stack" aria-labelledby="cal-titolo" style="gap:14px">
    <div class="spread spread--mid">
      <h2 id="cal-titolo" style="font-size:22px">Le prossime 8 settimane</h2>
      <p class="small muted" style="margin:0">Uscita di serie: <?= Support::e($giorno) ?> alle <?= Support::e(Blog::imp('ora')) ?> (<a href="<?= b() ?>/admin/blog/impostazioni">cambia</a>).
        Prossima libera: <b><?= Support::e(Blog::GIORNI[(int) $prossima->format('N')] . ' ' . Blog::data($prossima->format('Y-m-d\TH:i:sP'))) ?>, <?= $prossima->format('H:i') ?></b>.</p>
    </div>
    <ol class="calendario-blog">
      <?php foreach ($calendario as $i => $s): $l = $s['lunedi']; $d = $l->modify('+6 day');
            $uscita = $l->modify('+' . ((int) Blog::imp('giorno') - 1) . ' day')->setTime(...array_map('intval', explode(':', Blog::imp('ora')))); ?>
        <li class="calendario-blog__settimana<?= $s['articoli'] ? ' calendario-blog__settimana--piena' : '' ?>">
          <span class="calendario-blog__date"><?= $i === 0 ? 'Questa settimana' : ($i === 1 ? 'La prossima' : (int) $l->format('j') . ' ' . mb_substr(Blog::nomeMese($l->format('Y-m')), 0, 3) . ' – ' . (int) $d->format('j') . ' ' . mb_substr(Blog::nomeMese($d->format('Y-m')), 0, 3)) ?></span>
          <?php foreach ($s['articoli'] as $x): ?>
            <a href="<?= b() ?>/admin/blog/<?= (int) $x['id'] ?>" class="calendario-blog__articolo"><span class="badge badge--<?= $tono[$x['stato']] ?>"><?= $x['stato'] === 'programmato' ? 'Esce ' . substr(Blog::aLocale($x['pubblicato_il']), 11) : 'Uscito' ?></span>
              <span><?= Support::e($x['titolo'] ?: 'Senza titolo') ?></span></a>
          <?php endforeach; ?>
          <?php if (!$s['articoli']): ?>
            <?php if ($uscita->getTimestamp() > time()): ?>
              <a class="calendario-blog__libera" href="<?= b() ?>/admin/blog/nuovo?data=<?= Support::e($uscita->format('Y-m-d\TH:i')) ?>">Libera · scrivi per <?= Support::e(Blog::GIORNI[(int) $uscita->format('N')]) ?> <?= (int) $uscita->format('j') ?></a>
            <?php else: ?><span class="calendario-blog__libera calendario-blog__libera--persa">Nessun articolo</span><?php endif; ?>
          <?php endif; ?>
        </li>
      <?php endforeach; ?>
    </ol>
  </section>

  <?php if ($nessuno): ?>
    <section class="panel stack" style="gap:12px;max-width:720px">
      <h2 style="font-size:24px">Il primo articolo.</h2>
      <p class="muted" style="margin:0">Il blog non compare nel menu del sito finché non pubblichi un articolo. Parti da un'idea: nell'editor l'assistente può scrivere
        una prima bozza, che rileggi e correggi. Prima, se vuoi, crea due o tre <a href="<?= b() ?>/admin/blog/categorie">categorie</a>.</p>
      <div class="actions"><a class="btn" href="<?= b() ?>/admin/blog/nuovo">Scrivi il primo articolo</a></div>
    </section>
  <?php else: ?>
  <nav class="linguette-testi" aria-label="Stato degli articoli">
    <?php foreach (['' => ['Tutti', $conta['tutti']], 'bozza' => ['Bozze', $conta['bozza']], 'programmato' => ['Programmati', $conta['programmato']],
                    'pubblicato' => ['Pubblicati', $conta['pubblicato']], 'cestino' => ['Cestino', $conta['cestino']]] as $k => [$t, $n]): ?>
      <a href="<?= b() ?>/admin/blog<?= $k !== '' ? '?stato=' . $k : '' ?>"<?= $f['stato'] === $k ? ' aria-current="page"' : '' ?>><?= $t ?> <span class="tiny" style="margin-left:6px">(<?= $n ?>)</span></a>
    <?php endforeach; ?>
  </nav>

  <form method="get" action="<?= b() ?>/admin/blog" class="row filtri-blog" role="search" aria-label="Cerca negli articoli">
    <?php if ($f['stato'] !== ''): ?><input type="hidden" name="stato" value="<?= Support::e($f['stato']) ?>"><?php endif; ?>
    <div class="field" style="margin:0"><label for="fb-q" class="sr-only">Cerca nel titolo e nel testo</label>
      <input id="fb-q" name="q" type="search" value="<?= Support::e($f['q']) ?>" placeholder="Cerca nel titolo e nel testo"></div>
    <div class="field" style="margin:0"><label for="fb-cat" class="sr-only">Categoria</label>
      <select id="fb-cat" name="categoria"><option value="">Tutte le categorie</option>
        <?php foreach ($categorie as $c): ?><option value="<?= (int) $c['id'] ?>"<?= (int) $f['categoria'] === (int) $c['id'] ? ' selected' : '' ?>><?= Support::e($c['nome']) ?></option><?php endforeach; ?>
      </select></div>
    <div class="field" style="margin:0"><label for="fb-mese" class="sr-only">Mese</label>
      <select id="fb-mese" name="mese"><option value="">Tutti i mesi</option>
        <?php foreach ($mesi as $k => $nome): ?><option value="<?= Support::e($k) ?>"<?= $f['mese'] === $k ? ' selected' : '' ?>><?= Support::e($nome) ?></option><?php endforeach; ?>
      </select></div>
    <button class="btn btn--ghost btn--sm">Filtra</button>
    <?php if ($f['q'] !== '' || $f['categoria'] || $f['mese'] !== ''): ?><a class="btn btn--quiet btn--sm" href="<?= b() ?>/admin/blog<?= $f['stato'] !== '' ? '?stato=' . $f['stato'] : '' ?>">Togli i filtri</a><?php endif; ?>
  </form>

  <form method="post" action="<?= b() ?>/admin/blog/azioni" class="stack" style="gap:12px" data-azioni-blog><?= Csrf::field() ?>
    <input type="hidden" name="torna_stato" value="<?= Support::e($f['stato']) ?>">
    <div class="row" style="gap:8px">
      <label for="ab-azione" class="sr-only">Azione sugli articoli scelti</label>
      <select id="ab-azione" name="azione" style="max-width:280px">
        <option value="">Azione sugli articoli scelti…</option>
        <?php if ($cestino): ?><option value="ripristina">Ripristina come bozza</option><option value="elimina">Elimina per sempre</option>
        <?php else: ?><option value="pubblica">Pubblica adesso (solo le bozze)</option><option value="cestina">Sposta nel cestino</option><?php endif; ?>
      </select>
      <button class="btn btn--ghost btn--sm" data-conferma-azione>Applica</button>
      <span class="small muted"><?= $elenco['totale'] === 1 ? '1 articolo' : $elenco['totale'] . ' articoli' ?></span>
    </div>
    <?php if (!$elenco['righe']): ?>
      <p class="note note--quiet"><?= $cestino ? 'Il cestino è vuoto.' : 'Nessun articolo con questi filtri.' ?></p>
    <?php else: ?>
    <div class="tablewrap"><table class="data tabella-blog">
      <caption class="sr-only">Articoli del blog</caption>
      <thead><tr>
        <th scope="col"><label class="sr-only" for="ab-tutti">Scegli tutti</label><input type="checkbox" id="ab-tutti" data-scegli-tutti></th>
        <th scope="col">Titolo</th><th scope="col">Categoria e tag</th><th scope="col">Stato</th><th scope="col">Modificato</th>
      </tr></thead>
      <tbody>
      <?php foreach ($elenco['righe'] as $x): $id = (int) $x['id']; $cat = Blog::categoria((int) $x['categoria_id']); ?>
        <tr>
          <td><input type="checkbox" name="ids[]" value="<?= $id ?>" id="ab-<?= $id ?>" aria-label="Scegli «<?= Support::e($x['titolo']) ?>»"></td>
          <td class="tabella-blog__titolo">
            <a href="<?= b() ?>/admin/blog/<?= $id ?>"><b><?= Support::e($x['titolo'] ?: 'Senza titolo') ?></b></a>
            <?php if ((int) $x['in_evidenza']): ?> <span class="badge badge--ochre">In evidenza</span><?php endif; ?>
            <span class="tiny muted">/blog/<?= Support::e((string) $x['slug']) ?> · <?= (int) $x['parole'] ?> parole</span>
            <span class="tiny"><?php if ($x['titolo_en'] !== null): ?><span class="badge badge--<?= (int) $x['pubblica_en'] ? 'sea' : 'paper' ?>">EN<?= (int) $x['pubblica_en'] ? '' : ' ferma' ?></span><?php else: ?><span class="muted">Solo italiano</span><?php endif; ?></span>
            <span class="tabella-blog__azioni small">
              <a href="<?= b() ?>/admin/blog/<?= $id ?>">Modifica</a>
              <?php if ($x['stato'] === 'pubblicato'): ?> · <a href="<?= b() . Blog::percorso('it', (string) $x['slug']) ?>" target="_blank" rel="noopener">Vedi</a>
              <?php else: ?> · <a href="<?= b() ?>/admin/blog/<?= $id ?>/anteprima" target="_blank" rel="noopener">Anteprima</a><?php endif; ?>
            </span>
          </td>
          <td class="small"><?= $cat ? Support::e($cat['nome']) : '<span class="muted">—</span>' ?><?php if ($x['tag']): ?><br><span class="muted"><?= Support::e('#' . implode(' #', $x['tag'])) ?></span><?php endif; ?></td>
          <td><span class="badge badge--<?= $tono[$x['stato']] ?? 'paper' ?>"><?= Blog::STATI[$x['stato']] ?? $x['stato'] ?></span>
            <?php if (in_array($x['stato'], ['programmato', 'pubblicato'], true) && $x['pubblicato_il']): ?><br><span class="tiny muted"><?= Support::e(Blog::dataOra($x['pubblicato_il'])) ?></span><?php endif; ?></td>
          <td class="tiny muted"><?= Support::e(Blog::dataOra($x['aggiornato_il'])) ?></td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table></div>
    <?php endif; ?>
  </form>
  <?php if ($elenco['pagine'] > 1): ?>
    <nav class="row" aria-label="Pagine" style="gap:6px">
      <?php for ($n = 1; $n <= $elenco['pagine']; $n++): ?>
        <a class="btn btn--sm<?= $n === $elenco['pagina'] ? '' : ' btn--ghost' ?>" href="<?= b() ?>/admin/blog<?= $qs(['pagina' => $n > 1 ? $n : '']) ?>"<?= $n === $elenco['pagina'] ? ' aria-current="page"' : '' ?>><?= $n ?></a>
      <?php endfor; ?>
    </nav>
  <?php endif; ?>
  <?php endif; ?>
</div>
<script>
/* «Scegli tutti» e la conferma per il cestino e l'eliminazione definitiva. */
(function () {
  var f = document.querySelector('[data-azioni-blog]'); if (!f) return;
  var tutti = f.querySelector('[data-scegli-tutti]');
  if (tutti) tutti.addEventListener('change', function () { f.querySelectorAll('input[name="ids[]"]').forEach(function (c) { c.checked = tutti.checked; }); });
  f.addEventListener('submit', function (e) {
    var a = f.querySelector('[name=azione]').value, n = f.querySelectorAll('input[name="ids[]"]:checked').length;
    if (!a || !n) { e.preventDefault(); alert('Scegli almeno un articolo e un\'azione.'); return; }
    if (a === 'elimina' && !confirm('Eliminare per sempre ' + n + (n === 1 ? ' articolo' : ' articoli') + '? Non si torna indietro.')) e.preventDefault();
  });
})();
</script>
