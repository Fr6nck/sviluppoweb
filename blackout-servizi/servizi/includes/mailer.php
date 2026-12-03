<?php
/**
 * Invio email: mail() di PHP oppure, se configurato, SMTP con un piccolo
 * client a socket integrato (SSL implicito su 465, STARTTLS su 587, AUTH LOGIN).
 * Nessuna dipendenza esterna.
 */
defined('BLACKOUT') || exit;

/** Rimuove a capo e caratteri di controllo (contro l'header injection). */
function mail_clean_header(string $s): string
{
    return trim(preg_replace('/[\x00-\x1F\x7F]+/u', ' ', $s) ?? '');
}

/** Codifica un testo per un header (RFC 2047) se contiene caratteri non ASCII. */
function mail_encode_header(string $s): string
{
    $s = mail_clean_header($s);
    if (preg_match('/[^\x20-\x7E]/', $s)) {
        return '=?UTF-8?B?' . base64_encode($s) . '?=';
    }
    return $s;
}

/** "Nome" <email> */
function mail_address(string $email, string $name = ''): string
{
    $email = mail_clean_header($email);
    $name  = mail_clean_header($name);
    if ($name === '') {
        return $email;
    }
    $enc = preg_match('/[^\x20-\x7E]/', $name) ? mail_encode_header($name) : '"' . addcslashes($name, '"\\') . '"';
    return $enc . ' <' . $email . '>';
}

/**
 * Invia un messaggio. $m = [to => string[], subject, text, html, reply_to, reply_name]
 * Restituisce [bool $ok, string $errore].
 */
function send_mail(array $config, array $m): array
{
    $from     = mail_clean_header((string) $config['mail_from']);
    $fromName = (string) $config['mail_from_name'];
    $to       = array_values(array_filter(array_map('mail_clean_header', (array) $m['to'])));
    if (!$to || !filter_var($from, FILTER_VALIDATE_EMAIL)) {
        return [false, 'Mittente o destinatario non configurati'];
    }

    $domain   = substr(strrchr($from, '@') ?: '@localhost', 1);
    $boundary = 'b_' . bin2hex(random_bytes(12));
    $subject  = mail_encode_header((string) $m['subject']);

    $headers = [
        'Date: ' . date('r'),
        'From: ' . mail_address($from, $fromName),
        'Message-ID: <' . bin2hex(random_bytes(16)) . '@' . $domain . '>',
        'MIME-Version: 1.0',
        'Content-Type: multipart/alternative; boundary="' . $boundary . '"',
        'X-Mailer: Blackout-Landing',
    ];
    if (!empty($m['reply_to']) && filter_var($m['reply_to'], FILTER_VALIDATE_EMAIL)) {
        $headers[] = 'Reply-To: ' . mail_address((string) $m['reply_to'], (string) ($m['reply_name'] ?? ''));
    }

    $body = "Questo è un messaggio MIME in più parti.\r\n\r\n"
        . "--{$boundary}\r\n"
        . "Content-Type: text/plain; charset=UTF-8\r\n"
        . "Content-Transfer-Encoding: base64\r\n\r\n"
        . rtrim(chunk_split(base64_encode((string) $m['text']), 76, "\r\n")) . "\r\n"
        . "--{$boundary}\r\n"
        . "Content-Type: text/html; charset=UTF-8\r\n"
        . "Content-Transfer-Encoding: base64\r\n\r\n"
        . rtrim(chunk_split(base64_encode((string) $m['html']), 76, "\r\n")) . "\r\n"
        . "--{$boundary}--\r\n";

    $smtp = $config['smtp'];
    if (!empty($smtp['host']) && !empty($smtp['username']) && (string) $smtp['password'] !== '') {
        return smtp_send($smtp, $from, $to, $subject, $headers, $body);
    }

    // mail() di PHP: niente To/Subject negli header, mittente envelope con -f.
    $params = preg_match('/^[A-Za-z0-9._%+\-]+@[A-Za-z0-9.\-]+$/', $from) ? '-f' . $from : '';
    $ok = @mail(implode(', ', $to), $subject, $body, implode("\r\n", $headers), $params);
    return $ok ? [true, ''] : [false, 'mail() ha restituito false'];
}

