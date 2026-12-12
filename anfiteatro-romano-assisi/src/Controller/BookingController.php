<?php
declare(strict_types=1);

namespace App\Controller;

use App\Booking\Billing;
use App\Booking\Quote;
use App\Booking\SearchCriteria;
use App\Http\Request;
use App\Http\Response;
use App\Payment\Payments;
use App\Support\Csrf;

/**
 * Booking flow. Steps live in the URL so they can be shared and the back button works:
 *   ?passo=date → dati → fatto                      request mode (the host answers by hand)
 *   ?passo=date → dati → paga → (provider) → esito  when online payment is on and the unit has a
 *                                                   rate for that number of guests
 * Availability and price are decided on the server; the form never carries an amount.
 */
final class BookingController extends PageController
{
    public function handle(Request $request): Response
    {
        $step = $request->query['passo'] ?? 'date';
        $unit = $this->app->content('rooms')[0];
        $payments = $this->app->payments();
        $base = ['unavailable' => false, 'criteria' => null, 'errors' => [], 'fieldErrors' => [], 'old' => [], 'query' => $request->query,
            'quote' => null, 'pay' => false, 'payments' => $payments, 'unit' => $unit];

        if ($step === 'paga' || $step === 'esito') {
            return $this->payment($request, $step, $base);
        }
        $hasDates = $request->str('arrivo') !== '' || $request->str('partenza') !== '';
        [$criteria, $problems] = SearchCriteria::parse(
            $request->str('arrivo'), $request->str('partenza'), $request->str('ospiti') ?: '2',
            $this->app->minNights(), $unit['occupancy']['max'],
        );
        $errors = array_map(fn (string $key): string => t("booking.errors.$key", [':n' => (string) $this->app->minNights()], $this->app->minNights()), $problems);
        $base['criteria'] = $criteria;

        if ($step === 'fatto') {
            $ref = $request->str('rif', 20);
            return preg_match('/^ARA-\d{6}-[A-Z0-9]{4}$/', $ref)
                ? $this->show('book', ['step' => 'fatto', 'ref' => $ref] + $base)
                : Response::redirect(route('book'));
        }
        // A direct link to the details step with invalid dates must not open the form.
        if ($criteria === null) {
            return $this->show('book', ['step' => 'date', 'errors' => $hasDates ? $errors : []] + $base, $hasDates ? 422 : 200);
        }
        // Availability is decided here, on the server. The answer is only "free" or "not free":
        // no occupied dates and no alternative dates ever reach the browser.
        $this->app->channels()->refresh($unit['id']);
        $q = $criteria->query();
        if (!$this->app->availability()->isFree($unit['id'], $q['arrivo'], $q['partenza'])) {
            return $this->show('book', ['step' => 'date', 'unavailable' => true] + $base);
        }
        $quote = Quote::for($this->app, $unit, $criteria);
        $pay = $quote !== null && $payments->enabled();
        $base = ['quote' => $quote, 'pay' => $pay] + $base;
        if ($request->method !== 'POST') {
            return $this->show('book', ['step' => 'dati'] + $base);
        }

        if (!Csrf::check($request->post['_token'] ?? null)) {
            return $this->expired();
        }
        $ref = 'ARA-' . date('ymd') . '-' . strtoupper(substr(str_replace(['0', 'o', '1', 'l'], 'x', bin2hex(random_bytes(4))), 0, 4));
        $done = Response::redirect(route('book', ['passo' => 'fatto', 'rif' => $ref]));
        if ($request->str('website') !== '') {
            return $done;
        }
        $old = [];
        foreach (['first_name' => 80, 'last_name' => 80, 'email' => 190, 'phone' => 40, 'country' => 80, 'notes' => 2000] as $field => $max) {
            $old[$field] = $request->str($field, $max);
        }
        $fieldErrors = [];
        foreach (['first_name', 'last_name', 'country'] as $field) {
            if (mb_strlen($old[$field]) < 2) {
                $fieldErrors[$field] = t("errors.$field");
            }
        }
        if (!filter_var($old['email'], FILTER_VALIDATE_EMAIL)) {
            $fieldErrors['email'] = t('errors.email');
        }
        if (!preg_match('/^[0-9 +().\/-]{6,40}$/', $old['phone'])) {
            $fieldErrors['phone'] = t('errors.phone');
        }
        if ($request->str('privacy') !== '1') {
            $fieldErrors['privacy'] = t('errors.privacy');
        }
        $billing = [];
        if ($pay) {
            [$billing, $billingErrors] = Billing::parse($request);
            $fieldErrors += array_map(static fn (string $key): string => t("pay.errors.$key"), $billingErrors);
        }
        if ($fieldErrors) {
            return $this->show('book', ['step' => 'dati', 'fieldErrors' => $fieldErrors, 'old' => $old + $billing] + $base, 422);
        }

        $entry = ['type' => 'booking', 'ref' => $ref, 'lang' => $this->app->locale(), 'unit' => $unit['id']] + $criteria->query() + $old;
        if (!$pay) {
            $row = $this->app->inbox()->add($entry);
            // The request is saved before any e-mail: a mail server that is down never loses a request
            // and never shows the guest an error (the reason goes to the error log and to the admin).
            $this->app->outbox()->send($this->app->messages()->newRequest($row));
            $this->app->outbox()->send($this->app->messages()->requestReceived($row));
            $this->app->notifications()->announce('request', $row);
            return $done;
        }
        // Payment mode: the booking is saved as pending with the amount computed here. Nobody is
        // e-mailed yet: an unfinished payment is not a request.
        $row = $this->app->inbox()->add($entry + ['billing' => $billing, 'rate' => $quote->rateCents, 'payment' => $payments->block($quote->totalCents, $quote->currency)]);
        $problem = $payments->open($row, $_SERVER['REMOTE_ADDR'] ?? '');
        return Response::redirect(route('book', ['passo' => 'paga', 'rif' => $ref, 'k' => $payments->code($ref)] + ($problem ? ['e' => $problem] : [])));
    }

