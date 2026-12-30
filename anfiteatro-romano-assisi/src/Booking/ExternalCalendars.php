<?php
declare(strict_types=1);

namespace App\Booking;

use App\Storage\JsonStore;
use App\Support\Env;

/**
 * The channels' calendars (Booking.com, Airbnb), one iCal link each per unit.
 *
 * Reading: nights each channel has sold, refreshed at most every 20 minutes; if a channel does not
 * answer, the last nights read stay valid and the error is kept for the admin. Only dates are stored.
 *
 * Writing: each channel imports its own calendar from the site (see Availability::feed). A channel may
 * list again in its own calendar the dates it imported from the site: those are echoes, not bookings,
 * and must not be passed on to the other channel, or a cancelled night could bounce between the two
 * for ever. So two dates are kept for every night: since when the site has been sending it to the
 * channel ("sent") and since when the channel has been listing it ("seen"). A night is an echo only if
 * the site sent it first; a night the channel had already sold stays its booking even if the owner
 * then blocks it too (removing that block must not reopen the night on the other channel).
 */
final class ExternalCalendars
{
    /** The channels, with the name the owner knows them by. */
    public const CHANNELS = ['booking' => 'Booking.com', 'airbnb' => 'Airbnb'];
    /** What a link's host gives away about the channel it comes from: catches a link pasted in the wrong box. */
    private const HOSTS = ['booking' => 'booking.com', 'airbnb' => 'airbnb.'];
    private const EMPTY = ['url' => null, 'periods' => [], 'read_at' => null, 'checked_at' => null, 'error' => null, 'seen' => [], 'sent' => [], 'sent_at' => null];
    private const FRESH = 1200;       // 20 minutes
    private const TIMEOUT = 6;
    private const MAX_BYTES = 2097152; // 2 MB

    public function __construct(private readonly JsonStore $store)
    {
    }

    public static function name(string $channel): string
    {
        return self::CHANNELS[$channel] ?? $channel;
    }

    /**
     * Every channel of a unit, linked or not, in the order of CHANNELS.
     * seen and sent: night (Y-m-d) → since when, in seconds with fractions (two events of the same second keep their order)
     * @return array<string, array{url: ?string, periods: list<array{0: string, 1: string}>, read_at: ?int, checked_at: ?int, error: ?string, seen: array<string, float>, sent: array<string, float>, sent_at: ?int}>
     */
    public function all(string $unit): array
    {
        $saved = self::unit($this->store->read('channels')[$unit] ?? []);
        $all = [];
        foreach (array_keys(self::CHANNELS) as $channel) {
            $all[$channel] = ($saved[$channel] ?? []) + self::EMPTY;
        }
        return $all;
    }

    /** @return array{url: ?string, periods: list<array{0: string, 1: string}>, read_at: ?int, checked_at: ?int, error: ?string, seen: array<string, float>, sent: array<string, float>, sent_at: ?int} */
    public function state(string $unit, string $channel): array
    {
        return $this->all($unit)[$channel] ?? self::EMPTY;
    }

    /** @param list<array{0: string, 1: string}> $periods @return array<string, true> every night of the periods */
    public static function nights(array $periods): array
    {
        $nights = [];
        foreach ($periods as [$from, $to]) {
            for ($day = new \DateTimeImmutable($from); $day->format('Y-m-d') < $to; $day = $day->modify('+1 day')) {
                $nights[$day->format('Y-m-d')] = true;
            }
        }
        return $nights;
    }

    /**
     * Since when each night has been in a list: the date already known for nights still there, now for new ones.
     * @param array<string, float> $before @param list<array{0: string, 1: string}> $periods @return array<string, float>
     */
    private static function since(array $before, array $periods): array
    {
        $now = microtime(true);
        $since = [];
        foreach (self::nights($periods) as $night => $_) {
            $since[$night] = (float) ($before[$night] ?? $now);
        }
        return $since;
    }

    /** Before Airbnb, the file kept one channel per unit (Booking.com) at the top level: read it as Booking.com. */
    private static function unit(array $saved): array
    {
        return array_key_exists('url', $saved) || array_key_exists('periods', $saved) ? ['booking' => $saved] : $saved;
    }

