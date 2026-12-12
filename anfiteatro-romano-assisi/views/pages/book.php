<?php
$f = fn (array $d) => $view->partial('field', $d + ['errors' => $fieldErrors, 'old' => $old]);
$enabled = $payments->enabled();
$provider = $enabled ? $payments->providerName() : '';
$steps = $pay || ($enabled && $step === 'date')
    ? ['date' => t('booking.step_dates'), 'dati' => t('booking.step_details'), 'paga' => t('pay.step_pay'), 'esito' => t('pay.step_result')]
    : ['date' => t('booking.step_dates'), 'dati' => t('booking.step_details'), 'fatto' => t('booking.step_done')];
$state ??= null;
$titles = ['date' => t('booking.title_dates'), 'dati' => t('booking.title_details'), 'fatto' => t('booking.title_done'), 'paga' => t('pay.title_pay'),
    'esito' => t($state === 'paid' ? 'pay.title_paid' : ($state === 'check' ? 'pay.title_check' : 'pay.title_open'))];
$test = $enabled && $payments->mode() === 'test';
?>
<section class="page-head section--bone">
  <div class="wrap">
    <ol class="steps" aria-label="<?= e(t('booking.steps_label')) ?>">
      <?php $n = 0; foreach ($steps as $key => $label): $n++; ?>
      <li<?= $key === $step ? ' aria-current="step"' : '' ?>><span aria-hidden="true">0<?= $n ?></span> <?= e($label) ?></li>
      <?php endforeach; ?>
    </ol>
    <h1 class="display-l"><?= e($titles[$step]) ?></h1>
  </div>
