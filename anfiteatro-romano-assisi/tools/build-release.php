<?php
declare(strict_types=1);
/**
 * Release build:  php tools/build-release.php --prova=https://prova.example.it [--produzione=https://www.example.it] [--tieni]
 *
 * Copies only what the server needs into a clean folder, then tests THAT folder, not the working copy:
 * every public page in every language, at the root of a domain and inside a sub-folder, with no data and
 * no .env. Any PHP warning, wrong status, missing file or address pointing outside the folder stops the
 * build. The result is dist/<name>-<date>.zip with the site, the two .env models, the server variants
 * and the deploy guide.
 */
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}
$root = dirname(__DIR__);
date_default_timezone_set('Europe/Rome');
$name = 'anfiteatro-romano-assisi';
$options = getopt('', ['prova:', 'produzione::', 'tieni']);
$staging = rtrim((string) ($options['prova'] ?? ''), '/');
$production = rtrim((string) ($options['produzione'] ?? ''), '/');
$stop = static function (string $message): never {
    fwrite(STDERR, "\nBUILD FERMATA: $message\n");
    exit(1);
};
$step = static function (string $message): void {
    echo "· $message\n";
};
foreach (['--prova' => $staging, '--produzione' => $production] as $flag => $url) {
    if ($url !== '' && (!filter_var($url, FILTER_VALIDATE_URL) || !str_starts_with($url, 'https://'))) {
        $stop("$flag deve essere un indirizzo completo che comincia con https://");
    }
}
if ($staging === '') {
    $stop('manca --prova=<indirizzo del sito di prova>, per esempio --prova=https://prova.example.it');
}
// The visitors' folder is not always <site>/public (some hosts force another one): code must ask the app for it.
foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator("$root/src", FilesystemIterator::SKIP_DOTS)) as $file) {
    if ($file->getExtension() === 'php' && $file->getFilename() !== 'App.php' && preg_match("#['\"]/public/#", (string) file_get_contents($file->getPathname()))) {
        $stop('percorso fisso verso /public/ in ' . $file->getPathname() . ': usa App::get()->publicDir');
    }
}
if (!class_exists(ZipArchive::class)) {
    $stop('manca l’estensione zip di PHP');
}

// ---------- 1. version ----------
$git = static fn (string $args): string => trim((string) shell_exec('git -C ' . escapeshellarg($root) . " $args 2>/dev/null"));
$commit = $git('rev-parse --short HEAD') ?: 'senza-git';
if ($git('status --porcelain -- .') !== '') {
    $commit .= '+modifiche';
    $step('attenzione: ci sono modifiche non salvate in git; la versione lo dice (' . $commit . ')');
}
$stamp = date('Ymd-Hi');
$build = "$root/dist/build-$stamp";
$site = "$build/sito";
if (is_dir($build)) {
    $stop("la cartella $build esiste già: riprova tra un minuto");
}

