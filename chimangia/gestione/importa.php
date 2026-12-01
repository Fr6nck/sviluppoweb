<?php
/**
 * Pannello del locale — Importa ospiti da un file CSV (salvato da Excel o da un foglio di calcolo).
 * Tre passi: carichi il file, controlli l'anteprima, crei gli ospiti. Ognuno riceve una password provvisoria:
 * le password si vedono una volta sola e si possono scaricare in un file per consegnarle.
 */
declare(strict_types=1);

require dirname(__DIR__) . '/app/platform/core.php';
require __DIR__ . '/_parts.php';
pf_boot('staff', '../');
$me = staff_require('conferma');
$v = $me['venue'];
$vid = (int) $v['id'];
$key = 'pf_import_' . $vid;

// Modello da scaricare: intestazione e una riga di esempio.
if (get_param('modello') === '1') {
    csv_download('modello-ospiti.csv', ['Cognome', 'Nome', 'Cellulare', 'Email', 'Società', 'Diete', 'Note'],
        [['Rossi', 'Mario', '333 123 4567', 'mario.rossi@example.com', 'Edil Rossi', 'Vegetariano', 'Porzioni abbondanti']]);
}

// Password create nell'ultima importazione: si scaricano una volta (con un modulo, non con un collegamento), poi vengono cancellate.
if (is_post() && post('azione') === 'scarica') {
    pf_csrf_check();
    $done = $_SESSION[$key]['done'] ?? null;
    if (!is_array($done) || time() - (int) ($_SESSION[$key]['at'] ?? 0) > 900) {
        unset($_SESSION[$key]);
        pf_flash('info', 'Le password non sono più disponibili: per sicurezza restano solo 15 minuti. Puoi darne una nuova dalla scheda di ogni ospite.');
        redirect('importa.php');
    }
    unset($_SESSION[$key]);
    pf_event($vid, 'password_importazione_scaricate', count($done) . ' ospiti');
    csv_download('password-ospiti-' . date('Ymd-Hi') . '.csv', ['Cognome', 'Nome', 'Cellulare', 'Password provvisoria', 'Collegamento'],
        array_map(static fn ($r) => [$r['last_name'], $r['first_name'], phone_show((string) $r['phone']), $r['password'], guest_link($GLOBALS['v'])], $done));
}

