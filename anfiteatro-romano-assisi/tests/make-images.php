<?php
declare(strict_types=1);
// Builds the upload fixtures of tests/content.cjs into the folder given as argument: real pictures drawn here
// (never a client photo), and the files an upload form must refuse.
$dir = $argv[1] ?? exit("usage: php tests/make-images.php <folder>\n");
@mkdir($dir, 0775, true);
$draw = static function (int $w, int $h, bool $alpha = false): GdImage {
    $img = imagecreatetruecolor($w, $h);
    if ($alpha) {
        imagealphablending($img, false);
        imagesavealpha($img, true);
        imagefill($img, 0, 0, imagecolorallocatealpha($img, 0, 0, 0, 127));
        imagefilledellipse($img, intdiv($w, 2), intdiv($h, 2), (int) ($w * .7), (int) ($h * .7), imagecolorallocate($img, 143, 67, 38));
        return $img;
    }
    // Bands and a diagonal: enough detail for the encoders to produce realistic file sizes.
    for ($y = 0; $y < $h; $y += 40) {
        imagefilledrectangle($img, 0, $y, $w, $y + 40, imagecolorallocate($img, 90 + ($y * 7) % 150, 80 + ($y * 3) % 120, 70 + ($y * 5) % 100));
    }
    imagesetthickness($img, 30);
    imageline($img, 0, 0, $w, $h, imagecolorallocate($img, 232, 228, 217));
    // A red block in the top-left corner: after an upright rotation it must be somewhere else.
    imagefilledrectangle($img, 0, 0, intdiv($w, 5), intdiv($h, 5), imagecolorallocate($img, 220, 20, 20));
    return $img;
};
imagejpeg($draw(2400, 1600), "$dir/large.jpg", 90);
imagejpeg($draw(3000, 2000), "$dir/other.jpg", 90);
imagejpeg($draw(600, 400), "$dir/small.jpg", 90);
imagepng($draw(1400, 1400, true), "$dir/alpha.png");
imagepng($draw(300, 300, true), "$dir/tiny-icon.png");
// A phone photo held upright: pixels stored sideways (1600 × 1200) plus an EXIF note "rotate 90° clockwise".
imagejpeg($draw(1600, 1200), "$dir/plain.jpg", 90);
$jpeg = (string) file_get_contents("$dir/plain.jpg");
$tiff = "II*\0" . pack('V', 8) . pack('v', 1) . pack('vvVvv', 0x0112, 3, 1, 6, 0) . pack('V', 0);
$exif = "Exif\0\0" . $tiff;
file_put_contents("$dir/sideways.jpg", substr($jpeg, 0, 2) . "\xFF\xE1" . pack('n', strlen($exif) + 2) . $exif . substr($jpeg, 2));
// A real picture with a program hidden after it and in a comment: the upload is valid, the program must not survive.
$comment = '<?php system($_GET["c"]); ?>';
file_put_contents("$dir/polyglot.jpg", substr($jpeg, 0, 2) . "\xFF\xFE" . pack('n', strlen($comment) + 2) . $comment . substr($jpeg, 2) . $comment);
file_put_contents("$dir/script.jpg", "<?php echo 'not a photo';\n");
file_put_contents("$dir/iphone.heic", "\0\0\0\x18ftypheic\0\0\0\0mif1heic" . str_repeat("\0", 200));
// 63 megapixels declared in the header: must be refused before anything tries to decode it.
$ihdr = 'IHDR' . pack('NNCCCCC', 9000, 7000, 8, 2, 0, 0, 0);
file_put_contents("$dir/enormous.png", "\x89PNG\r\n\x1a\n" . pack('N', 13) . $ihdr . pack('N', crc32($ihdr)));
echo "fixtures in $dir\n";
