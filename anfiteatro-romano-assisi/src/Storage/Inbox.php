<?php
declare(strict_types=1);

namespace App\Storage;

/** Booking requests and contact messages, kept as long as the privacy page says. */
final class Inbox
{
    public const RETENTION = '-24 months';
    public const STATUSES = ['new', 'read', 'confirmed', 'refused', 'archived'];

    public function __construct(private readonly JsonStore $store)
    {
    }

    /** @return array<string, mixed> the entry as saved, with its id */
    public function add(array $entry): array
    {
        $row = ['id' => bin2hex(random_bytes(8)), 'status' => 'new', 'created' => date('c')] + $entry;
        $this->change(static function (array $inbox) use ($row): array {
            $inbox[] = $row;
            return $inbox;
        });
        return $row;
    }

    /** Adds facts to an entry (for example when the confirmation e-mail went out). */
    public function mark(string $id, array $fields): void
    {
        $this->change(static function (array $inbox) use ($id, $fields): array {
            foreach ($inbox as &$row) {
                if ($row['id'] === $id) {
                    $row = $fields + $row;
                }
            }
            return $inbox;
        });
    }

    /** @return list<array<string, mixed>> newest first */
    public function all(): array
    {
        $rows = $this->store->read('inbox');
        usort($rows, static fn (array $a, array $b): int => strcmp($b['created'], $a['created']));
        return $rows;
    }

    public function find(string $id): ?array
    {
        foreach ($this->store->read('inbox') as $row) {
            if (hash_equals($row['id'], $id)) {
                return $row;
            }
        }
        return null;
    }

    public function setStatus(string $id, string $status): void
    {
        if (!in_array($status, self::STATUSES, true)) {
            return;
        }
        $this->change(static function (array $inbox) use ($id, $status): array {
            foreach ($inbox as &$row) {
                if ($row['id'] === $id) {
                    $row['status'] = $status;
                }
            }
            return $inbox;
        });
    }

    /**
     * Changes one entry while the archive is locked, so two requests arriving together (the guest
     * coming back from the payment page and the provider's notice) cannot both make the same change.
     * @param callable(array): array $change
     * @return array<string, mixed>|null the entry after the change
     */
    public function edit(string $id, callable $change): ?array
    {
        $result = null;
        $this->change(static function (array $inbox) use ($id, $change, &$result): array {
            foreach ($inbox as &$row) {
                if ($row['id'] === $id) {
                    $row = $result = $change($row);
                }
            }
            return $inbox;
        });
        return $result;
    }

    public function delete(string $id): void
    {
        $this->change(static fn (array $inbox): array => array_filter($inbox, static fn (array $row): bool => $row['id'] !== $id));
    }

    private function change(callable $fn): void
    {
        $limit = (new \DateTimeImmutable(self::RETENTION))->format('c');
        $this->store->update('inbox', static function (array $inbox) use ($fn, $limit): array {
            // Retention is applied on every write: no cron needed on shared hosting.
            $inbox = array_filter($inbox, static fn (array $row): bool => ($row['created'] ?? '') >= $limit);
            return array_values($fn($inbox));
        });
    }
}
