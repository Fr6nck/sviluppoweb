<?php
declare(strict_types=1);

namespace App\I18n;

final class Translator
{
    /** @var array<string, mixed> */
    private array $strings;
    /** @var array<string, mixed> */
    private array $fallback;

    public function __construct(string $dir, string $locale, string $fallbackLocale)
    {
        $this->strings = require "$dir/$locale.php";
        $this->fallback = $locale === $fallbackLocale ? $this->strings : require "$dir/$fallbackLocale.php";
    }

    public function raw(string $key): mixed
    {
        return $this->dig($this->strings, $key) ?? $this->dig($this->fallback, $key);
    }

    public function get(string $key, array $replace = [], ?int $count = null): string
    {
        $value = $this->raw($key);
        if (is_array($value)) {
            $value = $value[$count === 1 ? 0 : 1] ?? $value[0] ?? $key;
        }
        // A missing key shows itself: easier to spot than an empty space.
        return strtr((string) ($value ?? $key), $replace + ($count !== null ? [':n' => (string) $count] : []));
    }

    private function dig(array $source, string $key): mixed
    {
        foreach (explode('.', $key) as $part) {
            if (!is_array($source) || !array_key_exists($part, $source)) {
                return null;
            }
            $source = $source[$part];
        }
        return $source;
    }
}