</section>
<section class="section section--bone section--tight">
  <div class="wrap">
  <?php if ($step === 'date'): ?>
    <?php if ($errors): ?><div class="alert alert--error" role="alert"><?php foreach ($errors as $error): ?><p><?= e($error) ?></p><?php endforeach; ?></div><?php endif; ?>
    <?php if ($unavailable): ?><div class="alert alert--error" role="alert"><p><?= e(t('booking.unavailable')) ?></p><p><a class="link" href="<?= e(route('contact')) ?>"><?= e(t('common.write_us')) ?></a></p></div><?php endif; ?>
    <?= $view->partial('booking-bar', ['app' => $app, 'unit' => $unit, 'query' => $query]) ?>
    <?php if (!$enabled): ?><div class="alert alert--note"><strong><?= e(t('booking.honest_title')) ?></strong> <?= e(t('booking.honest_text')) ?></div><?php endif; ?>

  <?php elseif ($step === 'dati'): ?>
    <div class="book-grid">
      <aside class="summary" aria-labelledby="summary-title">
        <div class="summary__photo"><?= picture(slot('book.summary'), alt(slot('book.summary')), '(min-width: 992px) 30vw, 92vw') ?></div>
        <h2 class="title" id="summary-title"><?= e(t('booking.summary')) ?></h2>
        <dl class="datalist">
          <div><dt><?= e(t('booking.unit')) ?></dt><dd><?= e(loc($unit['name'])) ?></dd></div>
          <div><dt><?= e(t('booking.arrival')) ?></dt><dd><?= e(human_date($criteria->arrival)) ?></dd></div>
          <div><dt><?= e(t('booking.departure')) ?></dt><dd><?= e(human_date($criteria->departure)) ?></dd></div>
          <div><dt><?= e(t('booking.nights_label')) ?></dt><dd><?= e($criteria->nights()) ?></dd></div>
          <div><dt><?= e(t('booking.guests')) ?></dt><dd><?= e($criteria->guests) ?></dd></div>
          <?php if ($quote): ?>
          <div><dt><?= e(t('pay.rate')) ?></dt><dd><?= e(money($quote->rateCents)) ?></dd></div>
          <div><dt><?= e(t('pay.total')) ?></dt><dd><strong><?= e(money($quote->totalCents)) ?></strong></dd></div>
          <?php else: ?>
          <div><dt><?= e(t('booking.price')) ?></dt><dd><?= tbc() ?></dd></div>
          <?php endif; ?>
          <div><dt><?= e(t('booking.tax')) ?></dt><dd><?= $quote && $quote->taxMaxCents !== null ? e(t('pay.tax_max', [':amount' => money($quote->taxMaxCents)])) : tbc() ?></dd></div>
        </dl>
        <?php if ($quote && $quote->taxMaxCents !== null): ?><p class="muted"><?= e(t('pay.tax_note')) ?></p><?php endif; ?>
        <?php if (!$pay): ?><p class="muted"><?= e(t($quote ? 'pay.request_price_note' : 'booking.price_note')) ?></p><?php endif; ?>
        <p><a class="link" href="<?= e(route('book', $criteria->query())) ?>"><?= e(t('booking.change_dates')) ?></a></p>
      </aside>
      <div>
        <?php if ($pay): ?>
        <div class="alert alert--note"><strong><?= e(t('pay.note_title')) ?></strong> <?= e(t('pay.note_text', [':provider' => $provider])) ?></div>
        <?php if ($test): ?><div class="alert alert--test"><?= e(t('pay.test')) ?></div><?php endif; ?>
        <?php else: ?>
        <div class="alert alert--note"><strong><?= e(t('booking.honest_title')) ?></strong> <?= e(t('booking.honest_text')) ?></div>
        <?php endif; ?>
        <?php if ($fieldErrors): ?><div class="alert alert--error" role="alert"><?= e(t('form.fix')) ?></div><?php endif; ?>
        <form class="form" method="post" action="<?= e(route('book', ['passo' => 'dati'] + $criteria->query())) ?>" novalidate>
          <?= $f(['name' => 'first_name', 'label' => t('form.first_name'), 'autocomplete' => 'given-name', 'max' => 80]) ?>
          <?= $f(['name' => 'last_name', 'label' => t('form.last_name'), 'autocomplete' => 'family-name', 'max' => 80]) ?>
          <?= $f(['name' => 'email', 'label' => t('form.email'), 'type' => 'email', 'autocomplete' => 'email']) ?>
          <?= $f(['name' => 'phone', 'label' => t('form.phone'), 'type' => 'tel', 'autocomplete' => 'tel', 'max' => 40]) ?>
          <?= $f(['name' => 'country', 'label' => t('form.country'), 'autocomplete' => 'country-name', 'max' => 80]) ?>
          <?= $f(['name' => 'notes', 'label' => t('form.notes'), 'type' => 'textarea', 'required' => false, 'max' => 2000, 'help' => t('form.notes_help')]) ?>
          <?php if ($pay): ?>
          <fieldset class="form__group">
            <legend class="title"><?= e(t('pay.billing')) ?></legend>
            <div class="form">
              <?= $f(['name' => 'bill_address', 'label' => t('pay.address'), 'autocomplete' => 'street-address', 'max' => 160]) ?>
              <?= $f(['name' => 'bill_postcode', 'label' => t('pay.postcode'), 'autocomplete' => 'postal-code', 'max' => 16]) ?>
              <?= $f(['name' => 'bill_city', 'label' => t('pay.city'), 'autocomplete' => 'address-level2', 'max' => 80]) ?>
              <?= $f(['name' => 'bill_country', 'label' => t('pay.country'), 'autocomplete' => 'country-name', 'max' => 80]) ?>
              <?= $f(['name' => 'bill_tax_code', 'label' => t('pay.tax_code'), 'required' => false, 'max' => 30]) ?>
              <div class="field field--full field--check">
                <input type="checkbox" id="bill_company" name="bill_company" value="1"<?= ($old['bill_company'] ?? '') === '1' ? ' checked' : '' ?>>
                <label for="bill_company"><?= e(t('pay.company')) ?></label>
              </div>
              <?php // Shown only when the box is ticked, with CSS :has() — no script needed. Not "required" in HTML: hidden required fields would block the form. ?>
              <div class="form company-fields field--full">
                <?= $f(['name' => 'bill_company_name', 'label' => t('pay.company_name'), 'required' => false, 'autocomplete' => 'organization', 'max' => 160]) ?>
                <?= $f(['name' => 'bill_vat', 'label' => t('pay.vat'), 'required' => false, 'max' => 30]) ?>
                <?= $f(['name' => 'bill_sdi', 'label' => t('pay.sdi'), 'required' => false, 'max' => 10]) ?>
              </div>
            </div>
          </fieldset>
          <?php endif; ?>
          <?= $view->partial('form-common', ['errors' => $fieldErrors]) ?>
          <button class="btn btn--ink btn--xl" type="submit"><?= e(t($pay ? 'pay.submit' : 'booking.submit')) ?> <?= icon('arrow') ?></button>
        </form>
      </div>
    </div>

  <?php elseif ($step === 'paga' || $step === 'esito'): $amount = money($row['payment']['received'] ?? $row['payment']['expected']); ?>
    <div class="done">
      <?php if ($row['payment']['mode'] === 'test'): ?><div class="alert alert--test"><?= e(t('pay.test')) ?></div><?php endif; ?>
      <?php if ($problem): ?><div class="alert alert--error" role="alert"><p><?= e(t("pay.problems.$problem")) ?></p><p><a class="link" href="<?= e(route('contact')) ?>"><?= e(t('common.write_us')) ?></a></p></div><?php endif; ?>
      <?php if ($state === 'paid'): ?>
        <p class="brace"><?= e(t('booking.done_tag')) ?></p>
        <p class="lead measure"><?= e(t('pay.paid_text', [':amount' => $amount])) ?></p>
      <?php elseif ($state === 'check'): ?>
        <p class="lead measure"><?= e(t('pay.check_text')) ?></p>
      <?php elseif ($step === 'esito'): ?>
        <p class="lead measure"><?= e(t('pay.open_text')) ?></p>
        <p><a class="btn btn--ink" href="<?= e(route('book', ['passo' => 'paga'] + $self)) ?>"><?= e(t('pay.back_to_pay')) ?></a></p>
      <?php else: ?>
        <p class="lead measure"><?= e(t('pay.intro', [':ref' => $row['ref'], ':amount' => $amount])) ?></p>
        <?php if ($state === 'pending' && $payUrl): ?>
        <p><a class="btn btn--ink btn--xl" href="<?= e($payUrl) ?>" rel="noopener"><?= e(t('pay.go', [':provider' => $provider])) ?> <?= icon('arrow') ?></a></p>
        <p class="muted measure"><?= e(t('pay.go_note', [':provider' => $provider, ':n' => (string) App\Payment\Payments::HOLD_MINUTES])) ?></p>
        <?php endif; ?>
        <form class="retry" method="post" action="<?= e(route('book', ['passo' => 'paga'] + $self)) ?>">
          <input type="hidden" name="_token" value="<?= e(App\Support\Csrf::token()) ?>">
          <p class="muted"><?= e(t('pay.retry_help')) ?></p>
          <button class="btn" type="submit"><?= e(t('pay.retry')) ?></button>
        </form>
      <?php endif; ?>
      <p class="done__ref"><span class="micro"><?= e(t('booking.ref')) ?></span> <strong><?= e($row['ref']) ?></strong></p>
      <?php if ($state === 'paid' || $state === 'check'): ?><p><a class="btn btn--ink" href="<?= e(route('home')) ?>"><?= e(t('booking.back_home')) ?></a></p><?php endif; ?>
    </div>

  <?php else: ?>
    <div class="done">
      <p class="brace"><?= e(t('booking.done_tag')) ?></p>
      <p class="lead measure"><?= e(t('booking.done_text')) ?></p>
      <p class="done__ref"><span class="micro"><?= e(t('booking.ref')) ?></span> <strong><?= e($ref) ?></strong></p>
      <p><a class="btn btn--ink" href="<?= e(route('home')) ?>"><?= e(t('booking.back_home')) ?></a></p>
    </div>
  <?php endif; ?>
  </div>
</section>
