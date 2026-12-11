<?php
declare(strict_types=1);

namespace App\Storage;

/**
 * What the admin changes is stored as differences only (dot path → value) and layered on the
 * files in content/. Uploading a new release never erases the owner's edits, and writing a
 * field back to its original value simply removes the override.
 */
final class ContentOverrides
{
    public const ARCHIVE = 'overrides';

    public function __construct(private readonly JsonStore $store)
    {
    }

    public function all(): array
    {
        return $this->store->read(self::ARCHIVE);
    }

    public function apply(string $key, array $base): array
    {
        foreach ($this->all()[$key] ?? [] as $path => $value) {
            self::set($base, (string) $path, $value);
        }
        return $base;
    }

    /** @param array<string, mixed> $values path → new value */
    public function save(string $key, array $values, array $base): void
    {
        $this->store->update(self::ARCHIVE, static function (array $all) use ($key, $values, $base): array {
            foreach ($values as $path => $value) {
                if ($value === self::get($base, (string) $path)) {
                    unset($all[$key][$path]);
                } else {
                    $all[$key][$path] = $value;
                }
            }
            if (empty($all[$key])) {
                unset($all[$key]);
            }
            return $all;
        }, true);
    }

    /** Replace or remove (null) a whole list, e.g. the FAQ. */
    public function replace(string $key, ?array $value): void
    {
        $this->store->update(self::ARCHIVE, static function (array $all) use ($key, $value): array {
            if ($value === null) {
                unset($all[$key]);
            } else {
                $all[$key] = $value;
            }
            return $all;
        }, true);
    }

    public function restore(string $versionId): bool
    {
        $version = $this->store->version(self::ARCHIVE, $versionId);
        if ($version === null) {
            return false;
        }
        // A restore is itself a new version, so it can be undone too.
        $this->store->update(self::ARCHIVE, static fn (): array => $version, true);
        return true;
    }

    public static function get(array $data, string $path): mixed
    {
        foreach (explode('.', $path) as $key) {
            if (!is_array($data) || !array_key_exists($key, $data)) {
                return null;
            }
            $data = $data[$key];
        }
        return $data;
    }

    public static function set(array &$data, string $path, mixed $value): void
    {
        $ref = &$data;
        foreach (explode('.', $path) as $key) {
            if (!is_array($ref)) {
                $ref = [];
            }
            $ref = &$ref[$key];
        }
        $ref = $value;
    }
}
