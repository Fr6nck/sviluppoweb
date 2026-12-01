<?php
/** Super admin · Backup: copie complete del database, automatiche e a richiesta. */
declare(strict_types=1);

require dirname(__DIR__) . '/app/platform/core.php';
require_once CM_APP . '/platform/maint.php';
pf_boot('super', '../');
require __DIR__ . '/_guard.php';

$download = get_param('scarica');
if ($download !== '') {
    $path = backup_path($download);   // solo nomi di backup validi, dentro la cartella dei backup
    if ($path === null) {
        pf_flash('error', 'Questo backup non esiste più.');
        redirect('backup.php');
    }
    pf_event(null, 'backup_scaricato', basename($path));
    audit('piattaforma_backup_scaricato', basename($path));
    super_send_file($path, basename($path), str_ends_with($path, '.gz') ? 'application/gzip' : 'application/sql');
}

if (is_post() && post('azione') === 'immagini') {
    // Le immagini caricate non stanno nel database: si scaricano a parte, in uno zip creato al momento (con un modulo: un collegamento da un altro sito non lo fa partire).
    pf_csrf_check();
    try {
        $zip = uploads_zip();
    } catch (Throwable $e) {
        pf_flash('error', $e->getMessage());
        redirect('backup.php');
    }
    register_shutdown_function(static fn () => @unlink($zip));
    pf_event(null, 'immagini_scaricate', '');
    audit('piattaforma_immagini_scaricate', '');
    super_send_file($zip, 'chimangia-immagini-' . date('Ymd-Hi') . '.zip', 'application/zip');
}

if (is_post()) {
    pf_csrf_check();
    switch (post('azione')) {
        case 'crea':
            try {
                $name = backup_create('manuale');
                pf_event(null, 'backup_creato', $name);
                audit('piattaforma_backup_creato', $name);
                pf_flash('ok', 'Backup creato: ' . $name . '.');
            } catch (Throwable $e) {
                log_message('Backup manuale non riuscito: ' . $e->getMessage());
                pf_flash('error', 'Backup non riuscito: ' . $e->getMessage());
            }
            redirect('backup.php');
            // no break
        case 'elimina':
            $path = backup_path(post('nome'));
            if ($path !== null && @unlink($path)) {
                pf_event(null, 'backup_eliminato', basename($path));
                audit('piattaforma_backup_eliminato', basename($path));
                pf_flash('ok', 'Backup eliminato.');
            } else {
                pf_flash('error', 'Backup non trovato.');
            }
            redirect('backup.php');
            // no break
        case 'impostazioni':
            $keep = (int) post('keep');
            if ($keep < 1 || $keep > 60) {
                pf_flash('error', 'Puoi tenere da 1 a 60 backup automatici.');
                redirect('backup.php#impostazioni');
            }
            $auto = post('auto') === '1';
            setting_set('pf_backup_auto', $auto);
            setting_set('pf_backup_keep', $keep);
            pf_event(null, 'backup_impostazioni', ($auto ? 'automatico ogni giorno' : 'automatico spento') . ' · ne tengo ' . $keep);
            pf_flash('ok', 'Impostazioni dei backup salvate.');
            redirect('backup.php#impostazioni');
            // no break
        default:
            redirect('backup.php');
    }
}

$list = backup_list();
$auto = (bool) setting('pf_backup_auto', true);
$keep = (int) setting('pf_backup_keep', 7);
$sum = array_sum(array_column($list, 'size'));
$ba = backup_auto_status();
$images = count(array_filter(glob(CM_ROOT . '/uploads/*') ?: [], static fn ($f) => is_file($f) && preg_match('/\.(jpe?g|png|webp|gif|svg|avif)$/i', $f)));

