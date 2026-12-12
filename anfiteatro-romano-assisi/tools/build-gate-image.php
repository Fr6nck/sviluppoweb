<?php
declare(strict_types=1);
// Background of the access-code page: one photo of the house reduced to a few hundred pixels and enlarged again,
// so only soft patches of colour remain. Built once and shipped: the gate page never touches real content.
$root = dirname(__DIR__);
$src = imagecreatefromjpeg($root . '/public/assets/img/photos/ingresso-720.jpg');
$out = imagescale($src, 24, 18, IMG_BILINEAR_FIXED);
// Enlarged a little at a time, blurring at each step: one big jump leaves visible bands.
foreach ([[80, 60], [320, 240], [1280, 960]] as [$w, $h]) {
    $out = imagescale($out, $w, $h, IMG_BILINEAR_FIXED);
    for ($i = 0; $i < 12; $i++) {
        imagefilter($out, IMG_FILTER_GAUSSIAN_BLUR);
    }
}
imagefilter($out, IMG_FILTER_BRIGHTNESS, -25);
imageinterlace($out, true);
imagejpeg($out, $root . '/public/assets/img/gate.jpg', 60);
echo 'gate.jpg: ' . filesize($root . '/public/assets/img/gate.jpg') . " bytes\n";