// ---------- 2. copy only what the server needs ----------
passthru('php ' . escapeshellarg("$root/tools/build-gate-image.php") . ' > /dev/null', $code);
if ($code !== 0) {
    $stop('non sono riuscito a costruire lo sfondo della pagina con il codice di accesso');
}
$copied = 0;
$copy = static function (string $from, string $to) use (&$copy, &$copied): void {
    if (is_dir($from)) {
        @mkdir($to, 0775, true);
        foreach (array_diff(scandir($from) ?: [], ['.', '..', '.DS_Store']) as $entry) {
            $copy("$from/$entry", "$to/$entry");
        }
        return;
    }
    @mkdir(dirname($to), 0775, true);
    copy($from, $to);
    $copied++;
};
foreach (['src', 'views', 'content', 'public'] as $dir) {
    $copy("$root/$dir", "$site/$dir");
}
$copy("$root/resources/sw.js", "$site/resources/sw.js");
$copy("$root/tools/preflight.php", "$site/tools/preflight.php");
// Uploads belong to the server: the release carries the folder and its lock, never a photo.
foreach (glob("$site/public/assets/media/*") ?: [] as $upload) {
    unlink($upload);
    $copied--;
}
// The same for the data: empty folders and the lock. Uploading the release over a live site overwrites nothing there.
foreach (['data/history', 'sessions', 'logs', 'mail'] as $dir) {
    mkdir("$site/storage/$dir", 0775, true);
    file_put_contents("$site/storage/$dir/.gitkeep", '');
}
file_put_contents("$site/storage/data/.gitkeep", '');
file_put_contents("$site/storage/.htaccess", "Require all denied\n");
// Safety net: if the whole folder is uploaded inside the web root by mistake, only public/ can be read.
file_put_contents("$site/.htaccess", "# Only the public/ folder is for visitors. The domain should point to public/ (see DEPLOY.md).\n<IfModule mod_rewrite.c>\nRewriteEngine On\nRewriteRule ^(?!public/) - [F]\n</IfModule>\n");
mkdir("$site/config", 0775, true);
file_put_contents("$site/config/versione.php", "<?php\n// Written by tools/build-release.php.\nreturn " . var_export(['date' => date('d/m/Y H:i'), 'commit' => $commit], true) . ";\n");
$step("copiati $copied file in dist/build-$stamp/sito");

// ---------- 3. nothing that must stay home ----------
$files = [];
$walk = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($site, FilesystemIterator::SKIP_DOTS));
foreach ($walk as $file) {
    $files[] = substr((string) $file, strlen($site) + 1);
}
foreach ($files as $file) {
    if (preg_match('#(^|/)\.env|^storage/.+\.(json|eml|log|lock)$|^(tests|node_modules|\.git|dist|docs)/|^resources/photos|^public/assets/media/(?!\.htaccess$)|^tools/(?!preflight\.php$)#', $file)) {
        $stop("nella release è finito un file che non deve esserci: $file");
    }
    if (str_ends_with($file, '.php')) {
        exec('php -l ' . escapeshellarg("$site/$file") . ' 2>&1', $lint, $code);
        if ($code !== 0) {
            $stop("errore di sintassi in $file: " . implode(' ', $lint));
        }
    }
}
foreach (['public/assets/js/admin.js', 'public/assets/css/admin.css', 'public/assets/img/app/icon-192.png', 'public/assets/img/app/icon-512.png', 'public/assets/img/app/icon-maskable-512.png',
    'public/assets/img/app/apple-touch-180.png', 'public/assets/img/app/badge-96.png', 'public/assets/img/email-logo.png', 'public/assets/img/gate.jpg', 'public/.user.ini',
    'public/assets/media/.htaccess', 'resources/sw.js'] as $needed) {
    // Pages are rendered signed out: what only the admin, the e-mails or the phone ask for is checked by name.
    if (!is_file("$site/$needed")) {
        $stop("manca $needed, che serve dopo l’accesso o nelle e-mail");
    }
}
$step(count($files) . ' file controllati: niente .env, dati, foto caricate, test o strumenti di sviluppo');

// ---------- 4. render the release itself, clean, at the root and in a sub-folder ----------
$scratch = sys_get_temp_dir() . '/ara-build-' . bin2hex(random_bytes(4));
mkdir("$scratch/storage", 0775, true);
file_put_contents("$scratch/router.php", <<<'PHP'
<?php
// Build-time server: serves the release as a web server would, optionally inside a sub-folder.
$public = getenv('BUILD_PUBLIC');
$prefix = (string) getenv('BUILD_PREFIX');
$path = (string) parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
if ($prefix !== '' && $path !== $prefix && !str_starts_with($path, $prefix . '/')) {
    error_log('OUTSIDE-FOLDER ' . $path);
    http_response_code(404);
    echo 'outside the folder';
    return true;
}
$inside = substr($path, strlen($prefix)) ?: '/';
$file = $public . $inside;
if ($inside !== '/' && is_file($file) && !str_ends_with($file, '.php') && basename($file)[0] !== '.') {
    $types = ['css' => 'text/css', 'js' => 'text/javascript', 'svg' => 'image/svg+xml', 'png' => 'image/png', 'jpg' => 'image/jpeg', 'webp' => 'image/webp', 'woff2' => 'font/woff2'];
    header('Content-Type: ' . ($types[pathinfo($file, PATHINFO_EXTENSION)] ?? 'application/octet-stream'));
    readfile($file);
    return true;
}
$_SERVER['SCRIPT_NAME'] = $prefix . '/index.php';
require $public . '/index.php';
PHP);

