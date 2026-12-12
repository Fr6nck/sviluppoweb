<?php
declare(strict_types=1);

namespace App\Booking;

use App\Storage\JsonStore;

/**
 * TEST FEATURE, agency only: disconnect the site from the channels' calendars and reconnect it.
 *
 * Disconnected: nothing is read from Booking.com/Airbnb, the nights read before are dropped, the
 * links stay saved. Direct bookings and manual blocks are never touched, and the site's own
 * calendar link keeps answering.
 *
 * Isolated on purpose, so it can be deleted without touching the calendar: this file,
 * views/admin/channels.php, tests/gate.cjs (second half), and the lines marked "channel switch" in
 * App.php, ExternalCalendars.php, AdminController.php and views/admin/layout.php.
 */
final class ChannelSwitch
{
    public const STORE = 'channel-switch';

    public function __construct(private readonly JsonStore $store)
    {
    }

    /** @return array{connected: bool, at: ?int, by: ?string} */
    public function state(): array
    {
        return $this->store->read(self::STORE) + ['connected' => true, 'at' => null, 'by' => null];
    }

    public function connected(): bool
    {
        return $this->state()['connected'];
    }

    public function disconnect(string $by): void
    {
        $this->store->update(self::STORE, static fn (): array => ['connected' => false, 'at' => time(), 'by' => $by]);
        // The imported nights go at once; the links stay, ready for the reconnection.
        $this->store->update('channels', static function (array $all): array {
            foreach ($all as $unit => $state) {
                $all[$unit] = ['periods' => [], 'read_at' => null, 'checked_at' => null, 'error' => null] + $state;
            }
            return $all;
        });
    }

    /**
     * @param list<string> $units
     * @return array<string, string> unit → what went wrong while reading its calendar again
     */
    public function reconnect(ExternalCalendars $channels, array $units, string $by): array
    {
        $this->store->update(self::STORE, static fn (): array => ['connected' => true, 'at' => time(), 'by' => $by]);
        $errors = [];
        foreach ($units as $unit) {
            $channels->refresh($unit, true);
            $error = $channels->state($unit)['error'];
            if ($error !== null) {
                $errors[$unit] = $error;
            }
        }
        return $errors;
    }
}
