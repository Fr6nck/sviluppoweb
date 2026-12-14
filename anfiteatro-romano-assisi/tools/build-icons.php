<?php
// App icons for the owner app, drawn from the brand mark (the plan of the amphitheatre):
//   php tools/build-icons.php
// icon-192 / icon-512 (rounded), icon-maskable-512 (full bleed, mark inside the safe zone),
// apple-touch-180 (opaque square: iOS rounds it itself), badge-96 (one colour on transparent,
// for the Android status bar).
$dir = __DIR__ . '/../public/assets/img/app';
@mkdir($dir, 0775, true);

/** @param float $mark size of the mark relative to the canvas (1 = as in the favicon) */
function icon(int $size, bool $rounded, float $mark, bool $badge = false)
{
    $scale = 4; // GD has no anti-aliased ellipses: draw large, then reduce
    $s = $size * $scale;
    $big = imagecreatetruecolor($s, $s);
    imagealphablending($big, false);
    imagesavealpha($big, true);
    $clear = imagecolorallocatealpha($big, 0, 0, 0, 127);
    imagefill($big, 0, 0, $clear);
    $ink = imagecolorallocate($big, 0x9c, 0x3f, 0x2a);
    $fg = $badge ? imagecolorallocate($big, 255, 255, 255) : imagecolorallocate($big, 0xf1, 0xf2, 0xe6);
    $bg = $badge ? $clear : $ink;
    if (!$badge) {
        if ($rounded) {
            $r = 0; // square corners, as everywhere on the site
            imagefilledrectangle($big, $r, 0, $s - $r, $s, $ink);
            imagefilledrectangle($big, 0, $r, $s, $s - $r, $ink);
            foreach ([[$r, $r], [$s - $r, $r], [$r, $s - $r], [$s - $r, $s - $r]] as [$x, $y]) {
                imagefilledellipse($big, $x, $y, 2 * $r, 2 * $r, $ink);
            }
        } else {
            imagefilledrectangle($big, 0, 0, $s, $s, $ink);
        }
    }
    $u = $s / 64 * $mark;
    $w = $badge ? 2.2 : 1.25; // half stroke; heavier for the tiny status-bar badge
    foreach ([[23, 15], [12, 6.5]] as [$rx, $ry]) {
        imagefilledellipse($big, (int) ($s / 2), (int) ($s / 2), (int) (2 * ($rx + $w) * $u), (int) (2 * ($ry + $w) * $u), $fg);
        imagefilledellipse($big, (int) ($s / 2), (int) ($s / 2), (int) (2 * ($rx - $w) * $u), (int) (2 * ($ry - $w) * $u), $bg);
    }
    $out = imagecreatetruecolor($size, $size);
    imagealphablending($out, false);
    imagesavealpha($out, true);
    imagecopyresampled($out, $big, 0, 0, 0, 0, $size, $size, $s, $s);
    return $out;
}

imagepng(icon(192, true, 1), "$dir/icon-192.png", 9);
imagepng(icon(512, true, 1), "$dir/icon-512.png", 9);
imagepng(icon(512, false, 0.72), "$dir/icon-maskable-512.png", 9);
imagepng(icon(180, false, 0.9), "$dir/apple-touch-180.png", 9);
imagepng(icon(96, false, 1.25, true), "$dir/badge-96.png", 9);
echo "icons written to public/assets/img/app\n";
