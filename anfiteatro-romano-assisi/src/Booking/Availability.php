<?php
declare(strict_types=1);

namespace App\Booking;

use App\Storage\Inbox;

/**
 * The site calendar: three sources merged on the server.
 *   direct  — requests the owner has confirmed, bookings paid online, and payment pages opened in the
 *             last 35 minutes (a hold, so two people cannot pay for the same nights)
 *   channel — nights read from the channel's iCal link
 *   manual  — blocks set by the owner
 * A period [from, to) occupies the nights from "from" to the day before "to".
 * Nothing here is ever sent to the browser of a guest: the public pages only get "free" or "not free".
 */
final class Availability
{
    public const PRIORITY = ['direct', 'channel', 'manual'];

    public function __construct(
        private readonly Inbox $inbox,
        private readonly ExternalCalendars $channels,
        private readonly ManualBlocks $blocks,
        private readonly \App\Payment\Payments $payments,
    ) {
    }

    /** @return list<array{source: string, from: string, to: string, id?: string, label?: string, note?: string}> */
    public function periods(string $unit): array
    {
        $today = date('Y-m-d');
        $periods = [];
        foreach ($this->inbox->all() as $row) {
            if ($row['type'] === 'booking' && $this->payments->occupies($row) && ($row['unit'] ?? '') === $unit && $row['partenza'] > $today) {
                $periods[] = ['source' => 'direct', 'from' => $row['arrivo'], 'to' => $row['partenza'], 'id' => $row['id'],
                    'label' => trim($row['first_name'] . ' ' . $row['last_name']) . ' · ' . $row['ref'],
                    // A payment page still open: the nights are kept on the site, but it is not a booking yet.
                    'hold' => $row['status'] !== 'confirmed' && \App\Payment\Payments::state($row) === 'pending'];
            }
        }
        foreach ($this->channels->state($unit)['periods'] as [$from, $to]) {
            $periods[] = ['source' => 'channel', 'from' => $from, 'to' => $to];
        }
        foreach ($this->blocks->all() as $block) {
            if ($block['unit'] === $unit) {
                $periods[] = ['source' => 'manual', 'from' => $block['from'], 'to' => $block['to'], 'id' => $block['id'], 'note' => $block['note']];
            }
        }
        usort($periods, static fn (array $a, array $b): int => strcmp($a['from'], $b['from']));
        return $periods;
    }

    /** Two periods overlap when each starts before the other ends. */
    public function isFree(string $unit, string $from, string $to, ?string $exceptRequest = null): bool
    {
        foreach ($this->periods($unit) as $period) {
            if (($period['source'] !== 'direct' || $period['id'] !== $exceptRequest) && $period['from'] < $to && $from < $period['to']) {
                return false;
            }
        }
        return true;
    }

    /**
     * One status per night, priority direct > channel > manual, so a night closed twice is counted once.
     * @return array<string, string> Y-m-d → source
     */
    public function nights(string $unit, string $from, string $to): array
    {
        $nights = [];
        foreach (array_reverse(self::PRIORITY) as $source) {
            foreach ($this->periods($unit) as $period) {
                if ($period['source'] !== $source) {
                    continue;
                }
                $day = new \DateTimeImmutable(max($period['from'], $from));
                $end = min($period['to'], $to);
                while ($day->format('Y-m-d') < $end) {
                    $nights[$day->format('Y-m-d')] = $source;
                    $day = $day->modify('+1 day');
                }
            }
        }
        return $nights;
    }

    /**
     * How many nights of a manual block the channel also marks as occupied.
     * @return array{nights: int, covered: int}
     */
    public function channelOverlap(string $unit, array $block): array
    {
        $covered = 0;
        $total = 0;
        $day = new \DateTimeImmutable($block['from']);
        $channel = $this->channels->state($unit)['periods'];
        while ($day->format('Y-m-d') < $block['to']) {
            $date = $day->format('Y-m-d');
            $total++;
            foreach ($channel as [$from, $to]) {
                if ($date >= $from && $date < $to) {
                    $covered++;
                    break;
                }
            }
            $day = $day->modify('+1 day');
        }
        return ['nights' => $total, 'covered' => $covered];
    }
}
