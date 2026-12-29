<?php
declare(strict_types=1);

namespace App;

use App\I18n\Routes;
use App\I18n\Translator;
use App\Storage\JsonStore;
use App\Support\Env;
use App\View\View;

/** Service container: one object, services created on first use. */
final class App
{
    private static ?App $instance = null;
    /** @var array<string, mixed> */
    private array $services = [];
    private string $locale;
    public string $basePath = '';

    /** The web root: where index.php lives. On some hosts it is not the project's own public/ folder (see the deploy guide). */
    public readonly string $publicDir;

    public function __construct(public readonly string $root, ?string $publicDir = null)
    {
        $this->publicDir = rtrim($publicDir ?? $root . '/public', '/');
        Env::load($this->envFile());
        $this->locale = $this->defaultLocale();
        self::$instance = $this;
    }

    public static function get(): App
    {
        return self::$instance ?? throw new \LogicException('App not started');
    }

    /** @return list<string> */
    public function locales(): array
    {
        return array_values(array_filter(array_map('trim', explode(',', Env::get('APP_LOCALES', 'it,en')))));
    }

    public function defaultLocale(): string
    {
        return Env::get('APP_DEFAULT_LOCALE', 'it');
    }

    public function locale(): string
    {
        return $this->locale;
    }

    public function setLocale(string $locale): void
    {
        $this->locale = $locale;
        unset($this->services['translator']);
    }

    public function noindex(): bool
    {
        // A site closed by the access code is never offered to search engines, whatever .env says.
        return Env::get('APP_NOINDEX', '1') !== '0' || $this->access()->closed();
    }

    /** The address of the site as written in APP_URL, sub-folder included: https://example.it/casa */
    public function siteUrl(): string
    {
        return rtrim(Env::get('APP_URL', ''), '/');
    }

    /**
     * What goes in front of a path of this site to make a full address. Paths built here (route(), asset(),
     * basePath) already begin with the sub-folder, so when APP_URL ends with that same sub-folder it is taken
     * off: otherwise every full address would carry it twice (https://example.it/casa/casa/it).
     */
    public function baseUrl(): string
    {
        $url = $this->siteUrl();
        if ($this->basePath !== '' && str_ends_with($url, $this->basePath)) {
            return substr($url, 0, -strlen($this->basePath));
        }
        return $url;
    }

    /** @return array<string, mixed> */
    public function content(string $name): array
    {
        return $this->services['content.' . $name] ??= $this->layered($name, require $this->root . '/content/' . $name . '.php');
    }

    /** The files as shipped, without the owner's edits: the admin compares against these. */
    public function baseContent(string $name): array
    {
        return require $this->root . '/content/' . $name . '.php';
    }

    public function overrides(): \App\Storage\ContentOverrides
    {
        return $this->services['overrides'] ??= new \App\Storage\ContentOverrides($this->store());
    }

    public function forgetContent(): void
    {
        foreach (array_keys($this->services) as $key) {
            if (str_starts_with($key, 'content.')) {
                unset($this->services[$key]);
            }
        }
    }

    /** Admin edits (stored as differences) on top of the content files. */
    private function layered(string $name, array $base): array
    {
        return match ($name) {
            'settings' => $this->overrides()->apply('settings', $base),
            'faq' => $this->overrides()->all()['faq'] ?? $base,
            'rooms' => array_map(fn (array $unit): array => ['hero' => $this->images()->slot('unit.hero'), 'gallery' => $this->images()->gallery()]
                + $this->overrides()->apply('rooms.' . $unit['id'], $unit), $base),
            default => $base,
        };
    }

    /** Dot access into content/settings.php; null means "not confirmed by the client yet". */
    public function setting(string $path): mixed
    {
        $value = $this->content('settings');
        foreach (explode('.', $path) as $key) {
            if (!is_array($value) || !array_key_exists($key, $value)) {
                return null;
            }
            $value = $value[$key];
        }
        return $value;
    }

    public function translator(): Translator
    {
        return $this->services['translator'] ??= new Translator($this->strings($this->locale), $this->strings($this->defaultLocale()));
    }

    /** The texts of a language: the shipped file with the agency's edits on top. */
    public function strings(string $locale): array
    {
        return $this->overrides()->apply('texts.' . $locale, $this->baseStrings($locale));
    }

    public function baseStrings(string $locale): array
    {
        return require $this->root . '/content/lang/' . $locale . '.php';
    }

    /** The configuration file. APP_ENV_FILE (set by the hosting, or by the tests) moves it elsewhere. */
    public function envFile(): string
    {
        return (string) (getenv('APP_ENV_FILE') ?: $this->root . '/.env');
    }

    public function environment(): \App\Admin\Environment
    {
        $languages = array_map(static fn (string $file): string => basename($file, '.php'), glob($this->root . '/content/lang/*.php') ?: []);
        return new \App\Admin\Environment($this->envFile(), $this->storageDir() . '/config', $this->store(), $languages);
    }

    public function access(): \App\Support\Access
    {
        return $this->services['access'] ??= new \App\Support\Access($this);
    }

    public function channelSwitch(): \App\Booking\ChannelSwitch
    {
        return $this->services['channelSwitch'] ??= new \App\Booking\ChannelSwitch($this->store());
    }

    public function images(): \App\Media\Images
    {
        return $this->services['images'] ??= new \App\Media\Images($this);
    }

