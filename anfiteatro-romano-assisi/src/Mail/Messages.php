<?php
declare(strict_types=1);

namespace App\Mail;

use App\App;
use App\Booking\StayCalendar;
use App\I18n\Translator;

/**
 * The catalogue: every e-mail the site sends. Guest e-mails are in the guest's language and answer
 * to the first recipient; owner e-mails are in the owner's language and answer to the guest.
 */
final class Messages
{
    public function __construct(private readonly App $app, private readonly Outbox $outbox)
    {
    }

    /** To the owner: a guest has sent a stay request. */
    public function newRequest(array $row): MailMessage
    {
        $t = $this->translator($this->app->defaultLocale());
        $name = trim($row['first_name'] . ' ' . $row['last_name']);
        $content = (new Content())
            ->title('nuova richiesta.')
            ->paragraph("$name chiede di soggiornare. Non è ancora una prenotazione: le notti restano libere finché non segni la richiesta come «Confermata».")
            ->data($this->stayRows($row, $t) + ['Nome' => $name, 'E-mail' => $row['email'], 'Telefono' => $row['phone'], 'Paese' => $row['country'],
                'Note' => $row['notes'], 'Lingua dell’ospite' => $t->raw('languages.' . $row['lang']) ?? $row['lang']])
            ->buttons([['Apri la richiesta', $this->adminUrl($row)]])
            ->note('Per rispondere all’ospite basta rispondere a questa e-mail. L’ospite ha già ricevuto un messaggio che dice «richiesta ricevuta, non ancora confermata».');
        return $this->compose($content, $t, $this->outbox->recipients(), sprintf('Nuova richiesta %s · %s → %s · %s', $row['ref'],
            date('d/m', strtotime($row['arrivo'])), date('d/m/Y', strtotime($row['partenza'])), $name), $row['email']);
    }

    /** To the guest, at the same moment: received, not yet a booking. */
    public function requestReceived(array $row): MailMessage
    {
        $t = $this->translator($row['lang']);
        $content = (new Content())
            ->title($t->get('mail.received.title'))
            ->paragraph($t->get('mail.received.intro', [':name' => $row['first_name']]))
            ->data($this->stayRows($row, $t))
            ->note($t->get('mail.received.note'));
        return $this->compose($content, $t, [$row['email']], $t->get('mail.received.subject', [':ref' => $row['ref']]), $this->outbox->recipients()[0] ?? null);
    }

    /** To the guest when the owner confirms: the booking, with "add to calendar". */
    public function bookingConfirmed(array $row): MailMessage
    {
        $t = $this->translator($row['lang']);
        $calendar = new StayCalendar($this->app);
        $in = $this->app->setting('stay.checkin_from');
        $to = $this->app->setting('stay.checkin_to');
        $paid = ($row['payment']['status'] ?? null) === 'paid';
        $content = new Content();
        $content->title($t->get('mail.confirmed.title'));
        if ($this->isTest($row)) {
            $content->notice($t->get('mail.test_notice'), 'warning');
        }
        $content
            ->paragraph($t->get($paid ? 'mail.confirmed.intro_paid' : 'mail.confirmed.intro', [':name' => $row['first_name']]))
            ->data($this->stayRows($row, $t) + [
                $t->get('mail.labels.paid') => $paid ? money($row['payment']['received'], $t->raw('mail.lang')) : null,
                // Times the client has not confirmed yet are left out rather than guessed.
                $t->get('mail.labels.checkin') => $in === null ? null : ($to === null ? $t->get('mail.from_time', [':from' => $in]) : $t->get('mail.between', [':from' => $in, ':to' => $to])),
                $t->get('mail.labels.checkout') => ($out = $this->app->setting('stay.checkout_by')) === null ? null : $t->get('mail.by_time', [':by' => $out]),
                $t->get('mail.labels.where') => $calendar->location(),
            ])
            ->paragraph($t->get('mail.confirmed.calendar'))
            ->buttons([['Google Calendar', $calendar->googleUrl($row, $t)], ['Apple Calendar · Outlook', $calendar->url($row['ref'])]])
            ->note($t->get('mail.confirmed.note'));
        $message = $this->compose($content, $t, [$row['email']], $this->testPrefix($row) . $t->get('mail.confirmed.subject', [':ref' => $row['ref']]), $this->outbox->recipients()[0] ?? null);
        $message->attachments[] = ['name' => 'soggiorno-' . $row['ref'] . '.ics', 'type' => 'text/calendar; charset=UTF-8; method=PUBLISH', 'data' => $calendar->ics($row, $t)];
        return $message;
    }

