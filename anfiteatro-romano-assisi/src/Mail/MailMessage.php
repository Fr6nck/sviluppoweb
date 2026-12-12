<?php
declare(strict_types=1);

namespace App\Mail;

/** One e-mail, before it is encoded. Addresses are plain strings; names go in separate fields. */
final class MailMessage
{
    /**
     * @param list<string> $to
     * @param list<array{name: string, type: string, data: string}> $attachments
     */
    public function __construct(
        public string $fromAddress,
        public string $fromName,
        public array $to,
        public string $subject,
        public string $text,
        public string $html = '',
        public ?string $replyTo = null,
        public array $attachments = [],
    ) {
    }
}
