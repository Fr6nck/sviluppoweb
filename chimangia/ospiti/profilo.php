<?php
/** Profilo dell'ospite: dati, società, diete e intolleranze, password, contatti del locale, uscita. */
declare(strict_types=1);

require dirname(__DIR__) . '/app/platform/core.php';
pf_boot('guest', '../');
require __DIR__ . '/_comuni.php';

$me = guest_require();
$venue = $me['venue'];
$id = (int) $me['id'];
$withCompany = feature('societa', $venue);
// La società decide a chi va il conto del mese: dopo la conferma della reception la cambia solo la reception.
$companyLocked = $me['status'] !== 'attesa';
// Le voci del locale più quelle che l'ospite ha già (se il locale ne ha rinominata una, la sua resta).
$dietList = diets_options($venue, guest_diets($me));
$company = $me['company_id'] ? (string) q_value('SELECT name FROM ' . t('companies') . ' WHERE id = ? AND venue_id = ?', [$me['company_id'], $venue['id']]) : '';
$error = '';
$form = '';

if (is_post()) {
    pf_csrf_check();
    $form = post('azione');
    if ($form === 'dati') {
        $first = clean_text(post('first_name'), 80);
        $last = clean_text(post('last_name'), 80);
        $email = mb_strtolower(post('email'));
        if ($first === '' || $last === '') {
            $error = 'Scrivi nome e cognome.';
        } elseif ($email !== '' && (!filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 190)) {
            $error = 'L\'indirizzo email non è valido.';
        } else {
            q(
                'UPDATE ' . t('guests') . ' SET first_name = ?, last_name = ?, email = ?, updated_at = ? WHERE id = ? AND venue_id = ?',
                [$first, $last, $email, now(), $id, $venue['id']]
            );
            if ($withCompany && !$companyLocked) {
                $name = clean_text(post('company'), 160);
                if (mb_strtolower($name) !== mb_strtolower($company)) {
                    // Una società nuova scritta dall'ospite resta "da verificare" finché la reception non la controlla.
                    guest_company_set((int) $venue['id'], $id, company_resolve((int) $venue['id'], $name, false));
                }
            }
            pf_flash('ok', 'Dati aggiornati.');
            redirect('profilo.php');
        }
    } elseif ($form === 'diete') {
        $diets = diets_clean($venue, g_post_diets(), guest_diets($me));
        $needs = clean_text(post('needs'), 500);
        $has = $diets !== '' || $needs !== '';
        if ($has && $me['consent_at'] === null && post('consent') !== '1') {
            $error = 'Per indicare diete o intolleranze serve il tuo consenso al loro utilizzo.';
        } else {
            // Senza diete né esigenze il consenso non serve più: viene azzerato insieme ai dati.
            q(
                'UPDATE ' . t('guests') . ' SET diets = ?, needs = ?, consent_at = ?, updated_at = ? WHERE id = ? AND venue_id = ?',
                [$diets, $needs, $has ? ($me['consent_at'] ?? now()) : null, now(), $id, $venue['id']]
            );
            pf_flash('ok', $has ? 'Diete ed esigenze aggiornate: la cucina le vede accanto al tuo nome.' : 'Diete ed esigenze cancellate.');
            redirect('profilo.php');
        }
    } elseif ($form === 'password') {
        $new = (string) ($_POST['password'] ?? '');
        $hash = (string) q_value('SELECT password_hash FROM ' . t('guests') . ' WHERE id = ? AND venue_id = ?', [$id, $venue['id']]);
        if (!password_verify((string) ($_POST['current'] ?? ''), $hash)) {
            $error = 'La password attuale non è corretta.';
        } elseif ($p = guest_password_problem($new)) {
            $error = $p;
        } else {
            q('UPDATE ' . t('guests') . ' SET password_hash = ?, updated_at = ? WHERE id = ? AND venue_id = ?', [password_hash($new, PASSWORD_DEFAULT), now(), $id, $venue['id']]);
            pf_flash('ok', 'Password cambiata.');
            redirect('profilo.php');
        }
    } else {
        redirect('profilo.php');
    }
}

// Dopo un errore il modulo mostra ciò che l'ospite aveva scritto.
$v = [
    'first_name' => $form === 'dati' ? post('first_name') : (string) $me['first_name'],
    'last_name' => $form === 'dati' ? post('last_name') : (string) $me['last_name'],
    'email' => $form === 'dati' ? post('email') : (string) $me['email'],
    'company' => $form === 'dati' ? post('company') : $company,
    'diets' => $form === 'diete' ? g_post_diets() : guest_diets($me),
    'needs' => $form === 'diete' ? post('needs') : (string) $me['needs'],
];

ui_guest_start('Il tuo *profilo*', 'profilo.php', ['eyebrow' => g_hello($me)]);
if ($error !== '') {
    echo '<div class="notice notice-error" role="alert">' . e($error) . '</div>';
}
$dietsNow = guest_diets($me);
$dietsPreview = $dietsNow ? implode(', ', $dietsNow) : ((string) $me['needs'] !== '' ? (string) $me['needs'] : 'Nessuna indicata');
/** Riga di impostazioni che si apre sul posto: icona, titolo, anteprima, freccia. */
$row = static function (string $ic, string $title, string $preview, bool $open, string $body): string {
    return '<details class="set-row"' . ($open ? ' open' : '') . '><summary><span class="row-ico">' . icon($ic) . '</span>'
        . '<span class="row-text">' . e($title) . '<small>' . e($preview) . '</small></span>' . icon('chev-right', 18) . '</summary>'
        . '<div class="set-body">' . $body . '</div></details>';
};
?>
<section class="g-profile">
  <?= ui_avatar(guest_name($me), 'avatar-lg') ?>
  <div>
    <p class="g-profile-name"><?= e(guest_name($me)) ?></p>
    <p class="small muted"><?= e(phone_show((string) $me['phone'])) ?><?= $company !== '' ? ' · ' . e($company) : '' ?></p>
    <p class="small muted"><?= e((string) $venue['name']) ?> · <?= $me['status'] === 'attesa' ? 'in attesa di conferma' : 'registrazione confermata' ?></p>
  </div>