    /** To the owner: a booking paid online. The nights are already closed. */
    public function bookingPaid(array $row): MailMessage
    {
        $t = $this->translator($this->app->defaultLocale());
        $name = trim($row['first_name'] . ' ' . $row['last_name']);
        $content = new Content();
        $content->title('prenotazione pagata.');
        if ($this->isTest($row)) {
            $content->notice('PROVA: pagamento fatto in modalità di prova. Nessun denaro è stato incassato.', 'warning');
        }
        $content
            ->paragraph("$name ha prenotato e pagato online. Le notti sono già chiuse sul sito e nei calendari inviati a Booking.com e Airbnb; l’ospite ha ricevuto la conferma con il calendario.")
            ->data($this->stayRows($row, $t) + ['Pagato online' => money($row['payment']['received'], 'it') . ' (' . $this->app->payments()->providerName() . ')',
                'Tariffa a notte' => money($row['rate'], 'it')] + $this->guestRows($row, $t) + $this->billingRows($row))
            ->buttons([['Apri la prenotazione', $this->adminUrl($row)]])
            ->note('Per scrivere all’ospite basta rispondere a questa e-mail.');
        return $this->compose($content, $t, $this->outbox->recipients(), $this->testPrefix($row) . sprintf('Prenotazione pagata %s · %s → %s · %s', $row['ref'],
            date('d/m', strtotime($row['arrivo'])), date('d/m/Y', strtotime($row['partenza'])), $name), $row['email']);
    }

    /** To the owner: money arrived but something does not add up. The guest has been told nothing. */
    public function paymentToCheck(array $row): MailMessage
    {
        $t = $this->translator($this->app->defaultLocale());
        $name = trim($row['first_name'] . ' ' . $row['last_name']);
        $why = ($row['payment']['reason'] ?? '') === 'amount'
            ? 'L’importo ricevuto è diverso da quello atteso.'
            : 'Il pagamento è arrivato quando la pagina era scaduta e nel frattempo una o più di queste notti sono state occupate.';
        $content = new Content();
        $content->title('pagamento da verificare.')->notice($why . ' L’ospite non ha ricevuto nessuna conferma: decidi tu.', 'warning');
        if ($this->isTest($row)) {
            $content->notice('PROVA: pagamento fatto in modalità di prova.');
        }
        $content
            ->data($this->stayRows($row, $t) + ['Importo atteso' => money($row['payment']['expected'], 'it'),
                'Importo ricevuto' => money($row['payment']['received'], 'it') . ' ' . $row['payment']['received_currency']] + $this->guestRows($row, $t))
            ->paragraph('Controlla il pagamento nel tuo conto ' . $this->app->payments()->providerName() . '. Se è tutto a posto, segna la richiesta come «Confermata»: l’ospite riceve la conferma. Altrimenti scrivi all’ospite e rimborsa dal conto.')
            ->buttons([['Apri la prenotazione', $this->adminUrl($row)]]);
        return $this->compose($content, $t, $this->outbox->recipients(), $this->testPrefix($row) . 'Pagamento da verificare ' . $row['ref'] . ' · ' . $name, $row['email']);
    }

    private function isTest(array $row): bool
    {
        return ($row['payment']['mode'] ?? null) === 'test';
    }

    private function testPrefix(array $row): string
    {
        return $this->isTest($row) ? '[TEST] ' : '';
    }

    /** @return array<string, string> */
    private function guestRows(array $row, Translator $t): array
    {
        return ['Nome' => trim($row['first_name'] . ' ' . $row['last_name']), 'E-mail' => $row['email'], 'Telefono' => $row['phone'], 'Paese' => $row['country'],
            'Note' => $row['notes'], 'Lingua dell’ospite' => $t->raw('languages.' . $row['lang']) ?? $row['lang']];
    }

    /** @return array<string, string> */
    private function billingRows(array $row): array
    {
        $b = $row['billing'] ?? [];
        return $b ? ['Fatturazione' => trim(($b['bill_company_name'] !== '' ? $b['bill_company_name'] . "\n" : '') . $b['bill_address'] . "\n" . $b['bill_postcode'] . ' ' . $b['bill_city'] . "\n" . $b['bill_country']),
            'Codice fiscale' => $b['bill_tax_code'], 'Partita IVA' => $b['bill_vat'], 'Codice destinatario' => $b['bill_sdi']] : [];
    }

