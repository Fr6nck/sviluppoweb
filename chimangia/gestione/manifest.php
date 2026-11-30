<?php
/** Manifest dell'app del pannello del locale: si aggiunge alla schermata Home e si apre a tutto schermo. */
declare(strict_types=1);

require dirname(__DIR__) . '/app/platform/core.php';
pf_session_start('staff');
$me = staff_current();
$name = $me ? (string) $me['venue']['name'] : 'ChiMangia';
header('Content-Type: application/manifest+json; charset=utf-8');
header('Cache-Control: no-store');
echo json_encode([
    'name' => $name . ' · ChiMangia',
    'short_name' => mb_substr($name, 0, 12),
    'start_url' => 'index.php',
    'scope' => './',
    'display' => 'standalone',
    'background_color' => '#FFFFFF',
    'theme_color' => '#FFFFFF',
    'icons' => [
        ['src' => '../assets/img/icon-192.png', 'sizes' => '192x192', 'type' => 'image/png'],
        ['src' => '../assets/img/icon-512.png', 'sizes' => '512x512', 'type' => 'image/png'],
    ],
], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