require "$site/src/I18n/Routes.php";
$routes = new App\I18n\Routes();
$locales = ['it', 'en'];
$day = static fn (int $n): string => date('Y-m-d', time() + $n * 86400);
$fetch = static function (string $url): array {
    $curl = curl_init($url);
    curl_setopt_array($curl, [CURLOPT_RETURNTRANSFER => true, CURLOPT_HEADER => true, CURLOPT_TIMEOUT => 20, CURLOPT_NOPROXY => '127.0.0.1']);
    $raw = (string) curl_exec($curl);
    $code = (int) curl_getinfo($curl, CURLINFO_RESPONSE_CODE);
    $head = (int) curl_getinfo($curl, CURLINFO_HEADER_SIZE);
    curl_close($curl);
    return [$code, substr($raw, $head), substr($raw, 0, $head)];
};
$rendered = 0;
$assets = [];
foreach (['' => 8201, '/cartella-di-prova' => 8202] as $prefix => $port) {
    $where = $prefix === '' ? 'alla radice del dominio' : "nella sotto-cartella $prefix";
    $log = "$scratch/server$port.log";
    // A clean environment: no .env (the release has none), empty storage, nothing inherited from this machine.
    $env = ['PATH' => getenv('PATH'), 'APP_STORAGE' => "$scratch/storage", 'APP_MEDIA' => "$scratch/media", 'APP_URL' => $staging . $prefix, 'APP_ENV' => 'staging',
        'APP_NOINDEX' => '1', 'BUILD_PUBLIC' => "$site/public", 'BUILD_PREFIX' => $prefix];
    // A server left over from an interrupted build would answer with old files: refuse to share the port.
    if ($fetch("http://127.0.0.1:$port/robots.txt")[0] !== 0) {
        $stop("la porta $port è già occupata, forse da una build interrotta: chiudi quel processo e riprova");
    }
    $server = proc_open(['php', '-d', 'display_errors=0', '-d', 'log_errors=1', '-S', "127.0.0.1:$port", "$scratch/router.php"], [['pipe', 'r'], ['file', $log, 'a'], ['file', $log, 'a']], $pipes, $site, $env);
    // Whatever stops the build, the test server goes with it.
    register_shutdown_function(static function () use ($server): void {
        if (is_resource($server)) {
            @proc_terminate($server);
        }
    });
    $base = "http://127.0.0.1:$port$prefix";
    for ($i = 0; $i < 50 && $fetch("$base/robots.txt")[0] !== 200; $i++) {
        usleep(100000);
    }
    $fail = static function (string $message) use ($server, $stop, $where, $log): never {
        proc_terminate($server);
        $stop("$message ($where). Registro del server: $log");
    };
    $expect = ['/' => 302, '/robots.txt' => 200, '/sitemap.xml' => 200, '/it/pagina-che-non-esiste' => 404, '/admin/login' => 200, '/admin' => 303,
        '/admin/manifest.webmanifest' => 200, '/admin/sw.js' => 200, '/admin/offline' => 200];
    foreach ($locales as $locale) {
        foreach ($routes->pages() as $page) {
            $slug = $routes->slug($page, $locale);
            $expect["/$locale" . ($slug !== '' ? "/$slug" : '/')] = 200;
        }
        // The booking flow one step in: dates far enough to be free in an empty calendar.
        $expect["/$locale/" . $routes->slug('book', $locale) . '?passo=dati&arrivo=' . $day(40) . '&partenza=' . $day(43) . '&ospiti=2'] = 200;
    }
    foreach ($expect as $path => $status) {
        [$code, $body, $head] = $fetch($base . $path);
        if ($code !== $status) {
            $fail("$path risponde $code invece di $status");
        }
        if (preg_match('#<b>(Warning|Notice|Deprecated|Fatal error|Parse error)</b>|Uncaught #', $body)) {
            $fail("$path mostra un errore di PHP");
        }
        // A site installed in a sub-folder has that folder in APP_URL and in every path: never twice in one address.
        if ($prefix !== '' && str_contains($body, $prefix . $prefix)) {
            $fail("$path contiene un indirizzo con la sotto-cartella ripetuta ($prefix$prefix)");
        }
        $rendered++;
        $local = [];
        if (str_contains($head, 'text/html')) {
            preg_match_all('#\s(?:href|src|action|poster|data-base)="([^"]*)"#', $body, $m);
            $local = $m[1];
            preg_match_all('#\ssrcset="([^"]*)"#', $body, $sets);
            foreach ($sets[1] as $set) {
                foreach (explode(',', $set) as $candidate) {
                    $local[] = explode(' ', trim($candidate))[0];
                }
            }
        } elseif (str_contains($path, 'manifest')) {
            $manifest = json_decode($body, true) ?? $fail('il manifest dell’app non è JSON valido');
            $local = [...array_column($manifest['icons'], 'src'), $manifest['start_url'], $manifest['scope']];
        } elseif (str_ends_with($path, 'sw.js')) {
            // The worker builds its addresses from BASE and the list of files it stores, both filled in by PHP.
            if (!preg_match("#var BASE = '([^']*)';#", $body, $baseIs) || !preg_match('#var SHELL = (\[[^\]]*\]);#', $body, $shell)) {
                $fail('il service worker non ha più BASE e SHELL: aggiorna questo controllo');
            }
            $local = [$baseIs[1], ...(json_decode($shell[1], true) ?? $fail('SHELL del service worker non è una lista valida')), ...array_filter([
                preg_match("#icon: '([^']*)'#", $body, $icon) ? $icon[1] : null, preg_match("#badge: '([^']*)'#", $body, $badge) ? $badge[1] : null])];
        } elseif ($code >= 300 && $code < 400 && preg_match('/^Location: (\S+)/mi', $head, $m)) {
            $local = [$m[1]];
        }
        foreach ($local as $link) {
            $link = html_entity_decode($link);
            if ($link === '' || preg_match('#^(https?:|mailto:|tel:|data:|\#|//)#', $link)) {
                continue; // other sites and in-page anchors: absolute addresses are checked below through APP_URL
            }
            if ($link[0] !== '/') {
                $fail("$path contiene l’indirizzo relativo «{$link}»: deve partire dalla cartella del sito");
            }
            if ($prefix !== '' && $link !== $prefix && !str_starts_with($link, $prefix . '/')) {
                $fail("$path chiede «{$link}», fuori dalla cartella del sito");
            }
            if (str_starts_with(substr($link, strlen($prefix)), '/assets/')) {
                $assets[substr(explode('?', $link)[0], strlen($prefix))] = $path;
            }
        }
    }
    // Every static file the pages ask for must be in the release; style sheets may only point next to themselves.
    foreach ($assets as $asset => $from) {
        [$code, $body] = $fetch($base . $asset);
        if ($code !== 200) {
            $fail("$from chiede $asset, che nella release non c’è");
        }
        if (str_ends_with($asset, '.css')) {
            preg_match_all('#url\(\s*["\']?([^"\')]+)#', $body, $m);
            foreach ($m[1] as $ref) {
                if (str_starts_with($ref, 'data:')) {
                    continue;
                }
                if ($ref[0] === '/' || str_contains($ref, '//')) {
                    $fail("$asset punta a «{$ref}»: in una sotto-cartella non funzionerebbe");
                }
                if (!is_file(dirname("$site/public$asset") . '/' . $ref)) {
                    $fail("$asset chiede $ref, che nella release non c’è");
                }
            }
        }
        if (str_ends_with($asset, '.js') && preg_match('#["\']/(assets|admin|it|en|pagamenti)[/"\']#', $body, $m)) {
            $fail("$asset contiene un indirizzo fisso ({$m[0]}): in una sotto-cartella non funzionerebbe");
        }
    }
    proc_terminate($server);
    proc_close($server);
    $problems = preg_grep('/PHP (Warning|Notice|Deprecated|Fatal|Parse)|OUTSIDE-FOLDER/', file($log) ?: []);
    if ($problems) {
        $stop("il server ha registrato problemi $where:\n  " . implode('  ', array_slice($problems, 0, 8)));
    }
    $step(count($expect) . " indirizzi provati $where: stati giusti, nessun avviso di PHP, nessun file mancante");
}

