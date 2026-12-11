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

    public function __construct(public readonly string $root)
    {
        Env::load($root . '/.env');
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
        return Env::get('APP_NOINDEX', '1') !== '0';
    }

    public function baseUrl(): string
    {
        return rtrim(Env::get('APP_URL', ''), '/');
    }

    /** @return array<string, mixed> */
    public function content(string $name): array
    {
        return $this->services['content.' . $name] ??= require $this->root . '/content/' . $name . '.php';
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
        return $this->services['translator'] ??= new Translator($this->root . '/content/lang', $this->locale, $this->defaultLocale());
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
        return $this->services['store'] ??= new JsonStore($this->root . '/storage/data');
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
        // Some shared hosts lose sessions kept in the default folder.
        session_save_path($this->root . '/storage/sessions');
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
