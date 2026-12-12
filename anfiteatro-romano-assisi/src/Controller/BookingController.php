<?php
declare(strict_types=1);

namespace App\Controller;

use App\Booking\SearchCriteria;
use App\Http\Request;
use App\Http\Response;
use App\Support\Csrf;

/**
 * Booking flow in request mode. Steps live in the URL (?passo=date|dati|fatto) so they can be
 * shared and the back button works. Availability is checked on the server; prices are not
 * computed yet, so the page says clearly that this is a request the host answers by hand. The
 * owner gets "new request" and the guest "request received" by e-mail.
 */
final class BookingController extends PageController
{
    public function handle(Request $request): Response
    {
        $step = $request->query['passo'] ?? 'date';
        $unit = $this->app->content('rooms')[0];
        $hasDates = $request->str('arrivo') !== '' || $request->str('partenza') !== '';
        [$criteria, $problems] = SearchCriteria::parse(
            $request->str('arrivo'), $request->str('partenza'), $request->str('ospiti') ?: '2',
            $this->app->minNights(), $unit['occupancy']['max'],
        );
        $errors = array_map(fn (string $key): string => t("booking.errors.$key", [':n' => (string) $this->app->minNights()], $this->app->minNights()), $problems);
        $base = ['unavailable' => false, 'criteria' => $criteria, 'errors' => [], 'fieldErrors' => [], 'old' => [], 'query' => $request->query];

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
        if ($fieldErrors) {
            return $this->show('book', ['step' => 'dati', 'fieldErrors' => $fieldErrors, 'old' => $old] + $base, 422);
        }

        $row = $this->app->inbox()->add(['type' => 'booking', 'ref' => $ref, 'lang' => $this->app->locale(),
            'unit' => $unit['id']] + $criteria->query() + $old);
        // The request is saved before any e-mail: a mail server that is down never loses a request
        // and never shows the guest an error (the reason goes to the error log and to the admin).
        $this->app->outbox()->send($this->app->messages()->newRequest($row));
        $this->app->outbox()->send($this->app->messages()->requestReceived($row));
        return $done;
    }
}
