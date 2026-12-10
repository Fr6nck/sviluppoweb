<?php
/**
 * Ricezione del modulo preventivo. Risponde in JSON.
 * Anti-spam: honeypot, tempo minimo di compilazione, limite di invii per IP.
 */
declare(strict_types=1);
define('BLACKOUT', true);
require __DIR__ . '/includes/bootstrap.php';
require __DIR__ . '/includes/mailer.php';

$wantsJson = str_contains((string) ($_SERVER['HTTP_ACCEPT'] ?? ''), 'application/json')
    || !empty($_SERVER['HTTP_X_REQUESTED_WITH']);

/** Risposta e uscita. Senza JavaScript torna alla pagina con l'esito. */
function respond(int $status, array $payload): never
{
    global $wantsJson;
    if (!$wantsJson) {
        header('Location: ./?esito=' . (!empty($payload['ok']) ? 'ok' : 'errore') . '#contatti', true, 303);
        exit;
    }
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    header('X-Content-Type-Options: nosniff');
    echo json_encode($payload, JSON_UNESCAPED_UNICODE);
    exit;
}

function log_error(string $msg): void
{
    @file_put_contents(STORAGE_DIR . '/errori.log', '[' . date('c') . '] ' . $msg . "\n", FILE_APPEND | LOCK_EX);
}

/** Testo pulito su una riga, lunghezza massima. */
function field_line(string $k, int $max): string
{
    $v = is_string($_POST[$k] ?? null) ? $_POST[$k] : '';
    $v = preg_replace('/[\x00-\x1F\x7F]+/u', ' ', $v) ?? '';
    $v = trim(preg_replace('/\s+/u', ' ', $v) ?? '');
    return mb_substr($v, 0, $max, 'UTF-8');
}

/** Testo su più righe. */
function field_text(string $k, int $max): string
{
    $v = is_string($_POST[$k] ?? null) ? $_POST[$k] : '';
    $v = str_replace(["\r\n", "\r"], "\n", $v);
    $v = preg_replace('/[\x00-\x08\x0B-\x1F\x7F]+/u', '', $v) ?? '';
    return mb_substr(trim($v), 0, $max, 'UTF-8');
}

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    header('Allow: POST');
    respond(405, ['ok' => false, 'message' => 'Metodo non consentito.']);
}

/* 1. Honeypot: se compilato fingiamo il successo e non inviamo nulla. */
if (trim((string) ($_POST['hp_extra'] ?? '')) !== '') {
    respond(200, ['ok' => true, 'message' => 'Richiesta inviata.']);
}

/* 2. Tempo minimo di compilazione (token firmato dalla pagina). */
$loadedAt = form_token_time((string) ($_POST['ft'] ?? ''));
if ($loadedAt === null) {
    respond(400, ['ok' => false, 'message' => 'Il modulo è scaduto. Ricaricate la pagina e riprovate.']);
}
if (time() - $loadedAt < (int) $config['min_fill_seconds']) {
    respond(429, ['ok' => false, 'message' => 'Invio troppo rapido. Attendete qualche secondo e riprovate.']);
}

/* 3. Validazione e sanificazione. */
// Gli obiettivi ammessi sono quelli impostati nel pannello admin.
$C = content_load($config);
$GOALS_ALLOWED = array_map('fill_vars', $C['contatti']['goals']);

$data = [
    'nome'        => field_line('nome', 120),
    'ruolo'       => field_line('ruolo', 120),
    'azienda'     => field_line('azienda', 160),
    'sito'        => field_line('sito', 200),
    'email'       => field_line('email', 190),
    'telefono'    => field_line('telefono', 40),
    'obiettivo'   => '',
    'descrizione' => field_text('descrizione', 5000),
    'privacy'     => ($_POST['privacy'] ?? '') === '1',
];