    /**
     * Plain-language problem with a link for this channel, or null when it can be used.
     * $ownToken is the secret of the site's own calendar links (App::icalToken); optional only so that an
     * older AdminController uploaded next to this file keeps working.
     */
    public function linkProblem(string $url, string $channel, string $ownToken = ''): ?string
    {
        $scheme = strtolower((string) parse_url($url, PHP_URL_SCHEME));
        // http is accepted only by the automated tests, which read a fake channel on this machine.
        $allowed = Env::get('APP_ENV') === 'test' ? ['https', 'http'] : ['https'];
        if (!filter_var($url, FILTER_VALIDATE_URL) || !in_array($scheme, $allowed, true) || strlen($url) > 500) {
            return 'Incolla il link completo del calendario: comincia con https:// e di solito finisce con .ics';
        }
        // The site's own calendar pasted back in: the site would read its own dates as a booking of the channel.
        // Told by the secret, which only the site's links carry: the shape of the path is no proof, Airbnb's own
        // links look the same (…/calendar/ical/t/<32 hex>.ics).
        if ($ownToken !== '' && str_contains(strtolower($url), strtolower($ownToken))) {
            return 'Questo è il link del calendario del sito: va incollato in ' . self::name($channel) . ', non qui. Qui serve il link che ' . self::name($channel) . ' esporta.';
        }
        $host = strtolower((string) parse_url($url, PHP_URL_HOST));
        foreach (self::HOSTS as $other => $mark) {
            if ($other !== $channel && str_contains($host, $mark)) {
                return 'Questo è il link di ' . self::name($other) . ': incollalo nel riquadro di ' . self::name($other) . '.';
            }
        }
        return null;
    }

    public function setUrl(string $unit, string $channel, ?string $url): void
    {
        $this->store->update('channels', static function (array $all) use ($unit, $channel, $url): array {
            $saved = self::unit($all[$unit] ?? []);
            // A new link starts clean: nights of the old calendar must not linger. What the site sent stays:
            // it is about the site's calendar, which the channel keeps importing.
            $saved[$channel] = ['url' => $url, 'periods' => [], 'seen' => [], 'read_at' => null, 'checked_at' => null, 'error' => null]
                + ($saved[$channel] ?? []) + self::EMPTY;
            $all[$unit] = $saved;
            return $all;
        });
        if ($url !== null) {
            $this->refresh($unit, true, $channel);
        }
    }

    /** Reads the channels that are due (or all of them, or one, when forced), at the same time. */
    public function refresh(string $unit, bool $force = false, ?string $only = null): void
    {
        // channel switch (test feature): while disconnected nothing is read from the channels.
        if (!(new ChannelSwitch($this->store))->connected()) {
            return;
        }
        $due = [];
        foreach ($this->all($unit) as $channel => $state) {
            if (($only !== null && $channel !== $only) || $state['url'] === null
                || (!$force && $state['checked_at'] !== null && time() - $state['checked_at'] < self::FRESH)) {
                continue;
            }
            $due[$channel] = $state['url'];
        }
        if (!$due) {
            return;
        }
        $today = date('Y-m-d');
        $read = [];
        foreach ($this->fetch($due) as $channel => [$body, $error]) {
            $periods = null;
            if ($error === null) {
                if (!str_contains(strtoupper($body), 'BEGIN:VCALENDAR')) {
                    $error = 'Il link risponde, ma non è un calendario iCal.';
                } else {
                    $periods = array_values(array_filter(Ical::parse($body), static fn (array $p): bool => $p[1] > $today));
                }
            }
            $read[$channel] = ['checked_at' => time(), 'error' => $error] + ($periods !== null ? ['periods' => $periods, 'read_at' => time()] : []);
        }
        $this->store->update('channels', static function (array $all) use ($unit, $read): array {
            $saved = self::unit($all[$unit] ?? []);
            foreach ($read as $channel => $change) {
                $state = ($saved[$channel] ?? []) + self::EMPTY;
                if (isset($change['periods'])) {
                    // Nights read before these dates were kept (older version) count as listed "since always".
                    $before = $state['seen'] ?: ($state['read_at'] ? array_fill_keys(array_keys(self::nights($state['periods'])), 0.0) : []);
                    $change['seen'] = self::since($before, $change['periods']);
                }
                $saved[$channel] = $change + $state;
            }
            $all[$unit] = $saved;
            return $all;
        });
    }

