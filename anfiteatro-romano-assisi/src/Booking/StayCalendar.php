<?php
declare(strict_types=1);

namespace App\Booking;

use App\App;
use App\I18n\Translator;

/**
 * "Add to calendar" for the guest of a confirmed booking: an .ics file (attached to the e-mail and
 * served by a link) and a prefilled Google Calendar link. The event carries the place and the
 * reference, never the guest's name: calendars are often shared.
 */
final class StayCalendar
{
    public function __construct(private readonly App $app)
    {
    }

    /** The link is not guessable: the code is a keyed hash of the reference. */
    public function code(string $ref): string
    {
        return substr(hash_hmac('sha256', $ref, $this->app->secret('stay')), 0, 32);
    }

    public function url(string $ref): string
    {
        return $this->app->baseUrl() . $this->app->basePath . '/soggiorno/' . $ref . '/' . $this->code($ref) . '.ics';
    }

    public function ics(array $row, Translator $t): string
    {
        [$start, $end, $timed] = $this->moments($row);
        $host = parse_url($this->app->baseUrl(), PHP_URL_HOST) ?: 'localhost';
        $lines = ['BEGIN:VCALENDAR', 'VERSION:2.0', 'PRODID:-//Anfiteatro Romano Assisi//Sito//IT', 'CALSCALE:GREGORIAN', 'METHOD:PUBLISH',
            'BEGIN:VEVENT', 'UID:' . $row['ref'] . '@' . $host, 'DTSTAMP:' . gmdate('Ymd\THis\Z'),
            $timed ? 'DTSTART:' . $start : 'DTSTART;VALUE=DATE:' . $start,
            $timed ? 'DTEND:' . $end : 'DTEND;VALUE=DATE:' . $end,
            'SUMMARY:' . self::escape($this->title($t)),
            'LOCATION:' . self::escape($this->location()),
            'DESCRIPTION:' . self::escape($this->details($row, $t)),
            'END:VEVENT', 'END:VCALENDAR'];
        // Lines longer than 75 bytes must be folded.
        return implode("\r\n", array_map(static fn (string $l): string => implode("\r\n ", mb_str_split($l, 60, 'UTF-8')), $lines)) . "\r\n";
    }

    public function googleUrl(array $row, Translator $t): string
    {
        [$start, $end] = $this->moments($row);
        return 'https://calendar.google.com/calendar/render?' . http_build_query([
            'action' => 'TEMPLATE', 'text' => $this->title($t), 'dates' => "$start/$end",
            'location' => $this->location(), 'details' => $this->details($row, $t),
        ]);
    }

    /**
     * From check-in time on arrival day to check-out time on departure day, local time written in UTC.
     * While the client has not confirmed the times, the event covers whole days instead of a guessed hour.
     *
     * @return array{0: string, 1: string, 2: bool}
     */
    private function moments(array $row): array
    {
        $in = $this->app->setting('stay.checkin_from');
        $out = $this->app->setting('stay.checkout_by');
        if ($in === null || $out === null) {
            // All-day events end on the day after the last one shown.
            return [str_replace('-', '', $row['arrivo']), (new \DateTimeImmutable($row['partenza']))->modify('+1 day')->format('Ymd'), false];
        }
        $rome = new \DateTimeZone('Europe/Rome');
        $utc = new \DateTimeZone('UTC');
        return [
            (new \DateTimeImmutable($row['arrivo'] . ' ' . $in, $rome))->setTimezone($utc)->format('Ymd\THis\Z'),
            (new \DateTimeImmutable($row['partenza'] . ' ' . $out, $rome))->setTimezone($utc)->format('Ymd\THis\Z'),
            true,
        ];
    }

    private function title(Translator $t): string
    {
        return $t->get('mail.event.title', [':name' => (string) $this->app->setting('name')]);
    }

    /** Only the parts of the address the client has confirmed. */
    public function location(): string
    {
        $a = $this->app->setting('address');
        $town = trim(($a['postcode'] ?? '') . ' ' . ($a['town'] ?? '')) . (($a['province'] ?? null) ? ' (' . $a['province'] . ')' : '');
        return implode(', ', array_filter([(string) $this->app->setting('name'), $a['street'] ?? null, $town]));
    }

    private function details(array $row, Translator $t): string
    {
        $lines = [$t->get('mail.event.ref', [':ref' => $row['ref']])];
        if ($phone = $this->app->setting('contacts.phone')) {
            $lines[] = $t->get('mail.event.phone', [':phone' => $phone]);
        }
        return implode("\n", $lines);
    }

    private static function escape(string $text): string
    {
        return str_replace(["\\", ';', ',', "\n"], ["\\\\", '\;', '\,', '\n'], $text);
    }
}
