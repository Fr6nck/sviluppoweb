<?php
declare(strict_types=1);

namespace App\Mail;

/** Development transport: nothing leaves the server, each message becomes an .eml file in storage/mail. */
final class LogMailer implements Mailer
{
    public function __construct(private readonly string $dir, private readonly string $host)
    {
    }

    public function send(MailMessage $message): void
    {
        if (!is_dir($this->dir) && !@mkdir($this->dir, 0775, true) && !is_dir($this->dir)) {
            throw new MailException('Non riesco a creare la cartella ' . $this->dir);
        }
        $file = $this->dir . '/' . date('Ymd-His') . '-' . sprintf('%06d', (int) (fmod(microtime(true), 1) * 1e6)) . '-' . bin2hex(random_bytes(3)) . '.eml';
        if (@file_put_contents($file, Mime::raw($message, $this->host)) === false) {
            throw new MailException('Non riesco a scrivere in ' . $this->dir);
        }
    }
}