// ---------- 5. the preflight runs in the release ----------
exec('env -i PATH=' . escapeshellarg((string) getenv('PATH')) . ' APP_STORAGE=' . escapeshellarg("$scratch/storage") . ' APP_MEDIA=' . escapeshellarg("$scratch/media")
    . ' APP_URL=' . escapeshellarg($staging) . ' APP_ENV=staging php ' . escapeshellarg("$site/tools/preflight.php") . ' --senza-rete 2>&1', $out, $code);
if (!str_contains(implode("\n", $out), 'Verifica prima della pubblicazione') || preg_match('/PHP (Warning|Notice|Deprecated|Fatal|Parse)/', implode("\n", $out))) {
    $stop("la verifica (tools/preflight.php) non gira nella release:\n" . implode("\n", array_slice($out, 0, 12)));
}
$step('la verifica prima della pubblicazione gira nella release');

// ---------- 6. .env models, server variants, guide ----------
$model = (string) file_get_contents("$root/.env.example");
$write = static function (string $file, string $url, array $values) use ($model, $build): void {
    $text = preg_replace('/^# Copy to \.env.*$/m', "# Rename this file to .env and put it in the folder of the site, next to src/ and public/ (never inside public/).\n# It holds passwords: never send it by e-mail or chat, never put it in git.", $model, 1);
    foreach (['APP_URL' => $url] + $values as $key => $value) {
        $text = preg_replace('/^' . $key . '=.*$/m', $key . '=' . $value, (string) $text, 1, $found);
        if ($found === 0) {
            $text .= "$key=$value\n";
        }
    }
    @mkdir("$build/env", 0775, true);
    file_put_contents("$build/env/$file", $text);
};
// Fresh one-time codes in each model, different for the two sites. They live only in these files.
$code = static fn (): string => bin2hex(random_bytes(20));
$write('prova.env', $staging, ['APP_ENV' => 'staging', 'APP_NOINDEX' => '1', 'PAYMENT_MODE' => 'test', 'MAIL_TRANSPORT' => 'smtp',
    'ADMIN_SETUP_TOKEN' => $code(), 'SUPERADMIN_SETUP_TOKEN' => $code(), 'PREFLIGHT_TOKEN' => $code()]);