    /** To the owner: a message from the contact form. */
    public function newMessage(array $row): MailMessage
    {
        $t = $this->translator($this->app->defaultLocale());
        $subject = $t->raw('contact.subjects.' . $row['subject']) ?? $row['subject'];
        $content = (new Content())
            ->title('nuovo messaggio.')
            ->data(['Argomento' => $subject, 'Nome' => $row['name'], 'E-mail' => $row['email'], 'Telefono' => $row['phone'], 'Messaggio' => $row['message']])
            ->buttons([['Apri nel pannello', $this->adminUrl($row)]])
            ->note('Per rispondere basta rispondere a questa e-mail.');
        return $this->compose($content, $t, $this->outbox->recipients(), "Nuovo messaggio dal sito · $subject · " . $row['name'], $row['email']);
    }

    /** To the recipients, from the admin button: proves that mail leaves and arrives. */
    public function test(string $sentBy): MailMessage
    {
        $t = $this->translator($this->app->defaultLocale());
        $content = (new Content())
            ->title('messaggio di prova.')
            ->notice('Questo è un messaggio di prova: non riguarda nessun ospite.')
            ->paragraph('Se lo leggi, le e-mail del sito partono e arrivano a questo indirizzo. Controlla che non sia finito nella posta indesiderata.')
            ->data(['Inviato il' => date('d/m/Y H:i'), 'Dal pannello, utente' => $sentBy, 'Destinatari' => implode("\n", $this->outbox->recipients())]);
        return $this->compose($content, $t, $this->outbox->recipients(), 'Messaggio di prova · ' . $this->app->setting('name'), null);
    }

    /** @return array<string, string|int> */
    private function stayRows(array $row, Translator $t): array
    {
        $nights = (int) (new \DateTimeImmutable($row['arrivo']))->diff(new \DateTimeImmutable($row['partenza']))->format('%a');
        return [
            $t->get('mail.labels.ref') => $row['ref'],
            $t->get('mail.labels.arrival') => $this->date($row['arrivo'], $t),
            $t->get('mail.labels.departure') => $this->date($row['partenza'], $t),
            $t->get('mail.labels.nights') => $nights,
            $t->get('mail.labels.guests') => $row['ospiti'],
        ];
    }

    private function date(string $day, Translator $t): string
    {
        $date = new \DateTimeImmutable($day);
        return $t->get('dates.format', [':d' => $date->format('j'), ':m' => $t->raw('dates.months')[(int) $date->format('n') - 1], ':y' => $date->format('Y')]);
    }

    private function adminUrl(array $row): string
    {
        return $this->app->baseUrl() . $this->app->basePath . '/admin/richieste/' . $row['id'];
    }

    private function translator(string $locale): Translator
    {
        $locale = in_array($locale, $this->app->locales(), true) ? $locale : $this->app->defaultLocale();
        return new Translator($this->app->strings($locale), $this->app->strings($this->app->defaultLocale()));
    }

    /** @param list<string> $to */
    private function compose(Content $content, Translator $t, array $to, string $subject, ?string $replyTo): MailMessage
    {
        $name = (string) $this->app->setting('name');
        $a = $this->app->setting('address');
        $place = trim(($a['street'] ?? '') . ' ' . ($a['postcode'] ?? '') . ' ' . ($a['town'] ?? '')) . (($a['province'] ?? null) ? ' (' . $a['province'] . ')' : '');
        // Footer: only what the client has confirmed.
        $footer = array_values(array_filter([
            $name . ' · ' . $place,
            $this->app->setting('contacts.phone'),
            ($cin = $this->app->setting('legal.cin')) ? 'CIN ' . $cin : null,
            preg_replace('#^https?://#', '', $this->app->siteUrl()),
        ]));
        $frame = ['name' => $name, 'logo' => $this->app->baseUrl() . $this->app->basePath . '/assets/img/email-logo.png',
            'signature' => $t->get('mail.signature', [':name' => $name]), 'footer' => $footer];
        $lang = $t->raw('mail.lang') ?? $this->app->defaultLocale();
        return new MailMessage($this->outbox->fromAddress(), $this->outbox->fromName(), $to, $subject, $content->text($frame), $content->html($frame, $lang, $subject), $replyTo);
    }
}
