<?php
declare(strict_types=1);

namespace App\Booking;

use App\Storage\JsonStore;

/** Nights closed by hand by the owner (phone bookings, maintenance…). */
final class ManualBlocks
{
    public const MAX_NIGHTS = 366;

    public function __construct(private readonly JsonStore $store)
    {
    }

    /** @return list<array{id: string, unit: string, from: string, to: string, note: string}> */
    public function all(): array
    {
        $today = date('Y-m-d');
        $blocks = array_values(array_filter($this->store->read('blocks'), static fn (array $b): bool => $b['to'] > $today));
        usort($blocks, static fn (array $a, array $b): int => strcmp($a['from'], $b['from']));
        return $blocks;
    }

    /** @return ?string problem in plain language, or null when the block was saved */
    public function add(string $unit, string $from, string $to, string $note): ?string
    {
        $a = \DateTimeImmutable::createFromFormat('!Y-m-d', $from);
        $b = \DateTimeImmutable::createFromFormat('!Y-m-d', $to);
        if (!$a || !$b) {
            return 'Scegli il primo giorno bloccato e il giorno di partenza.';
        }
        if ($b <= $a) {
            return 'Il giorno di partenza deve essere dopo il primo giorno bloccato.';
        }
        if ($b <= new \DateTimeImmutable('today')) {
            return 'Queste date sono già passate.';
        }
        if ((int) $a->diff($b)->format('%a') > self::MAX_NIGHTS) {
            return 'Si possono bloccare al massimo ' . self::MAX_NIGHTS . ' notti alla volta.';
        }
        $today = date('Y-m-d');
        $this->store->update('blocks', static function (array $blocks) use ($unit, $from, $to, $note, $today): array {
            // Past blocks are cleaned on every write.
            $blocks = array_values(array_filter($blocks, static fn (array $b): bool => $b['to'] > $today));
            $blocks[] = ['id' => bin2hex(random_bytes(6)), 'unit' => $unit, 'from' => $from, 'to' => $to, 'note' => $note, 'created' => date('c')];
            return $blocks;
        });
        return null;
    }

    public function remove(string $id): void
    {
        $this->store->update('blocks', static fn (array $blocks): array => array_values(array_filter($blocks, static fn (array $b): bool => $b['id'] !== $id)));
    }
}
