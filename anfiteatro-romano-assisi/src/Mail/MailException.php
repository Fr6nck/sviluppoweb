<?php
declare(strict_types=1);

namespace App\Mail;

/** A failed send: the message says where it stopped and quotes the server's reply. Never the password. */
final class MailException extends \RuntimeException
{
}
