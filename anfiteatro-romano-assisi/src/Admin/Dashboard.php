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