    /** Where uploads are published. Tests point it elsewhere, so they never write into the project. */
    public function mediaDir(): string
    {
        return rtrim(Env::get('APP_MEDIA', ''), '/') ?: $this->publicDir . '/assets/media';
    }

    public function routes(): Routes
    {
        return $this->services['routes'] ??= new Routes();
    }

    public function view(): View
    {
        return $this->services['view'] ??= new View($this->root . '/views');
    }

    public function store(): JsonStore
    {
        return $this->services['store'] ??= new JsonStore($this->storageDir() . '/data');
    }

    public function channels(): \App\Booking\ExternalCalendars
    {
        return $this->services['channels'] ??= new \App\Booking\ExternalCalendars($this->store());
    }

    public function blocks(): \App\Booking\ManualBlocks
    {
        return $this->services['blocks'] ??= new \App\Booking\ManualBlocks($this->store());
    }

    public function availability(): \App\Booking\Availability
    {
        return $this->services['availability'] ??= new \App\Booking\Availability($this->inbox(), $this->channels(), $this->blocks(), $this->payments());
    }

    /** Secret for the calendar export links, created on first use. */
    public function icalToken(): string
    {
        return $this->secret('ical');
    }

    /**
     * The calendar a channel imports from the site. Booking.com keeps the link it had before Airbnb was added
     * (it may already be pasted there); every other channel has its own name in the path.
     */
    public function icalUrl(string $unit, string $channel): string
    {
        $path = '/ical/' . $unit . '/' . ($channel === 'booking' ? '' : $channel . '/') . $this->icalToken() . '.ics';
        return $this->baseUrl() . $this->basePath . $path;
    }

    /** A server-side secret by name, created on first use and kept in storage (never in the code). */
    public function secret(string $name): string
    {
        $value = $this->store()->read('secret')[$name] ?? null;
        return $value ?? $this->store()->update('secret', static fn (array $s): array => $s + [$name => bin2hex(random_bytes(16))])[$name];
    }

    public function inbox(): \App\Storage\Inbox
    {
        return $this->services['inbox'] ??= new \App\Storage\Inbox($this->store());
    }

    public function notifications(): \App\Push\Notifications
    {
        return $this->services['notifications'] ??= new \App\Push\Notifications($this);
    }

    /** @var list<callable> */
    private array $deferred = [];

    /** Work to do after the page has been sent (push notifications): the visitor never waits for it. */
    public function defer(callable $job): void
    {
        $this->deferred[] = $job;
    }

    public function runDeferred(): void
    {
        if (!$this->deferred) {
            return;
        }
        // Close the session first, or the visitor's next click would wait for these jobs.
        if (session_status() === PHP_SESSION_ACTIVE) {
            session_write_close();
        }
        // Hand the finished page to the browser now, where the server allows it.
        if (function_exists('fastcgi_finish_request')) {
            fastcgi_finish_request();
        } elseif (function_exists('litespeed_finish_request')) {
            litespeed_finish_request();
        }
        ignore_user_abort(true);
        foreach ($this->deferred as $job) {
            try {
                $job();
            } catch (\Throwable $e) {
                error_log('Deferred job failed: ' . $e->getMessage());
            }
        }
        $this->deferred = [];
    }

    public function payments(): \App\Payment\Payments
    {
        return $this->services['payments'] ??= new \App\Payment\Payments($this);
    }

    public function outbox(): \App\Mail\Outbox
    {
        return $this->services['outbox'] ??= new \App\Mail\Outbox($this);
    }

    public function messages(): \App\Mail\Messages
    {
        return $this->services['messages'] ??= new \App\Mail\Messages($this, $this->outbox());
    }

    /** APP_STORAGE lets tests (or a host) keep data outside the project folder. */
    public function storageDir(): string
    {
        return rtrim(Env::get('APP_STORAGE', $this->root . '/storage'), '/');
    }

    public function minNights(): int
    {
        // An .env value wins over the content file; unknown falls back to 1 night
        // (the page then says the minimum stay is still to be confirmed).
        $env = Env::get('BOOKING_MIN_NIGHTS', '');
        return max(1, (int) ($env !== '' ? $env : ($this->setting('stay.min_nights') ?? 1)));
    }

    public function startSession(): void
    {
        if (PHP_SAPI === 'cli') {
            return;
        }
        // The owner app's own files are fetched in the background by the service worker, also while
        // someone is signing in. With a session they could arrive carrying the id that the login has
        // just replaced, be given a fresh empty one, and sign the owner out a moment after the login.
        // They need no session — and the offline page is stored on the phone, so it must not have one.
        $path = (string) parse_url($_SERVER['REQUEST_URI'] ?? '', PHP_URL_PATH);
        if (preg_match('#/admin/(manifest\.webmanifest|sw\.js|offline)$#', $path) === 1) {
            return;
        }
        // Some shared hosts lose sessions kept in the default folder.
        if (!is_dir($this->storageDir() . '/sessions')) {
            @mkdir($this->storageDir() . '/sessions', 0775, true);
        }
        session_save_path($this->storageDir() . '/sessions');
        session_name('ara_s');
        session_set_cookie_params([
            'httponly' => true,
            'samesite' => 'Lax',
            'secure' => ($_SERVER['HTTPS'] ?? '') === 'on' || ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https',
            'path' => '/',
        ]);
        ini_set('session.use_strict_mode', '1');
        session_start();
    }
}
