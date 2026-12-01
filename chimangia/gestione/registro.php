<?php
/**
 * Pannello del locale — Registro attività: chi ha fatto cosa e quando nel locale
 * (staff, ospiti, sistema e anche gli ingressi di assistenza del fornitore).
 */
declare(strict_types=1);

require dirname(__DIR__) . '/app/platform/core.php';
require __DIR__ . '/_parts.php';
pf_boot('staff', '../');
$me = staff_require('staff');
$v = $me['venue'];
$vid = (int) $v['id'];

/** Nome leggibile dell'azione: "pasti_segnati_in_blocco" → "Pasti segnati in blocco". */
function event_label(string $a): string
{
    $named = [
        'ingresso_fornitore' => 'Ingresso dell\'assistenza ChiMangia', 'disdette_automatiche' => 'Disdette automatiche (nessuna risposta)',
        'menu_pubblicato' => 'Menù pubblicato', 'menu_modificato' => 'Menù modificato', 'menu_ritirato' => 'Menù ritirato', 'menu_riaperto' => 'Risposte riaperte',
        'ospite_sospendi' => 'Ospite sospeso', 'ospite_riattiva' => 'Ospite riattivato', 'password_ospite_reimpostata' => 'Nuova password a un ospite',
    ];
    $s = str_replace('_', ' ', $a);
    return $named[$a] ?? mb_strtoupper(mb_substr($s, 0, 1)) . mb_substr($s, 1);
}

function event_actor(array $ev): string
{
    return match ((string) $ev['actor']) {
        'fornitore' => 'Assistenza ChiMangia',
        'ospite' => 'Ospite · ' . ((string) $ev['actor_name'] !== '' ? $ev['actor_name'] : '—'),
        'sistema' => 'Automatico',
        default => (string) $ev['actor_name'] !== '' ? (string) $ev['actor_name'] : 'Staff',
    };
}

$text = clean_text(get_param('q'), 80);
$who = get_param('chi');
$where = ['venue_id = ?'];
$args = [$vid];
if ($text !== '') {
    $like = '%' . addcslashes($text, '%_\\') . '%';
    $where[] = '(details LIKE ? OR actor_name LIKE ? OR action LIKE ?)';
    array_push($args, $like, $like, '%' . addcslashes(str_replace(' ', '_', mb_strtolower($text)), '%\\') . '%');
}
$whos = ['staff' => 'Staff', 'ospite' => 'Ospiti', 'sistema' => 'Automatico', 'fornitore' => 'Assistenza ChiMangia'];
if (isset($whos[$who])) {
    $where[] = 'actor = ?';
    $args[] = $who;
} else {
    $who = '';
}
$sqlWhere = implode(' AND ', $where);
$total = (int) q_value('SELECT COUNT(*) FROM ' . t('events') . ' WHERE ' . $sqlWhere, $args);
$per = 50;
$pages = max(1, (int) ceil($total / $per));
$page = max(1, min($pages, (int) get_param('pag')));
$rows = q('SELECT * FROM ' . t('events') . ' WHERE ' . $sqlWhere . ' ORDER BY id DESC LIMIT ' . $per . ' OFFSET ' . (($page - 1) * $per), $args)->fetchAll();

ui_staff_start('Registro *attività*', 'registro.php', ['lead' => 'Cosa è stato fatto nel locale, da chi e quando: menù, ospiti, pasti, impostazioni e anche gli ingressi dell\'assistenza ChiMangia. Resta per 400 giorni.']);
echo '<form method="get" action="registro.php" class="row filters" role="search"><label class="sr-only" for="chi">Chi</label><select class="grow" id="chi" name="chi" data-autosubmit><option value="">Tutti</option>';
foreach ($whos as $k => $lab) {
    echo '<option value="' . $k . '"' . ($who === $k ? ' selected' : '') . '>' . e($lab) . '</option>';
}
echo '</select><label class="sr-only" for="q">Cerca</label><input class="grow" type="search" id="q" name="q" value="' . e($text) . '" placeholder="Cerca per persona, azione o dettagli">'
    . '<button type="submit" class="btn btn-line">' . icon('search', 18) . 'Cerca</button></form>';
echo '<section class="card">';
if (!$rows) {
    echo ui_empty($text !== '' || $who !== '' ? 'Nessuna attività con questi filtri.' : 'Ancora nessuna attività registrata.', 'history');
} else {
    echo '<div class="table-wrap"><table class="table stack-sm"><thead><tr><th>Quando</th><th>Chi</th><th>Azione</th><th>Dettagli</th></tr></thead><tbody>';
    foreach ($rows as $ev) {
        echo '<tr' . ($ev['actor'] === 'fornitore' ? ' class="row-mark"' : '') . '><td data-th="Quando" class="nowrap">' . e(data_it((string) $ev['created_at'])) . '</td><td data-th="Chi">' . e(event_actor($ev)) . '</td>'
            . '<td data-th="Azione">' . e(event_label((string) $ev['action'])) . '</td><td data-th="Dettagli">' . e((string) $ev['details']) . '</td></tr>';
    }
    echo '</tbody></table></div><p class="small muted">' . ($total === 1 ? '1 attività' : $total . ' attività') . '</p>'
        . ui_pager($page, $pages, 'registro.php?' . http_build_query(array_filter(['chi' => $who, 'q' => $text], static fn ($x) => $x !== '')) . ($who !== '' || $text !== '' ? '&' : '') . 'pag=');
}
echo '</section>';
ui_shell_end();
