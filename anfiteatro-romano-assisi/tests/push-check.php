<?php
// Web Push without the browser:  php tests/push-check.php
//  1. RFC 8291, section 5: the example message must come out byte for byte.
//  2. RFC 8292: the VAPID token verifies with the public key and carries the right claims.
//  3. A round trip: what encrypt() produces, a browser's key can read.
declare(strict_types=1);

require __DIR__ . '/../src/bootstrap.php';

use App\Push\WebPush;

$failures = 0;
$check = static function (bool $ok, string $what) use (&$failures): void {
    if (!$ok) {
        $failures++;
        echo "  ✗ $what\n";
    }
};

// 1. the RFC's example
$out = WebPush::encrypt(
    'When I grow up, I want to be a watermelon',
    WebPush::raw('BCVxsr7N_eNgVRqvHtD0zTZsEc6-VV-JvLexhqUzORcxaOzi6-AYWXvTBHm4bjyPjs7Vd8pZGH6SRpkNtoIAiw4'),
    WebPush::raw('BTBZMqHH6r4Tts7J_aSIgg'),
    ['public' => 'BP4z9KsN6nGRTbVYI_c7VJSPQTBtkgcy27mlmlMoZIIgDll6e3vCYLocInmYWAmS6TlzAC8wEqKK6PBru3jl7A8', 'private' => 'yfWPiYE-n46HLnH0KqZOF1fJJU3MYrct3AELtAQ-oRw'],
    WebPush::raw('DGv6ra1nlYgDCS1FRnbzlw'),
);
$expected = 'DGv6ra1nlYgDCS1FRnbzlwAAEABBBP4z9KsN6nGRTbVYI_c7VJSPQTBtkgcy27mlmlMoZIIgDll6e3vCYLocInmYWAmS6TlzAC8wEqKK6PBru3jl7A_yl95bQpu6cVPTpK4Mqgkf1CXztLVBSt2Ks3oZwbuwXPXLWyouBWLVWGNWQexSgSxsj_Qulcy4a-fN';
$check(WebPush::b64($out) === $expected, "RFC 8291 example vector: got\n      " . WebPush::b64($out) . "\n    expected\n      $expected");

// 2. VAPID
$keys = WebPush::createKeys();
$header = WebPush::vapidHeader('https://fcm.googleapis.com/fcm/send/abc', $keys, 'https://example.test', 1700000000);
$check((bool) preg_match('/^vapid t=([\w-]+)\.([\w-]+)\.([\w-]+), k=([\w-]+)$/', $header, $m), 'VAPID header shape');
$claims = json_decode(WebPush::raw($m[2] ?? ''), true) ?: [];
$check(($claims['aud'] ?? '') === 'https://fcm.googleapis.com' && ($claims['exp'] ?? 0) === 1700000000 + 43200 && ($claims['sub'] ?? '') === 'https://example.test', 'VAPID claims: audience is the push service origin, 12 hours, subject');
$check(json_decode(WebPush::raw($m[1] ?? ''), true) === ['typ' => 'JWT', 'alg' => 'ES256'] && ($m[4] ?? '') === $keys['public'], 'VAPID: ES256 and our public key');
$sig = WebPush::raw($m[3] ?? '');
$int = static fn (string $n): string => "\x02" . chr(strlen($n = (ord(ltrim($n, "\0")[0] ?? "\0") & 0x80 ? "\0" : '') . ltrim($n, "\0"))) . $n;
$der = $int(substr($sig, 0, 32)) . $int(substr($sig, 32));
$pem = "-----BEGIN PUBLIC KEY-----\n" . chunk_split(base64_encode(hex2bin('3059301306072a8648ce3d020106082a8648ce3d030107034200') . WebPush::raw($keys['public'])), 64, "\n") . "-----END PUBLIC KEY-----\n";
$check(strlen($sig) === 64 && openssl_verify(($m[1] ?? '') . '.' . ($m[2] ?? ''), "\x30" . chr(strlen($der)) . $der, $pem, OPENSSL_ALGO_SHA256) === 1, 'VAPID signature verifies with the public key');

// 3. round trip with fresh keys (the receiving side written here, independently of encrypt())
$browser = WebPush::createKeys();
$auth = random_bytes(16);
$text = 'Nuova richiesta · 10–12 febbraio · è arrivata';
$message = WebPush::encrypt($text, WebPush::raw($browser['public']), $auth);
$salt = substr($message, 0, 16);
$senderPublic = substr($message, 21, 65);
$privatePem = "-----BEGIN EC PRIVATE KEY-----\n" . chunk_split(base64_encode(hex2bin('30770201010420') . WebPush::raw($browser['private']) . hex2bin('a00a06082a8648ce3d030107a144034200') . WebPush::raw($browser['public'])), 64, "\n") . "-----END EC PRIVATE KEY-----\n";
$senderPem = "-----BEGIN PUBLIC KEY-----\n" . chunk_split(base64_encode(hex2bin('3059301306072a8648ce3d020106082a8648ce3d030107034200') . $senderPublic), 64, "\n") . "-----END PUBLIC KEY-----\n";
$ikm = hash_hkdf('sha256', (string) openssl_pkey_derive($senderPem, $privatePem, 32), 32, "WebPush: info\0" . WebPush::raw($browser['public']) . $senderPublic, $auth);
$plain = openssl_decrypt(substr($message, 86, -16), 'aes-128-gcm', hash_hkdf('sha256', $ikm, 16, "Content-Encoding: aes128gcm\0", $salt), OPENSSL_RAW_DATA,
    hash_hkdf('sha256', $ikm, 12, "Content-Encoding: nonce\0", $salt), substr($message, -16));
$check($plain === $text . "\x02", 'round trip: the browser side reads the message');
$check(WebPush::encrypt($text, WebPush::raw($browser['public']), $auth) !== $message, 'every message has its own salt and key');

echo $failures ? "\n$failures problem(s)\n" : "All push checks passed\n";
exit($failures ? 1 : 0);
