<?php use function MHW\t, MHW\tf; use function MHW\b; use MHW\{Support, Icon}; $title = t('Guida pubblicata — ') . $prop['name']; ?>
<div class="stack stack--lg" style="max-width:900px">
  <div class="stack stack--sm">
    <span class="badge badge--pine" style="align-self:flex-start"><span class="dot"></span><?= t('Online') ?></span>
    <h1><?= t('La tua guida è online.') ?></h1>
    <p class="lead"><?= t('Gli ospiti la trovano al link e al QR qui sotto. Quando cambi qualcosa, torna qui e pubblica le modifiche: il QR non cambia.') ?></p>
  </div>
  <?php /* 11A · appena pubblicato: in quali lingue qualche testo si legge nella lingua principale, e dove aggiornarlo */
        $superateP = MHW\Traduttore::superatiPerLingua($prop);
        if ($superateP): $nomiLP = MHW\Config::get('locales'); ?>
    <div class="note" role="status" id="traduzioni-superate"><div class="stack" style="gap:4px"><b><?= t('Traduzioni da aggiornare') ?></b>
      <span><?= t('Le modifiche sono online in tutte le lingue. Dove la traduzione non è ancora aggiornata, gli ospiti leggono il testo nuovo nella lingua principale.') ?></span>
      <?php foreach ($superateP as $ls => $quanteS): ?>
        <span><a href="<?= b() ?>/pannello/<?= (int) $prop['id'] ?>/lingue/<?= Support::e($ls) ?>#superate"><?= Support::e($nomiLP[$ls] ?? $ls) ?></a>: <?= Support::e($quanteS === 1 ? t('1 traduzione da aggiornare.') : tf('{n} traduzioni da aggiornare.', ['{n}' => (int) $quanteS])) ?></span>
      <?php endforeach; ?></div></div>
  <?php endif; ?>
  <?php include __DIR__ . '/_qr_box.php'; ?>
  <div class="actions">
    <a class="btn btn--go" href="<?= b() ?>/g/<?= Support::e($prop['slug']) ?>/benvenuto" target="_blank" rel="noopener"><?= t('Apri la guida') ?> <span class="go"><?= Icon::svg('arrow', 18, 2) ?></span></a>
    <a class="btn btn--ghost" href="<?= b() ?>/pannello/<?= (int) $prop['id'] ?>"><?= t('Torna ai contenuti') ?></a>
  </div>
  <?php include __DIR__ . '/_invita.php'; /* il momento migliore per invitare: la guida è appena andata online */ ?>
</div>
