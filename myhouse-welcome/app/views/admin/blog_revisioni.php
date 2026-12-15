<?php
/* 9Y · Le revisioni di un articolo: le ultime 30 versioni salvate; se ne sceglie una, si vede cosa è cambiato rispetto
   a com'è adesso (righe tolte e aggiunte) e la si può ripristinare (la versione di adesso resta tra le revisioni). */
use function MHW\b;
use MHW\{Blog, Csrf, Support};
$title = 'Blog · Revisioni';
$id = (int) $art['id'];
$titolo = (string) ($art['testi']['it']['titolo'] ?? ''); ?>
<div class="stack stack--lg">
  <div class="stack stack--sm">
    <a class="small" href="<?= b() ?>/admin/blog/<?= $id ?>">← Torna all'articolo</a>
    <h1>Revisioni.</h1>
    <p class="muted">«<?= Support::e($titolo) ?>»: ogni salvataggio è una revisione (si tengono le ultime <?= Blog::REVISIONI_MAX ?>). La prima in alto è com'è adesso.</p>
  </div>
  <div class="revisioni-blog">
    <nav aria-label="Revisioni" class="panel stack" style="gap:6px;padding:16px">
      <?php foreach ($revisioni as $i => $x): $sc = $scelta && (int) $scelta['id'] === (int) $x['id']; ?>
        <a class="revisioni-blog__voce" href="<?= b() ?>/admin/blog/<?= $id ?>/revisioni?r=<?= (int) $x['id'] ?>"<?= $sc ? ' aria-current="true"' : '' ?>>
          <b><?= Support::e(Blog::dataOra((string) $x['creato_il'])) ?></b><?= $i === 0 ? ' <span class="badge badge--pine">adesso</span>' : '' ?><br>
          <span class="tiny muted"><?= Support::e((string) ($x['utente'] ?? '')) ?> · <?= (int) $x['parole'] ?> parole</span></a>
      <?php endforeach; ?>
      <?php if (!$revisioni): ?><p class="small muted" style="margin:0">Nessuna revisione.</p><?php endif; ?>
    </nav>
    <div class="stack">
      <?php if (!$scelta || (int) $scelta['id'] === (int) ($revisioni[0]['id'] ?? 0)): ?>
        <p class="note note--quiet">Scegli a sinistra una revisione più vecchia per vedere cosa è cambiato da allora.</p>
      <?php else: ?>
        <div class="spread spread--mid">
          <h2 style="font-size:22px">Dal <?= Support::e(Blog::dataOra((string) $scelta['creato_il'])) ?> a adesso</h2>
          <form method="post" action="<?= b() ?>/admin/blog/revisioni/<?= (int) $scelta['id'] ?>/ripristina" onsubmit="return confirm('Rimettere l\'articolo com\'era in questa revisione? Lo stato (bozza, programmato, pubblicato) resta quello di adesso.')"><?= Csrf::field() ?>
            <button class="btn btn--sm">Ripristina questa revisione</button></form>
        </div>
        <p class="small muted" style="margin:0"><span class="diff-blog__meno">Righe tolte</span> e <span class="diff-blog__piu">righe aggiunte</span> rispetto a quella revisione.</p>
        <?php foreach (Blog::LINGUE as $l): $d = Blog::confronta((array) $scelta['dati'], $attuale, $l); if (!$d) continue; ?>
          <section class="panel stack" style="gap:6px" lang="<?= $l ?>">
            <h3 style="font-size:18px" lang="it"><?= $l === 'it' ? 'Italiano' : 'Inglese' ?></h3>
            <?php $uguali = 0; foreach ($d as [$segno, $riga]): if ($segno === '=') { $uguali++; continue; } ?>
              <?php if ($uguali): ?><p class="tiny muted" style="margin:0" lang="it">… <?= $uguali === 1 ? '1 riga uguale' : $uguali . ' righe uguali' ?></p><?php $uguali = 0; endif; ?>
              <p class="diff-blog__riga diff-blog__riga--<?= $segno === '-' ? 'meno' : 'piu' ?>"><span class="sr-only"><?= $segno === '-' ? 'Tolta:' : 'Aggiunta:' ?></span><?= Support::e($riga) ?></p>
            <?php endforeach; ?>
            <?php if ($uguali): ?><p class="tiny muted" style="margin:0" lang="it">… <?= $uguali === 1 ? '1 riga uguale' : $uguali . ' righe uguali' ?></p><?php endif; ?>
          </section>
        <?php endforeach; ?>
      <?php endif; ?>
    </div>
  </div>
</div>
