<?php
declare(strict_types=1);

namespace App\Payment;

/**
 * A payment page hosted by a provider: the guest types the card there, never on this site.
 * SumUp is the first implementation; Viva Wallet or Stripe Checkout fit the same two calls.
 */
interface HostedCheckout
{
    public function name(): string;

    /**
     * @return array{id: string, url: string} the provider's id of the payment page and its address
     * @throws PaymentException
     */
    public function create(string $reference, int $cents, string $currency, string $description, string $returnUrl, string $webhookUrl): array;

    /**
     * The real state, asked to the provider (return pages and webhooks are never trusted).
     * @return array{status: 'paid'|'pending'|'failed', cents: int, currency: string}
     * @throws PaymentException
     */
    public function status(string $id): array;
}
