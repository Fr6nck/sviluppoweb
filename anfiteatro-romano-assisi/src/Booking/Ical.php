<?php
declare(strict_types=1);

namespace App\Booking;

/** Reads and writes iCalendar files. Only dates are kept: never names, never descriptions. */
final class Ical
{
    /**
     * @return list<array{0: string, 1: string}> occupied periods [first night, departure day), as Y-m-d
     */
    public static function parse(string $ics): array
    {
        // Unfold: a line starting with a space or tab continues the previous one.
        $lines = preg_split('/\r\n|\n|\r/', preg_replace('/(\r\n|\n|\r)[ \t]/', '', $ics)) ?: [];
        $periods = [];
        $event = null;
        foreach ($lines as $line) {
            $upper = strtoupper(trim($line));
            if ($upper === 'BEGIN:VEVENT') {
                $event = [];
            } elseif ($upper === 'END:VEVENT' && $event !== null) {
                if (isset($event['start']) && ($event['status'] ?? '') !== 'CANCELLED') {
                    $start = $event['start'];
                    $end = $event['end'] ?? null;
                    if ($end === null || $end <= $start) {
                        $end = (new \DateTimeImmutable($start))->modify('+1 day')->format('Y-m-d');
                    }
                    $periods[] = [$start, $end];
                }
                $event = null;
            } elseif ($event !== null && str_contains($line, ':')) {
                [$name, $value] = explode(':', $line, 2);
                $parts = explode(';', strtoupper($name));
                if ($parts[0] === 'STATUS') {
                    $event['status'] = strtoupper(trim($value));
                } elseif ($parts[0] === 'DTSTART' || $parts[0] === 'DTEND') {
                    $date = self::date(trim($value), $name);
                    if ($date !== null) {
                        $event[$parts[0] === 'DTSTART' ? 'start' : 'end'] = $date;
                    }
                }
            }
        }
        sort($periods);
        return $periods;
    }

    /** A DATE or DATE-TIME value as the Italian calendar day it falls on. */
    private static function date(string $value, string $name): ?string
    {
        if (preg_match('/^(\d{4})(\d{2})(\d{2})$/', $value, $m)) {
            return checkdate((int) $m[2], (int) $m[3], (int) $m[1]) ? "$m[1]-$m[2]-$m[3]" : null;
        }
        if (!preg_match('/^(\d{8})T(\d{6})(Z?)$/', $value, $m)) {
            return null;
        }
        try {
            $zone = new \DateTimeZone('Europe/Rome');
            if ($m[3] === 'Z') {
                $zone = new \DateTimeZone('UTC');
            } elseif (preg_match('/TZID=([^;:]+)/i', $name, $tz)) {
                $zone = new \DateTimeZone(trim($tz[1], '"'));
            }
            $moment = \DateTimeImmutable::createFromFormat('Ymd His', "$m[1] $m[2]", $zone);
            return $moment ? $moment->setTimezone(new \DateTimeZone('Europe/Rome'))->format('Y-m-d') : null;
        } catch (\Exception) {
            return null;
        }
    }

    /**
     * @param list<array{id: string, from: string, to: string}> $events
     */
    public static function build(array $events, string $host, string $summary): string
    {
        $out = ['BEGIN:VCALENDAR', 'VERSION:2.0', 'PRODID:-//Anfiteatro Romano Assisi//Sito//IT', 'CALSCALE:GREGORIAN', 'METHOD:PUBLISH'];
        $stamp = gmdate('Ymd\THis\Z');
        foreach ($events as $event) {
            array_push($out, 'BEGIN:VEVENT', 'UID:' . $event['id'] . '@' . $host, 'DTSTAMP:' . $stamp,
                'DTSTART;VALUE=DATE:' . str_replace('-', '', $event['from']), 'DTEND;VALUE=DATE:' . str_replace('-', '', $event['to']),
                'SUMMARY:' . $summary, 'END:VEVENT');
        }
        $out[] = 'END:VCALENDAR';
        return implode("\r\n", $out) . "\r\n";
    }
}
