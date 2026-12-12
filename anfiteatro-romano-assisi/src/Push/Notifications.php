<?php
declare(strict_types=1);

namespace App\Push;

use App\App;
use App\Support\Env;

/**
 * The owner's phones: who is subscribed, what was sent, what the push services answered.
 * Everything lives in storage/data/notifiche.json together with the site's VAPID keys,
 * which are created on first use and never leave the server.
 */
final class Notifications
{
    public const PER_ACCOUNT = 10;
    public const TOTAL = 30;
    /** Only real push services may be called: an endpoint is an address this server will POST to. */
    private const HOSTS = '/^(fcm\.googleapis\.com|[a-z0-9.-]+\.push\.apple\.com|[a-z0-9.-]+\.push\.services\.mozilla\.com|[a-z0-9.-]+\.notify\.windows\.com)$/';

    public function __construct(private readonly App $app)
    {
    }

    public function publicKey(): string
    {
        return $this->keys()['public'];
    }

    /** @return array{public: string, private: string} */
    private function keys(): array
    {
        $keys = $this->app->store()->read('notifiche')['vapid'] ?? null;
        return $keys ?? $this->app->store()->update('notifiche', static fn (array $n): array => $n + ['vapid' => WebPush::createKeys()])['vapid'];
    }

    /** @return list<array<string, mixed>> */
    public function devices(?string $role = null): array
    {
        $devices = $this->app->store()->read('notifiche')['devices'] ?? [];
        return array_values(array_filter($devices, static fn (array $d): bool => $role === null || $d['role'] === $role));
    }

    public function find(string $endpoint): ?array
    {
        foreach ($this->devices() as $device) {
            if (hash_equals($device['endpoint'], $endpoint)) {
                return $device;
            }
        }
        return null;
    }

    /** @return string|null why the subscription was refused, in the owner's language */
    public function subscribe(string $role, string $endpoint, string $p256dh, string $auth, string $userAgent): ?string
    {
        $host = (string) parse_url($endpoint, PHP_URL_HOST);
        $https = parse_url($endpoint, PHP_URL_SCHEME) === 'https' && preg_match(self::HOSTS, $host);
        // The tests use a fake push service on this machine.
        $test = Env::get('APP_ENV') === 'test' && $host === '127.0.0.1';
        if (strlen($endpoint) > 1000 || !($https || $test)) {
            return 'Questo browser usa un servizio di notifiche che il sito non riconosce.';
        }
        if (strlen(WebPush::raw($p256dh)) !== 65 || strlen(WebPush::raw($auth)) !== 16) {
            return 'Il browser ha inviato chiavi non valide. Riprova.';
        }
        $error = null;
        $device = ['id' => bin2hex(random_bytes(6)), 'role' => $role, 'endpoint' => $endpoint, 'p256dh' => $p256dh, 'auth' => $auth,
            'label' => self::label($userAgent), 'created' => date('c'), 'last' => null];
        $this->app->store()->update('notifiche', static function (array $n) use ($device, &$error): array {
            // The same browser subscribing again replaces its old entry.
            $devices = array_values(array_filter($n['devices'] ?? [], static fn (array $d): bool => $d['endpoint'] !== $device['endpoint']));
            if (count(array_filter($devices, static fn (array $d): bool => $d['role'] === $device['role'])) >= self::PER_ACCOUNT) {
                $error = 'Questo account ha già ' . self::PER_ACCOUNT . ' dispositivi: togline uno dall’elenco e riprova.';
            } elseif (count($devices) >= self::TOTAL) {
                $error = 'È stato raggiunto il numero massimo di dispositivi (' . self::TOTAL . ').';
            } else {
                $devices[] = $device;
            }
            return ['devices' => $devices] + $n;
        });
        return $error;
    }

    /** An account removes only its own devices. */
    public function remove(string $role, ?string $id = null, ?string $endpoint = null): void
    {
        $this->app->store()->update('notifiche', static fn (array $n): array => ['devices' => array_values(array_filter($n['devices'] ?? [],
            static fn (array $d): bool => $d['role'] !== $role || !(($id !== null && $d['id'] === $id) || ($endpoint !== null && $d['endpoint'] === $endpoint))))] + $n);
    }

