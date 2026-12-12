<?php
declare(strict_types=1);

namespace App\Mail;

/**
 * SMTP without libraries: EHLO, STARTTLS (587) or implicit TLS (465), AUTH LOGIN, dot-stuffing.
 * When something fails the exception says at which step and quotes the server's reply, because
 * "the e-mail does not arrive" is impossible to fix without it. The password is never quoted.
 */
final class SmtpMailer implements Mailer
{
    /** @var resource|null */
    private $socket = null;

    /**
     * @param string $encryption 'ssl' (implicit TLS), 'tls' (STARTTLS), 'none', or '' to choose from the port
     * @param bool $verifyCertificate off only in tests, where the fake server has a self-signed certificate
     */
    public function __construct(
        private readonly string $host,
        private readonly int $port,
        private readonly string $user,
        private readonly string $password,
        private readonly string $encryption = '',
        private readonly bool $verifyCertificate = true,
        private readonly int $timeout = 12,
    ) {
    }

    public static function encryptionFor(int $port, string $wanted): string
    {
        $wanted = strtolower(trim($wanted));
        if (in_array($wanted, ['ssl', 'tls', 'none'], true)) {
            return $wanted;
        }
        return match ($port) { 465 => 'ssl', 587 => 'tls', default => 'none' };
    }

    public function send(MailMessage $message): void
    {
        $encryption = self::encryptionFor($this->port, $this->encryption);
        $helo = preg_replace('/[^a-z0-9.-]/i', '', (string) (parse_url('//' . substr(strrchr($message->fromAddress, '@') ?: '@localhost', 1), PHP_URL_HOST) ?: 'localhost'));
        try {
            $this->connect($encryption);
            $this->expect('saluto del server', [220]);
            $ehlo = $this->command("EHLO $helo", 'EHLO', [250]);
            if ($encryption === 'tls') {
                if (!preg_match('/STARTTLS/i', $ehlo)) {
                    throw new MailException("STARTTLS: il server {$this->host}:{$this->port} non offre la cifratura STARTTLS. Prova la porta 465.");
                }
                $this->command('STARTTLS', 'STARTTLS', [220]);
                if (@stream_socket_enable_crypto($this->socket, true, STREAM_CRYPTO_METHOD_TLS_CLIENT) !== true) {
                    throw new MailException('STARTTLS: la cifratura non è partita (certificato del server non valido o protocollo non supportato).');
                }
                $this->command("EHLO $helo", 'EHLO dopo STARTTLS', [250]);
            }
            // Shared hosting often gives only a password: the login is then the sender mailbox.
            $login = $this->user !== '' ? $this->user : ($this->password !== '' ? $message->fromAddress : '');
            if ($login !== '') {
                $this->command('AUTH LOGIN', 'AUTH LOGIN', [334]);
                $this->command(base64_encode($login), 'accesso (nome utente)', [334]);
                $this->command(base64_encode($this->password), 'accesso (password)', [235], '[password]');
            }
            $this->command('MAIL FROM:<' . Mime::clean($message->fromAddress) . '>', 'mittente (MAIL FROM)', [250]);
            foreach ($message->to as $to) {
                $this->command('RCPT TO:<' . Mime::clean($to) . '>', 'destinatario ' . Mime::clean($to) . ' (RCPT TO)', [250, 251]);
            }
            $this->command('DATA', 'DATA', [354]);
            // Dot-stuffing: a line starting with "." would otherwise end the message early.
            $raw = preg_replace('/^\./m', '..', Mime::raw($message, $helo));
            $this->write(rtrim((string) $raw, "\r\n") . "\r\n.\r\n");
            $this->expect('consegna del messaggio', [250]);
            $this->write("QUIT\r\n");
        } finally {
            if (is_resource($this->socket)) {
                fclose($this->socket);
            }
            $this->socket = null;
        }
    }

    private function connect(string $encryption): void
    {
        $context = stream_context_create(['ssl' => [
            'verify_peer' => $this->verifyCertificate, 'verify_peer_name' => $this->verifyCertificate,
            'allow_self_signed' => !$this->verifyCertificate, 'peer_name' => $this->host,
        ]]);
        $address = ($encryption === 'ssl' ? 'ssl://' : 'tcp://') . $this->host . ':' . $this->port;
        $socket = @stream_socket_client($address, $code, $error, $this->timeout, STREAM_CLIENT_CONNECT, $context);
        if (!is_resource($socket)) {
            $why = trim((string) $error) !== '' ? trim((string) $error) : 'nessuna risposta' . ($encryption === 'ssl' ? ' o cifratura rifiutata' : '');
            throw new MailException("connessione a {$this->host}:{$this->port}: $why");
        }
        stream_set_timeout($socket, $this->timeout);
        $this->socket = $socket;
    }

    private function command(string $line, string $step, array $ok, ?string $shown = null): string
    {
        $this->write($line . "\r\n");
        return $this->expect($step, $ok);
    }

    private function write(string $data): void
    {
        if (@fwrite($this->socket, $data) === false) {
            throw new MailException('il server ha chiuso la connessione.');
        }
    }

    /** Reads one reply (possibly on several lines: "250-…" continues, "250 …" ends). */
    private function expect(string $step, array $ok): string
    {
        $reply = '';
        while (($line = fgets($this->socket, 2048)) !== false) {
            $reply .= $line;
            if (strlen($line) < 4 || $line[3] !== '-') {
                break;
            }
        }
        $reply = trim($reply);
        if ($reply === '') {
            throw new MailException("$step: nessuna risposta dal server (tempo scaduto).");
        }
        if (!in_array((int) substr($reply, 0, 3), $ok, true)) {
            throw new MailException("$step: il server ha risposto «" . preg_replace('/\s+/', ' ', mb_substr($reply, 0, 300)) . '»');
        }
        return $reply;
    }
}
