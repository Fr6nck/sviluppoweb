<?php
// Fake push service for the owner-app tests (router for php -S).
//   FAKE_PUSH_DIR=<dir> php -S 127.0.0.1:<port> tests/fake-push.php
// POST /push/<device>    checks what a real service checks (VAPID signature, audience, expiry,
//                        headers) and stores the encrypted body in <dir>/<device>.json
// POST /gone/<device>    410: the subscription no longer exists
// POST /refuse/<device>  403 with a reason
$dir = (string) getenv('FAKE_PUSH_DIR');
$path = (string) parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
$fail = static function (int $code, string $why): void { http_response_code($code); echo $why; };
if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !preg_match('#^/(push|gone|refuse)/([a-z0-9-]+)$#', $path, $m)) {
    $fail(404, 'not found');
    return;
}
if ($m[1] === 'gone') {
    $fail(410, 'subscription expired');
    return;
}
if ($m[1] === 'refuse') {
    $fail(403, 'the VAPID key does not match the one used to subscribe');
    return;
}
$raw = static fn (string $s): string => (string) base64_decode(strtr($s, '-_', '+/'));
if (!preg_match('/^vapid t=([\w-]+)\.([\w-]+)\.([\w-]+), k=([\w-]+)$/', $_SERVER['HTTP_AUTHORIZATION'] ?? '', $a)) {
    $fail(401, 'missing or malformed Authorization');
    return;
}
$sig = $raw($a[3]);
$int = static function (string $n): string { $n = ltrim($n, "\0"); $n = (ord($n[0] ?? "\0") & 0x80 ? "\0" : '') . $n; return "\x02" . chr(strlen($n)) . $n; };
$der = $int(substr($sig, 0, 32)) . $int(substr($sig, 32));
$pem = "-----BEGIN PUBLIC KEY-----\n" . chunk_split(base64_encode(hex2bin('3059301306072a8648ce3d020106082a8648ce3d030107034200') . $raw($a[4])), 64, "\n") . "-----END PUBLIC KEY-----\n";
$claims = json_decode($raw($a[2]), true) ?: [];
$problems = [];
if (strlen($sig) !== 64 || openssl_verify($a[1] . '.' . $a[2], "\x30" . chr(strlen($der)) . $der, $pem, OPENSSL_ALGO_SHA256) !== 1) { $problems[] = 'bad signature'; }
if (($claims['aud'] ?? '') !== 'http://' . $_SERVER['HTTP_HOST']) { $problems[] = 'wrong audience'; }
if (($claims['exp'] ?? 0) < time() || ($claims['exp'] ?? 0) > time() + 86400) { $problems[] = 'bad expiry'; }
if (($claims['sub'] ?? '') === '') { $problems[] = 'no subject'; }
if (($_SERVER['HTTP_CONTENT_ENCODING'] ?? '') !== 'aes128gcm') { $problems[] = 'wrong content encoding'; }
if (!ctype_digit($_SERVER['HTTP_TTL'] ?? '')) { $problems[] = 'no TTL'; }
if ($problems) {
    $fail(400, implode(', ', $problems));
    return;
}
$file = "$dir/{$m[2]}.json";
$list = is_file($file) ? json_decode((string) file_get_contents($file), true) : [];
$list[] = ['body' => base64_encode((string) file_get_contents('php://input')), 'key' => $a[4]];
file_put_contents($file, json_encode($list), LOCK_EX);
http_response_code(201);
