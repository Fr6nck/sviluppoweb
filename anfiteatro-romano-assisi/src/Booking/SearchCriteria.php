<?php
declare(strict_types=1);

namespace App\Booking;

/** Dates and guests of a stay. "From the 7th to the 10th" = the nights of the 7th, 8th and 9th. */
final class SearchCriteria
{
    public const MAX_NIGHTS = 30;

    private function __construct(
        public readonly \DateTimeImmutable $arrival,
        public readonly \DateTimeImmutable $departure,
        public readonly int $guests,
    ) {
    }

    /**
     * @return array{0: ?self, 1: list<string>} criteria (null when invalid) and error keys
     */
    public static function parse(string $arrival, string $departure, string $guests, int $minNights, ?int $maxGuests): array
    {
        $a = self::date($arrival);
        $d = self::date($departure);
        if ($a === null || $d === null) {
            return [null, ['dates_required']];
        }
        $errors = [];
        $nights = (int) $a->diff($d)->format('%r%a');
        if ($a < new \DateTimeImmutable('today')) {
            $errors[] = 'past';
        } elseif ($nights < 1) {
            $errors[] = 'order';
        } elseif ($nights < $minNights) {
            $errors[] = 'min_nights';
        } elseif ($nights > self::MAX_NIGHTS) {
            $errors[] = 'max_nights';
        }
        // The capacity is not confirmed yet: until then accept a generous range and let the host answer.
        $g = ctype_digit($guests) ? (int) $guests : 0;
        if ($g < 1 || $g > ($maxGuests ?? 8)) {
            $errors[] = 'guests';
        }
        return $errors ? [null, $errors] : [new self($a, $d, $g), []];
    }

    public function nights(): int
    {
        return (int) $this->arrival->diff($this->departure)->format('%a');
    }

    /** @return array{arrivo: string, partenza: string, ospiti: int} */
    public function query(): array
    {
        return ['arrivo' => $this->arrival->format('Y-m-d'), 'partenza' => $this->departure->format('Y-m-d'), 'ospiti' => $this->guests];
    }

    private static function date(string $value): ?\DateTimeImmutable
    {
        $date = \DateTimeImmutable::createFromFormat('!Y-m-d', $value);
        return $date !== false && $date->format('Y-m-d') === $value ? $date : null;
    }
}
