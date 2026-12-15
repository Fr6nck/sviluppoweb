<?php
/**
 * Generatori dei motivi a pixel e piccoli helper di markup.
 * I testi della pagina stanno in includes/defaults.php (base) e storage/content.json (modifiche).
 */
defined('BLACKOUT') || exit;

const ACC = 'var(--accent)';
const SC  = ['#EBC6F2', '#D08BE3', '#A548BF', '#6E2A7E', '#3B1640'];

/* Colori dei robottini nel feed */
const FEED_COLORS = ['chiaro' => '#F4E6F1', 'accento' => ACC, 'viola' => '#A548BF', 'rosa' => '#EBC6F2'];

/* Colori dei quadratini del metodo (si ripetono) */
const STEP_COLORS = ['#12071A', '#6E2A7E', '#A548BF', '#D08BE3'];

/* Stili dei riquadri delle garanzie (si ripetono) */
const TILE_STYLES = ['dark', 'white', 'white', 'pink'];

/* Temi delle schede soluzioni */
const CASE_THEMES = [
    'chiaro'  => ['bg' => '#F4E6F1', 'fg' => '#12071A', 'ln' => '#CDB6CA', 'dot' => '#6E2A7E', 'chip' => '#12071A', 'chipFg' => '#F4E6F1', 'seed' => 1, 'px' => ['#D08BE3', '#A548BF', '#6E2A7E', '#12071A']],
    'accento' => ['bg' => ACC,       'fg' => '#12071A', 'ln' => '#12071A', 'dot' => '#12071A', 'chip' => '#12071A', 'chipFg' => '#F4E6F1', 'seed' => 3, 'px' => ['#F4E6F1', '#EBC6F2', '#6E2A7E', '#12071A']],
    'rosa'    => ['bg' => '#EBC6F2', 'fg' => '#12071A', 'ln' => '#6E2A7E', 'dot' => '#6E2A7E', 'chip' => '#12071A', 'chipFg' => '#F4E6F1', 'seed' => 2, 'px' => ['#D08BE3', '#A548BF', '#6E2A7E', '#12071A']],
    'scuro'   => ['bg' => '#2A1730', 'fg' => '#F4E6F1', 'ln' => '#4A2E50', 'dot' => ACC,       'chip' => ACC,       'chipFg' => '#12071A', 'seed' => 5, 'px' => ['#3B1640', '#6E2A7E', '#A548BF', '#D08BE3']],
];

/* Icone a pixel dei servizi (12 × 10) */
const PIXEL_PAL = ['X' => '#12071A', 'O' => '#A548BF', 'o' => '#D08BE3', 'H' => '#6E2A7E', '.' => null];
const PILLAR_ICONS = [
    'lente'   => ['............', '...XXXX.....', '..XOOOOX....', '.XOOooOOX...', '.XOOooOOX...', '.XOOOOOOX...', '..XOOOOX....', '...XXXXHH...', '.......HHH..', '........HH..'],
    'busta'   => ['............', '.XXXXXXXXXX.', '.XOX....XOX.', '.X.OX..XO.X.', '.X..OXXO..X.', '.X...oo...X.', '.X........X.', '.XXXXXXXXXX.', '............', '....HH.HH...'],
    'grafico' => ['............', '.........XX.', '.........XX.', '......OO.XX.', '......OO.XX.', '...oo.OO.XX.', '...oo.OO.XX.', 'HH.oo.OO.XX.', 'HH.oo.OO.XX.', '............'],
    'agent'   => ['.....HH.....', '.....XX.....', '..XXXXXXXX..', '..XOOOOOOX..', '..XOoOOoOX..', '..XOoOOoOX..', '..XOOOOOOX..', '..XXXXXXXX..', '............', '...HH..HH...'],
    'report'  => ['..XXXXXXX...', '..X.....XX..', '..X.HHHH.X..', '..X......X..', '..X....O.X..', '..X..o.O.X..', '..X.oo.O.X..', '..X.oo.O.X..', '..XXXXXXXX..', '............'],
];

/* ---------- Hero: campo di pixel costruito dai bot (9 × 36) ---------- */
function hero_field(): array
{
    $out = [];
    $R = 9; $CO = 36;
    for ($r = 0; $r < $R; $r++) {
        for ($c = 0; $c < $CO; $c++) {
            $h  = min($R, 1 + intdiv($c, 4));
            $on = $r >= $R - $h;
            $out[] = $on
                ? ['c' => SC[min(4, intdiv($r, 2))], 'd' => round($c * 0.22 + ($R - $r) * 0.18, 2) . 's']
                : null;
        }
    }
    return $out;
}

/** Le 3 righe del feed visibili al tick indicato (stessa formula del design). */
function feed_rows(array $feed, int $tick): array
{
    $n = count($feed);
    return $n ? array_map(fn ($k) => $feed[($tick + 10 - $k) % $n], [0, 1, 2]) : [];
}

