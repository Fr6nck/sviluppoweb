<?php
declare(strict_types=1);

namespace App\Mail;

interface Mailer
{
    /** @throws MailException */
    public function send(MailMessage $message): void;
}