if (is_post()) {
    pf_csrf_check();
    switch (post('azione')) {
        case 'carica':
            $f = $_FILES['file'] ?? null;
            if (!$f || (int) ($f['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK || !is_uploaded_file((string) $f['tmp_name'])) {
                pf_flash('error', 'Scegli il file da caricare.');
            } elseif ((int) $f['size'] > 1024 * 1024) {
                pf_flash('error', 'Il file supera 1 MB: dividilo in più parti.');
            } else {
                [$rows, $err] = import_parse($v, (string) file_get_contents((string) $f['tmp_name']));
                if ($err !== null) {
                    pf_flash('error', $err);
                } else {
                    $_SESSION[$key] = ['rows' => $rows, 'at' => time(), 'file' => mb_substr(basename((string) $f['name']), 0, 80)];
                }
            }
            redirect('importa.php');
            // no break
        case 'crea':
            $rows = $_SESSION[$key]['rows'] ?? null;
            if (!is_array($rows) || time() - (int) ($_SESSION[$key]['at'] ?? 0) > 1800) {
                unset($_SESSION[$key]);
                pf_flash('error', 'L\'anteprima è scaduta: carica di nuovo il file.');
                redirect('importa.php');
            }
            $done = [];
            $failed = 0;
            foreach ($rows as $r) {
                if ($r['problem'] !== '') {
                    continue;
                }
                $pw = guest_temp_password();
                [$id, $err] = guest_create($v, ['first_name' => $r['first_name'], 'last_name' => $r['last_name'], 'phone' => $r['phone'], 'email' => $r['email'],
                    'password' => $pw, 'company' => $r['company'], 'diets' => $r['diets'], 'needs' => $r['needs']], true);
                if ($id === null) {
                    $failed++;
                    continue;
                }
                $done[] = ['first_name' => $r['first_name'], 'last_name' => $r['last_name'], 'phone' => $r['phone'], 'password' => $pw, 'id' => (int) $id];
            }
            $_SESSION[$key] = ['done' => $done, 'at' => time()];
            pf_event($vid, 'ospiti_importati', count($done) . ' ospiti' . ($failed ? ' · ' . $failed . ' non creati' : ''));
            pf_flash('ok', count($done) === 1 ? 'Un ospite creato e già confermato.' : count($done) . ' ospiti creati e già confermati.');
            if ($failed) {
                pf_flash('warn', $failed === 1 ? 'Un ospite non è stato creato: nel frattempo qualcuno si è registrato con lo stesso cellulare.' : $failed . ' ospiti non sono stati creati: nel frattempo si sono registrati con lo stesso cellulare.');
            }
            redirect('importa.php');
            // no break
        case 'annulla':
            unset($_SESSION[$key]);
            redirect('importa.php');
    }
    redirect('importa.php');
}

$state = $_SESSION[$key] ?? [];
if (isset($state['at']) && time() - (int) $state['at'] > 1800) {
    $state = [];
    unset($_SESSION[$key]);
}
ui_staff_start('Importa *ospiti*', 'ospiti.php', [
    'back' => 'ospiti.php', 'back_label' => 'Ospiti',
    'lead' => 'Da un file di Excel: una riga per persona. Gli ospiti importati sono già confermati e ricevono una password provvisoria.',
]);

/* ---------- Passo 3: fatto, password da consegnare ---------- */
if (isset($state['done'])) {
    $done = $state['done'];
    echo '<section class="card"><div class="card-head"><h2>Password da consegnare</h2><p>' . count($done) . (count($done) === 1 ? ' ospite' : ' ospiti') . '</p></div>';
    if ($done) {
        echo '<div class="notice notice-warn" role="status">Le password si vedono solo adesso e restano disponibili 15 minuti: scaricale o mandale subito. Dopo, una nuova password si dà dalla scheda dell\'ospite.</div>'
            . '<div class="row">' . ui_post_btn('importa.php', ['azione' => 'scarica'], icon('download', 18) . 'Scarica le password (CSV)', 'btn btn-dark')
            . ui_post_btn('importa.php', ['azione' => 'annulla'], 'Ho finito', 'btn btn-line') . '</div>'
            . '<div class="table-wrap"><table class="table stack-sm compact-sm"><thead><tr><th>Ospite</th><th>Cellulare</th><th>Password</th><th><span class="sr-only">Invia</span></th></tr></thead><tbody>';
        foreach ($done as $r) {
            $msg = 'Ciao ' . $r['first_name'] . ', ti abbiamo registrato a ' . $v['name'] . '. Per prenotare i pasti apri ' . guest_link($v) . ' ed entra con il tuo cellulare e la password ' . $r['password'] . ' (poi cambiala dal profilo).';
            echo '<tr><td data-th="Ospite"><a href="ospite.php?id=' . (int) $r['id'] . '"><strong>' . e($r['last_name'] . ' ' . $r['first_name']) . '</strong></a></td>'
                . '<td data-th="Cellulare" class="nowrap hide-sm">' . e(phone_show((string) $r['phone'])) . '</td><td data-th="Password"><code>' . e($r['password']) . '</code></td>'
                . '<td class="actions">' . (feature('whatsapp', $v) ? '<a class="btn btn-small btn-line" target="_blank" rel="noopener" href="' . e(phone_wa((string) $r['phone'], $msg)) . '">' . icon('message', 16) . 'WhatsApp</a>' : '') . '</td></tr>';
        }
        echo '</tbody></table></div>';
    } else {
        echo ui_empty('Nessun ospite creato.', 'users') . '<div>' . ui_post_btn('importa.php', ['azione' => 'annulla'], 'Ricomincia', 'btn btn-line') . '</div>';
    }
    echo '</section>';
    ui_shell_end();
    exit;
}

/* ---------- Passo 2: anteprima ---------- */
if (isset($state['rows'])) {
    $rows = $state['rows'];
    $okRows = array_values(array_filter($rows, static fn ($r) => $r['problem'] === ''));
    $bad = count($rows) - count($okRows);
    echo '<section class="card"><div class="card-head"><h2>Controlla l\'anteprima</h2><p>' . e((string) ($state['file'] ?? '')) . ' · ' . count($rows) . ' righe</p></div>'
        . '<p>' . (count($okRows) === 1 ? '<strong>1 ospite</strong> pronto' : '<strong>' . count($okRows) . ' ospiti</strong> pronti') . ($bad ? ', ' . ($bad === 1 ? '1 riga verrà saltata' : $bad . ' righe verranno saltate') . ' (vedi il motivo).' : '.') . '</p>'
        . '<div class="table-wrap"><table class="table stack-sm compact-sm"><thead><tr><th>Riga</th><th>Ospite</th><th>Cellulare</th><th>Società</th><th>Diete e note</th><th>Esito</th></tr></thead><tbody>';
    foreach (array_slice($rows, 0, 300) as $r) {
        echo '<tr><td data-th="Riga" class="hide-sm">' . (int) $r['line'] . '</td><td data-th="Ospite"><strong>' . e(trim($r['last_name'] . ' ' . $r['first_name']) ?: '—') . '</strong><span class="sub only-sm">' . e($r['phone_raw']) . '</span></td>'
            . '<td data-th="Cellulare" class="hide-sm">' . e($r['phone'] !== '' ? phone_show($r['phone']) : $r['phone_raw']) . '</td>'
            . '<td data-th="Società" class="hide-sm">' . e($r['company'] !== '' ? $r['company'] : '—') . '</td>'
            . '<td data-th="Diete e note" class="hide-sm">' . e(trim(implode(', ', $r['diets']) . ($r['needs'] !== '' ? ' · ' . $r['needs'] : ''), ' ·') ?: '—') . '</td>'
            . '<td data-th="Esito">' . ($r['problem'] === '' ? ui_tag('Pronto', 'ok') : ui_tag('Saltata: ' . $r['problem'], 'err')) . '</td></tr>';
    }
    echo '</tbody></table></div>' . (count($rows) > 300 ? '<p class="small muted">Nell\'anteprima le prime 300 righe; si importano tutte quelle pronte.</p>' : '')
        . '<div class="row">' . ($okRows ? ui_post_btn('importa.php', ['azione' => 'crea'], icon('check', 18) . (count($okRows) === 1 ? 'Crea l\'ospite' : 'Crea ' . count($okRows) . ' ospiti'), 'btn btn-dark',
            'Creare ' . (count($okRows) === 1 ? 'l\'ospite' : count($okRows) . ' ospiti') . '? Saranno già confermati e conteranno in cucina appena prenotano.') : '')
        . ui_post_btn('importa.php', ['azione' => 'annulla'], 'Scegli un altro file', 'btn btn-line') . '</div></section>';
    ui_shell_end();
    exit;
}

/* ---------- Passo 1: il file ---------- */
echo '<div class="grid-2"><section class="card"><div class="card-head"><h2>Carica il file</h2></div>'
    . '<form method="post" action="importa.php" enctype="multipart/form-data" class="form" data-once>' . csrf_field() . '<input type="hidden" name="azione" value="carica">'
    . '<div class="field"><label for="f-file">File CSV (.csv), fino a 1000 righe</label><input type="file" id="f-file" name="file" accept=".csv,text/csv,text/plain" required></div>'
    . '<div><button type="submit" class="btn btn-dark">' . icon('upload', 18) . 'Carica e controlla</button></div></form></section>'
    . '<section class="card card-cream"><div class="card-head"><h2>Come preparare il file</h2></div><ol class="small stack-s">'
    . '<li>In Excel una riga per persona, con le colonne <strong>Cognome, Nome, Cellulare</strong> e, se le hai, <strong>Email, Società, Diete, Note</strong>.</li>'
    . '<li>Salva con «Salva con nome» → <strong>CSV (delimitato dal separatore di elenco)</strong>.</li>'
    . '<li>Carica il file: prima di creare qualcosa vedi l\'anteprima, con le righe che verranno saltate e il motivo (cellulare mancante, già registrato…).</li></ol>'
    . '<p class="small muted">Le diete che coincidono con quelle del locale diventano etichette; le altre finiscono nelle note. Le società nuove vengono create.</p>'
    . '<div><a class="btn btn-small btn-line" href="importa.php?modello=1">' . icon('download', 16) . 'Scarica il modello</a></div></section></div>';
ui_shell_end();
