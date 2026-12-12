<?php
// SMTP transport against tests/fake-smtp.php, without the browser:
//   php tests/smtp-check.php
// Plain, STARTTLS and implicit TLS; login with the sender when the user is empty; dot-stuffing;
// and for each failure the step and the server's exact reply, never the password.
declare(strict_types=1);

require __DIR__ . '/../src/bootstrap.php';

use App\Mail\MailException;
use App\Mail\MailMessage;
use App\Mail\SmtpMailer;

$failures = 0;
$check = static function (bool $ok, string $what) use (&$failures): void {
    if (!$ok) {
        $failures++;
        echo "  ✗ $what\n";
    }
};
$servers = [];
$start = static function (int $port, string $mode, string $behaviour = 'ok') use (&$servers): string {
    $dir = sys_get_temp_dir() . '/ara-smtp-' . bin2hex(random_bytes(4));
    $servers[] = proc_open(['php', __DIR__ . '/fake-smtp.php', (string) $port, $mode, $dir, $behaviour], [], $pipes);
    for ($i = 0; $i < 50 && !@fsockopen('127.0.0.1', $port, $e, $s, 0.2); $i++) {
        usleep(100000);
    }
    return $dir;
};
$message = static fn (): MailMessage => new MailMessage('casa@example.test', 'Casa è qui', ['ospite@example.test', 'due@example.test'],
    'Prova: città, perché, così — un oggetto lungo con accenti che deve essere spezzato su più righe',
    "Prima riga\n.una riga che comincia con un punto\n..e una con due\nÈ tutto.", '<p>Ciao <b>così</b></p>', 'risposte@example.test',
    [['name' => 'soggiorno.ics', 'type' => 'text/calendar; charset=UTF-8', 'data' => "BEGIN:VCALENDAR\r\nEND:VCALENDAR\r\n"]]);

// 1. plain (the connection used on port 25 by some hosts)
$dir = $start(8131, 'plain');
(new SmtpMailer('127.0.0.1', 8131, 'casa@example.test', 'secret-pass', 'none', false))->send($message());
$eml = (string) @file_get_contents("$dir/1.eml");
$check(str_contains($eml, "\r\n.una riga che comincia con un punto") && str_contains($eml, "\r\n..e una con due"), 'dot-stuffing: lines starting with a dot must arrive unchanged');
$check((bool) preg_match('/^Message-ID: <[a-f0-9]+@example\.test>\r$/m', $eml) && (bool) preg_match('/^Date: \w{3}, \d/m', $eml), 'Message-ID and Date on every message');
$check(str_contains($eml, 'Reply-To: risposte@example.test') && str_contains($eml, 'To: ospite@example.test, due@example.test'), 'To and Reply-To headers');
$check(str_contains($eml, 'multipart/mixed') && str_contains($eml, 'multipart/alternative') && str_contains($eml, 'filename="soggiorno.ics"'), 'MIME: mixed > alternative + attachment');
$check(!preg_match('/^.{999,}$/m', $eml) && !preg_match('/[\x80-\xff]/', $eml), 'only 7-bit lines of legal length travel');
$check(iconv_mime_decode(preg_replace('/\r\n /', ' ', preg_match('/^Subject: ((?:.*\r\n )*.*)\r$/m', $eml, $m) ? $m[1] : ''), 0, 'UTF-8') === 'Prova: città, perché, così — un oggetto lungo con accenti che deve essere spezzato su più righe', 'subject with accents survives encoding');
$session = (string) file_get_contents("$dir/session.log");
$check(substr_count($session, 'C: RCPT TO:') === 2, 'one RCPT per recipient');

// 2. STARTTLS (587), user empty: logs in with the sender address
$dir = $start(8132, 'starttls');
(new SmtpMailer('127.0.0.1', 8132, '', 'secret-pass', 'tls', false))->send($message());
$session = (string) file_get_contents("$dir/session.log");
$check(is_file("$dir/1.eml") && str_contains($session, 'C: STARTTLS'), 'STARTTLS: message delivered after upgrading the connection');
$check(str_contains($session, '[user] casa@example.test'), 'empty user + password: log in with the sender address');

// 3. implicit TLS (465)
$dir = $start(8133, 'tls');
(new SmtpMailer('127.0.0.1', 8133, 'casa@example.test', 'secret-pass', 'ssl', false))->send($message());
$check(is_file("$dir/1.eml"), 'implicit TLS: message delivered');
$check(SmtpMailer::encryptionFor(465, '') === 'ssl' && SmtpMailer::encryptionFor(587, '') === 'tls' && SmtpMailer::encryptionFor(25, '') === 'none' && SmtpMailer::encryptionFor(2525, 'TLS') === 'tls', 'encryption chosen from the port unless set');

// 4. failures: where it stopped + the server's words, never the password
$expect = static function (callable $send, string $step, string $reply, string $what) use ($check): void {
    try {
        $send();
        $check(false, "$what: should have failed");
    } catch (MailException $e) {
        $check(str_contains($e->getMessage(), $step) && str_contains($e->getMessage(), $reply), "$what: expected «$step … {$reply}», got: " . $e->getMessage());
        $check(!str_contains($e->getMessage(), 'secret-pass') && !str_contains($e->getMessage(), 'wrong-pass') && !str_contains($e->getMessage(), base64_encode('wrong-pass')), "$what: the password must never be quoted");
    }
};
$start(8134, 'plain');
$expect(fn () => (new SmtpMailer('127.0.0.1', 8134, 'casa@example.test', 'wrong-pass', 'none', false))->send($message()), 'accesso (password)', '535 5.7.8 authentication failed', 'wrong password');
$start(8135, 'plain', 'needauth');
$expect(fn () => (new SmtpMailer('127.0.0.1', 8135, '', '', 'none', false))->send($message()), 'mittente (MAIL FROM)', '530 5.7.0 Authentication required', 'no login');
$start(8136, 'plain', 'badsender');
$expect(fn () => (new SmtpMailer('127.0.0.1', 8136, 'casa@example.test', 'secret-pass', 'none', false))->send($message()), 'mittente (MAIL FROM)', '553 5.7.1 Sender address rejected', 'sender rejected');
$expect(fn () => (new SmtpMailer('127.0.0.1', 8134, 'casa@example.test', 'secret-pass', 'tls', false))->send($message()), 'STARTTLS', 'non offre', 'STARTTLS not offered');
$expect(fn () => (new SmtpMailer('127.0.0.1', 8139, 'casa@example.test', 'secret-pass', 'none', false, 2))->send($message()), 'connessione a 127.0.0.1:8139', '', 'nothing listening');
// a real client must refuse the self-signed certificate
$expect(fn () => (new SmtpMailer('127.0.0.1', 8133, 'casa@example.test', 'secret-pass', 'ssl', true, 3))->send($message()), 'connessione a 127.0.0.1:8133', '', 'self-signed certificate with verification on');

foreach ($servers as $server) {
    proc_terminate($server);
}
echo $failures ? "\n$failures problem(s)\n" : "All SMTP checks passed\n";
exit($failures ? 1 : 0);