$errors = [];
if ($data['nome'] === '') {
    $errors['nome'] = 'Inserite nome e cognome.';
}
if ($data['azienda'] === '') {
    $errors['azienda'] = "Inserite il nome dell'azienda.";
}
if ($data['email'] === '') {
    $errors['email'] = "Inserite l'email aziendale.";
} elseif (!filter_var($data['email'], FILTER_VALIDATE_EMAIL)) {
    $errors['email'] = "L'indirizzo email non sembra valido.";
}
if (!$data['privacy']) {
    $errors['privacy'] = "Serve il consenso all'informativa sulla privacy.";
}
if ($data['sito'] !== '') {
    $url = preg_match('~^https?://~i', $data['sito']) ? $data['sito'] : 'https://' . $data['sito'];
    if (!filter_var($url, FILTER_VALIDATE_URL) || !preg_match('~^https?://[^\s/]+\.[^\s/]+~i', $url)) {
        $errors['sito'] = "L'indirizzo del sito non sembra valido.";
    } else {
        $data['sito'] = $url;
    }
}
if ($data['telefono'] !== '' && !preg_match('/^[0-9+().\/\s\-]{5,40}$/', $data['telefono'])) {
    $errors['telefono'] = 'Il numero di telefono non sembra valido.';
}
// Obiettivi: elenco (obiettivi[]), tenuti solo quelli previsti, nell'ordine della pagina.
$chosen = $_POST['obiettivi'] ?? [];
$chosen = is_array($chosen) ? array_filter($chosen, 'is_string') : [];
$chosen = array_map(static fn (string $g) => trim(preg_replace('/\s+/u', ' ', $g) ?? ''), array_slice($chosen, 0, 40));
$data['obiettivo'] = implode(', ', array_values(array_filter($GOALS_ALLOWED, static fn (string $g) => in_array($g, $chosen, true))));
if ($errors) {
    respond(422, ['ok' => false, 'message' => implode(' ', $errors), 'errors' => $errors]);
}

/* 4. Configurazione destinatario. */
$recipients = array_values(array_filter(
    array_map('trim', explode(',', (string) $config['mail_to'])),
    static fn ($a) => (bool) filter_var($a, FILTER_VALIDATE_EMAIL)
));
if (!$recipients) {
    log_error('Destinatario non configurato in config.php (mail_to).');
    respond(500, ['ok' => false, 'message' => 'Il modulo non è ancora configurato. Scriveteci direttamente via email.']);
}

/* 5. Limite di invii per IP (file in storage/, protetto da .htaccess). */
$ip     = (string) ($_SERVER['REMOTE_ADDR'] ?? '0.0.0.0');
$rlDir  = STORAGE_DIR . '/ratelimit';
$window = (int) $config['rate_limit_window'];
$max    = (int) $config['rate_limit_max'];
if (!is_dir($rlDir)) {
    @mkdir($rlDir, 0750, true);
}
$rlFile = $rlDir . '/' . hash_hmac('sha256', $ip, form_secret()) . '.json';
$fh = @fopen($rlFile, 'c+');
if ($fh) {
    flock($fh, LOCK_EX);
    $hits = json_decode((string) stream_get_contents($fh), true);
    $now  = time();
    $hits = array_values(array_filter(is_array($hits) ? $hits : [], static fn ($t) => is_int($t) && $t > $now - $window));
    if (count($hits) >= $max) {
        flock($fh, LOCK_UN);
        fclose($fh);
        respond(429, ['ok' => false, 'message' => 'Avete già inviato diverse richieste. Riprovate tra un po’ o scriveteci via email.']);
    }
    $hits[] = $now;
    ftruncate($fh, 0);
    rewind($fh);
    fwrite($fh, json_encode($hits));
    fflush($fh);
    flock($fh, LOCK_UN);
    fclose($fh);
} else {
    log_error('storage/ratelimit non scrivibile: limite per IP non applicato.');
}
// Pulizia occasionale dei file vecchi.
if (random_int(1, 50) === 1) {
    foreach (glob($rlDir . '/*.json') ?: [] as $f) {
        if (@filemtime($f) < time() - 2 * $window) {
            @unlink($f);
        }
    }
}

