<?php
declare(strict_types=1);

// Tiny PSR-4 autoloader: App\Foo\Bar → src/Foo/Bar.php. No Composer on purpose
// (deployment is a plain FTP upload).
spl_autoload_register(static function (string $class): void {
    if (str_starts_with($class, 'App\\')) {
        $file = __DIR__ . '/' . str_replace('\\', '/', substr($class, 4)) . '.php';
        if (is_file($file)) {
            require $file;
        }
    }
});

require __DIR__ . '/Support/helpers.php';

// The house is in Italy: nights, check-in days and "today" are always Italian time.
date_default_timezone_set('Europe/Rome');