ui_super_start('*Backup*', 'backup.php', [
    'eyebrow' => $list ? 'Ultimo: ' . date('d/m/Y H:i', $list[0]['time']) : 'Ancora nessun backup',
    'lead' => 'Tutte le copie in una pagina: il database completo (sito, locali, ospiti, menù, prenotazioni), le immagini caricate e i contenuti del sito. I file del database restano nella cartella dati privata, mai raggiungibile dal web.',
    'actions' => ui_post_btn('backup.php', ['azione' => 'crea'], icon('database', 18) . 'Crea un backup adesso', 'btn btn-dark'),
]);
if ($ba['state'] === 'bad') {
    echo '<div class="notice notice-error" role="alert"><strong>Il backup automatico non sta funzionando:</strong> ' . e($ba['text']) . '. Intanto creane uno a mano con il pulsante qui sopra.</div>';
}
?>
<div class="grid-2">
  <section class="card card-white">
    <div class="card-head"><h2>Backup disponibili</h2><p><?= count($list) ?> <?= count($list) === 1 ? 'file' : 'file' ?> · <?= e(bytes_it((int) $sum)) ?> · database ora <?= e(bytes_it(db_size())) ?></p></div>
    <?php if (!$list): ?>
      <?= ui_empty('Nessun backup. Creane uno adesso: ci vogliono pochi secondi.', 'database') ?>
    <?php else: ?>
    <div class="table-wrap">
      <table class="table stack-sm">
        <thead><tr><th scope="col">Data</th><th scope="col">Tipo</th><th scope="col" class="num">Dimensione</th><th scope="col"><span class="sr-only">Azioni</span></th></tr></thead>
        <tbody>
        <?php foreach ($list as $b): ?>
          <tr>
            <td data-th="Data"><strong><?= e(date('d/m/Y H:i', $b['time'])) ?></strong><span class="sub"><?= e($b['name']) ?></span></td>
            <td data-th="Tipo"><?= $b['auto'] ? ui_tag('Automatico', 'soft') : ui_tag('Manuale', 'zaff') ?></td>
            <td data-th="Dimensione" class="num"><?= e(bytes_it($b['size'])) ?></td>
            <td class="actions">
              <a class="btn btn-small btn-line" href="backup.php?scarica=<?= e(rawurlencode($b['name'])) ?>"><?= icon('download', 16) ?>Scarica</a>
              <?= ui_post_btn('backup.php', ['azione' => 'elimina', 'nome' => $b['name']], icon('trash', 16) . '<span class="sr-only">Elimina il backup del ' . e(date('d/m/Y H:i', $b['time'])) . '</span>', 'btn btn-small btn-danger', 'Eliminare il backup del ' . date('d/m/Y H:i', $b['time']) . '?') ?>
            </td>
          </tr>
        <?php endforeach; ?>
        </tbody>
      </table>
    </div>
    <?php endif; ?>
  </section>

  <div class="stack">
    <section class="card card-cream" id="impostazioni">
      <div class="card-head"><h2>Backup automatico</h2><span><?= $auto ? ui_tag('Ogni giorno', 'diet') : ui_tag('Spento', 'soft') ?></span></div>
      <p class="small<?= $ba['state'] === 'bad' ? '' : ' muted' ?>" id="esito-backup">Esito: <?= e($ba['text']) ?>. Un backup compare nell'elenco solo quando è completo.</p>
      <form method="post" action="backup.php" class="form" novalidate>
        <?= csrf_field() ?>
        <input type="hidden" name="azione" value="impostazioni">
        <?= ui_switch('auto', 'Un backup al giorno', $auto, 'Parte con la prima visita della giornata, oppure dal cron.') ?>
        <?= ui_field('keep', 'Quanti backup automatici tenere', (string) $keep, ['type' => 'number', 'required' => true, 'attrs' => 'min="1" max="60" step="1" inputmode="numeric"', 'hint' => 'I più vecchi vengono cancellati. Quelli manuali restano finché non li elimini tu.']) ?>
        <div class="row"><button type="submit" class="btn btn-dark">Salva</button></div>
      </form>
    </section>
    <section class="card" id="immagini">
      <div class="card-head"><h2>Immagini caricate</h2><p><?= $images ?> file</p></div>
      <p class="small muted">Le foto dei menù e le immagini del sito non stanno nel database: il backup qui accanto non le contiene. Scaricale insieme a un backup, soprattutto prima di un aggiornamento.</p>
      <div class="row actions-row"><?= ui_post_btn('backup.php', ['azione' => 'immagini'], icon('download', 16) . 'Scarica le immagini (zip)') ?></div>
    </section>
    <section class="card" id="contenuti">
      <div class="card-head"><h2>Contenuti del sito</h2><p>File JSON</p></div>
      <p class="small muted">Testi, prezzi, domande frequenti e impostazioni del sito pubblico, senza password. È l'unico backup che si ricarica da qui: prima di sostituire i contenuti, lo stato attuale viene salvato nello storico.</p>
      <div class="row actions-row"><a class="btn btn-small btn-line" href="../admin/backup.php?scarica=1"><?= icon('download', 16) ?>Scarica i contenuti (JSON)</a></div>
      <form method="post" action="../admin/backup.php" enctype="multipart/form-data" class="form" novalidate data-confirm="Sostituire contenuti e impostazioni del sito con quelli del file? Vengono pubblicati subito.">
        <?= csrf_field() ?><input type="hidden" name="torna" value="console">
        <div class="field"><label for="f-backup">Ricarica un file di contenuti (.json)</label><input type="file" id="f-backup" name="backup" accept="application/json,.json" required></div>
        <div><button type="submit" class="btn btn-small btn-danger">Ricarica i contenuti</button></div>
      </form>
    </section>
  </div>
</div>

<section class="card card-cream">
  <div class="card-head"><h2>Come si ripristina</h2><p>Serve solo dopo un guasto o un errore grave</p></div>
  <div class="steps">
    <div class="step"><span class="step-n" aria-hidden="true">1</span><h3>Scarica il file</h3><p>Da questa pagina scarica il backup che ti serve e, se finisce con .gz, lascialo così: phpMyAdmin lo legge compresso.</p></div>
    <div class="step"><span class="step-n" aria-hidden="true">2</span><h3>Metti in manutenzione</h3><p>Accendi la modalità manutenzione in «Sistema e manutenzione», così nessuno scrive dati mentre lavori.</p></div>
    <div class="step"><span class="step-n" aria-hidden="true">3</span><h3>Importa da phpMyAdmin</h3><p>Nel pannello dell'hosting apri phpMyAdmin, scegli il database del sito, poi «Importa» e carica il file. Le tabelle vengono ricreate com'erano.</p></div>
    <div class="step"><span class="step-n" aria-hidden="true">4</span><h3>Riapri</h3><p>Controlla che il pannello si apra, poi spegni la manutenzione. Le immagini non sono nel backup del database: scarica lo zip da «Immagini caricate» e, per ripristinarle, estrailo nella cartella del sito.</p></div>
  </div>
</section>
<?php
ui_shell_end();
