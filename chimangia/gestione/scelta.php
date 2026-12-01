<?php
/**
 * Pannello del locale — Scelta dei piatti per conto di un ospite.
 * Per chi ordina per telefono o non ha lo smartphone: la reception sceglie formula e piatti al suo posto,
 * anche dopo l'orario limite e anche per un pasto già passato (così cucina e riepilogo hanno piatti e importo).
 *   scelta.php?id=OSPITE&g=AAAA-MM-GG&p=pasto
 */
declare(strict_types=1);

require dirname(__DIR__) . '/app/platform/core.php';
require __DIR__ . '/_parts.php';
pf_boot('staff', '../');
$me = staff_require('conferma');
$v = $me['venue'];
$vid = (int) $v['id'];
$id = (int) (is_post() ? post('id') : get_param('id'));
$day = is_post() ? post('g') : get_param('g');
$meal = is_post() ? post('p') : get_param('p');
$g = guest_get($vid, $id);
if (!$g || !valid_day($day) || !isset(PF_MEALS[$meal])) {
    ui_die('Pasto non trovato', 'Torna alla scheda dell\'ospite e riprova.', 404);
}
$card = 'ospite.php?id=' . $id;
$menu = menu_get($vid, $day, $meal);
$word = $meal === 'pranzo' ? 'il pranzo' : 'la cena';
if (!$menu || $menu['status'] === 'bozza' || $menu['mode'] !== 'scelta') {
    pf_flash('info', !$menu || $menu['status'] === 'bozza'
        ? 'Il menù di questo pasto non è ancora pubblicato: i piatti si scelgono dopo.'
        : 'Questo pasto ha il menù in foto: non ci sono piatti da scegliere.');
    redirect($card);
}
$canVariant = feature('varianti', $v);
$error = '';

if (is_post()) {
    pf_csrf_check();
    $error = (string) booking_answer($v, $g, $menu, $_POST, $canVariant ? post('variante') : '', true, true);
    if ($error === '') {
        pf_event($vid, 'scelta_per_conto', guest_name($g) . ' · ' . PF_MEALS[$meal] . ' ' . $day);
        pf_flash('ok', 'Scelta salvata per ' . guest_name($g) . ': ' . mb_strtolower(PF_MEALS[$meal]) . ' di ' . day_it($day, 'rel') . '.');
        redirect($card);
    }
}

$b = booking_get($id, $day, $meal);
$saved = choices_decode((string) ($b['choices'] ?? ''));
$sel = $error !== '' ? choice_selection_posted() : choice_selection($saved);
$variant = $error !== '' ? post('variante') : ($b && booking_active($b) && $b['variant_status'] !== 'rifiutata' ? (string) $b['variant'] : '');
$pr = choice_pricing($v, $menu);

ui_staff_start('Piatti per *' . $g['first_name'] . '*', 'ospiti.php', [
    'eyebrow' => PF_MEALS[$meal] . ' di ' . day_it($day, 'rel') . ((string) ($g['company'] ?? '') !== '' ? ' · ' . $g['company'] : ''),
    'back' => $card, 'back_label' => guest_name($g), 'narrow' => true,
    'lead' => 'Scegli al posto dell\'ospite: vale anche dopo l\'orario limite. ' . ($b && booking_active($b) ? '' : 'Salvando, ' . $word . ' viene anche segnato.'),
]);
if ($error !== '') {
    echo '<div class="notice notice-error" role="alert">' . e($error) . '</div>';
}
$tags = can('note', $me) ? guest_tags($g) : [];
if ($tags) {
    echo '<div class="tags">' . ui_guest_tags($tags) . '</div>';
}
[$fields, $anyPrice] = choice_fields_html($v, $menu, $sel, (bool) $b);
echo '<form method="post" action="scelta.php" class="stack-s" data-choice="' . e($pr['mode']) . '" data-once novalidate>' . csrf_field()
    . '<input type="hidden" name="id" value="' . $id . '"><input type="hidden" name="g" value="' . e($day) . '"><input type="hidden" name="p" value="' . e($meal) . '">'
    . $fields;
if ($canVariant) {
    echo '<section class="card card-cream stack-s"><label class="label" for="variante">Variante concordata con l\'ospite</label>'
        . '<textarea id="variante" name="variante" rows="2" maxlength="500" placeholder="Es. penne in bianco con burro e parmigiano">' . e($variant) . '</textarea>'
        . '<p class="hint">Facoltativa. Scritta da qui è già approvata e compare in cucina. Lascia vuoto per nessuna variante.</p></section>';
}
$showTotal = $pr['on'] && $anyPrice && can('prezzi', $me);
echo '<div class="action-bar g-confirm">'
    . ($showTotal ? '<div class="ab-total"><span>Totale</span><strong data-total>' . ($b && $b['amount'] !== null ? e(euro((float) $b['amount'])) : '—') . '</strong></div>' : '')
    . '<button type="submit" class="btn btn-dark btn-big">' . icon('check', 20) . 'Salva la scelta</button></div></form>';
ui_shell_end();
