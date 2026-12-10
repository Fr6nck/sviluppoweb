<?php
/**
 * Piattaforma ChiMangia — modulo di scelta dei piatti (formula, portate, bevanda, extra).
 * Lo usano l'area ospiti e la reception quando risponde per conto di un ospite: stessi campi, stesse regole.
 */
declare(strict_types=1);

defined('CM_ROOT') || exit;

/** Come si calcolano e si mostrano i prezzi per questo menù. */
function choice_pricing(array $venue, array $menu): array
{
    $mode = (string) $venue['settings']['price_mode'];
    $uses = menu_uses_formulas($venue, $menu);
    $eff = $mode === 'formule' && !$uses ? 'piatto' : $mode;         // stessa regola del calcolo dell'importo
    $dishPrices = $eff === 'piatto' && (int) $menu['show_prices'] === 1;
    return ['uses' => $uses, 'mode' => $eff, 'dish' => $dishPrices, 'on' => $menu['mode'] === 'scelta' && $mode !== 'nessuno' && ($uses || $dishPrices)];
}

/** Selezione da mostrare nel modulo a partire dalle scelte salvate. */
function choice_selection(array $saved): array
{
    return [
        'formula' => (string) ($saved['formula']['id'] ?? ''), 'path' => (int) $saved['path'], 'drink' => (string) ($saved['drink']['id'] ?? ''),
        'dish' => array_map(static fn ($x) => (string) ($x['id'] ?? ''), (array) $saved['dishes']),
        'extras' => array_map(static fn ($x) => (string) ($x['id'] ?? ''), (array) $saved['extras']),
    ];
}

/** Selezione appena inviata con il modulo (per ripresentarla dopo un errore). */
function choice_selection_posted(): array
{
    $pd = is_array($_POST['dish'] ?? null) ? $_POST['dish'] : [];
    return [
        'formula' => post('formula'), 'path' => (int) post('path', '0'), 'drink' => post('drink'),
        'dish' => array_map('strval', array_filter($pd, 'is_string')),
        'extras' => array_values(array_filter(is_array($_POST['extras'] ?? null) ? $_POST['extras'] : [], 'is_string')),
    ];
}

/**
 * Campi del modulo per un menù a scelta. $sel: formula, path, dish[portata], drink, extras[].
 * $staff: la reception vede sempre i prezzi delle formule e non ha la bevanda già scelta.
 * Restituisce [html, c'è almeno un prezzo da sommare].
 */