/** Feed pronto per il JavaScript (colori già risolti). */
function feed_for_js(array $feed): array
{
    return array_map(static fn ($f) => ['who' => $f['who'], 't' => $f['text'], 'c' => FEED_COLORS[$f['color']] ?? '#F4E6F1'], $feed);
}

/** Manifesto: parole, quelle tra *asterischi* in colore accento. */
function manifesto_words(string $text): array
{
    $out = [];
    foreach (preg_split('/(\*[^*]*\*)/u', fill_vars($text), -1, PREG_SPLIT_DELIM_CAPTURE | PREG_SPLIT_NO_EMPTY) ?: [] as $part) {
        $accent = strlen($part) > 1 && $part[0] === '*' && substr($part, -1) === '*';
        foreach (preg_split('/\s+/u', trim($accent ? substr($part, 1, -1) : $part), -1, PREG_SPLIT_NO_EMPTY) ?: [] as $w) {
            $out[] = ['t' => $w, 'c' => $accent ? ACC : '#F4E6F1'];
        }
    }
    return $out;
}

function pillar_cells(string $icon): array
{
    $out = [];
    foreach (PILLAR_ICONS[$icon] ?? PILLAR_ICONS['lente'] as $r => $row) {
        foreach (str_split($row) as $c => $ch) {
            $out[] = ['c' => PIXEL_PAL[$ch] ?? null, 'd' => (($r + $c) * 24) . 'ms'];
        }
    }
    return $out;
}

/* ---------- Soluzioni: motivo a pixel 6 × 4 ---------- */
function case_pixels(int $seed, array $cols): array
{
    $o = [];
    for ($r = 0; $r < 4; $r++) {
        for ($c = 0; $c < 6; $c++) {
            $v = ($c * 5 + $r * 3 + $seed) % 7;
            $o[] = $v < 1 + $r ? $cols[min(count($cols) - 1, $r)] : null;
        }
    }
    return $o;
}

/* ---------- Footer: dissolvenza di pixel (3 × 36) ---------- */
function footer_dissolve(): array
{
    $o = [];
    for ($r = 0; $r < 3; $r++) {
        for ($c = 0; $c < 36; $c++) {
            $v = ($c * 11 + $r * 7) % 9;
            $o[] = $v < 2 + $r * 3 ? SC[min(4, 2 - $r + ($v % 2))] : null;
        }
    }
    return $o;
}

/* ---------- Helper di markup ---------- */

/** Robottino: corpo arrotondato con due occhi che sbattono. */
function bot(int $w, int $h, int $rad, string $bg, int $eye, int $ex, int $ey, string $eyeCol = '#12071A', string $inner = ''): string
{
    $eyeStyle = "top:{$ey}px;width:{$eye}px;height:{$eye}px;background:{$eyeCol}";
    return "<span class=\"bot\" style=\"width:{$w}px;height:{$h}px;border-radius:{$rad}px;background:{$bg}\">{$inner}"
        . "<span class=\"eye\" style=\"left:{$ex}px;{$eyeStyle}\"></span>"
        . "<span class=\"eye\" style=\"right:{$ex}px;{$eyeStyle}\"></span></span>";
}

/** Griglia di pixel colorati (null = trasparente). */
function pixel_cells(array $cells, string $cls = ''): string
{
    $html = '';
    foreach ($cells as $cell) {
        if ($cell === null) {
            $html .= '<span></span>';
        } elseif (is_string($cell)) {
            $html .= '<span style="background:' . $cell . '"></span>';
        } elseif ($cell['c'] === null) {
            $html .= '<span></span>';
        } else {
            $html .= '<span class="' . $cls . '" style="background:' . $cell['c'] . ';animation-delay:' . $cell['d'] . '"></span>';
        }
    }
    return $html;
}

/** <picture> con WebP (se esiste) + JPG, a partire da un campo immagine. */
function picture(array $im, bool $lazy = true, bool $decorative = false): string
{
    if (($im['src'] ?? '') === '') {
        return '';
    }
    $src  = $im['src'];
    $file = SITE_DIR . '/' . $src;
    $v    = '?v=' . (int) @filemtime($file . '.jpg');
    $aria = $decorative ? ' aria-hidden="true"' : '';
    $load = $lazy ? ' loading="lazy"' : ' fetchpriority="high"';
    $webp = is_file($file . '.webp') ? '<source type="image/webp" srcset="' . e($src) . '.webp' . $v . '">' : '';
    return '<picture>' . $webp
        . '<img class="cover" src="' . e($src) . '.jpg' . $v . '" width="' . (int) $im['w'] . '" height="' . (int) $im['h'] . '" alt="' . ($decorative ? '' : tx($im['alt'])) . '"'
        . $aria . $load . ' decoding="async" style="object-position:' . e($im['pos']) . '"></picture>';
}
