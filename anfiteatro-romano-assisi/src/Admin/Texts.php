<?php
declare(strict_types=1);

namespace App\Admin;

use App\App;
use App\Storage\ContentOverrides;

/**
 * Every sentence of the public site and of the e-mails, editable by the agency.
 * Only the differences from the shipped language files are saved, so a new release brings its
 * new sentences without erasing the edits, and writing the original back removes the change.
 */
final class Texts
{
    public const MAX = 2000;

    /** Group → label, and the public page where its sentences can be seen (null: nowhere to look, e.g. e-mails). */
    public const GROUPS = [
        'home' => ['Home', 'home'],
        'unit' => ['Appartamento', 'apartment'],
        'amenities' => ['Dotazioni', 'apartment'],
        'area' => ['Quartiere', 'area'],
        'info' => ['Informazioni', 'info'],
        'contact' => ['Contatti', 'contact'],
        'booking' => ['Prenota', 'book'],
        'pay' => ['Pagamento online', null],
        'privacy' => ['Privacy', 'privacy'],
        'gate' => ['Pagina con il codice di accesso', null],
        'nav' => ['Menu', 'home'],
        'footer' => ['Piè di pagina', 'home'],
        'common' => ['Parole ricorrenti', 'home'],
        'form' => ['Moduli', 'contact'],
        'errors' => ['Messaggi di errore', null],
        'meta' => ['Titoli e descrizioni per Google', null],
        'mail' => ['E-mail', null],
        'dates' => ['Date', null],
        'languages' => ['Nomi delle lingue', null],
    ];
    public const FAMILIES = [
        'main' => ['Importanti', 'Titoli, frasi di apertura e pulsanti: ciò che un visitatore legge per primo.'],
        'google' => ['Per Google', 'Il titolo e la descrizione che compaiono nei risultati di ricerca e nelle anteprime dei link.'],
        'other' => ['Secondarie', 'Tutto il resto: etichette, spiegazioni, testi lunghi.'],
    ];

    public function __construct(private readonly App $app)
    {
    }

    /** Groups that exist in the language files, in the order above; unknown ones (a future release) go last. @return array<string, array{string, ?string}> */
    public function groups(): array
    {
        $present = array_keys($this->app->baseStrings($this->app->defaultLocale()));
        $known = array_intersect_key(self::GROUPS, array_flip($present));
        foreach (array_diff($present, array_keys($known)) as $extra) {
            $known[$extra] = [ucfirst((string) $extra), null];
        }
        return $known;
    }

    /**
     * The sentences of a group, by family.
     * @return array<string, list<array{key: string, original: string, value: string, changed: bool}>>
     */
    public function strings(string $group, string $locale): array
    {
        $base = self::flatten($this->app->baseStrings($locale)[$group] ?? [], $group);
        $saved = $this->app->overrides()->all()['texts.' . $locale] ?? [];
        $out = array_fill_keys(array_keys(self::FAMILIES), []);
        foreach ($base as $key => $original) {
            $changed = array_key_exists($key, $saved) && is_string($saved[$key]);
            $out[self::family($key)][] = ['key' => $key, 'original' => $original, 'value' => $changed ? $saved[$key] : $original, 'changed' => $changed];
        }
        return array_filter($out);
    }

    /** How many sentences differ from the originals, per group. @return array<string, int> */
    public function changedCounts(string $locale): array
    {
        $counts = [];
        foreach (array_keys($this->app->overrides()->all()['texts.' . $locale] ?? []) as $key) {
            $group = explode('.', (string) $key)[0];
            $counts[$group] = ($counts[$group] ?? 0) + 1;
        }
        return $counts;
    }

    /**
     * Save the sentences of one group. Nothing is saved if one is refused.
     * @param array<string, mixed> $input key → new text
     * @return array<string, string> key → why it was refused
     */
    public function save(string $group, string $locale, array $input): array
    {
        $base = $this->app->baseStrings($locale);
        $values = [];
        $errors = [];
        foreach (self::flatten($base[$group] ?? [], $group) as $key => $original) {
            if (!isset($input[$key]) || !is_string($input[$key])) {
                continue;
            }
            // Browsers send line breaks as CR LF; the files use LF. An emptied field means "back to the original".
            $text = trim(str_replace(["\r\n", "\r"], "\n", $input[$key]));
            $text = $text === '' ? $original : $text;
            if (mb_strlen($text) > self::MAX) {
                $errors[$key] = 'Troppo lungo: al massimo ' . self::MAX . ' caratteri.';
            } elseif (preg_match('/[\x00-\x08\x0B\x0C\x0E-\x1F<>]/', $text)) {
                $errors[$key] = 'I simboli < e > non si possono usare: il testo viene mostrato così com’è, senza formattazione.';
            } elseif (($lost = array_diff(self::marks($original), self::marks($text))) || array_diff(self::marks($text), self::marks($original))) {
                $errors[$key] = $lost
                    ? 'Manca ' . implode(', ', $lost) . ': è il punto in cui il sito inserisce un dato (un nome, una data, un link). Lascialo scritto così com’è.'
                    : 'C’è un segnaposto che l’originale non ha (' . implode(', ', array_diff(self::marks($text), self::marks($original))) . '): il sito non saprebbe con cosa sostituirlo.';
            } else {
                $values[$key] = $text;
            }
        }
        if (!$errors && $values) {
            $this->app->overrides()->save('texts.' . $locale, $values, $base);
        }
        return $errors;
    }

    /** One sentence, or a whole group, back to the shipped text. */
    public function restore(string $locale, string $prefix): void
    {
        $base = $this->app->baseStrings($locale);
        $values = [];
        foreach (array_keys($this->app->overrides()->all()['texts.' . $locale] ?? []) as $key) {
            if ($key === $prefix || str_starts_with((string) $key, $prefix . '.')) {
                $values[(string) $key] = ContentOverrides::get($base, (string) $key);
            }
        }
        if ($values) {
            $this->app->overrides()->save('texts.' . $locale, $values, $base);
        }
    }

    public static function family(string $key): string
    {
        if (str_starts_with($key, 'meta.')) {
            return 'google';
        }
        $last = preg_replace('/(\.\d+)+$/', '', $key);
        $last = substr((string) $last, (int) strrpos((string) $last, '.') + 1);
        return str_starts_with($key, 'nav.') || preg_match('/(^|_)(title|kicker|hero|l1|l2|lead|cta|tag|book|book_now|submit)$|^hero_/', $last) ? 'main' : 'other';
    }

    /**
     * The parts of a sentence the site fills in: ":name" placeholders and the "|page]" end of a link.
     * @return list<string>
     */
    public static function marks(string $text): array
    {
        preg_match_all('/:[a-z_]+\b|\|\w+\]/', $text, $m);
        $marks = $m[0];
        sort($marks);
        return $marks;
    }

    /** @return array<string, string> dot path → text */
    private static function flatten(mixed $value, string $path): array
    {
        if (!is_array($value)) {
            return is_string($value) ? [$path => $value] : [];
        }
        $out = [];
        foreach ($value as $key => $child) {
            $out += self::flatten($child, $path . '.' . $key);
        }
        return $out;
    }
}
