<?php
declare(strict_types=1);

namespace App\Support;

/** Minimal .env reader. Hosting environment variables win over the file. */
final class Env
{
    /** @var array<string, string> */
    private static array $values = [];

    public static function load(string $file): void
    {
        self::$values = [];
        if (!is_file($file)) {
            return;
        }
        foreach (file($file, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: [] as $line) {
            $line = trim($line);
            if ($line === '' || $line[0] === '#' || !str_contains($line, '=')) {
                continue;
            }
            [$key, $value] = explode('=', $line, 2);
            self::$values[trim($key)] = trim(trim($value), "\"'");
        }
    }

    public static function get(string $key, string $default = ''): string
    {
        $host = getenv($key);
        if ($host !== false && $host !== '') {
            return $host;
        }
        return self::$values[$key] ?? $default;
    }
}
