<?php
// Draws the brand mark (the plan of the amphitheatre, as in favicon.svg) as a PNG for e-mails:
// e-mail clients do not show SVG.   php tools/build-email-logo.php
$size = 176;      // shown at 44 px: sharp on high-density screens
$scale = 4;       // drawn larger, then reduced: GD has no anti-aliased ellipses
$big = imagecreatetruecolor($size * $scale, $size * $scale);
imagealphablending($big, false);
imagesavealpha($big, true);
imagefill($big, 0, 0, imagecolorallocatealpha($big, 0, 0, 0, 127));
$ink = imagecolorallocate($big, 0x0f, 0x0f, 0x0f);
$bone = imagecolorallocate($big, 0xe8, 0xe4, 0xd9);
$u = $size * $scale / 64; // favicon units
$s = (int) ($size * $scale);
$r = (int) (14 * $u);
imagefilledrectangle($big, $r, 0, $s - $r, $s, $ink);
imagefilledrectangle($big, 0, $r, $s, $s - $r, $ink);
foreach ([[$r, $r], [$s - $r, $r], [$r, $s - $r], [$s - $r, $s - $r]] as [$x, $y]) {
    imagefilledellipse($big, $x, $y, 2 * $r, 2 * $r, $ink);
}
// A ring = a filled ellipse with a smaller one, in the background colour, on top.
foreach ([[23, 15], [12, 6.5]] as [$rx, $ry]) {
    imagefilledellipse($big, $s / 2, $s / 2, (int) (2 * ($rx + 1.25) * $u), (int) (2 * ($ry + 1.25) * $u), $bone);
    imagefilledellipse($big, $s / 2, $s / 2, (int) (2 * ($rx - 1.25) * $u), (int) (2 * ($ry - 1.25) * $u), $ink);
}
$out = imagecreatetruecolor($size, $size);
imagealphablending($out, false);
imagesavealpha($out, true);
imagecopyresampled($out, $big, 0, 0, 0, 0, $size, $size, $s, $s);
imagepng($out, __DIR__ . '/../public/assets/img/email-logo.png', 9);
echo "public/assets/img/email-logo.png written\n";
