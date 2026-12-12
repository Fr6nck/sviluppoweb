<?php
declare(strict_types=1);
// Go-live checks from the command line:  php tools/preflight.php [--senza-rete]
// Exit code 1 when something blocks the publication. The same list is in the admin (Verifica) and,
// with PREFLIGHT_TOKEN in .env, at /preflight/<token>.
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}
$root = dirname(__DIR__);
require $root . '/src/bootstrap.php';
$app = new App\App($root);
$preflight = new App\Support\Preflight($app);
$rows = $preflight->run(!in_array('--senza-rete', $argv, true));
echo $preflight->text($rows);
exit(App\Support\Preflight::totals($rows)['block'] > 0 ? 1 : 0);
