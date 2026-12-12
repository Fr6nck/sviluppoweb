<?php
declare(strict_types=1);

namespace App\Mail;

use App\App;
use App\Support\Env;

/**
 * Where mail leaves from: who receives the requests, which transport is configured, and one send()
 * that never throws. A guest who has just sent a request must see "request received" even when
 * the mail server is down: the request is already saved and visible in the admin.
 */
final class Outbox
{
    public const MAX_RECIPIENTS = 5;

    public function __construct(private readonly App $app)
    {
    }

    public function transport(): string
    {
        $transport = strtolower(Env::get('MAIL_TRANSPORT', 'log'));
        return in_array($transport, ['log', 'mail', 'smtp'], true) ? $transport : 'log';
    }

    /** @return list<string> the addresses chosen in the admin, or MAIL_TO_ADDRESS when none is set */
    public function recipients(): array
    {
        $saved = $this->savedRecipients();
        if ($saved) {
            return $saved;
        }
        $fallback = array_map('trim', explode(',', Env::get('MAIL_TO_ADDRESS')));
        return array_slice(array_values(array_filter($fallback, static fn (string $a): bool => (bool) filter_var($a, FILTER_VALIDATE_EMAIL))), 0, self::MAX_RECIPIENTS);
    }

    /** @return list<string> */
    public function savedRecipients(): array
    {
        return $this->app->store()->read('mail')['recipients'] ?? [];
    }

    /** @param list<string> $addresses */
    public function saveRecipients(array $addresses): void
    {
        $this->app->store()->update('mail', static fn (array $m): array => ['recipients' => array_values($addresses)] + $m);
    }

    public function fromAddress(): string
    {
        $from = Env::get('MAIL_FROM_ADDRESS');
        if ($from === '' && filter_var(Env::get('MAIL_SMTP_USER'), FILTER_VALIDATE_EMAIL)) {
            $from = Env::get('MAIL_SMTP_USER');
        }
        // Only the development transport may fall back to a placeholder: real mail needs a real sender.
        return $from !== '' ? $from : ($this->transport() === 'log' ? 'sito@localhost' : '');
    }

    public function fromName(): string
    {
        return Env::get('MAIL_FROM_NAME') ?: (string) $this->app->setting('name');
    }

    /** How mail is sent, for the admin page. The password is never part of it. */
    public function summary(): array
    {
        $port = (int) Env::get('MAIL_SMTP_PORT', '587');
        return [
            'transport' => $this->transport(), 'host' => Env::get('MAIL_SMTP_HOST'), 'port' => $port,
            'encryption' => SmtpMailer::encryptionFor($port, Env::get('MAIL_SMTP_ENCRYPTION')),
            'user' => Env::get('MAIL_SMTP_USER'), 'from' => $this->fromAddress(), 'fromName' => $this->fromName(),
            'hasPassword' => Env::get('MAIL_SMTP_PASSWORD') !== '',
        ];
    }

    /** Problems visible before even trying to send. @return list<string> */
    public function warnings(): array
    {
        $s = $this->summary();
        $out = [];
        if (!$this->recipients()) {
            $out[] = 'Nessun indirizzo riceve le richieste: aggiungine almeno uno qui sotto.';
        }
        if ($s['transport'] === 'log') {
            $out[] = 'Modalità di sviluppo («log»): i messaggi vengono salvati sul server in storage/mail e non partono davvero. Prima di aprire il sito imposta MAIL_TRANSPORT=smtp.';
            return $out;
        }
        if ($s['from'] === '') {
            $out[] = 'Manca l’indirizzo del mittente (MAIL_FROM_ADDRESS): senza non parte nessun messaggio.';
        }
        if ($s['transport'] === 'mail') {
            $out[] = 'Invio con la funzione mail() del server: funziona su molti hosting, ma i messaggi finiscono più spesso nello spam e in caso di errore non c’è spiegazione. SMTP è la scelta consigliata.';
            return $out;
        }
        if ($s['host'] === '') {
            $out[] = 'Manca il server SMTP (MAIL_SMTP_HOST).';
        }
        if ($s['user'] === '' && !$s['hasPassword']) {
            $out[] = 'Nome utente e password SMTP sono vuoti: quasi tutti i server rifiutano l’invio senza accesso.';
        } elseif (!$s['hasPassword']) {
            $out[] = 'Manca la password SMTP (MAIL_SMTP_PASSWORD).';
        }
        if ($s['user'] !== '' && $s['from'] !== '' && strcasecmp($s['user'], $s['from']) !== 0) {
            $out[] = 'Il mittente (' . $s['from'] . ') è diverso dalla casella con cui si accede (' . $s['user'] . '): molti server rifiutano il messaggio o lo segnano come spam.';
        }
        if ($s['encryption'] === 'none') {
            $out[] = 'Nessuna cifratura: password e messaggi viaggiano in chiaro. Usa la porta 465 o 587.';
        }
        return $out;
    }

    /**
     * Sends and returns null, or returns the reason it failed (also written to the PHP error log
     * and remembered for the admin page).
     */
    public function send(MailMessage $message): ?string
    {
        try {
            if (!$message->to) {
                throw new MailException('nessun destinatario configurato.');
            }
            if ($message->fromAddress === '') {
                throw new MailException('manca l’indirizzo del mittente (MAIL_FROM_ADDRESS).');
            }
            $this->mailer()->send($message);
            return null;
        } catch (MailException $e) {
            $error = $e->getMessage();
            error_log('Mail not sent [' . Mime::clean($message->subject) . ']: ' . $error);
            $this->app->store()->update('mail', static fn (array $m): array => ['last_error' => ['at' => date('c'), 'text' => $error]] + $m);
            return $error;
        }
    }

    /** @return array{at: string, text: string}|null */
    public function lastError(): ?array
    {
        return $this->app->store()->read('mail')['last_error'] ?? null;
    }

    private function mailer(): Mailer
    {
        $host = parse_url($this->app->baseUrl(), PHP_URL_HOST) ?: 'localhost';
        return match ($this->transport()) {
            'smtp' => Env::get('MAIL_SMTP_HOST') === ''
                ? throw new MailException('manca il server SMTP (MAIL_SMTP_HOST).')
                : new SmtpMailer(Env::get('MAIL_SMTP_HOST'), (int) Env::get('MAIL_SMTP_PORT', '587'), Env::get('MAIL_SMTP_USER'),
                    Env::get('MAIL_SMTP_PASSWORD'), Env::get('MAIL_SMTP_ENCRYPTION'),
                    // The fake server used by the tests has a self-signed certificate.
                    Env::get('APP_ENV') !== 'test'),
            'mail' => new NativeMailer($host),
            default => new LogMailer($this->app->storageDir() . '/mail', $host),
        };
    }
}