function choice_fields_html(array $venue, array $menu, array $sel, bool $hasBooking): array
{
    $data = $menu['data'];
    $courses = menu_courses($menu);
    $pr = choice_pricing($venue, $menu);
    $uses = $pr['uses'];
    $dishPrices = $pr['dish'];
    $pricesOn = $pr['on'];
    $money = static fn (float $v): string => number_format($v, 2, ',', '.') . ' €';
    $price = static fn (float $v): string => $v > 0 ? $money($v) : '';
    $attr = static fn (float $v): string => $pricesOn ? ' data-price="' . e((string) $v) . '"' : '';
    $anyPrice = false;
    $h = '';

    if ($uses) {
        $formulas = $data['formulas'];
        if ($sel['formula'] === '' || !find_by_id($formulas, $sel['formula'])) {
            $sel['formula'] = (string) ($formulas[0]['id'] ?? '');
        }
        $types = pf_formula_types();
        $twoPaths = null;
        $selPaths = 1;
        $h .= '<section class="card stack-s"><h2>1. Scegli la formula</h2><div class="opts">';
        foreach ($formulas as $f) {
            $paths = $types[(string) ($f['type'] ?? 'completo')][1] ?? $types['completo'][1];
            if (count($paths) > 1) {
                $twoPaths ??= $paths;
            }
            $on = (string) $f['id'] === $sel['formula'];
            if ($on) {
                $selPaths = count($paths);
            }
            $p = (float) ($f['price'] ?? 0);
            $anyPrice = $anyPrice || $p > 0;
            $h .= '<label class="opt"><input type="radio" name="formula" value="' . e((string) $f['id']) . '" data-courses="' . e((string) json_encode($paths)) . '"' . $attr($p) . ($on ? ' checked' : '') . '>'
                . '<span><span class="o-main">' . e((string) $f['name']) . ((string) ($f['desc'] ?? '') !== '' ? '<small>' . e((string) $f['desc']) . '</small>' : '') . '</span>'
                . ($price($p) !== '' ? '<span class="o-price">' . e($price($p)) . '</span>' : '') . '</span></label>';
        }
        $h .= '</div>';
        if ($twoPaths) {
            $labels = [];
            foreach ($twoPaths as $i => $p) {
                $labels[(string) $i] = $p === ['primo'] ? 'Prendo il primo' : ucfirst(implode(' e ', array_map(static fn ($c) => mb_strtolower(PF_COURSE_ONE[$c]), $p)));
            }
            $h .= '<div data-paths role="group" aria-label="Primo oppure secondo"' . ($selPaths < 2 ? ' hidden' : '') . '>'
                . ui_chips('path', $labels, [(string) min($sel['path'], count($twoPaths) - 1)], 'radio') . '</div>';
        }
        $h .= '</section>';
    }
    foreach ($courses as $course) {
        $picked = (string) ($sel['dish'][$course] ?? '');
        $h .= '<section class="card stack-s" data-course="' . $course . '"><div class="card-head"><h2>' . e(course_label($venue, $menu, $course, true)) . '</h2><span>Scegline uno</span></div><div class="opts">';
        foreach ($data['courses'][$course] as $dish) {
            $p = (float) ($dish['price'] ?? 0);
            $anyPrice = $anyPrice || ($dishPrices && $p > 0);
            $h .= '<label class="opt"><input type="radio" name="dish[' . $course . ']" value="' . e((string) $dish['id']) . '"' . ($dishPrices ? $attr($p) : '') . ((string) $dish['id'] === $picked ? ' checked' : '') . '>'
                . '<span><span class="o-main">' . e((string) $dish['name']) . (!empty($dish['allergens']) ? '<small>Allergeni: ' . e(mb_strtolower(implode(', ', (array) $dish['allergens']))) . '</small>' : '') . '</span>' . ($dishPrices && $price($p) !== '' ? '<span class="o-price">' . e($price($p)) . '</span>' : '') . '</span></label>';
        }
        if (!$uses) {
            $h .= '<label class="opt"><input type="radio" name="dish[' . $course . ']" value=""><span><span class="o-main muted">Non lo prendo</span></span></label>';
        }
        $h .= '</div></section>';
    }
    /** Pastiglie con prezzo: bevande (una) ed extra (più di uno). */
    $chips = static function (string $name, array $items, array $selected, string $type) use ($pricesOn, $attr, $money, &$anyPrice): string {
        $html = '<div class="chips">';
        foreach ($items as $i => $it) {
            $p = (float) ($it['price'] ?? 0);
            $anyPrice = $anyPrice || $p > 0;
            $id = 'mc-' . preg_replace('/[^a-z]/', '', $name) . '-' . $i;
            $html .= '<label class="chip" for="' . $id . '"><input type="' . $type . '" id="' . $id . '" name="' . e($name) . '" value="' . e((string) $it['id']) . '"' . $attr($p)
                . (in_array((string) $it['id'], $selected, true) ? ' checked' : '') . '><span>' . e((string) $it['label']) . ($pricesOn && $p > 0 ? ' · + ' . e($money($p)) : '') . '</span></label>';
        }
        return $html . '</div>';
    };
    if ($data['drinks']) {
        if ($sel['drink'] === '' && !$hasBooking && (float) ($data['drinks'][0]['price'] ?? 0) <= 0) {
            $sel['drink'] = (string) $data['drinks'][0]['id'];      // la prima bevanda senza sovrapprezzo è già scelta
        }
        $h .= '<section class="card stack-s"><div class="card-head"><h2>Da bere</h2><span>Facoltativo</span></div>' . $chips('drink', $data['drinks'], [$sel['drink']], 'radio') . '</section>';
    }
    if ($data['extras']) {
        $h .= '<section class="card stack-s"><div class="card-head"><h2>Per finire</h2><span>Facoltativo</span></div>' . $chips('extras[]', $data['extras'], $sel['extras'], 'checkbox') . '</section>';
    }
    return [$h, $anyPrice];
}
