<?php
declare(strict_types=1);

namespace App\Push;

/**
 * Web Push with OpenSSL and cURL only.
 *   RFC 8291 — the message is encrypted for one browser (ECDH P-256, HKDF-SHA-256, AES-128-GCM, "aes128gcm")
 *   RFC 8292 — the request is signed with the site's VAPID key (JWT, ES256)
 * The push service (Google, Apple, Mozilla, Microsoft) only carries bytes it cannot read.
 */
final class WebPush
{
    /** @return array{public: string, private: string} raw keys, base64url: 65-byte point and 32-byte scalar */
    public static function createKeys(): array
    {
        $key = openssl_pkey_new(['curve_name' => 'prime256v1', 'private_key_type' => OPENSSL_KEYTYPE_EC]);
        if ($key === false) {
            throw new \RuntimeException('OpenSSL cannot create a P-256 key on this server.');
        }
        $ec = openssl_pkey_get_details($key)['ec'];
        return [
            'public' => self::b64("\x04" . str_pad($ec['x'], 32, "\0", STR_PAD_LEFT) . str_pad($ec['y'], 32, "\0", STR_PAD_LEFT)),
            'private' => self::b64(str_pad($ec['d'], 32, "\0", STR_PAD_LEFT)),
        ];
    }

    /**
     * RFC 8291. $sender and $salt are fixed only by the test that replays the RFC's example;
     * in real use a new key pair and a new salt are made for every message.
     *
     * @param string $p256dh the browser's public key (65 raw bytes)
     * @param string $auth the browser's authentication secret (16 raw bytes)
     * @param array{public: string, private: string}|null $sender base64url keys
     */
    public static function encrypt(string $plaintext, string $p256dh, string $auth, ?array $sender = null, ?string $salt = null): string
    {
        if (strlen($p256dh) !== 65 || $p256dh[0] !== "\x04" || strlen($auth) !== 16) {
            throw new \InvalidArgumentException('Subscription keys of the wrong size.');
        }
        $sender ??= self::createKeys();
        $salt ??= random_bytes(16);
        $senderPublic = self::raw($sender['public']);
        $secret = openssl_pkey_derive(self::publicPem($p256dh), self::privatePem(self::raw($sender['private']), $senderPublic), 32);
        if ($secret === false) {
            throw new \RuntimeException('ECDH failed: ' . openssl_error_string());
        }
        $ikm = hash_hkdf('sha256', $secret, 32, "WebPush: info\0" . $p256dh . $senderPublic, $auth);
        $key = hash_hkdf('sha256', $ikm, 16, "Content-Encoding: aes128gcm\0", $salt);
        $nonce = hash_hkdf('sha256', $ikm, 12, "Content-Encoding: nonce\0", $salt);
        // One record: the text, then 0x02 = "last record", no padding.
        $cipher = openssl_encrypt($plaintext . "\x02", 'aes-128-gcm', $key, OPENSSL_RAW_DATA, $nonce, $tag);
        // Header: salt, record size 4096, length of the key id, the key id (our public key).
        return $salt . pack('N', 4096) . chr(65) . $senderPublic . $cipher . $tag;
    }

    /** RFC 8292: the Authorization header that proves the message comes from this site. */
    public static function vapidHeader(string $endpoint, array $keys, string $subject, ?int $now = null): string
    {
        $origin = parse_url($endpoint, PHP_URL_SCHEME) . '://' . parse_url($endpoint, PHP_URL_HOST) . (($port = parse_url($endpoint, PHP_URL_PORT)) ? ":$port" : '');
        $unsigned = self::b64((string) json_encode(['typ' => 'JWT', 'alg' => 'ES256'])) . '.'
            . self::b64((string) json_encode(['aud' => $origin, 'exp' => ($now ?? time()) + 12 * 3600, 'sub' => $subject], JSON_UNESCAPED_SLASHES));
        if (!openssl_sign($unsigned, $der, self::privatePem(self::raw($keys['private']), self::raw($keys['public'])), OPENSSL_ALGO_SHA256)) {
            throw new \RuntimeException('VAPID signature failed: ' . openssl_error_string());
        }
        return 'vapid t=' . $unsigned . '.' . self::b64(self::derToRaw($der)) . ', k=' . $keys['public'];
    }

    /**
     * Sends one message to one browser.
     * @param array{endpoint: string, p256dh: string, auth: string} $subscription keys base64url
     * @return array{ok: bool, status: int, reply: string} reply = the push service's own words when it refuses
     */
    public static function send(array $subscription, string $payload, array $keys, string $subject): array
    {
        try {
            $body = self::encrypt($payload, self::raw($subscription['p256dh']), self::raw($subscription['auth']));
            $authorization = self::vapidHeader($subscription['endpoint'], $keys, $subject);
        } catch (\Throwable $e) {
            return ['ok' => false, 'status' => 0, 'reply' => $e->getMessage()];
        }
        $curl = curl_init($subscription['endpoint']);
        curl_setopt_array($curl, [
            CURLOPT_POST => true, CURLOPT_POSTFIELDS => $body, CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 10, CURLOPT_CONNECTTIMEOUT => 5,
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_HTTPHEADER => ['Content-Type: application/octet-stream', 'Content-Encoding: aes128gcm', 'TTL: 86400', 'Urgency: high', 'Authorization: ' . $authorization],
        ]);
        $response = curl_exec($curl);
        $status = (int) curl_getinfo($curl, CURLINFO_RESPONSE_CODE);
        $error = curl_error($curl);
        curl_close($curl);
        if ($response === false) {
            return ['ok' => false, 'status' => 0, 'reply' => 'servizio non raggiungibile: ' . $error];
        }
        $ok = $status >= 200 && $status < 300;
        return ['ok' => $ok, 'status' => $status, 'reply' => $ok ? '' : trim(mb_substr(preg_replace('/\s+/', ' ', strip_tags((string) $response)) ?? '', 0, 200))];
    }

    public static function b64(string $bytes): string
    {
        return rtrim(strtr(base64_encode($bytes), '+/', '-_'), '=');
    }

    public static function raw(string $b64): string
    {
        return (string) base64_decode(strtr($b64, '-_', '+/'), false);
    }

    // OpenSSL wants keys as PEM: these two wrap the raw bytes in the fixed ASN.1 frame of a P-256 key.

    private static function publicPem(string $point): string
    {
        return self::pem('PUBLIC KEY', hex2bin('3059301306072a8648ce3d020106082a8648ce3d030107034200') . $point);
    }

    private static function privatePem(string $scalar, string $point): string
    {
        return self::pem('EC PRIVATE KEY', hex2bin('30770201010420') . $scalar . hex2bin('a00a06082a8648ce3d030107a144034200') . $point);
    }

    private static function pem(string $label, string $der): string
    {
        return "-----BEGIN $label-----\n" . chunk_split(base64_encode($der), 64, "\n") . "-----END $label-----\n";
    }

    /** OpenSSL signs as ASN.1 (two integers); a JWT wants the two 32-byte numbers side by side. */
    private static function derToRaw(string $der): string
    {
        $offset = ord($der[1]) & 0x80 ? 2 + (ord($der[1]) & 0x7f) : 2;
        $out = '';
        for ($i = 0; $i < 2; $i++) {
            $length = ord($der[$offset + 1]);
            $out .= str_pad(ltrim(substr($der, $offset + 2, $length), "\0"), 32, "\0", STR_PAD_LEFT);
            $offset += 2 + $length;
        }
        return $out;
    }
}