/* 6. Composizione e invio. */
$labels = [
    'nome' => 'Nome e cognome', 'ruolo' => 'Ruolo in azienda', 'azienda' => 'Azienda', 'sito' => 'Sito web',
    'email' => 'Email aziendale', 'telefono' => 'Telefono', 'obiettivo' => 'Obiettivi',
];
$when = date('d/m/Y H:i');

$text = "Nuova richiesta di preventivo dal sito\n\n";
foreach ($labels as $k => $l) {
    $text .= str_pad($l . ':', 22) . ($data[$k] !== '' ? $data[$k] : '—') . "\n";
}
$text .= "\nDescrizione:\n" . ($data['descrizione'] !== '' ? $data['descrizione'] : '—') . "\n\n"
    . "Consenso privacy: sì\nInviata il: {$when}\nIP: {$ip}\n";

$h = static fn (string $s) => htmlspecialchars($s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
$rowsHtml = '';
foreach ($labels as $k => $l) {
    $val = $data[$k] !== '' ? $h($data[$k]) : '—';
    if ($k === 'email' && $data[$k] !== '') {
        $val = '<a href="mailto:' . $h($data[$k]) . '" style="color:#6E2A7E">' . $val . '</a>';
    } elseif ($k === 'sito' && $data[$k] !== '') {
        $val = '<a href="' . $h($data[$k]) . '" style="color:#6E2A7E">' . $val . '</a>';
    } elseif ($k === 'telefono' && $data[$k] !== '') {
        $val = '<a href="tel:' . $h(preg_replace('/[^0-9+]/', '', $data[$k])) . '" style="color:#6E2A7E">' . $val . '</a>';
    }
    $rowsHtml .= '<tr><td style="padding:10px 16px 10px 0;color:#6E2A7E;font:12px/1.4 monospace;text-transform:uppercase;letter-spacing:.08em;vertical-align:top;white-space:nowrap">'
        . $h($l) . '</td><td style="padding:10px 0;font:16px/1.5 Arial,sans-serif;color:#12071A">' . $val . '</td></tr>';
}
$html = '<!doctype html><html lang="it"><body style="margin:0;background:#FAF5F8;padding:32px 16px">'
    . '<div style="max-width:640px;margin:0 auto;background:#ffffff;border:1px solid #E2D2DF;border-radius:15px;padding:32px">'
    . '<p style="margin:0 0 8px;font:12px monospace;letter-spacing:.12em;text-transform:uppercase;color:#A548BF">Preventivo su misura</p>'
    . '<h1 style="margin:0 0 24px;font:700 26px/1.15 Arial,sans-serif;color:#12071A">Nuova richiesta da ' . $h($data['azienda']) . '</h1>'
    . '<table role="presentation" style="border-collapse:collapse;width:100%">' . $rowsHtml . '</table>'
    . '<p style="margin:24px 0 8px;font:12px monospace;letter-spacing:.08em;text-transform:uppercase;color:#6E2A7E">Descrizione</p>'
    . '<p style="margin:0;font:16px/1.6 Arial,sans-serif;color:#12071A;white-space:pre-wrap">' . ($data['descrizione'] !== '' ? nl2br($h($data['descrizione'])) : '—') . '</p>'
    . '<p style="margin:28px 0 0;font:13px/1.5 Arial,sans-serif;color:#8C7490">Consenso privacy: sì · Inviata il ' . $h($when) . ' · IP ' . $h($ip) . '<br>Rispondete a questa email per scrivere direttamente a ' . $h($data['nome']) . '.</p>'
    . '</div></body></html>';

[$ok, $err] = send_mail($config, [
    'to'         => $recipients,
    'subject'    => 'Nuova richiesta preventivo — ' . $data['azienda'],
    'text'       => $text,
    'html'       => $html,
    'reply_to'   => $data['email'],
    'reply_name' => $data['nome'],
]);

if (!$ok) {
    log_error('Invio non riuscito: ' . $err);
    respond(500, ['ok' => false, 'message' => 'Non siamo riusciti a inviare la richiesta. Riprovate tra poco o scriveteci via email.']);
}

respond(200, ['ok' => true, 'message' => 'Richiesta inviata.']);
