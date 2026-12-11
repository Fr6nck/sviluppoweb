<?php
declare(strict_types=1);

namespace App\I18n;

/** One row per page key, one column per language. Adding a language = adding a column. */
final class Routes
{
    private const PAGES = [
        'home'      => ['it' => '',             'en' => ''],
        'apartment' => ['it' => 'appartamento', 'en' => 'apartment'],
        'area'      => ['it' => 'quartiere',    'en' => 'neighbourhood'],
        'info'      => ['it' => 'informazioni', 'en' => 'practical-info'],
        'contact'   => ['it' => 'contatti',     'en' => 'contact'],
        'book'      => ['it' => 'prenota',      'en' => 'book'],
        'privacy'   => ['it' => 'privacy',      'en' => 'privacy'],
    ];

    /** @return list<string> */
    public function pages(): array
    {
        return array_keys(self::PAGES);
    }

    public function slug(string $page, string $locale): string
    {
        return self::PAGES[$page][$locale] ?? self::PAGES[$page]['it'] ?? '';
    }

    public function match(string $locale, string $slug): ?string
    {
        foreach (self::PAGES as $page => $slugs) {
            if (($slugs[$locale] ?? null) === $slug) {
                return $page;
            }
        }
        return null;
    }
}
