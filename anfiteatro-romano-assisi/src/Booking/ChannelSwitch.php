<?php
declare(strict_types=1);

namespace App\Booking;

use App\Storage\JsonStore;

/**
 * TEST FEATURE, agency only: disconnect the site from the channels' calendars and reconnect it.
 *
 * Disconnected: nothing is read from Booking.com or Airbnb, the nights read before are dropped, the
 * links stay saved. Direct bookings and manual blocks are never touched, and the site's own
 * calendar links keep answering.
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
        (new ExternalCalendars($this->store))->dropNights();
    }

    /**
     * @param list<string> $units
     * @return list<string> what went wrong while reading the calendars again, one line per channel
     */
    public function reconnect(ExternalCalendars $channels, array $units, string $by): array
    {
        $this->store->update(self::STORE, static fn (): array => ['connected' => true, 'at' => time(), 'by' => $by]);
        $errors = [];
        foreach ($units as $unit) {
            $channels->refresh($unit, true);
            foreach ($channels->all($unit) as $channel => $state) {
                if ($state['url'] !== null && $state['error'] !== null) {
                    $errors[] = ExternalCalendars::name($channel) . ': ' . $state['error'];
                }
            }
        }
        return $errors;
    }
}
