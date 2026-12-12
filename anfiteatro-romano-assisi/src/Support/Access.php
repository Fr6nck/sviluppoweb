<?php
declare(strict_types=1);

namespace App\Support;

use App\App;

/**
 * Preview gate: while it is on, the public site answers with a page asking for a code.
 * The agency turns it on and off in the admin; SITE_ACCESS_CODE in .env wins when set
 * ("off" forces the site open, anything else is the code).
 */
final class Access
{
    public const STORE = 'access';
    public const MIN = 6;
    public const MAX = 40;
    private const ATTEMPTS = 10;
    private const WINDOW = 900; // 15 minutes

    public function __construct(private readonly App $app)
    {
    }

    /** What .env says: null (nothing), 'off', or a code. */
    public function env(): ?string
    {
        $value = trim(Env::get('SITE_ACCESS_CODE', ''));
        return $value === '' ? null : (strtolower($value) === 'off' ? 'off' : $value);
    }

    /** @return array{on: bool, code: string} what the admin saved */
    public function saved(): array
    {
        $state = $this->app->store()->read(self::STORE);
        return ['on' => (bool) ($state['on'] ?? false), 'code' => (string) ($state['code'] ?? '')];
    }

    /** The code that opens the site now, or null when the site is open to everyone. */
    public function code(): ?string
    {
        $env = $this->env();
        if ($env !== null) {
            return $env === 'off' ? null : $env;
        }
        $saved = $this->saved();
        return $saved['on'] && $saved['code'] !== '' ? $saved['code'] : null;
    }

    public function closed(): bool
    {
        return $this->code() !== null;
    }

    /** Plain-language problem, or null when saved. */
    public function save(bool $on, string $code): ?string
    {
        $code = trim($code);
        if ($code === '' && !$on) {
            $code = $this->saved()['code'];
        } elseif (!preg_match('/^[A-Za-z0-9-]{' . self::MIN . ',' . self::MAX . '}$/', $code)) {
            return 'Il codice deve avere da ' . self::MIN . ' a ' . self::MAX . ' caratteri: lettere, numeri e trattini, senza spazi.';
        }
        $this->app->store()->update(self::STORE, static fn (): array => ['on' => $on, 'code' => $code, 'changed' => time()]);
        return null;
    }

    /** Easy to read aloud and to type on a phone: no 0/O, 1/I/L. */
    public static function suggest(): string
    {
        $alphabet = 'ABCDEFGHJKMNPQRSTUVWXYZ23456789';
        $code = '';
        for ($i = 0; $i < 8; $i++) {
            $code .= $alphabet[random_int(0, strlen($alphabet) - 1)] . ($i === 3 ? '-' : '');
        }
        return $code;
    }

    /** This browser has already given the code in use now (a changed code closes the site again for everyone). */
    public function unlocked(): bool
    {
        $code = $this->code();
        return $code !== null && hash_equals($this->mark($code), (string) ($_SESSION['access'] ?? ''));
    }

    /** @return 'ok'|'bad'|'locked' */
    public function attempt(string $given, string $ip): string
    {
        $code = $this->code();
        if ($code === null) {
            return 'ok';
        }
        $store = $this->app->store();
        $who = hash_hmac('sha256', $ip, $this->app->secret('access'));
        $since = time() - self::WINDOW;
        $recent = array_values(array_filter($store->read('access-tries'), static fn (array $row): bool => $row['at'] >= $since));
        if (count(array_filter($recent, static fn (array $row): bool => $row['ip'] === $who)) >= self::ATTEMPTS) {
            return 'locked';
        }
        // Capitals do not matter: the code is often read over the phone.
        if (!hash_equals(strtolower($code), strtolower(trim($given)))) {
            $store->update('access-tries', static fn (): array => [...$recent, ['ip' => $who, 'at' => time()]]);
            return 'bad';
        }
        $_SESSION['access'] = $this->mark($code);
        return 'ok';
    }

    private function mark(string $code): string
    {
        return hash_hmac('sha256', strtolower($code), $this->app->secret('access'));
    }
}
