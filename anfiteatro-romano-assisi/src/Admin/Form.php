<?php
declare(strict_types=1);

namespace App\Admin;

/** Reads the posted fields of a schema and reports problems in plain language. */
final class Form
{
    /**
     * @param list<array<string, mixed>> $sections
     * @param list<string> $locales
     * @return array{0: array<string, mixed>, 1: array<string, string>} values by path, errors by path
     */
    public static function parse(array $sections, array $post, array $locales): array
    {
        $values = $errors = [];
        foreach ($sections as $section) {
            foreach ($section['fields'] as $field) {
                $path = $field['path'];
                $raw = $post[$path] ?? '';
                if (in_array($field['type'], ['ltext', 'lprose'], true)) {
                    $texts = [];
                    foreach ($locales as $locale) {
                        $texts[$locale] = self::clean(is_array($raw) ? ($raw[$locale] ?? '') : '', $field['type'] === 'lprose' ? 2000 : 200);
                    }
                    $filled = array_filter($texts, static fn (string $text): bool => $text !== '');
                    if ($filled && count($filled) < count($locales)) {
                        // A half-translated field would show "to be confirmed" in the missing language.
                        $errors[$path] = 'Scrivilo in tutte le lingue del sito.';
                    }
                    $values[$path] = $filled ? $texts : self::emptyValue($field);
                    continue;
                }
                $text = self::clean($raw, (int) ($field['type'] === 'text' ? ($field['max'] ?? 200) : 200));
                if ($text === '') {
                    $values[$path] = null;
                    continue;
                }
                [$values[$path], $error] = self::convert($field, $text);
                if ($error !== null) {
                    $errors[$path] = $error;
                    $values[$path] = $text;
                }
            }
        }
        return [$values, $errors];
    }

    /** @return array{0: mixed, 1: ?string} */
    private static function convert(array $field, string $text): array
    {
        switch ($field['type']) {
            case 'tel':
                return preg_match('/^\+?[0-9 ().\/-]{6,30}$/', $text) ? [$text, null] : [null, 'Scrivi un numero di telefono, per esempio +39 333 1234567.'];
            case 'digits':
                return preg_match('/^\d{8,15}$/', $text) ? [$text, null] : [null, 'Solo cifre, da 8 a 15, con il prefisso del paese.'];
            case 'email':
                return filter_var($text, FILTER_VALIDATE_EMAIL) ? [$text, null] : [null, 'Scrivi un indirizzo e-mail valido.'];
            case 'url':
                return filter_var($text, FILTER_VALIDATE_URL) && str_starts_with($text, 'https://') ? [$text, null] : [null, 'Scrivi un link completo che comincia con https://'];
            case 'time':
                return preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $text) ? [$text, null] : [null, 'Scrivi un orario nel formato 15:00.'];
            case 'int':
                $ok = ctype_digit($text) && (int) $text >= $field['min'] && (int) $text <= $field['max'];
                return $ok ? [(int) $text, null] : [null, "Scrivi un numero intero da {$field['min']} a {$field['max']}."];
            case 'money':
                $number = str_replace(',', '.', $text);
                return is_numeric($number) && (float) $number > 0 && (float) $number < 100000
                    ? [round((float) $number, 2), null] : [null, 'Scrivi un importo in euro, per esempio 85 oppure 85,50.'];
            case 'coord':
                $number = str_replace(',', '.', $text);
                $ok = is_numeric($number) && (float) $number >= $field['min'] && (float) $number <= $field['max'];
                return $ok ? [round((float) $number, 6), null] : [null, "Scrivi un numero da {$field['min']} a {$field['max']}, per esempio 43.0712."];
            default:
                return [$text, null];
        }
    }

    private static function emptyValue(array $field): mixed
    {
        return null;
    }

    private static function clean(mixed $value, int $max): string
    {
        // Never a newline in single-line values; prose keeps its line breaks.
        $text = is_string($value) ? trim($value) : '';
        if ($max <= 200) {
            $text = preg_replace('/\s+/u', ' ', $text);
        }
        return mb_substr($text, 0, $max);
    }

    /** Value as the form shows it back. */
    public static function display(mixed $value): string
    {
        if (is_float($value)) {
            return rtrim(rtrim(number_format($value, 6, ',', ''), '0'), ',');
        }
        return $value === null ? '' : (string) $value;
    }
}