</section>

<p class="rows-group">Account</p>
<div class="set-group">
<?php
ob_start();
?>
<form method="post" action="profilo.php" class="stack-s" novalidate>
  <?= csrf_field() ?><input type="hidden" name="azione" value="dati">
  <div class="form-grid g-two">
    <?= ui_field('first_name', 'Nome', $v['first_name'], ['required' => true, 'autocomplete' => 'given-name', 'attrs' => 'maxlength="80"']) ?>
    <?= ui_field('last_name', 'Cognome', $v['last_name'], ['required' => true, 'autocomplete' => 'family-name', 'attrs' => 'maxlength="80"']) ?>
  </div>
  <?= ui_field('phone_show', 'Cellulare', phone_show((string) $me['phone']), ['type' => 'tel', 'attrs' => 'readonly', 'hint' => 'È il numero con cui entri. Per cambiarlo chiedi alla reception.']) ?>
  <?= ui_field('email', 'Email', $v['email'], ['type' => 'email', 'autocomplete' => 'email', 'placeholder' => 'nome@email.it', 'hint' => 'Facoltativa: serve per recuperare la password' . (feature('email', $venue) ? ' e per ricevere gli avvisi.' : '.')]) ?>
  <?php if ($withCompany && $companyLocked) : ?>
    <?= ui_field('company_show', 'Società per cui lavori', $company !== '' ? $company : '—', ['attrs' => 'readonly', 'hint' => 'Per cambiarla chiedi alla reception: decide a chi va il conto dei pasti.']) ?>
  <?php elseif ($withCompany) : ?>
    <?= g_company_field($venue, $v['company']) ?>
  <?php endif; ?>
  <button type="submit" class="btn btn-dark btn-block">Salva i dati</button>
</form>
<?php
echo $row('user', 'I tuoi dati', (string) $me['email'] !== '' ? (string) $me['email'] : 'Nome, email' . ($withCompany ? ', società' : ''), $form === 'dati', (string) ob_get_clean());

ob_start();
?>
<form method="post" action="profilo.php" class="stack-s" novalidate>
  <?= csrf_field() ?><input type="hidden" name="azione" value="diete">
  <?= $dietList ? ui_chips('diets[]', array_combine($dietList, $dietList), $v['diets']) : '' ?>
  <?= ui_field('needs', 'Altre esigenze (facoltativo)', $v['needs'], ['type' => 'textarea', 'rows' => 2, 'placeholder' => 'Es. allergia alla frutta secca', 'attrs' => 'maxlength="500"']) ?>
  <?php if ($me['consent_at'] === null): ?>
  <?= ui_check('consent', 'Acconsento che ' . e((string) $venue['name']) . ' usi i dati su diete e intolleranze solo per preparare i miei pasti. <a href="../privacy/" target="_blank" rel="noopener">Informativa privacy</a>', post('consent') === '1') ?>
  <?php else: ?>
  <p class="hint">Hai dato il consenso a usare questi dati solo per preparare i tuoi pasti. Togliendo tutte le voci, vengono cancellati.</p>
  <?php endif; ?>
  <button type="submit" class="btn btn-dark btn-block">Salva diete ed esigenze</button>
</form>
<?php
echo $row('alert', 'Diete e intolleranze', $dietsPreview, $form === 'diete', (string) ob_get_clean());

ob_start();
?>
<form method="post" action="profilo.php" class="stack-s" novalidate>
  <?= csrf_field() ?><input type="hidden" name="azione" value="password">
  <?= ui_field('current', 'Password attuale', '', ['type' => 'password', 'required' => true, 'autocomplete' => 'current-password']) ?>
  <?= ui_field('password', 'Nuova password', '', ['type' => 'password', 'required' => true, 'autocomplete' => 'new-password', 'hint' => 'Almeno 6 caratteri.']) ?>
  <button type="submit" class="btn btn-dark btn-block">Cambia la password</button>
</form>
<?php
echo $row('key', 'Password', 'Cambiala quando vuoi', $form === 'password', (string) ob_get_clean());
?>
</div>

<p class="rows-group">Il locale</p>
<div class="set-group">
<?php
$venueBody = ((string) $venue['address'] !== '' ? '<p class="small">' . e((string) $venue['address']) . '</p>' : '')
    . ((string) $venue['phone'] !== ''
        ? '<a class="btn btn-line btn-block" href="tel:' . e((string) $venue['phone']) . '">' . icon('phone', 18) . 'Chiama la reception: ' . e(phone_show((string) $venue['phone'])) . '</a>'
        : '<p class="small muted">Per modifiche fuori orario o per il cellulare rivolgiti alla reception.</p>');
echo $row('building', (string) $venue['name'], (string) $venue['phone'] !== '' ? 'Indirizzo e telefono della reception' : 'Contatti', false, $venueBody);
?>
</div>

<form method="post" action="esci.php" class="set-group set-exit">
  <?= csrf_field() ?>
  <button type="submit" class="row-link"><span class="row-ico"><?= icon('logout') ?></span><span class="row-text">Esci</span></button>
</form>
<?php
ui_guest_end();
