<?php
declare(strict_types=1);

namespace App\Payment;

use App\App;
use App\Support\Env;

/**
 * Online payment as a small state machine kept inside each booking:
 *   pending → paid     the provider confirms the expected amount
 *   pending → check    money arrived but something does not add up (amount, or nights taken meanwhile)
 * The return page and the webhook only say *which* booking to look at; the state always comes from
 * the provider's API, and the change to "paid" happens under the archive lock so it happens once.
 */
final class Payments
{
    public const MAX_PAGES = 5;          // payment pages per booking
    public const MAX_PER_HOUR = 6;       // payment pages per connection
    public const HOLD_MINUTES = 35;      // an open payment page keeps the nights for this long
    public const LABELS = ['pending' => 'In attesa di pagamento', 'abandoned' => 'Pagamento non completato', 'paid' => 'Pagata online', 'check' => 'Pagamento da verificare'];

    private ?HostedCheckout $checkout = null;

    public function __construct(private readonly App $app)
    {
    }

    /** 'test' unless PAYMENT_MODE says live: a wrong value can never take real money by mistake. */
    public function mode(): string
    {
        return strtolower(Env::get('PAYMENT_MODE', 'test')) === 'live' ? 'live' : 'test';
    }

    public function enabled(): bool
    {
        return strtolower(Env::get('PAYMENT_PROVIDER')) === 'sumup' && $this->key() !== '' && $this->merchant() !== '';
    }

    /** Problems in the configuration, for the admin. @return list<string> */
    public function problems(): array
    {
        $provider = strtolower(Env::get('PAYMENT_PROVIDER'));
        if ($provider === '') {
            return [];
        }
        if ($provider !== 'sumup') {
            return ["Fornitore di pagamento sconosciuto ($provider): il sito resta in modalità richiesta."];
        }
        $prefix = $this->mode() === 'test' ? 'SUMUP_TEST_' : 'SUMUP_';
        return $this->enabled() ? [] : ["Pagamento online spento: mancano {$prefix}API_KEY o {$prefix}MERCHANT_CODE nel file .env."];
    }

    public function providerName(): string
    {
        return $this->checkout()->name();
    }

    // ---------- what a booking with a payment means for the rest of the site ----------

    /** pending | abandoned | paid | check, or null for a booking without online payment. */
    public static function state(array $row): ?string
    {
        $payment = $row['payment'] ?? null;
        if ($payment === null) {
            return null;
        }
        if ($payment['status'] !== 'pending') {
            return $payment['status'];
        }
        $last = end($payment['attempts']) ?: null;
        return $last !== null && strtotime($last['at']) > time() - self::HOLD_MINUTES * 60 ? 'pending' : 'abandoned';
    }

    /** Test bookings stop existing for calendar and numbers once the site takes real payments. */
    public function ghost(array $row): bool
    {
        return ($row['payment']['mode'] ?? null) === 'test' && $this->mode() === 'live';
    }

    /** Does this booking keep its nights? Paid, to check, confirmed by hand, or a payment page still open. */
    public function occupies(array $row): bool
    {
        if ($row['type'] !== 'booking' || $this->ghost($row) || in_array($row['status'], ['refused', 'archived'], true)) {
            return false;
        }
        return $row['status'] === 'confirmed' || in_array(self::state($row), ['paid', 'check', 'pending'], true);
    }

    /** Counts as a request for the owner (dashboard, "new" badge)? Unfinished payments and ghosts do not. */
    public function counts(array $row): bool
    {
        return !$this->ghost($row) && !in_array(self::state($row), ['pending', 'abandoned'], true);
    }

    // ---------- guest side ----------

    /** Makes the guest's payment and result links impossible to guess from the reference alone. */
    public function code(string $ref): string
    {
        return substr(hash_hmac('sha256', $ref, $this->app->secret('pay')), 0, 24);
    }

    /** The payment block saved with a new booking. */
    public function block(int $cents, string $currency): array
    {
        return ['provider' => 'sumup', 'mode' => $this->mode(), 'expected' => $cents, 'currency' => $currency, 'status' => 'pending', 'attempts' => []];
    }

    /**
     * Opens a payment page for a pending booking.
     * @return string|null null when the page exists, otherwise why not: limit | hourly | provider
     */
    public function open(array $row, string $ip): ?string
    {
        if (count($row['payment']['attempts']) >= self::MAX_PAGES) {
            return 'limit';
        }
        if (!$this->allow($ip)) {
            return 'hourly';
        }
        $n = count($row['payment']['attempts']) + 1;
        $lang = in_array($row['lang'], $this->app->locales(), true) ? $row['lang'] : $this->app->defaultLocale();
        $base = $this->app->baseUrl() . $this->app->basePath;
        try {
            $page = $this->checkout()->create(
                $row['ref'] . '-' . $n, // the provider wants a new reference for each page
                $row['payment']['expected'], $row['payment']['currency'],
                $this->app->setting('name') . ' · ' . $row['ref'],
                $base . '/' . $lang . '/' . $this->app->routes()->slug('book', $lang) . '?' . http_build_query(['passo' => 'esito', 'rif' => $row['ref'], 'k' => $this->code($row['ref'])]),
                $base . '/pagamenti/sumup',
            );
        } catch (PaymentException $e) {
            error_log('Payment page not created [' . $row['ref'] . ']: ' . $e->getMessage());
            return 'provider';
        }
        $this->app->inbox()->edit($row['id'], static function (array $r) use ($page): array {
            $r['payment']['attempts'][] = $page + ['at' => date('c')];
            return $r;
        });
        return null;
    }

