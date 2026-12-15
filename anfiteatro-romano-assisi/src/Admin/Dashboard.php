<?php
declare(strict_types=1);

namespace App\Admin;

/** Numbers for the dashboard, computed from the real inbox only. */
final class Dashboard
{
    /** @param list<array<string, mixed>> $inbox */
    public function __construct(private readonly array $inbox)
    {
    }

    public function newCount(): int
    {
        return count(array_filter($this->inbox, static fn (array $row): bool => $row['status'] === 'new'));
    }

    /** @return array{now: int, before: int} received in the last 30 days and in the 30 before */
    public function received(string $type): array
    {
        $a = date('c', strtotime('-30 days'));
        $b = date('c', strtotime('-60 days'));
        $now = $before = 0;
        foreach ($this->inbox as $row) {
            if ($row['type'] === $type) {
                $now += $row['created'] >= $a ? 1 : 0;
                $before += $row['created'] < $a && $row['created'] >= $b ? 1 : 0;
            }
        }
        return ['now' => $now, 'before' => $before];
    }

    /** Requests still alive (not refused, not archived) arriving in the next 30 days. */
    public function arrivals(): array
    {
        $from = date('Y-m-d');
        $to = date('Y-m-d', strtotime('+30 days'));
        $rows = array_filter($this->inbox, static fn (array $row): bool => $row['type'] === 'booking'
            && !in_array($row['status'], ['refused', 'archived'], true) && $row['arrivo'] >= $from && $row['arrivo'] <= $to);
        usort($rows, static fn (array $a, array $b): int => strcmp($a['arrivo'], $b['arrivo']));
        return $rows;
    }

    /**
     * The next 30 days, one cell each, from the requests received on the site only (not other channels):
     * 'confirmed', 'requested' or '' for a night, and whether someone arrives that day.
     * @return list<array{date: string, day: int, weekday: int, state: string, arrival: bool}>
     */
    public function strip(): array
    {
        $today = new \DateTimeImmutable('today');
        $cells = [];
        for ($i = 0; $i < 30; $i++) {
            $day = $today->modify("+$i days");
            $cells[$day->format('Y-m-d')] = ['date' => $day->format('Y-m-d'), 'day' => (int) $day->format('j'), 'weekday' => (int) $day->format('w'), 'state' => '', 'arrival' => false];
        }
        foreach ($this->inbox as $row) {
            if ($row['type'] !== 'booking' || in_array($row['status'], ['refused', 'archived'], true)) {
                continue;
            }
            $state = $row['status'] === 'confirmed' ? 'confirmed' : 'requested';
            for ($night = new \DateTimeImmutable($row['arrivo']), $end = new \DateTimeImmutable($row['partenza']); $night < $end; $night = $night->modify('+1 day')) {
                $key = $night->format('Y-m-d');
                if (isset($cells[$key]) && $cells[$key]['state'] !== 'confirmed') {
                    $cells[$key]['state'] = $state; // a confirmed stay wins over a request for the same night
                }
            }
            if (isset($cells[$row['arrivo']])) {
                $cells[$row['arrivo']]['arrival'] = true;
            }
        }
        return array_values($cells);
    }

    /**
     * Stays for the 30-day timeline: where each bar starts (day 0 = today), how many nights of it fall in the
     * window, and a lane so that two requests for the same nights are drawn one under the other, not on top.
     * @return list<array<string, mixed>>
     */
    public function stays(): array
    {
        $today = new \DateTimeImmutable('today');
        $rows = array_filter($this->inbox, static fn (array $row): bool => $row['type'] === 'booking' && !in_array($row['status'], ['refused', 'archived'], true));
        usort($rows, static fn (array $a, array $b): int => strcmp($a['arrivo'], $b['arrivo']));
        $bars = [];
        $laneEnds = [];
        foreach ($rows as $row) {
            $start = (int) $today->diff(new \DateTimeImmutable($row['arrivo']))->format('%r%a');
            $end = (int) $today->diff(new \DateTimeImmutable($row['partenza']))->format('%r%a');
            if ($end <= 0 || $start >= 30) {
                continue;
            }
            $from = max(0, $start);
            $to = min(30, $end);
            $lane = 0;
            while (isset($laneEnds[$lane]) && $laneEnds[$lane] > $from) {
                $lane++;
            }
            $laneEnds[$lane] = $to;
            $bars[] = ['id' => $row['id'], 'name' => trim($row['first_name'] . ' ' . $row['last_name']), 'status' => $row['status'],
                'from' => $from, 'span' => $to - $from, 'lane' => $lane, 'arrives' => $start >= 0, 'arrivo' => $row['arrivo'], 'partenza' => $row['partenza'], 'ospiti' => (int) $row['ospiti']];
        }
        return $bars;
    }

    public function nightsNext30(): int
    {
        $from = new \DateTimeImmutable('today');
        $to = $from->modify('+30 days');
        $nights = 0;
        foreach ($this->inbox as $row) {
            if ($row['type'] !== 'booking' || in_array($row['status'], ['refused', 'archived'], true)) {
                continue;
            }
            $start = max(new \DateTimeImmutable($row['arrivo']), $from);
            $end = min(new \DateTimeImmutable($row['partenza']), $to);
            $nights += $end > $start ? (int) $start->diff($end)->format('%a') : 0;
        }
        return $nights;
    }

    /**
     * Bars for the chart: last 7 days or last 6 months.
     * @return list<array{label: string, full: string, value: int}>
     */
    public function series(string $mode): array
    {
        $days = ['dom', 'lun', 'mar', 'mer', 'gio', 'ven', 'sab'];
        $months = ['gen', 'feb', 'mar', 'apr', 'mag', 'giu', 'lug', 'ago', 'set', 'ott', 'nov', 'dic'];
        $bars = [];
        if ($mode === 'mesi') {
            $first = new \DateTimeImmutable('first day of this month');
            for ($i = 5; $i >= 0; $i--) {
                $month = $first->modify("-$i months");
                $bars[$month->format('Y-m')] = ['label' => $months[(int) $month->format('n') - 1], 'full' => $months[(int) $month->format('n') - 1] . ' ' . $month->format('Y'), 'value' => 0];
            }
            $key = static fn (string $created): string => substr($created, 0, 7);
        } else {
            for ($i = 6; $i >= 0; $i--) {
                $day = new \DateTimeImmutable("-$i days");
                $bars[$day->format('Y-m-d')] = ['label' => $days[(int) $day->format('w')], 'full' => $day->format('d/m'), 'value' => 0];
            }
            $key = static fn (string $created): string => substr($created, 0, 10);
        }
        foreach ($this->inbox as $row) {
            if (isset($bars[$key($row['created'])])) {
                $bars[$key($row['created'])]['value']++;
            }
        }
        return array_values($bars);
    }
}
