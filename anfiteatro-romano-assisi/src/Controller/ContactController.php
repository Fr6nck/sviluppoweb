<?php
declare(strict_types=1);

namespace App\Controller;

use App\Http\Request;
use App\Http\Response;
use App\Support\Csrf;

final class ContactController extends PageController
{
    public function handle(Request $request): Response
    {
        if ($request->method !== 'POST') {
            return $this->show('contact', ['sent' => isset($request->query['inviato']), 'errors' => [], 'old' => []]);
        }
        if (!Csrf::check($request->post['_token'] ?? null)) {
            return $this->expired();
        }
        $done = Response::redirect(route('contact', ['inviato' => 1]) . '#form');
        // Honeypot: a bot that fills the hidden field gets the same "thank you" and nothing is saved.
        if ($request->str('website') !== '') {
            return $done;
        }

        $subjects = array_keys($this->app->translator()->raw('contact.subjects'));
        $old = [
            'subject' => $request->str('subject', 40),
            'name' => $request->str('name', 120),
            'email' => $request->str('email', 190),
            'phone' => $request->str('phone', 40),
            'message' => $request->str('message', 4000),
        ];
        $errors = [];
        if (!in_array($old['subject'], $subjects, true)) {
            $errors['subject'] = t('errors.subject');
        }
        if (mb_strlen($old['name']) < 2) {
            $errors['name'] = t('errors.name');
        }
        if (!filter_var($old['email'], FILTER_VALIDATE_EMAIL)) {
            $errors['email'] = t('errors.email');
        }
        if (mb_strlen($old['message']) < 10) {
            $errors['message'] = t('errors.message');
        }
        if ($request->str('privacy') !== '1') {
            $errors['privacy'] = t('errors.privacy');
        }
        if ($errors) {
            return $this->show('contact', ['sent' => false, 'errors' => $errors, 'old' => $old], 422);
        }

        $row = $this->app->inbox()->add(['type' => 'message', 'lang' => $this->app->locale()] + $old);
        // Saved first, e-mailed second: see BookingController.
        $this->app->outbox()->send($this->app->messages()->newMessage($row));
        $this->app->notifications()->announce('message', $row);
        return $done;
    }
}