/** Client SMTP minimale. */
function smtp_send(array $s, string $from, array $to, string $subject, array $headers, string $body): array
{
    $host    = (string) $s['host'];
    $port    = (int) ($s['port'] ?: 465);
    $secure  = strtolower((string) $s['secure']);
    $timeout = (int) ($s['timeout'] ?: 15);

    $ctx = stream_context_create(['ssl' => [
        'verify_peer' => true, 'verify_peer_name' => true, 'peer_name' => $host, 'SNI_enabled' => true,
    ]]);
    $remote = ($secure === 'ssl' ? 'ssl://' : 'tcp://') . $host . ':' . $port;
    $fp = @stream_socket_client($remote, $errno, $errstr, $timeout, STREAM_CLIENT_CONNECT, $ctx);
    if (!$fp) {
        return [false, "Connessione SMTP non riuscita ($errno $errstr)"];
    }
    stream_set_timeout($fp, $timeout);

    $read = static function () use ($fp): array {
        $data = '';
        while (($line = fgets($fp, 1024)) !== false) {
            $data .= $line;
            if (strlen($line) < 4 || $line[3] === ' ') {
                break;
            }
        }
        return [(int) substr($data, 0, 3), trim($data)];
    };
    $cmd = static function (string $c, array $expect, ?string $label = null) use ($fp, $read): array {
        fwrite($fp, $c . "\r\n");
        [$code, $msg] = $read();
        if (!in_array($code, $expect, true)) {
            throw new RuntimeException('SMTP: ' . ($label ?? $c) . ' → ' . $msg);
        }
        return [$code, $msg];
    };

    try {
        [$code, $msg] = $read();
        if ($code !== 220) {
            throw new RuntimeException('SMTP: saluto inatteso → ' . $msg);
        }
        $ehloName = preg_replace('/[^A-Za-z0-9.\-]/', '', (string) ($_SERVER['SERVER_NAME'] ?? '')) ?: 'localhost';
        $cmd('EHLO ' . $ehloName, [250]);

        if ($secure === 'tls') {
            $cmd('STARTTLS', [220]);
            $method = STREAM_CRYPTO_METHOD_TLS_CLIENT;
            if (defined('STREAM_CRYPTO_METHOD_TLSv1_2_CLIENT')) {
                $method |= STREAM_CRYPTO_METHOD_TLSv1_2_CLIENT;
            }
            if (defined('STREAM_CRYPTO_METHOD_TLSv1_3_CLIENT')) {
                $method |= STREAM_CRYPTO_METHOD_TLSv1_3_CLIENT;
            }
            if (!@stream_socket_enable_crypto($fp, true, $method)) {
                throw new RuntimeException('SMTP: STARTTLS non riuscito');
            }
            $cmd('EHLO ' . $ehloName, [250]);
        }

        $cmd('AUTH LOGIN', [334]);
        $cmd(base64_encode((string) $s['username']), [334], '[utente]');
        $cmd(base64_encode((string) $s['password']), [235], '[password]');
        $cmd('MAIL FROM:<' . $from . '>', [250]);
        foreach ($to as $rcpt) {
            $cmd('RCPT TO:<' . $rcpt . '>', [250, 251]);
        }
        $cmd('DATA', [354]);

        $msgData = implode("\r\n", array_merge(['To: ' . implode(', ', $to), 'Subject: ' . $subject], $headers))
            . "\r\n\r\n" . $body;
        // Normalizza gli a capo e applica il dot-stuffing.
        $msgData = preg_replace("/\r\n|\r|\n/", "\r\n", $msgData);
        $msgData = preg_replace('/^\./m', '..', $msgData);
        fwrite($fp, $msgData . "\r\n.\r\n");
        [$code, $msg] = $read();
        if ($code !== 250) {
            throw new RuntimeException('SMTP: messaggio rifiutato → ' . $msg);
        }
        @fwrite($fp, "QUIT\r\n");
        fclose($fp);
        return [true, ''];
    } catch (Throwable $e) {
        @fwrite($fp, "QUIT\r\n");
        @fclose($fp);
        return [false, $e->getMessage()];
    }
}
