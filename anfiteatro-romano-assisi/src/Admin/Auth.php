<?php
declare(strict_types=1);

namespace App\Admin;

use App\Storage\JsonStore;

/** Two separate accounts: "manager" (the owner) and "super" (the agency). */
final class Auth
{
    public const ROLES = ['manager', 'super'];
    private const IDLE = 7200;      // 2 hours without activity
    private const TOTAL = 43200;    // 12 hours in all
    private const ATTEMPTS = 5;
    private const WINDOW = 900;     // 15 minutes
    private const MIN_LENGTH = 10;
    // Verified when the username is unknown, so both cases take the same time.
    private const DUMMY = '$2y$10$PeMSV9VQUY5Fy1gndh4GVuRp5PThNjBLKj3Nu8BO9YD4/pjj.A8OC';

    public function __construct(private readonly JsonStore $store)
    {
    }

    public function exists(string $role): bool
    {
        return isset($this->store->read('accounts')[$role]);
    }

    public function username(string $role): ?string
    {
        return $this->store->read('accounts')[$role]['user'] ?? null;
    }

    /** Plain-language problem with a new password, or null when it is fine. */
    public function passwordProblem(string $user, string $password): ?string
    {
        if (mb_strlen($password) < self::MIN_LENGTH) {
            return 'La password deve avere almeno ' . self::MIN_LENGTH . ' caratteri.';
        }
        if ($user !== '' && mb_stripos($password, $user) !== false) {
            return 'La password non può contenere il nome utente.';
        }
        return null;
    }

    public function create(string $role, string $user, string $password): ?string
    {
        if (!preg_match('/^[a-z0-9._-]{3,40}$/', $user)) {
            return 'Il nome utente può avere da 3 a 40 caratteri: lettere minuscole, numeri, punto, trattino.';
        }
        $other = $this->username($role === 'super' ? 'manager' : 'super');
        if ($other === $user) {
            return 'Questo nome utente è già usato dall’altro account.';
        }
        if ($problem = $this->passwordProblem($user, $password)) {
            return $problem;
        }
        $this->store->update('accounts', static function (array $accounts) use ($role, $user, $password): array {
            $accounts[$role] = ['user' => $user, 'hash' => password_hash($password, PASSWORD_DEFAULT), 'version' => 1, 'must_change' => false];
            return $accounts;
        });
        return null;
    }

    /** @return 'ok'|'locked'|'bad' */
    public function attempt(string $user, string $password, string $ip): string
    {
        $accounts = $this->store->read('accounts');
        $ipHash = $this->ipHash($ip);
        $since = time() - self::WINDOW;
        $recent = array_filter($this->store->read('logins'), static fn (array $row): bool => $row['at'] >= $since);
        $failed = count(array_filter($recent, static fn (array $row): bool => $row['ip'] === $ipHash));

        $role = null;
        foreach (self::ROLES as $candidate) {
            if (isset($accounts[$candidate]) && hash_equals($accounts[$candidate]['user'], $user)) {
                $role = $candidate;
            }
        }
        $valid = password_verify($password, $role ? $accounts[$role]['hash'] : self::DUMMY) && $role !== null;
        if ($failed >= self::ATTEMPTS) {
            return 'locked';
        }
        if (!$valid) {
            $this->store->update('logins', static fn (): array => [...array_values($recent), ['ip' => $ipHash, 'at' => time()]]);
            return 'bad';
        }
        session_regenerate_id(true);
        $_SESSION['admin'] = ['role' => $role, 'version' => $accounts[$role]['version'], 'login' => time(), 'seen' => time()];
        return 'ok';
    }

    /** @return array{role: string, user: string, must_change: bool}|null */
    public function current(): ?array
    {
        $session = $_SESSION['admin'] ?? null;
        $account = is_array($session) ? ($this->store->read('accounts')[$session['role']] ?? null) : null;
        $now = time();
        // A changed password (new version) closes every other session of that account.
        if (!$account || $account['version'] !== $session['version'] || $now - $session['seen'] > self::IDLE || $now - $session['login'] > self::TOTAL) {
            unset($_SESSION['admin']);
            return null;
        }
        $_SESSION['admin']['seen'] = $now;
        return ['role' => $session['role'], 'user' => $account['user'], 'must_change' => (bool) $account['must_change']];
    }

    public function verify(string $role, string $password): bool
    {
        return password_verify($password, $this->store->read('accounts')[$role]['hash'] ?? self::DUMMY);
    }

    public function setPassword(string $role, string $password, bool $mustChange): void
    {
        $accounts = $this->store->update('accounts', static function (array $accounts) use ($role, $password, $mustChange): array {
            $accounts[$role]['hash'] = password_hash($password, PASSWORD_DEFAULT);
            $accounts[$role]['version']++;
            $accounts[$role]['must_change'] = $mustChange;
            return $accounts;
        });
        if (($_SESSION['admin']['role'] ?? null) === $role) {
            $_SESSION['admin']['version'] = $accounts[$role]['version'];
        }
    }

    public function logout(): void
    {
        unset($_SESSION['admin']);
        session_regenerate_id(true);
    }

    /** The IP is never stored in clear: only a keyed hash. */
    private function ipHash(string $ip): string
    {
        $secret = $this->store->read('secret')['key'] ?? null;
        if ($secret === null) {
            $secret = $this->store->update('secret', static fn (array $s): array => $s + ['key' => bin2hex(random_bytes(32))])['key'];
        }
        return hash_hmac('sha256', $ip, $secret);
    }
}
