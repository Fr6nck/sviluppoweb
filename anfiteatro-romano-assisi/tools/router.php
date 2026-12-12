<?php
// Local development only:  php -S 127.0.0.1:8080 -t public tools/router.php
$path = (string) parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
$file = __DIR__ . '/../public' . $path;
if (is_file($file)) {
    return false;
}
// Tests keep uploads outside the project (APP_MEDIA): serve them from there, as the web server would from public/assets/media.
$media = getenv('APP_MEDIA');
if ($media && preg_match('#^/assets/media/([a-z0-9-]+\.(jpg|webp|png))$#', $path, $m) && is_file("$media/$m[1]")) {
    header('Content-Type: ' . ['jpg' => 'image/jpeg', 'webp' => 'image/webp', 'png' => 'image/png'][$m[2]]);
    readfile("$media/$m[1]");
    return true;
}
$_SERVER['SCRIPT_NAME'] = '/index.php';
require __DIR__ . '/../public/index.php';
