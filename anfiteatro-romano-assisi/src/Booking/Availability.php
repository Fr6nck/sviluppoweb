<?php
declare(strict_types=1);

namespace App\Booking;

use App\Storage\Inbox;

/**
 * The site calendar: three sources merged on the server.
 *   direct  — requests the owner has confirmed, bookings paid online, and payment pages opened in the
 *             last 35 minutes (a hold, so two people cannot pay for the same nights)
 *   channel — nights read from each channel's iCal link (Booking.com, Airbnb)
 *   manual  — blocks set by the owner
 * A period [from, to) occupies the nights from "from" to the day before "to".
 * Nothing here is ever sent to the browser of a guest: the public pages only get "free" or "not free".
 *
 * A channel's night is an "echo" when the site was sending that night to the channel before the channel
 * listed it (ExternalCalendars keeps both dates): the channel may only be repeating it. Echoes still close
 * the site (closing too much is the safe side), but they are never passed on to the other channel and never
 * named as a booking.
 */
final class Availability
{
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
        foreach ($this->channels->all($unit) as $channel => $state) {
            $split = [0 => [], 1 => []];
            foreach (ExternalCalendars::nights($state['periods']) as $night => $_) {
                // Nights read before these dates were kept count as the channel's own (seen "since always").
                $echo = isset($state['sent'][$night]) && $state['sent'][$night] <= ($state['seen'][$night] ?? 0);
                $split[(int) $echo][$night] = true;
            }
            foreach ($split as $echo => $nights) {
                foreach (self::ranges($nights) as [$from, $to]) {
                    $periods[] = ['source' => 'channel', 'channel' => $channel, 'echo' => (bool) $echo, 'from' => $from, 'to' => $to];
                }
            }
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
     * One status per night, so a night closed twice is counted once: direct, then a channel's own booking
     * (Booking.com before Airbnb), then a manual block, then a channel only repeating what the site sent it.
     * @return array<string, string> Y-m-d → direct, manual or the channel (booking, airbnb)
     */
    public function nights(string $unit, string $from, string $to): array
    {
        $rank = static function (array $p): int {
            if ($p['source'] === 'channel') {
                return $p['echo'] ? 0 : 2 + count(ExternalCalendars::CHANNELS) - (int) array_search($p['channel'], array_keys(ExternalCalendars::CHANNELS), true);
            }
            return $p['source'] === 'manual' ? 1 : 10;
        };
        $periods = $this->periods($unit);
        usort($periods, static fn (array $a, array $b): int => $rank($a) <=> $rank($b)); // the strongest is written last
        $nights = [];
        foreach ($periods as $period) {
            $day = new \DateTimeImmutable(max($period['from'], $from));
            $end = min($period['to'], $to);
            while ($day->format('Y-m-d') < $end) {
                $nights[$day->format('Y-m-d')] = $period['source'] === 'channel' ? $period['channel'] : $period['source'];
                $day = $day->modify('+1 day');
            }
        }
        return $nights;
    }

    /**
     * The calendar a channel imports from the site: direct bookings, manual blocks and the other channels' own
     * bookings, dates only. Never the channel's own nights, never echoes, never nights only held by a payment page.
     * @return list<array{id: string, from: string, to: string}>
     */
    public function feed(string $unit, string $channel): array
    {
        $events = [];
        foreach ($this->periods($unit) as $p) {
            if ($p['source'] === 'channel') {
                if ($p['channel'] !== $channel && !$p['echo']) {
                    $events[] = ['id' => $p['channel'] . '-' . str_replace('-', '', $p['from']) . '-' . str_replace('-', '', $p['to']), 'from' => $p['from'], 'to' => $p['to']];
                }
            } elseif (empty($p['hold'])) {
                $events[] = ['id' => $p['source'] . '-' . $p['id'], 'from' => $p['from'], 'to' => $p['to']];
            }
        }
        return $events;
    }

    /**
     * How many nights of a manual block a channel has really sold too (echoes of the block do not count).
     * @return array{nights: int, covered: int, channels: list<string>}
     */
    public function channelOverlap(string $unit, array $block): array
    {
        $own = array_filter($this->periods($unit), static fn (array $p): bool => $p['source'] === 'channel' && !$p['echo']);
        $covered = 0;
        $total = 0;
        $names = [];
        $day = new \DateTimeImmutable($block['from']);
        while ($day->format('Y-m-d') < $block['to']) {
            $date = $day->format('Y-m-d');
            $total++;
            foreach ($own as $p) {
                if ($date >= $p['from'] && $date < $p['to']) {
                    $covered++;
                    $names[$p['channel']] = ExternalCalendars::name($p['channel']);
                    break;
                }
            }
            $day = $day->modify('+1 day');
        }
        return ['nights' => $total, 'covered' => $covered, 'channels' => array_values($names)];
    }

    /** @param array<string, true> $nights @return list<array{0: string, 1: string}> back to periods [first night, departure) */
    private static function ranges(array $nights): array
    {
        ksort($nights);
        $ranges = [];
        foreach (array_keys($nights) as $night) {
            $next = (new \DateTimeImmutable($night))->modify('+1 day')->format('Y-m-d');
            if ($ranges && $ranges[count($ranges) - 1][1] === $night) {
                $ranges[count($ranges) - 1][1] = $next;
            } else {
                $ranges[] = [$night, $next];
            }
        }
        return $ranges;
    }
}
