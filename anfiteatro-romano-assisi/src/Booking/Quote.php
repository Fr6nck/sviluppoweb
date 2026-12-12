<?php
declare(strict_types=1);

namespace App\Booking;

use App\App;

/**
 * The price of a stay, always computed on the server from the unit's rate for that number of
 * guests. No rate for that many guests = no price: the booking then stays a request the host
 * answers by hand. Amounts are integer cents, so no rounding surprises.
 */
final class Quote
{
    private function __construct(
        public readonly int $rateCents,
        public readonly int $nights,
        public readonly int $totalCents,
        public readonly string $currency,
        public readonly ?int $taxMaxCents,
    ) {
    }

    public static function for(App $app, array $unit, SearchCriteria $criteria): ?self
    {
        $rate = $unit['rates'][$criteria->guests] ?? null;
        if (!is_numeric($rate) || (float) $rate <= 0) {
            return null;
        }
        $rateCents = (int) round((float) $rate * 100);
        $nights = $criteria->nights();
        // Local tax: ages are not asked, so the figure is the most it can be (everyone pays).
        $tax = $app->setting('stay.tourist_tax.amount');
        $taxed = min($nights, (int) ($app->setting('stay.tourist_tax.max_nights') ?? $nights));
        return new self($rateCents, $nights, $rateCents * $nights, 'EUR',
            is_numeric($tax) ? (int) round((float) $tax * 100) * $criteria->guests * $taxed : null);
    }
}
