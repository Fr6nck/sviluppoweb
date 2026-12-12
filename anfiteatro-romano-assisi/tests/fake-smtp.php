<?php
// Fake SMTP server for the e-mail tests. One connection at a time, everything it receives is
// written to <dir>/<n>.eml and the conversation to <dir>/session.log.
//   php tests/fake-smtp.php <port> <plain|starttls|tls> <dir> [ok|badauth|needauth|badsender]
// The password it accepts is "secret-pass".
[, $port, $mode, $dir, $behaviour] = $argv + [4 => 'ok'];
@mkdir($dir, 0775, true);

// A throw-away self-signed certificate: the client must be told not to verify it (APP_ENV=test).
$key = openssl_pkey_new(['private_key_bits' => 2048]);
$cert = openssl_csr_sign(openssl_csr_new(['commonName' => '127.0.0.1'], $key), null, $key, 2);
openssl_x509_export($cert, $certPem);
openssl_pkey_export($key, $keyPem);
file_put_contents("$dir/cert.pem", $certPem . $keyPem);

$context = stream_context_create(['ssl' => ['local_cert' => "$dir/cert.pem", 'allow_self_signed' => true, 'verify_peer' => false]]);
$server = stream_socket_server(($mode === 'tls' ? 'tls' : 'tcp') . "://127.0.0.1:$port", $errno, $error, STREAM_SERVER_BIND | STREAM_SERVER_LISTEN, $context);
if (!$server) {
    fwrite(STDERR, "fake smtp: $error\n");
    exit(1);
}
$count = 0;
while (true) {
    $client = @stream_socket_accept($server, 3600);
    if (!$client) {
        continue;
    }
    $log = static function (string $line) use ($dir): void { file_put_contents("$dir/session.log", $line . "\n", FILE_APPEND); };
    $say = static function (string $line) use ($client, $log): void { fwrite($client, $line . "\r\n"); $log('S: ' . $line); };
    $say('220 fake.test ESMTP');
    $authed = false;
    $secure = $mode !== 'starttls';
    while (($line = fgets($client)) !== false) {
        $line = rtrim($line, "\r\n");
        $log('C: ' . $line);
        $verb = strtoupper(strtok($line, ' :') ?: '');
        if ($verb === 'EHLO') {
            fwrite($client, "250-fake.test\r\n" . ($mode === 'starttls' && !$secure ? "250-STARTTLS\r\n" : '') . "250 AUTH LOGIN\r\n");
        } elseif ($verb === 'STARTTLS') {
            $say('220 go ahead');
            stream_socket_enable_crypto($client, true, STREAM_CRYPTO_METHOD_TLS_SERVER);
            $secure = true;
        } elseif ($verb === 'AUTH') {
            $say('334 VXNlcm5hbWU6');
            $user = base64_decode(rtrim((string) fgets($client)));
            $log('C: [user] ' . $user);
            $say('334 UGFzc3dvcmQ6');
            $pass = base64_decode(rtrim((string) fgets($client)));
            $log('C: [password received]');
            if ($behaviour === 'badauth' || $pass !== 'secret-pass') {
                $say('535 5.7.8 authentication failed');
            } else {
                $authed = true;
                $say('235 2.7.0 accepted');
            }
        } elseif ($verb === 'MAIL') {
            if ($behaviour === 'needauth' && !$authed) {
                $say('530 5.7.0 Authentication required');
            } elseif ($behaviour === 'badsender') {
                $say('553 5.7.1 Sender address rejected: not owned by user');
            } else {
                $say('250 ok');
            }
        } elseif ($verb === 'RCPT') {
            $say('250 ok');
        } elseif ($verb === 'DATA') {
            $say('354 end with .');
            $data = '';
            while (($l = fgets($client)) !== false && rtrim($l, "\r\n") !== '.') {
                // Undo dot-stuffing, as a real server does.
                $data .= str_starts_with($l, '..') ? substr($l, 1) : $l;
            }
            file_put_contents("$dir/" . (++$count) . '.eml', $data);
            $say('250 queued');
        } elseif ($verb === 'QUIT') {
            $say('221 bye');
            break;
        } else {
            $say('500 what?');
        }
    }
    fclose($client);
}
