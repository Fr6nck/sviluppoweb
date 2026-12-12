<?php
declare(strict_types=1);

namespace App\Booking;

use App\Storage\JsonStore;
use App\Support\Env;

/**
 * Nights read from each unit's channel calendar (Booking.com, Airbnb) through its iCal link.
 * Refreshed at most every 20 minutes; if the channel does not answer, the last nights read
 * stay valid and the error is kept for the admin.
 */
final class ExternalCalendars
{
    private const FRESH = 1200;       // 20 minutes
    private const TIMEOUT = 6;
    private const MAX_BYTES = 2097152; // 2 MB

    public function __construct(private readonly JsonStore $store)
    {
    }

    /** @return array{url: ?string, periods: list<array{0: string, 1: string}>, read_at: ?int, checked_at: ?int, error: ?string} */
    public function state(string $unit): array
    {
        return ($this->store->read('channels')[$unit] ?? []) + ['url' => null, 'periods' => [], 'read_at' => null, 'checked_at' => null, 'error' => null];
    }

    /** Plain-language problem with a link, or null when it can be used. */
    public function linkProblem(string $url): ?string
    {
        $scheme = strtolower((string) parse_url($url, PHP_URL_SCHEME));
        // http is accepted only by the automated tests, which read a fake channel on this machine.
        $allowed = Env::get('APP_ENV') === 'test' ? ['https', 'http'] : ['https'];
        if (!filter_var($url, FILTER_VALIDATE_URL) || !in_array($scheme, $allowed, true) || strlen($url) > 500) {
            return 'Incolla il link completo del calendario: comincia con https:// e di solito finisce con .ics';
        }
        return null;
    }

    public function setUrl(string $unit, ?string $url): void
    {
        $this->store->update('channels', static function (array $all) use ($unit, $url): array {
            // A new link starts clean: nights of the old calendar must not linger.
            $all[$unit] = ['url' => $url, 'periods' => [], 'read_at' => null, 'checked_at' => null, 'error' => null];
            return $all;
        });
        if ($url !== null) {
            $this->refresh($unit, true);
        }
    }

    public function refresh(string $unit, bool $force = false): void
    {
        $state = $this->state($unit);
        // channel switch (test feature): while disconnected nothing is read from the channels.
        if (!(new ChannelSwitch($this->store))->connected()) {
            return;
        }
        if ($state['url'] === null || (!$force && $state['checked_at'] !== null && time() - $state['checked_at'] < self::FRESH)) {
            return;
        }
        [$body, $error] = $this->fetch($state['url']);
        $periods = null;
        if ($error === null) {
            if (!str_contains(strtoupper($body), 'BEGIN:VCALENDAR')) {
                $error = 'Il link risponde, ma non è un calendario iCal.';
            } else {
                $today = date('Y-m-d');
                $periods = array_values(array_filter(Ical::parse($body), static fn (array $p): bool => $p[1] > $today));
            }
        }
        $this->store->update('channels', static function (array $all) use ($unit, $state, $periods, $error): array {
            $all[$unit] = ['checked_at' => time(), 'error' => $error] + ($periods !== null ? ['periods' => $periods, 'read_at' => time()] : []) + $state;
            return $all;
        });
    }

    /** @return array{0: string, 1: ?string} body and error */
    private function fetch(string $url): array
    {
        $test = Env::get('APP_ENV') === 'test';
        $protocols = $test ? CURLPROTO_HTTPS | CURLPROTO_HTTP : CURLPROTO_HTTPS;
        $body = '';
        $curl = curl_init($url);
        curl_setopt_array($curl, [
            CURLOPT_PROTOCOLS => $protocols, CURLOPT_REDIR_PROTOCOLS => $protocols,
            CURLOPT_FOLLOWLOCATION => true, CURLOPT_MAXREDIRS => 3,
            CURLOPT_CONNECTTIMEOUT => self::TIMEOUT, CURLOPT_TIMEOUT => self::TIMEOUT,
            CURLOPT_USERAGENT => 'calendar-sync/1.0',
            CURLOPT_WRITEFUNCTION => static function ($curl, string $chunk) use (&$body): int {
                $body .= $chunk;
                return strlen($body) > self::MAX_BYTES ? -1 : strlen($chunk);
            },
        ] + ($test ? [CURLOPT_NOPROXY => '127.0.0.1,localhost'] : []));
        $ok = curl_exec($curl);
        $code = (int) curl_getinfo($curl, CURLINFO_RESPONSE_CODE);
        $problem = curl_error($curl);
        curl_close($curl);
        if (strlen($body) > self::MAX_BYTES) {
            return ['', 'Il calendario è troppo grande (più di 2 MB).'];
        }
        if ($ok === false) {
            return ['', 'Il canale non risponde (' . ($problem ?: 'errore di rete') . ').'];
        }
        if ($code !== 200) {
            return ['', "Il canale ha risposto con un errore ($code). Controlla che il link sia quello giusto."];
        }
        return [$body, null];
    }
}