    /**
     * Sends to every device (or only to one account's devices, for the test button).
     * @return array{delivered: int, total: int}
     */
    public function send(string $title, string $body, string $path, string $tag, ?string $onlyRole = null): array
    {
        $devices = $this->devices($onlyRole);
        if (!$devices) {
            return ['delivered' => 0, 'total' => 0];
        }
        $base = $this->app->basePath;
        $payload = (string) json_encode(['title' => $title, 'body' => $body, 'url' => $base . $path, 'tag' => $tag, 'badge' => $this->toRead()], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        $keys = $this->keys();
        $results = [];
        foreach ($devices as $device) {
            $results[$device['id']] = WebPush::send($device, $payload, $keys, $this->app->baseUrl());
        }
        $delivered = count(array_filter($results, static fn (array $r): bool => $r['ok']));
        $summary = ['what' => $title . ' · ' . $body, 'at' => date('c'), 'delivered' => $delivered, 'total' => count($devices)];
        $this->app->store()->update('notifiche', static function (array $n) use ($results, $summary, $onlyRole): array {
            $devices = [];
            foreach ($n['devices'] ?? [] as $device) {
                $result = $results[$device['id']] ?? null;
                // 404 and 410 mean "this subscription no longer exists": the phone was reset or the app removed.
                if ($result !== null && in_array($result['status'], [404, 410], true)) {
                    continue;
                }
                if ($result !== null) {
                    $device['last'] = ['at' => date('c')] + $result;
                }
                $devices[] = $device;
            }
            // The test button does not overwrite "last notification from the site".
            return ['devices' => $devices] + ($onlyRole === null ? ['last' => $summary] : []) + $n;
        });
        foreach ($results as $result) {
            if (!$result['ok'] && !in_array($result['status'], [404, 410], true)) {
                error_log('Push not delivered: ' . $result['status'] . ' ' . $result['reply']);
            }
        }
        return ['delivered' => $delivered, 'total' => count($devices)];
    }

    /** @return array{what: string, at: string, delivered: int, total: int}|null */
    public function last(): ?array
    {
        return $this->app->store()->read('notifiche')['last'] ?? null;
    }

    /** The number on the app icon: requests and messages still to read. */
    public function toRead(): int
    {
        $payments = $this->app->payments();
        return count(array_filter($this->app->inbox()->all(), static fn (array $row): bool => $row['status'] === 'new' && $payments->counts($row)));
    }

    /**
     * Something happened that the owner wants to know now. Sent after the page has gone out,
     * so a slow push service never makes a guest wait.
     * @param 'request'|'paid'|'check'|'message' $kind
     */
    public function announce(string $kind, array $row): void
    {
        $this->app->defer(function () use ($kind, $row): void {
            $stay = isset($row['arrivo']) ? date('d/m', strtotime($row['arrivo'])) . ' → ' . date('d/m/Y', strtotime($row['partenza'])) . ' · ' . $row['ospiti'] . ($row['ospiti'] === 1 || $row['ospiti'] === '1' ? ' ospite' : ' ospiti') : '';
            $test = ($row['payment']['mode'] ?? null) === 'test' ? 'PROVA · ' : '';
            // Dates and reference are enough to know what it is about; names and contacts stay in the admin.
            [$title, $body] = match ($kind) {
                'request' => ['Nuova richiesta di soggiorno', $stay],
                'paid' => [$test . 'Prenotazione pagata', $stay . ' · ' . money($row['payment']['received'], 'it')],
                'check' => [$test . 'Pagamento da verificare', $stay],
                default => ['Nuovo messaggio dal sito', (string) ($this->app->translator()->raw('contact.subjects.' . $row['subject']) ?? '')],
            };
            $this->send($title, $body, '/admin/richieste/' . $row['id'], 'r-' . $row['id']);
        });
    }

    private static function label(string $ua): string
    {
        $system = match (true) {
            (bool) preg_match('/iPhone/', $ua) => 'iPhone', (bool) preg_match('/iPad/', $ua) => 'iPad', (bool) preg_match('/Android/', $ua) => 'Android',
            (bool) preg_match('/Windows/', $ua) => 'Windows', (bool) preg_match('/Mac OS X/', $ua) => 'Mac', (bool) preg_match('/Linux/', $ua) => 'Linux', default => 'Dispositivo',
        };
        $browser = match (true) {
            (bool) preg_match('/Edg\//', $ua) => 'Edge', (bool) preg_match('/Firefox\//', $ua) => 'Firefox', (bool) preg_match('/SamsungBrowser/', $ua) => 'Samsung Internet',
            (bool) preg_match('/Chrome\//', $ua) => 'Chrome', (bool) preg_match('/Safari\//', $ua) => 'Safari', default => '',
        };
        return trim($system . ($browser !== '' ? ' · ' . $browser : ''));
    }
}