    /** The page with the link to the provider, and the page the guest comes back to. */
    private function payment(Request $request, string $step, array $base): Response
    {
        $payments = $this->app->payments();
        $ref = $request->str('rif', 20);
        $row = preg_match('/^ARA-\d{6}-[A-Z0-9]{4}$/', $ref) ? $payments->findByRef($ref, $request->str('k', 40)) : null;
        if ($row === null) {
            return $this->notFound();
        }
        $self = ['rif' => $ref, 'k' => $payments->code($ref)];
        $problem = null;
        if ($request->method === 'POST') {
            if (!Csrf::check($request->post['_token'] ?? null)) {
                return $this->expired();
            }
            // Before a new page, make sure an earlier one was not paid in the meantime.
            $row = $payments->settle($row)['row'];
            if ($row['payment']['status'] === 'pending') {
                $problem = $this->app->availability()->isFree($row['unit'], $row['arrivo'], $row['partenza'], $row['id'])
                    ? $payments->open($row, $_SERVER['REMOTE_ADDR'] ?? '')
                    : 'taken';
            }
            return Response::redirect(route('book', ['passo' => $row['payment']['status'] === 'pending' ? 'paga' : 'esito'] + $self + ($problem ? ['e' => $problem] : [])));
        }
        if ($step === 'esito' || $row['payment']['status'] !== 'pending') {
            $row = $payments->settle($row)['row'];
            $step = 'esito';
        }
        $problem = in_array($request->str('e', 10), ['limit', 'hourly', 'provider', 'taken'], true) ? $request->str('e', 10) : null;
        // An old payment page whose hold has run out is not offered again while the nights may be gone.
        $last = end($row['payment']['attempts']) ?: null;
        return $this->show('book', ['step' => $step, 'row' => $row, 'state' => Payments::state($row), 'payUrl' => $last['url'] ?? null,
            'problem' => $problem, 'self' => $self, 'pay' => true] + $base);
    }
}