$write('produzione.env', $production !== '' ? $production : 'https://[da confermare: dominio definitivo]', ['APP_ENV' => 'production', 'APP_NOINDEX' => '0', 'PAYMENT_MODE' => 'test',
    'MAIL_TRANSPORT' => 'smtp', 'ADMIN_SETUP_TOKEN' => $code(), 'SUPERADMIN_SETUP_TOKEN' => $code(), 'PREFLIGHT_TOKEN' => $code()]);

@mkdir("$build/varianti", 0775, true);
$htaccess = (string) file_get_contents("$site/public/.htaccess");
file_put_contents("$build/varianti/htaccess-con-https.txt", "# public/.htaccess with one rule more: every visit is moved to https.\n# Use it (renamed to .htaccess, in place of the one in public/) once the certificate of the domain works.\n"
    . str_replace("RewriteEngine On\n", "RewriteEngine On\nRewriteCond %{HTTPS} !=on\nRewriteCond %{HTTP:X-Forwarded-Proto} !https\nRewriteRule ^ https://%{HTTP_HOST}%{REQUEST_URI} [R=301,L]\n", $htaccess));
file_put_contents("$build/varianti/index-per-public_html.php", str_replace("\$root = dirname(__DIR__);",
    "// VARIANT for hosts where the domain can only point to public_html: the folder of the site sits NEXT TO public_html,\n// the contents of its public/ folder are moved INTO public_html, and this file replaces index.php there.\n// Change the name if the folder of the site is not called \"anfiteatro\".\n\$root = dirname(__DIR__) . '/anfiteatro';",
    (string) file_get_contents("$site/public/index.php"), $replaced));
