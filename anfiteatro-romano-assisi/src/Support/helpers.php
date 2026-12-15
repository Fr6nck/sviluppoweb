<?php
declare(strict_types=1);

use App\App;

/** Escape for HTML text and attributes. Every output goes through this. */
function e(mixed $value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

/** Translate a UI string; a list value is a plural (index 0 = one, 1 = many). */
function t(string $key, array $replace = [], ?int $count = null): string
{
    return App::get()->translator()->get($key, $replace, $count);
}

/** Pick the current language from a ['it' => …, 'en' => …] value. */
function loc(mixed $value): ?string
{
    if (!is_array($value)) {
        return $value === null ? null : (string) $value;
    }
    return $value[App::get()->locale()] ?? null;
}

/** URL of a page key in a language (current one by default). */
function route(string $page, array $query = [], ?string $locale = null): string
{
    $app = App::get();
    $locale ??= $app->locale();
    $slug = $app->routes()->slug($page, $locale);
    $url = $app->basePath . '/' . $locale . ($slug !== '' ? '/' . $slug : '');
    return $url . ($query ? '?' . http_build_query($query) : '');
}

/** Static file URL, versioned by file time so caches can be long. */
function asset(string $path): string
{
    $app = App::get();
    $file = $app->publicDir . '/assets/' . $path;
    return $app->basePath . '/assets/' . $path . (is_file($file) ? '?v=' . filemtime($file) : '');
}

/** Visible marker for a value the client has not given yet (escaped HTML). */
function tbc(): string
{
    return '<span class="tbc">[' . e(t('common.tbc')) . ']</span>';
}

/** Escaped value, or the marker when the value is unknown. */
function val(mixed $value, string $suffix = ''): string
{
    return $value === null || $value === '' ? tbc() : e($value . $suffix);
}

/** An amount in cents as the page language writes it: "€ 120,00" (with a no-break space, so the amount never splits over two lines) or "€120.00". */
function money(int $cents, ?string $locale = null): string
{
    return ($locale ?? App::get()->locale()) === 'it'
        ? "€\u{00A0}" . number_format($cents / 100, 2, ',', '.')
        : '€' . number_format($cents / 100, 2, '.', ',');
}

/** Date in the page language, e.g. "7 dicembre 2026". */
function human_date(\DateTimeInterface $date): string
{
    $months = App::get()->translator()->raw('dates.months');
    return t('dates.format', [
        ':d' => $date->format('j'),
        ':m' => $months[(int) $date->format('n') - 1],
        ':y' => $date->format('Y'),
    ]);
}

/** Responsive <picture>: WebP + JPG, two widths, width/height to avoid layout shift. */
function picture(string $name, string $alt, string $sizes = '100vw', bool $eager = false, string $class = ''): string
{
    $app = App::get();
    $meta = $app->images()->photo($name);
    if ($meta === null) {
        return '';
    }
    $base = $app->basePath . $meta['src'];
    // The point of interest chosen in the admin keeps the subject in view where the photo is cropped.
    $class = trim($class . ($meta['fx'] !== 50 ? ' fx-' . $meta['fx'] : '') . ($meta['fy'] !== 50 ? ' fy-' . $meta['fy'] : ''));
    $set = static fn (string $ext): string => "$base-720.$ext {$meta['small']}w, $base-1440.$ext {$meta['w']}w";
    return '<picture>'
        . '<source type="image/webp" srcset="' . e($set('webp')) . '" sizes="' . e($sizes) . '">'
        . '<img src="' . e("$base-1440.jpg") . '" srcset="' . e($set('jpg')) . '" sizes="' . e($sizes) . '"'
        . ' width="' . $meta['w'] . '" height="' . $meta['h'] . '" alt="' . e($alt) . '"'
        . ($class !== '' ? ' class="' . e($class) . '"' : '')
        // The blurred stand-in, put behind the photo by site.js until the file arrives (CSP: no inline style).
        . (($meta['lqip'] ?? '') !== '' ? ' data-lqip="' . e($meta['lqip']) . '"' : '')
        . ($eager ? ' fetchpriority="high"' : ' loading="lazy" decoding="async"') . '>'
        . '</picture>';
}

function photo_url(string $name, int $width = 1440): string
{
    $app = App::get();
    return $app->basePath . ($app->images()->photo($name)['src'] ?? '/assets/img/photos/' . $name) . "-$width.jpg";
}

/** Alt text of a photo in the current language. */
function alt(string $name): string
{
    return (string) loc(App::get()->images()->photo($name)['alt'] ?? '');
}

/** The photo shown in a named place of the site (chosen in the admin). */
function slot(string $place): string
{
    return App::get()->images()->slot($place);
}

/** Who took a photo, when the admin says so: shown with the photo in the gallery. */
function credit(string $name): string
{
    $credit = (string) (App::get()->images()->photo($name)['credit'] ?? '');
    return $credit === '' ? '' : t('common.photo_by', [':name' => $credit]);
}

/**
 * Translated sentence with inline links: "[the apartment|apartment]" becomes a link to the
 * URL given for "apartment". The text is escaped first, so only these links are HTML.
 */
function rich(string $key, array $links = []): string
{
    return preg_replace_callback('/\[([^|\]]+)\|(\w+)\]/', static function (array $m) use ($links): string {
        return isset($links[$m[2]]) ? '<a class="link" href="' . e($links[$m[2]]) . '">' . $m[1] . '</a>' : $m[1];
    }, e(t($key)));
}

/** Line icons drawn for this site (24px grid, stroke follows the text colour). Decorative: always aria-hidden. */
function icon(string $name): string
{
    static $shapes = [
        'wifi' => '<path d="M2 9a15 15 0 0 1 20 0M5.5 12.5a10 10 0 0 1 13 0M9 16a5 5 0 0 1 6 0"/><circle cx="12" cy="19.2" r=".6"/>',
        'tv' => '<rect x="3" y="5" width="18" height="12" rx="1.5"/><path d="M8 21h8M12 17v4"/>',
        'washer' => '<rect x="4" y="3" width="16" height="18" rx="2"/><circle cx="12" cy="13.5" r="4.5"/><path d="M7 6.5h2.5"/>',
        'fridge' => '<rect x="6" y="2.5" width="12" height="19" rx="1.5"/><path d="M6 9.5h12M9 5.5v2M9 12.5v3"/>',
        'microwave' => '<rect x="2.5" y="6" width="19" height="12" rx="1.5"/><rect x="5" y="8.5" width="10" height="7" rx=".8"/><path d="M18 10v.01M18 12.5v.01M18 15v.01"/>',
        'hob' => '<rect x="3" y="4" width="18" height="16" rx="2"/><circle cx="8.5" cy="9" r="2"/><circle cx="15.5" cy="9" r="2"/><circle cx="8.5" cy="15.5" r="2"/><circle cx="15.5" cy="15.5" r="2"/>',
        'cutlery' => '<path d="M6 3v6a2 2 0 0 0 4 0V3M8 3v18M16 3c-1.5 2-2 4.5-2 8h2v10"/>',
        'pot' => '<path d="M4 10h16v6a4 4 0 0 1-4 4H8a4 4 0 0 1-4-4zM2 12h2M20 12h2M9 6.5c0-1.5 1.5-1.5 1.5-3M13.5 6.5c0-1.5 1.5-1.5 1.5-3"/>',
        'parking' => '<rect x="4" y="3" width="16" height="18" rx="3"/><path d="M9.5 17V7H13a3 3 0 0 1 0 6H9.5"/>',
        'walk' => '<circle cx="13" cy="4.5" r="1.5"/><path d="M9 21l2.5-6.5L10 11l1-4 3 2 3 1.5M11.5 14.5L15 17v4M10 11l-2.5 1.5V15"/>',
        'luggage' => '<rect x="4" y="7" width="16" height="13" rx="2"/><path d="M9 7V4.5h6V7M4 12.5h16"/>',
        'moon' => '<path d="M20 14.5A8.5 8.5 0 1 1 9.5 4a7 7 0 0 0 10.5 10.5z"/>',
        'arch' => '<path d="M4 21V11a8 8 0 0 1 16 0v10M8 21v-9.5a4 4 0 0 1 8 0V21M2.5 21h19"/>',
        'pin' => '<path d="M12 21s-6.5-6-6.5-11a6.5 6.5 0 0 1 13 0c0 5-6.5 11-6.5 11z"/><circle cx="12" cy="10" r="2.3"/>',
        'arrow' => '<path d="M5 12h14M13 6l6 6-6 6"/>',
        'bus' => '<rect x="5" y="3" width="14" height="15" rx="2.5"/><path d="M5 12h14M8 18v2.5M16 18v2.5M8.5 15v.01M15.5 15v.01"/>',
    ];
    return '<svg class="icon" viewBox="0 0 24 24" width="24" height="24" fill="none" stroke="currentColor" stroke-width="1.4" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false">' . ($shapes[$name] ?? '') . '</svg>';
}

/**
 * Wraps each word (or letter) in two spans so the style sheet can raise them one after the other from behind a mask.
 * Done here, not in a script: the text is already split when the page arrives, so nothing jumps.
 * Words stay separated by real spaces, so screen readers and copy-paste read the sentence as written.
 */
/**
 * The client's emblem (plan of the amphitheatre), inline so it takes the colour of the text around it.
 * One source for every use: public/assets/img/brand/mark.svg, also read by tools/build-brand.cjs for the icons.
 */
function brand_mark(string $class = 'mark'): string
{
    static $svg = null;
    if ($svg === null) {
        // Through the app, not a fixed path: on some hosts the visitors' folder is not <site>/public.
        $svg = (string) @file_get_contents(App::get()->publicDir . '/assets/img/brand/mark.svg');
    }
    return str_replace('<svg ', '<svg class="' . e($class) . '" aria-hidden="true" focusable="false" ', trim($svg));
}

/** Line icons of the admin panel (24 px grid, colour of the text). Decoration: the word is always next to them. */
function admin_icon(string $name): string
{
    static $shapes = [
        'home' => '<path d="M3 11.5 12 4l9 7.5M5.5 10v9.5h13V10M10 19.5v-5h4v5"/>',
        'inbox' => '<path d="M3.5 13.5 6 5h12l2.5 8.5v5.5h-17zM3.5 13.5h5l1 2.5h5l1-2.5h5"/>',
        'calendar' => '<rect x="3.5" y="5" width="17" height="15"/><path d="M3.5 10h17M8 3v4M16 3v4"/>',
        'house' => '<path d="M4 20V9l8-5 8 5v11zM9 20v-6h6v6"/>',
        'bed' => '<path d="M3 18v-8M3 14h18v4M21 14v-2a3 3 0 0 0-3-3h-7v5M7 12.2a1.6 1.6 0 1 0 0-3.2 1.6 1.6 0 0 0 0 3.2z"/>',
        'image' => '<rect x="3.5" y="5" width="17" height="14"/><path d="m3.5 16 5-5 4 4 3-3 5 5"/><circle cx="15.5" cy="9.5" r="1.2"/>',
        'text' => '<path d="M5 6h14M5 10h14M5 14h9M5 18h11"/>',
        'question' => '<circle cx="12" cy="12" r="8.5"/><path d="M9.6 9.6a2.5 2.5 0 1 1 3.6 2.2c-.8.5-1.2 1-1.2 2M12 16.6v.1"/>',
        'history' => '<path d="M4 12a8 8 0 1 0 2.6-5.9M4 4.5V8h3.5M12 8v4.5l3 1.8"/>',
        'mail' => '<rect x="3.5" y="5.5" width="17" height="13"/><path d="m3.5 7 8.5 6.5L20.5 7"/>',
        'lock' => '<rect x="5" y="10.5" width="14" height="9.5"/><path d="M8 10.5V8a4 4 0 0 1 8 0v2.5"/>',
        'link' => '<path d="M10 14a4 4 0 0 0 5.7 0l3-3a4 4 0 0 0-5.700-5.700l-1 1M14 10a4 4 0 0 0-5.700 0l-3 3a4 4 0 0 0 5.700 5.700l1-1"/>',
        'check' => '<circle cx="12" cy="12" r="8.500"/><path d="m8.500 12.300 2.500 2.500 4.700-5.300"/>',
        'sliders' => '<path d="M4 7h9M17 7h3M4 17h3M11 17h9M15 4.500v5M9 14.500v5"/>',
        'user' => '<circle cx="12" cy="8.500" r="3.500"/><path d="M5 20c.6-3.600 3.400-5.500 7-5.500s6.400 1.900 7 5.500"/>',
        'moon' => '<path d="M19.500 14.500A8 8 0 0 1 9.500 4.500a8 8 0 1 0 10 10z"/>',
        'arrow' => '<path d="M5 12h14M13.500 6.500 19 12l-5.500 5.500"/>',
        'up' => '<path d="M12 19V5M6.500 10.500 12 5l5.500 5.500"/>',
        'down' => '<path d="M12 5v14M6.500 13.500 12 19l5.500-5.500"/>',
        'flat' => '<path d="M5 12h14"/>',
        'message' => '<path d="M4 5.500h16v11H10l-4.500 3.500v-3.500H4z"/>',
        'external' => '<path d="M14 5h5v5M19 5l-8 8M11 6H5v13h13v-6"/>',
    ];
    return '<svg class="ico" viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="square" aria-hidden="true" focusable="false">' . ($shapes[$name] ?? '') . '</svg>';
}

function split_text(string $text, bool $letters = false): string
{
    $parts = $letters ? mb_str_split($text) : preg_split('/\s+/u', trim($text));
    $out = [];
    foreach ($parts as $part) {
        $out[] = $part === ' ' ? ' ' : '<span class="split__mask"><span class="split__part">' . e($part) . '</span></span>';
    }
    return implode($letters ? '' : ' ', $out);
}
