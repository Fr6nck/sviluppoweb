<?php
$f = fn (array $d) => $view->partial('field', $d + ['errors' => $fieldErrors, 'old' => $old]);
$steps = ['date' => t('booking.step_dates'), 'dati' => t('booking.step_details'), 'fatto' => t('booking.step_done')];
$titles = ['date' => t('booking.title_dates'), 'dati' => t('booking.title_details'), 'fatto' => t('booking.title_done')];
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
    <div class="alert alert--note"><strong><?= e(t('booking.honest_title')) ?></strong> <?= e(t('booking.honest_text')) ?></div>

  <?php elseif ($step === 'dati'): ?>
    <div class="book-grid">
      <aside class="summary" aria-labelledby="summary-title">
        <div class="summary__photo"><?= picture('camera', alt('camera'), '(min-width: 992px) 30vw, 92vw') ?></div>
        <h2 class="title" id="summary-title"><?= e(t('booking.summary')) ?></h2>
        <dl class="datalist">
          <div><dt><?= e(t('booking.unit')) ?></dt><dd><?= e(loc($unit['name'])) ?></dd></div>
          <div><dt><?= e(t('booking.arrival')) ?></dt><dd><?= e(human_date($criteria->arrival)) ?></dd></div>
          <div><dt><?= e(t('booking.departure')) ?></dt><dd><?= e(human_date($criteria->departure)) ?></dd></div>
          <div><dt><?= e(t('booking.nights_label')) ?></dt><dd><?= e($criteria->nights()) ?></dd></div>
          <div><dt><?= e(t('booking.guests')) ?></dt><dd><?= e($criteria->guests) ?></dd></div>
          <div><dt><?= e(t('booking.price')) ?></dt><dd><?= tbc() ?></dd></div>
          <div><dt><?= e(t('booking.tax')) ?></dt><dd><?= tbc() ?></dd></div>
        </dl>
        <p class="muted"><?= e(t('booking.price_note')) ?></p>
        <p><a class="link" href="<?= e(route('book', $criteria->query())) ?>"><?= e(t('booking.change_dates')) ?></a></p>
      </aside>
      <div>
        <div class="alert alert--note"><strong><?= e(t('booking.honest_title')) ?></strong> <?= e(t('booking.honest_text')) ?></div>
        <?php if ($fieldErrors): ?><div class="alert alert--error" role="alert"><?= e(t('form.fix')) ?></div><?php endif; ?>
        <form class="form" method="post" action="<?= e(route('book', ['passo' => 'dati'] + $criteria->query())) ?>" novalidate>
          <?= $f(['name' => 'first_name', 'label' => t('form.first_name'), 'autocomplete' => 'given-name', 'max' => 80]) ?>
          <?= $f(['name' => 'last_name', 'label' => t('form.last_name'), 'autocomplete' => 'family-name', 'max' => 80]) ?>
          <?= $f(['name' => 'email', 'label' => t('form.email'), 'type' => 'email', 'autocomplete' => 'email']) ?>
          <?= $f(['name' => 'phone', 'label' => t('form.phone'), 'type' => 'tel', 'autocomplete' => 'tel', 'max' => 40]) ?>
          <?= $f(['name' => 'country', 'label' => t('form.country'), 'autocomplete' => 'country-name', 'max' => 80]) ?>
          <?= $f(['name' => 'notes', 'label' => t('form.notes'), 'type' => 'textarea', 'required' => false, 'max' => 2000, 'help' => t('form.notes_help')]) ?>
          <?= $view->partial('form-common', ['errors' => $fieldErrors]) ?>
          <button class="btn btn--ink btn--xl" type="submit"><?= e(t('booking.submit')) ?> <?= icon('arrow') ?></button>
        </form>
      </div>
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