    /**
     * What the site has just served to a channel as its calendar. The channel holds these dates closed from now
     * on, and may list them again in its own calendar: see Availability::periods().
     * @param list<array{0: string, 1: string}> $periods
     */
    public function remember(string $unit, string $channel, array $periods): void
    {
        $this->store->update('channels', static function (array $all) use ($unit, $channel, $periods): array {
            $saved = self::unit($all[$unit] ?? []);
            $state = ($saved[$channel] ?? []) + self::EMPTY;
            $saved[$channel] = ['sent' => self::since($state['sent'], $periods), 'sent_at' => time()] + $state;
            $all[$unit] = $saved;
            return $all;
        });
    }

    /** Channel switch (test feature): the nights read so far go, the links and what was sent stay. */
    public function dropNights(): void
    {
        $this->store->update('channels', static function (array $all): array {
            foreach ($all as $unit => $saved) {
                $saved = self::unit($saved);
                foreach ($saved as $channel => $state) {
                    $saved[$channel] = ['periods' => [], 'seen' => [], 'read_at' => null, 'checked_at' => null, 'error' => null] + $state;
                }
                $all[$unit] = $saved;
            }
            return $all;
        });
    }

    /**
     * Both channels are asked together, so a slow one does not make a guest wait twice.
     * @param array<string, string> $urls channel → link
     * @return array<string, array{0: string, 1: ?string}> channel → body and error
     */
    private function fetch(array $urls): array
    {
        $test = Env::get('APP_ENV') === 'test';
        $protocols = $test ? CURLPROTO_HTTPS | CURLPROTO_HTTP : CURLPROTO_HTTPS;
        $multi = curl_multi_init();
        $handles = [];
        $bodies = [];
        foreach ($urls as $channel => $url) {
            $bodies[$channel] = '';
            $curl = curl_init($url);
            curl_setopt_array($curl, [
                CURLOPT_PROTOCOLS => $protocols, CURLOPT_REDIR_PROTOCOLS => $protocols,
                CURLOPT_FOLLOWLOCATION => true, CURLOPT_MAXREDIRS => 3,
                CURLOPT_CONNECTTIMEOUT => self::TIMEOUT, CURLOPT_TIMEOUT => self::TIMEOUT,
                CURLOPT_USERAGENT => 'calendar-sync/1.0',
                CURLOPT_WRITEFUNCTION => static function ($curl, string $chunk) use (&$bodies, $channel): int {
                    $bodies[$channel] .= $chunk;
                    return strlen($bodies[$channel]) > self::MAX_BYTES ? -1 : strlen($chunk);
                },
            ] + ($test ? [CURLOPT_NOPROXY => '127.0.0.1,localhost'] : []));
            curl_multi_add_handle($multi, $curl);
            $handles[$channel] = $curl;
        }
        do {
            $status = curl_multi_exec($multi, $running);
            if ($running) {
                curl_multi_select($multi, 1.0);
            }
        } while ($running && $status === CURLM_OK);
        $codes = [];
        while (($info = curl_multi_info_read($multi)) !== false) {
            $codes[spl_object_id($info['handle'])] = $info['result'];
        }
        $results = [];
        foreach ($handles as $channel => $curl) {
            $result = $codes[spl_object_id($curl)] ?? CURLE_OK;
            $code = (int) curl_getinfo($curl, CURLINFO_RESPONSE_CODE);
            curl_multi_remove_handle($multi, $curl);
            curl_close($curl);
            $body = $bodies[$channel];
            $results[$channel] = match (true) {
                strlen($body) > self::MAX_BYTES => ['', 'Il calendario è troppo grande (più di 2 MB).'],
                $result !== CURLE_OK => ['', 'Il canale non risponde (' . (curl_strerror($result) ?: 'errore di rete') . ').'],
                $code !== 200 => ['', "Il canale ha risposto con un errore ($code). Controlla che il link sia quello giusto."],
                default => [$body, null],
            };
        }
        curl_multi_close($multi);
        return $results;
    }
}
