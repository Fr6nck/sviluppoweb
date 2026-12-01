<?php
/**
 * Super admin · Comunicazioni: un'email ai titolari dei locali (lavori programmati, novità, scadenze).
 * L'avviso che compare dentro i pannelli dei locali resta in «Funzioni e permessi».
 */
declare(strict_types=1);

require dirname(__DIR__) . '/app/platform/core.php';
require_once CM_APP . '/platform/maint.php';
require_once CM_APP . '/platform/demo.php';
pf_boot('super', '../');
require __DIR__ . '/_guard.php';

$groups = [
    'tutti' => ['Tutti i locali attivi e in prova', "v.status IN ('attivo', 'prova')"],
    'attivi' => ['Solo i locali attivi', "v.status = 'attivo'"],
    'prova' => ['Solo i locali in prova', "v.status = 'prova'"],
    'sospesi' => ['Locali sospesi o con la prova finita', "(v.status = 'sospeso' OR (v.status = 'prova' AND v.trial_ends_at <= NOW()))"],
];

/** Titolari raggiungibili del gruppo (il locale demo resta fuori). */
function broadcast_targets(string $where): array
{
    return q(
        'SELECT v.id AS venue_id, v.name AS venue, s.name, s.email FROM ' . t('venues') . ' v JOIN ' . t('staff') . ' s ON s.venue_id = v.id AND s.is_owner = 1 AND s.active = 1
         WHERE ' . $where . ' AND v.notes NOT LIKE ? ORDER BY v.name',
        ['%' . DEMO_MARK . '%']
    )->fetchAll();
}

if (is_post()) {
    pf_csrf_check();
    $g = post('a');
    $subject = clean_text(post('oggetto'), 150);
    $body = clean_lines(post('testo'), 5000);
    if (!isset($groups[$g]) || $subject === '' || $body === '') {
        pf_flash('error', 'Scegli i destinatari e scrivi oggetto e testo.');
        redirect('comunicazioni.php');
    }
    $to = broadcast_targets($groups[$g][1]);
    foreach ($to as $r) {
        pf_mail_queue((int) $r['venue_id'], (string) $r['email'], $subject, 'Ciao ' . $r['name'] . ",\n\n" . $body . "\n\n— ChiMangia\n(Ricevi questa email come titolare di " . $r['venue'] . '.)');
    }
    pf_event(null, 'comunicazione_inviata', $subject . ' · ' . count($to) . ' titolari · ' . $groups[$g][0]);
    audit('piattaforma_comunicazione', $subject . ' (' . count($to) . ')');
    pf_flash('ok', count($to) === 1 ? 'Email messa in coda per 1 titolare.' : 'Email messe in coda per ' . count($to) . ' titolari: partono una decina al minuto.');
    redirect('comunicazioni.php');
}

$sent = q('SELECT * FROM ' . t('events') . " WHERE venue_id IS NULL AND action = 'comunicazione_inviata' ORDER BY id DESC LIMIT 10")->fetchAll();
ui_super_start('*Comunicazioni*', 'comunicazioni.php', ['lead' => 'Un\'email ai titolari dei locali: lavori programmati, novità, ricordi. Per un avviso dentro i pannelli usa «Funzioni e permessi».']);
$opts = [];
foreach ($groups as $k => [$label, $where]) {
    $n = count(broadcast_targets($where));
    $opts[$k] = $label . ' (' . $n . ')';
}
echo '<div class="grid-2"><section class="card card-white"><div class="card-head"><h2>Nuova email</h2></div>'
    . '<form method="post" action="comunicazioni.php" class="form" data-confirm="Mandare questa email ai titolari scelti? Non si può fermare dopo l\'invio.">' . csrf_field()
    . ui_field('a', 'A chi', 'tutti', ['type' => 'select', 'options' => $opts])
    . ui_field('oggetto', 'Oggetto', '', ['required' => true, 'attrs' => 'maxlength="150"', 'placeholder' => 'Es. Manutenzione programmata domenica notte'])
    . ui_field('testo', 'Testo', '', ['type' => 'textarea', 'rows' => 8, 'required' => true, 'hint' => 'Inizia con «Ciao» e il nome del titolare, finisce con la firma ChiMangia: li aggiungiamo noi.'])
    . '<div><button type="submit" class="btn btn-dark">' . icon('message', 18) . 'Manda l\'email</button></div></form></section>'
    . '<section class="card"><div class="card-head"><h2>Inviate</h2><p>Le ultime 10</p></div>';
if (!$sent) {
    echo ui_empty('Ancora nessuna comunicazione.', 'message');
} else {
    echo '<div class="list-line">';
    foreach ($sent as $ev) {
        echo '<div><strong>' . e(data_it((string) $ev['created_at'])) . '</strong><span class="sub small">' . e((string) $ev['details']) . '</span></div>';
    }
    echo '</div>';
}
echo '</section></div>';
ui_shell_end();