if ($replaced !== 1) {
    $stop('public/index.php è cambiato: la variante per public_html non si può più ricavare');
}
if (!is_file("$root/docs/DEPLOY.md")) {
    $stop('manca docs/DEPLOY.md');
}
copy("$root/docs/DEPLOY.md", "$build/DEPLOY.md");
file_put_contents("$build/LEGGIMI.txt", <<<TXT
Anfiteatro Romano Assisi — release del $stamp (versione $commit)

sito/        i file da caricare sul server. Il dominio punta a sito/public/.
env/         i due modelli del file .env: prova.env e produzione.env. Scegline uno, rinominalo .env,
             completalo e mettilo nella cartella del sito, accanto a src/ e public/.
varianti/    .htaccess con il passaggio forzato a https; index.php per gli hosting dove il dominio
             può puntare solo a public_html.
DEPLOY.md    la guida passo per passo. Leggila prima di caricare.

Quando aggiorni un sito già in funzione, carica sito/ sopra quello esistente e NON cancellare mai:
  - il file .env
  - la cartella storage/            (richieste, prenotazioni, impostazioni, account)
  - la cartella public/assets/media/ (le foto caricate dalla gestione)
La release non contiene nessuno dei tre: caricarla non li tocca. Cancellare la cartella del sito per
"ripartire puliti" li perde.

Dopo ogni caricamento: gestione → Verifica.
TXT);

// ---------- 7. zip ----------
$zipFile = "$root/dist/$name-$stamp.zip";
$zip = new ZipArchive();
$zip->open($zipFile, ZipArchive::CREATE | ZipArchive::OVERWRITE);
$walk = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($build, FilesystemIterator::SKIP_DOTS));
$zipped = 0;
foreach ($walk as $file) {
    $zip->addFile((string) $file, substr((string) $file, strlen($build) + 1));
    $zipped++;
}
$zip->close();
$check = new ZipArchive();
if ($check->open($zipFile, ZipArchive::CHECKCONS) !== true || $check->numFiles !== $zipped) {
    $stop('lo zip non si rilegge correttamente');
}
$check->close();
if (!isset($options['tieni'])) {
    exec('rm -rf ' . escapeshellarg($build));
}
exec('rm -rf ' . escapeshellarg($scratch));
echo "\nRelease pronta: dist/" . basename($zipFile) . ' (' . number_format(filesize($zipFile) / 1048576, 1, ',', '.') . " MB, $zipped file, versione $commit)\n";
echo 'sha256: ' . hash_file('sha256', $zipFile) . "\n";
echo "Dentro: sito/, env/ (prova e produzione), varianti/, DEPLOY.md, LEGGIMI.txt. I codici di attivazione sono solo nei file di env/.\n";
