<?php
declare(strict_types=1);

namespace App\Storage;

/** Booking requests and contact messages, kept as long as the privacy page says. */
final class Inbox
{
    public const RETENTION = '-24 months';

    public function __construct(private readonly JsonStore $store)
    {
    }

    public function add(array $entry): void
    {
        $limit = (new \DateTimeImmutable(self::RETENTION))->format('c');
        $this->store->update('inbox', static function (array $inbox) use ($entry, $limit): array {
            // Retention is applied on every write: no cron needed on shared hosting.
            $inbox = array_values(array_filter($inbox, static fn (array $row): bool => ($row['created'] ?? '') >= $limit));
            $inbox[] = ['id' => bin2hex(random_bytes(8)), 'status' => 'new', 'created' => date('c')] + $entry;
            return $inbox;
        });
    }
}
