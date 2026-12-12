<?php
declare(strict_types=1);

namespace App\Mail;

/** PHP mail(): works on many shared hosts, but says little when it fails. SMTP is the recommended transport. */
final class NativeMailer implements Mailer
{
    public function __construct(private readonly string $host)
    {
    }

    public function send(MailMessage $message): void
    {
        $built = Mime::build($message, $this->host);
        $headers = $built['headers'];
        $to = $headers['To'];
        $subject = $headers['Subject'];
        unset($headers['To'], $headers['Subject']); // mail() writes these two itself
        $lines = [];
        foreach ($headers as $name => $value) {
            $lines[] = "$name: $value";
        }
        // -f sets the envelope sender, so bounces come back and SPF can pass.
        $ok = @mail($to, $subject, $built['body'], implode("\r\n", $lines), '-f' . escapeshellarg(Mime::clean($message->fromAddress)));
        if (!$ok) {
            throw new MailException('La funzione mail() del server ha rifiutato il messaggio' . (($e = error_get_last()) ? ': ' . $e['message'] : '.'));
        }
    }
}
