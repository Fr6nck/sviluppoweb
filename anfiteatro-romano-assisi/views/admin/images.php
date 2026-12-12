<?php
/** Images: upload, where each photo appears, gallery order, every photo, site icon. */
$token = App\Support\Csrf::token();
$photos = $images->photos();
$gallery = $images->gallery();
$action = e($base . $home);
$megabytes = rtrim(rtrim(number_format($limit / 1048576, 1, ',', ''), '0'), ',');
$label = static fn (array $photo): string => mb_strimwidth((string) ($photo['alt'][$app->defaultLocale()] ?? $photo['id']), 0, 72, '…');
$thumb = static fn (array $photo, string $class = 'thumb'): string => '<img class="' . $class . '" src="' . e($app->basePath . $photo['src']) . '-720.jpg" width="' . (int) $photo['small'] . '" height="' . (int) round($photo['h'] * $photo['small'] / max(1, $photo['w'])) . '" alt="" loading="lazy">';
$options = static function (string $selected, array $skip = []) use ($photos, $label): string {
    $html = '';
    foreach ($photos as $id => $photo) {
        if (!in_array((string) $id, $skip, true)) {
            $html .= '<option value="' . e($id) . '"' . ((string) $id === $selected ? ' selected' : '') . '>' . e($label($photo)) . '</option>';
        }
    }
    return $html;
};
?>
<p class="intro"><?= $ownerPage
    ? 'Le foto dell’appartamento: la foto grande in cima alla sua pagina e la galleria. Puoi caricarne di nuove, cambiare l’ordine e correggere le descrizioni.'
    : 'Tutte le foto del sito, i punti in cui compaiono e l’icona. Ogni salvataggio resta nella Cronologia e si può annullare.' ?></p>
<nav class="tabs" aria-label="In questa pagina">
  <a href="#carica">Carica</a><a href="#posti">Dove compaiono</a><a href="#galleria">Galleria</a><a href="#foto">Tutte le foto</a><?php if (!$ownerPage): ?><a href="#icona">Icona</a><?php endif; ?>
</nav>

<section class="card" id="carica" aria-labelledby="carica-title">
  <h2 id="carica-title">Carica una foto nuova</h2>
  <p class="help">JPG, PNG o WebP, fino a <?= e($megabytes) ?> MB, almeno <?= App\Media\Processor::MIN_LONG ?> pixel sul lato lungo. Il sito la raddrizza, la ridimensiona e la salva nei formati giusti: l’originale non viene pubblicato. Le foto degli iPhone in formato HEIC vanno prima convertite in JPG.</p>
  <form class="stack" method="post" action="<?= $action ?>" enctype="multipart/form-data">
    <input type="hidden" name="_token" value="<?= e($token) ?>"><input type="hidden" name="azione" value="carica">
    <div><label for="up-file">File della foto</label><input id="up-file" type="file" name="foto" accept="image/jpeg,image/png,image/webp" required></div>
    <div class="langs-row">
    <?php foreach ($app->locales() as $locale): ?>
      <div><label for="up-alt-<?= e($locale) ?>">Descrizione · <?= e($app->translator()->raw("languages.$locale")) ?></label>
        <input id="up-alt-<?= e($locale) ?>" type="text" name="alt[<?= e($locale) ?>]" lang="<?= e($locale) ?>" maxlength="200" required aria-describedby="up-alt-help"></div>
    <?php endforeach; ?>
    </div>
    <p class="help" id="up-alt-help">Scrivi che cosa si vede, in una frase: la sente chi usa un lettore di schermo e la legge Google. Descrivi solo ciò che c’è davvero nella foto.</p>
    <label class="check"><input type="checkbox" name="galleria" value="1" checked> Aggiungila in fondo alla galleria dell’appartamento</label>
    <div class="actions"><button class="btn" type="submit">Carica la foto</button></div>
  </form>
</section>

<section class="card" id="posti" aria-labelledby="posti-title">
  <h2 id="posti-title">Dove compaiono</h2>
  <p class="help">Scegli quale foto mostrare in ogni punto. Per un’apertura a tutta larghezza funzionano meglio le foto orizzontali.</p>
  <form class="stack" method="post" action="<?= $action ?>">
    <input type="hidden" name="_token" value="<?= e($token) ?>"><input type="hidden" name="azione" value="posti">
    <ul class="media-rows">
    <?php foreach (App\Media\Images::SLOTS as $slot => [$slotLabel, $forOwner]): if ($ownerPage && !$forOwner) { continue; } $current = $images->slot($slot); $fieldId = 'posto-' . str_replace('.', '-', $slot); ?>
      <li><?= $thumb($photos[$current]) ?>
        <div><label for="<?= e($fieldId) ?>"><?= e($slotLabel) ?></label>
          <select id="<?= e($fieldId) ?>" name="posto[<?= e($slot) ?>]"><?= $options($current) ?></select></div></li>
    <?php endforeach; ?>
    </ul>
    <div class="actions"><button class="btn" type="submit">Salva le scelte</button></div>
  </form>