    /**
     * Asks the provider about every payment page of a booking and settles it.
     * @return array{row: array, changed: bool, error: ?string} changed = this call made it paid / to check
     */
    public function settle(array $row): array
    {
        if (($row['payment']['status'] ?? null) !== 'pending') {
            return ['row' => $row, 'changed' => false, 'error' => null];
        }
        $paid = null;
        $error = null;
        foreach (array_reverse($row['payment']['attempts']) as $attempt) {
            try {
                $status = $this->checkout()->status($attempt['id']);
            } catch (PaymentException $e) {
                error_log('Payment not checked [' . $row['ref'] . ']: ' . $e->getMessage());
                $error = $e->getMessage();
                continue;
            }
            if ($status['status'] === 'paid') {
                $paid = $status + ['id' => $attempt['id']];
                break;
            }
        }
        if ($paid === null) {
            return ['row' => $row, 'changed' => false, 'error' => $error];
        }
        // Nights sold to someone else while this payment page sat open past its hold: the owner decides.
        $free = $this->app->availability()->isFree($row['unit'], $row['arrivo'], $row['partenza'], $row['id']);
        $changed = false;
        $row = $this->app->inbox()->edit($row['id'], static function (array $r) use ($paid, $free, &$changed): array {
            if ($r['payment']['status'] !== 'pending') {
                return $r; // someone else got here first: nothing to do, nothing to send
            }
            $changed = true;
            $amountOk = $paid['cents'] === $r['payment']['expected'] && $paid['currency'] === $r['payment']['currency'];
            $r['payment'] = ['status' => $amountOk && $free ? 'paid' : 'check', 'reason' => $amountOk ? ($free ? null : 'nights') : 'amount',
                'received' => $paid['cents'], 'received_currency' => $paid['currency'], 'paid_at' => date('c'), 'paid_with' => $paid['id']] + $r['payment'];
            return $r;
        }) ?? $row;
        if ($changed) {
            $this->notify($row);
        }
        return ['row' => $row, 'changed' => $changed, 'error' => null];
    }

    /** E-mails go out here and only here, once, because settle() changes the state once. */
    private function notify(array $row): void
    {
        $outbox = $this->app->outbox();
        $messages = $this->app->messages();
        $this->app->notifications()->announce($row['payment']['status'] === 'paid' ? 'paid' : 'check', $row);
        if ($row['payment']['status'] === 'paid') {
            $outbox->send($messages->bookingPaid($row));
            if ($outbox->send($messages->bookingConfirmed($row)) === null) {
                $this->app->inbox()->mark($row['id'], ['confirmation_sent' => date('c')]);
            }
        } else {
            // The guest hears nothing until a person has looked at it.
            $outbox->send($messages->paymentToCheck($row));
        }
    }

    public function findByPage(string $checkoutId): ?array
    {
        foreach ($this->app->inbox()->all() as $row) {
            foreach ($row['payment']['attempts'] ?? [] as $attempt) {
                if (hash_equals($attempt['id'], $checkoutId)) {
                    return $row;
                }
            }
        }
        return null;
    }

    public function findByRef(string $ref, string $code): ?array
    {
        if (!hash_equals($this->code($ref), $code)) {
            return null;
        }
        foreach ($this->app->inbox()->all() as $row) {
            if (($row['ref'] ?? '') === $ref && isset($row['payment'])) {
                return $row;
            }
        }
        return null;
    }

    /** At most MAX_PER_HOUR payment pages an hour per connection. The address is kept only as a hash that changes every day. */
    private function allow(string $ip): bool
    {
        $hash = hash_hmac('sha256', $ip . '|' . date('Y-m-d'), $this->app->secret('ip'));
        $allowed = false;
        $this->app->store()->update('paylimits', static function (array $list) use ($hash, &$allowed): array {
            $list = array_values(array_filter($list, static fn (array $e): bool => $e['t'] > time() - 3600));
            $allowed = count(array_filter($list, static fn (array $e): bool => $e['h'] === $hash)) < self::MAX_PER_HOUR;
            if ($allowed) {
                $list[] = ['h' => $hash, 't' => time()];
            }
            return $list;
        });
        return $allowed;
    }

    private function checkout(): HostedCheckout
    {
        // Only the tests may point the client at another address (their fake provider).
        $base = Env::get('APP_ENV') === 'test' && Env::get('SUMUP_API_BASE') !== '' ? Env::get('SUMUP_API_BASE') : 'https://api.sumup.com';
        return $this->checkout ??= new SumUpCheckout($this->key(), $this->merchant(), $base);
    }

    private function key(): string
    {
        return Env::get($this->mode() === 'test' ? 'SUMUP_TEST_API_KEY' : 'SUMUP_API_KEY');
    }

    private function merchant(): string
    {
        return Env::get($this->mode() === 'test' ? 'SUMUP_TEST_MERCHANT_CODE' : 'SUMUP_MERCHANT_CODE');
    }
}
