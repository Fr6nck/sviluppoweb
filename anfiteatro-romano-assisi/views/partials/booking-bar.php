<?php
/** Booking bar: arrival, departure, guests. Plain GET form, works without JavaScript. */
$min = $app->minNights();
$today = new DateTimeImmutable('today');
$q = $query ?? [];
$maxGuests = $unit['occupancy']['max'];
?>
<form class="bar" action="<?= e(route('book')) ?>" method="get" data-booking-bar aria-label="<?= e(t('booking.bar_label')) ?>">
  <input type="hidden" name="passo" value="dati">
  <div class="bar__field">
    <label for="bar-arrivo"><?= e(t('booking.arrival')) ?></label>
    <input id="bar-arrivo" type="date" name="arrivo" required min="<?= $today->format('Y-m-d') ?>" value="<?= e(is_string($q['arrivo'] ?? null) ? $q['arrivo'] : '') ?>" data-arrival data-min-nights="<?= $min ?>">
  </div>
  <div class="bar__field">
    <label for="bar-partenza"><?= e(t('booking.departure')) ?></label>
    <input id="bar-partenza" type="date" name="partenza" required min="<?= $today->modify("+$min day")->format('Y-m-d') ?>" value="<?= e(is_string($q['partenza'] ?? null) ? $q['partenza'] : '') ?>" data-departure>
  </div>
  <div class="bar__field bar__field--small">
    <label for="bar-ospiti"><?= e(t('booking.guests')) ?></label>
    <input id="bar-ospiti" type="number" name="ospiti" required min="1" max="<?= $maxGuests ?? 8 ?>" inputmode="numeric" value="<?= e(is_string($q['ospiti'] ?? null) && ctype_digit($q['ospiti']) ? $q['ospiti'] : '2') ?>">
  </div>
  <button class="btn btn--ink" type="submit"><?= e(t($app->payments()->enabled() ? 'pay.bar_submit' : 'booking.bar_submit')) ?> <?= icon('arrow') ?></button>
  <p class="bar__note">
    <?= e(t('booking.min_stay')) ?>: <?= $app->setting('stay.min_nights') === null ? tbc() : e(t('booking.nights', [], $min)) ?>.
    <?= e(t('booking.tax')) ?>: <?= $app->setting('stay.tourist_tax.amount') === null ? tbc() : e(t('booking.tax_excluded')) ?>.
    <?= e(t($app->payments()->enabled() ? 'pay.bar_note' : 'booking.request_note')) ?>
  </p>
</form>
