<p class="intro">Ogni salvataggio di La casa, Alloggio e tariffe, Immagini, Testi del sito e Domande frequenti resta qui: le ultime <?= App\Storage\JsonStore::KEEP ?> versioni. Ripristinare riporta il sito a com’era dopo quel salvataggio.</p>
<?php if (!$versions): ?>
<div class="card"><p class="muted">Ancora nessuna modifica salvata: il sito mostra i contenuti originali.</p></div>
<?php else: ?>
<div class="card card--flush">
  <table class="table">
    <caption class="sr-only">Versioni salvate</caption>
    <thead><tr><th scope="col">Salvata il</th><th scope="col">Contenuto</th><th scope="col">Azione</th></tr></thead>
    <tbody>
    <?php foreach ($versions as $n => $version): ?>
      <tr>
        <th scope="row"><?= e(date('d/m/Y H:i:s', $version['time'])) ?></th>
        <td><?= $version['count'] ?> <?= $version['count'] === 1 ? 'modifica' : 'modifiche' ?> rispetto agli originali</td>
        <td><?php if ($n === 0): ?><span class="status status--confirmed">Versione attuale</span><?php else: ?>
          <form method="post" action="<?= e($base) ?>/cronologia">
            <input type="hidden" name="_token" value="<?= e(App\Support\Csrf::token()) ?>">
            <input type="hidden" name="versione" value="<?= e($version['id']) ?>">
            <button class="btn btn--small btn--ghost" type="submit">Ripristina<span class="sr-only"> la versione del <?= e(date('d/m/Y H:i:s', $version['time'])) ?></span></button>
          </form><?php endif; ?></td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table>
</div>
<?php endif; ?>