</section>

<section class="card" id="galleria" aria-labelledby="galleria-title">
  <div class="card__head"><h2 id="galleria-title">Galleria dell’appartamento</h2><span class="muted"><?= count($gallery) ?> foto · le prime 9 compaiono anche nella home</span></div>
  <ol class="media-rows">
  <?php foreach ($gallery as $i => $id): $photo = $photos[$id]; $name = 'foto ' . ($i + 1) . ', ' . $label($photo); ?>
    <li><?= $thumb($photo) ?>
      <div><p><strong><?= $i + 1 ?>.</strong> <?= e($label($photo)) ?></p>
        <form class="actions" method="post" action="<?= $action ?>">
          <input type="hidden" name="_token" value="<?= e($token) ?>"><input type="hidden" name="azione" value="galleria"><input type="hidden" name="foto_id" value="<?= e($id) ?>">
          <button class="btn btn--small btn--ghost" type="submit" name="mossa" value="up"<?= $i === 0 ? ' disabled' : '' ?>>Sposta su<span class="sr-only">: <?= e($name) ?></span></button>
          <button class="btn btn--small btn--ghost" type="submit" name="mossa" value="down"<?= $i === count($gallery) - 1 ? ' disabled' : '' ?>>Sposta giù<span class="sr-only">: <?= e($name) ?></span></button>
          <button class="btn btn--small btn--danger" type="submit" name="mossa" value="remove"<?= count($gallery) === 1 ? ' disabled' : '' ?>>Togli dalla galleria<span class="sr-only">: <?= e($name) ?></span></button>
        </form></div></li>
  <?php endforeach; ?>
  </ol>
  <?php $outside = array_diff(array_map('strval', array_keys($photos)), $gallery); if ($outside): ?>
  <form class="inline-form" method="post" action="<?= $action ?>">
    <input type="hidden" name="_token" value="<?= e($token) ?>"><input type="hidden" name="azione" value="galleria"><input type="hidden" name="mossa" value="add">
    <div><label for="gal-add">Aggiungi una foto alla galleria</label><select id="gal-add" name="foto_id"><?= $options('', $gallery) ?></select></div>
    <button class="btn btn--ghost" type="submit">Aggiungi in fondo</button>
  </form>
  <?php endif; ?>
  <?php if ($gallery !== array_values($app->baseContent('rooms')[0]['gallery'])): ?>
  <form method="post" action="<?= $action ?>">
    <input type="hidden" name="_token" value="<?= e($token) ?>"><input type="hidden" name="azione" value="galleria">
    <button class="btn btn--small btn--ghost" type="submit" name="mossa" value="reset">Ripristina la galleria originale</button>
  </form>
  <?php endif; ?>
</section>

<section class="card" id="foto" aria-labelledby="foto-title">
  <div class="card__head"><h2 id="foto-title">Tutte le foto</h2><span class="muted"><?= count($photos) ?> foto</span></div>
  <p class="help">Apri una foto per cambiarne la descrizione, l’inquadratura o il file.</p>
  <ul class="media-grid">
  <?php foreach ($photos as $id => $photo): $uses = count($images->usedIn((string) $id)); ?>
    <li><a href="<?= e($base . $home . '/' . $id) ?>"><?= $thumb($photo) ?><span><?= e($label($photo)) ?></span></a>
      <small class="muted"><?= !$photo['shipped'] ? 'Caricata da qui' : ($photo['changed'] ? 'Modificata' : 'Originale') ?> · <?= $uses === 0 ? 'non in uso' : ($uses === 1 ? 'in 1 punto' : "in $uses punti") ?></small></li>
  <?php endforeach; ?>
  </ul>
</section>

<?php if (!$ownerPage): $icon = $images->icon(); ?>
<section class="card" id="icona" aria-labelledby="icona-title">
  <h2 id="icona-title">Icona del sito</h2>
  <p class="help">È il quadratino nella scheda del browser, nei preferiti e sull’icona dell’app di gestione. Il marchio in testata è scritto con i caratteri del sito e non è un’immagine. Carica un PNG quadrato di almeno <?= App\Media\Processor::MIN_ICON ?> pixel, meglio con il disegno al centro e un po’ di margine.</p>
  <div class="media-icon">
    <img src="<?= e($images->iconUrl('192') ?? asset('img/app/icon-192.png')) ?>" width="96" height="96" alt="Icona in uso">
    <form class="stack" method="post" action="<?= $action ?>" enctype="multipart/form-data">
      <input type="hidden" name="_token" value="<?= e($token) ?>">
      <div><label for="icon-file">File dell’icona</label><input id="icon-file" type="file" name="icona" accept="image/png,image/webp,image/jpeg"></div>
      <div class="actions"><button class="btn" type="submit" name="azione" value="icona">Carica l’icona</button>
        <?php if ($icon !== null): ?><button class="btn btn--ghost" type="submit" name="azione" value="icona-originale">Torna all’icona originale</button><?php endif; ?></div>
    </form>
  </div>
</section>
<?php endif; ?>
