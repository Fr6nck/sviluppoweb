<?php
declare(strict_types=1);

namespace App\Payment;

/** The provider could not be reached or refused the call. The message is for the error log, not for guests. */
final class PaymentException extends \RuntimeException
{
}
