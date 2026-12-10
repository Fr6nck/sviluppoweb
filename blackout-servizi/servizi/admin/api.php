<?php
/** API del pannello admin (JSON). Ogni chiamata richiede accesso e token CSRF. */
declare(strict_types=1);
define('BLACKOUT', true);
require __DIR__ . '/../includes/bootstrap.php';
require __DIR__ . '/../includes/auth.php';
require __DIR__ . '/../includes/images.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, private');
header('X-Robots-Tag: noindex, nofollow');
header('X-Content-Type-Options: nosniff');

function out(int $code, array $data): never
{
    http_response_code($code);
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

if (!admin_logged()) {
    out(401, ['ok' => false, 'message' => 'Sessione scaduta. Accedete di nuovo.']);
}
if (!admin_csrf_ok($_SERVER['HTTP_X_CSRF'] ?? null)) {
    out(403, ['ok' => false, 'message' => 'Richiesta non valida. Ricaricate la pagina.']);
}

$action = (string) ($_GET['a'] ?? '');
$method = (string) ($_SERVER['REQUEST_METHOD'] ?? 'GET');
$body = [];
if ($method === 'POST' && $action !== 'upload') {
    $body = json_decode((string) file_get_contents('php://input'), true);
    if (!is_array($body)) {
        out(400, ['ok' => false, 'message' => 'Dati non validi.']);
    }
}
if ($method !== 'POST' && $action !== 'state') {
    out(405, ['ok' => false, 'message' => 'Metodo non consentito.']);
}

$writable = is_dir(STORAGE_DIR) && is_writable(STORAGE_DIR);

switch ($action) {

    case 'state':
        $published = content_load($config);
        $draftRaw  = read_json(DRAFT_FILE);
        $draft     = $draftRaw ? content_sanitize($draftRaw['content'] ?? [], $config) : null;
        out(200, [
            'ok'        => true,
            'user'      => admin_user(),
            'schema'    => content_schema(),
            'content'   => $published,
            'draft'     => $draft,
            'media'     => media_list($draft ?? $published),
            'versions'  => content_versions(),
            'writable'  => $writable,
            'mail_ready' => !is_placeholder((string) $config['mail_to']),
        ]);

    case 'draft':
        $content = content_sanitize($body['content'] ?? null, $config);
        if (!write_json(DRAFT_FILE, ['saved_at' => date('c'), 'content' => $content])) {
            out(500, ['ok' => false, 'message' => 'Impossibile scrivere nella cartella storage: controllate i permessi.']);
        }
        out(200, ['ok' => true]);

    case 'discard':
        @unlink(DRAFT_FILE);
        out(200, ['ok' => true, 'content' => content_load($config)]);

    case 'save':
        $content = content_sanitize($body['content'] ?? null, $config);
        if (!content_save($content, $config, admin_user())) {
            out(500, ['ok' => false, 'message' => 'Impossibile salvare: la cartella storage non è scrivibile.']);
        }
        out(200, ['ok' => true, 'content' => content_load($config), 'versions' => content_versions(), 'media' => media_list($content)]);

    case 'version':
        $v = content_version((string) ($body['id'] ?? ''), $config);
        if ($v === null) {
            out(404, ['ok' => false, 'message' => 'Versione non trovata.']);
        }
        out(200, ['ok' => true, 'content' => $v]);

    case 'upload':
        $f = $_FILES['file'] ?? null;
        if (!is_array($f) || ($f['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK || !is_uploaded_file((string) $f['tmp_name'])) {
            $tooBig = in_array($f['error'] ?? 0, [UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE], true) || empty($_FILES);
            out(400, ['ok' => false, 'message' => $tooBig ? 'La foto è troppo pesante per il server. Riducetela e riprovate.' : 'Caricamento non riuscito. Riprovate.']);
        }
        $res = image_import((string) $f['tmp_name']);
        if (!$res['ok']) {
            out(422, $res);
        }
        $current = read_json(DRAFT_FILE)['content'] ?? content_load($config);
        out(200, ['ok' => true, 'image' => $res['image'], 'media' => media_list(is_array($current) ? $current : [])]);

    case 'media_delete':
        $src = (string) ($body['src'] ?? '');
        $inUse = array_merge(
            content_image_srcs(content_load($config)),
            content_image_srcs(content_sanitize($body['content'] ?? null, $config))
        );
        if (in_array($src, $inUse, true)) {
            out(409, ['ok' => false, 'message' => 'Questa foto è usata nella pagina: sostituitela prima di eliminarla.']);
        }
        if (!image_delete($src)) {
            out(400, ['ok' => false, 'message' => 'Le foto originali non si possono eliminare.']);
        }
        out(200, ['ok' => true, 'media' => media_list(content_sanitize($body['content'] ?? null, $config))]);

    case 'password':
        $a = admin_data();
        if (!$a || !password_verify((string) ($body['current'] ?? ''), $a['hash'])) {
            admin_throttle_fail();
            out(admin_throttle_wait() ? 429 : 422, ['ok' => false, 'message' => 'La password attuale non è corretta.']);
        }
        $user = trim((string) ($body['user'] ?? $a['user']));
        $new  = (string) ($body['new'] ?? '');
        if ($err = admin_check_credentials($user, $new)) {
            out(422, ['ok' => false, 'message' => $err]);
        }
        if (!admin_store($user, $new)) {
            out(500, ['ok' => false, 'message' => 'Impossibile salvare: la cartella storage non è scrivibile.']);
        }
        $a = admin_data();
        admin_start_login($a);            // la sessione corrente resta valida
        if (!empty($_COOKIE[ADMIN_COOKIE])) {
            admin_set_remember($a);
        }
        out(200, ['ok' => true, 'user' => $a['user'], 'csrf' => admin_csrf()]);

    case 'logout':
        admin_logout();
        out(200, ['ok' => true]);
}

out(404, ['ok' => false, 'message' => 'Azione sconosciuta.']);
