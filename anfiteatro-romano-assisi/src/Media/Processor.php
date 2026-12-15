<?php
declare(strict_types=1);

namespace App\Media;

/**
 * Turns an upload into the files the site publishes. Nothing of the uploaded file reaches the
 * web root: the pixels are decoded and written again, and the site chooses the file name.
 * That is the defence too — a script hidden in a picture does not survive the re-encoding.
 */
final class Processor
{
    public const MAX_BYTES = 15 * 1024 * 1024;
    public const MAX_PIXELS = 60_000_000;
    /** Smaller pictures look soft on a phone held sideways, let alone on a desktop. */
    public const MIN_LONG = 1200;
    public const MIN_SHORT = 700;
    public const MIN_ICON = 512;
    /** Working size: enough for the largest file we publish, small enough for shared hosting memory. */
    private const WORK_LONG = 2600;
    private const WIDTHS = [720 => 220_000, 1440 => 650_000];

    /** The largest upload this server lets through, whatever this class would accept. */
    public static function serverLimit(): int
    {
        $bytes = static function (string $value): int {
            $n = (int) $value;
            return match (strtolower(substr(trim($value), -1))) {
                'g' => $n * 1024 ** 3, 'm' => $n * 1024 ** 2, 'k' => $n * 1024, default => $n,
            };
        };
        $limits = array_filter([$bytes((string) ini_get('upload_max_filesize')), $bytes((string) ini_get('post_max_size'))]);
        return min(self::MAX_BYTES, $limits ? min($limits) : self::MAX_BYTES);
    }

    /**
     * @param array<string, mixed>|null $upload one entry of $_FILES
     * @return array{w: int, h: int, small: int, lqip: string}
     */
    public function photo(?array $upload, string $dir, string $stem): array
    {
        $image = $this->open($upload, self::MIN_LONG, self::MIN_SHORT,
            'La foto è troppo piccola: servono almeno ' . self::MIN_LONG . ' pixel sul lato lungo e ' . self::MIN_SHORT . ' sul lato corto. Questa è di %d × %d.');
        // Photos have no transparency on the site: a transparent PNG gets a white background, not a black one.
        $image = $this->flatten($image, [255, 255, 255]);
        $this->prepare($dir);
        [$w, $h] = [imagesx($image), imagesy($image)];
        $sizes = [];
        foreach (self::WIDTHS as $target => $cap) {
            $tw = min($target, $w);
            $scaled = $tw === $w ? $image : imagescale($image, $tw, (int) round($h * $tw / $w), IMG_BICUBIC);
            $this->encode($scaled, "$dir/$stem-$target", $cap);
            $sizes[$target] = [imagesx($scaled), imagesy($scaled)];
        }
        return ['w' => $sizes[1440][0], 'h' => $sizes[1440][1], 'small' => $sizes[720][0], 'lqip' => self::preview($image)];
    }

    /**
     * A blurred stand-in for the photo, a few hundred bytes, written into the page with it: while the real file is
     * on its way the visitor sees the colours and shapes of the picture instead of an empty block.
     * A tiny WebP (16 pixels on the long side) wrapped in an SVG that blurs it, so it is soft at any size rather
     * than blocky. As a data: URL it needs no request and is allowed by the CSP (img-src data:).
     */
    public static function preview(\GdImage $image): string
    {
        [$w, $h] = [imagesx($image), imagesy($image)];
        $tw = $w >= $h ? 16 : max(1, (int) round(16 * $w / $h));
        $th = $w >= $h ? max(1, (int) round(16 * $h / $w)) : 16;
        $tiny = imagescale($image, $tw, $th, IMG_BICUBIC);
        ob_start();
        imagewebp($tiny, null, 60);
        $webp = base64_encode((string) ob_get_clean());
        // The alpha table keeps the blurred edges opaque, so the stand-in does not get a pale frame.
        $svg = "<svg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 $tw $th' preserveAspectRatio='none'>"
            . "<filter id='b' color-interpolation-filters='sRGB'><feGaussianBlur stdDeviation='.7'/>"
            . "<feComponentTransfer><feFuncA type='discrete' tableValues='1 1'/></feComponentTransfer></filter>"
            . "<image width='$tw' height='$th' preserveAspectRatio='none' filter='url(%23b)' href='data:image/webp;base64,$webp'/></svg>";
        return 'data:image/svg+xml,' . strtr($svg, ['<' => '%3C', '>' => '%3E', '#' => '%23']);
    }

    /** The site icon in every size browsers and phones ask for. Transparency is kept where the format allows it. */
    public function icon(?array $upload, string $dir, string $stem): void
    {
        $image = $this->open($upload, self::MIN_ICON, self::MIN_ICON,
            'L’icona è troppo piccola: serve un’immagine quadrata di almeno ' . self::MIN_ICON . ' pixel per lato. Questa è di %d × %d.');
        $side = min(imagesx($image), imagesy($image));
        $image = imagecrop($image, ['x' => intdiv(imagesx($image) - $side, 2), 'y' => intdiv(imagesy($image) - $side, 2), 'width' => $side, 'height' => $side]);
        $this->prepare($dir);
        // Phones cut their own shape out of the icon: the background they see is the colour of its corner.
        $corner = imagecolorsforindex($image, imagecolorat($image, 0, 0));
        $background = $corner['alpha'] > 100 ? [255, 255, 255] : [$corner['red'], $corner['green'], $corner['blue']];
        foreach ([32, 192, 512] as $size) {
            $this->png($this->square($image, $size, $size, null), "$dir/$stem-$size.png");
        }
        // Apple shows transparent areas black, so its icon gets a solid background.
        $this->png($this->square($image, 180, 180, $background), "$dir/$stem-180.png");
        // "Maskable": the picture sits in the safe middle, the phone trims the rest.
        $this->png($this->square($image, 512, 360, $background), "$dir/$stem-maskable.png");
    }

    /** Validate and decode an upload, upright and no larger than the working size. */
    private function open(?array $upload, int $minLong, int $minShort, string $tooSmall): \GdImage
    {
        $error = (int) ($upload['error'] ?? UPLOAD_ERR_NO_FILE);
        $megabytes = static fn (int $bytes): string => rtrim(rtrim(number_format($bytes / 1048576, 1, ',', ''), '0'), ',');
        if ($error === UPLOAD_ERR_NO_FILE) {
            throw new MediaException('Scegli un file prima di caricare.');
        }
        if ($error === UPLOAD_ERR_INI_SIZE || $error === UPLOAD_ERR_FORM_SIZE || (int) ($upload['size'] ?? 0) > self::serverLimit()) {
            throw new MediaException('Il file è troppo pesante: il limite è ' . $megabytes(self::serverLimit()) . ' MB. Esportalo dal telefono o dal computer a una dimensione più piccola e riprova.');
        }
        $path = (string) ($upload['tmp_name'] ?? '');
        if ($error !== UPLOAD_ERR_OK || !is_uploaded_file($path)) {
            throw new MediaException('Il caricamento non è arrivato intero (errore ' . $error . '). Riprova; se succede ancora, il server non accetta caricamenti.');
        }
        $head = (string) file_get_contents($path, false, null, 0, 32);
        if (substr($head, 4, 4) === 'ftyp') {
            $brand = substr($head, 8, 4);
            throw new MediaException(in_array($brand, ['avif', 'avis'], true)
                ? 'Questo file è in formato AVIF, che il sito non sa leggere. Salvalo come JPG e riprova.'
                : 'Questa foto è in formato HEIC, quello degli iPhone. Sul telefono: Impostazioni → Fotocamera → Formati → “Più compatibile”; oppure condividila via e-mail a te stesso, che la converte in JPG. Poi carica il JPG.');
        }
        $info = @getimagesize($path);
        if ($info === false || !in_array($info[2], [IMAGETYPE_JPEG, IMAGETYPE_PNG, IMAGETYPE_WEBP], true)) {
            throw new MediaException('Questo file non è una foto che il sito può leggere. Carica un JPG, un PNG o un WebP.');
        }
        [$w, $h] = [(int) $info[0], (int) $info[1]];
        // Decoding needs about five bytes a pixel: refuse before the server runs out of memory, not after.
        if ($w * $h > self::MAX_PIXELS || !$this->fits($w * $h * 5)) {
            throw new MediaException('La foto ha troppi pixel per questo server (' . number_format($w * $h / 1_000_000, 0, ',', '.') . ' megapixel). Riducila a circa 4000 pixel sul lato lungo e riprova.');
        }
        $image = match ($info[2]) {
            IMAGETYPE_JPEG => @imagecreatefromjpeg($path),
            IMAGETYPE_PNG => @imagecreatefrompng($path),
            default => @imagecreatefromwebp($path),
        };
        if (!$image instanceof \GdImage) {
            throw new MediaException('Il file sembra una foto ma non si riesce ad aprire: forse è rovinato o è un’animazione. Esportalo di nuovo come JPG e riprova.');
        }
        imagepalettetotruecolor($image);
        imagealphablending($image, false);
        imagesavealpha($image, true);
        $image = $this->upright($image, $info[2] === IMAGETYPE_JPEG ? $path : null);
        [$w, $h] = [imagesx($image), imagesy($image)];
        if (max($w, $h) < $minLong || min($w, $h) < $minShort) {
            throw new MediaException(sprintf($tooSmall, $w, $h));
        }
        if (max($w, $h) > self::WORK_LONG) {
            $ratio = self::WORK_LONG / max($w, $h);
            $image = imagescale($image, (int) round($w * $ratio), (int) round($h * $ratio), IMG_BICUBIC);
            imagesavealpha($image, true);
        }
        return $image;
    }

    /** Phones store the picture sideways and note the rotation apart: apply it, because the note is not published. */
    private function upright(\GdImage $image, ?string $jpegPath): \GdImage
    {
        if ($jpegPath === null || !function_exists('exif_read_data')) {
            return $image;
        }
        $orientation = (int) ((@exif_read_data($jpegPath) ?: [])['Orientation'] ?? 1);
        if (in_array($orientation, [2, 4, 5, 7], true)) {
            imageflip($image, $orientation === 4 ? IMG_FLIP_VERTICAL : IMG_FLIP_HORIZONTAL);
        }
        $angle = match ($orientation) { 3 => 180, 5, 6 => 270, 7, 8 => 90, default => 0 };
        return $angle === 0 ? $image : imagerotate($image, $angle, 0);
    }

    private function fits(int $bytes): bool
    {
        $limit = trim((string) ini_get('memory_limit'));
        if ($limit === '' || $limit === '-1') {
            return true;
        }
        $n = (int) $limit;
        $n *= match (strtolower(substr($limit, -1))) { 'g' => 1024 ** 3, 'm' => 1024 ** 2, 'k' => 1024, default => 1 };
        return memory_get_usage() + $bytes < $n * 0.9;
    }

    /** @param array{int, int, int} $rgb */
    private function flatten(\GdImage $image, array $rgb): \GdImage
    {
        $canvas = imagecreatetruecolor(imagesx($image), imagesy($image));
        imagefill($canvas, 0, 0, imagecolorallocate($canvas, ...$rgb));
        imagealphablending($image, true);
        imagecopy($canvas, $image, 0, 0, 0, 0, imagesx($image), imagesy($image));
        return $canvas;
    }

    /** @param array{int, int, int}|null $background null keeps transparency */
    private function square(\GdImage $image, int $canvasSide, int $pictureSide, ?array $background): \GdImage
    {
        $canvas = imagecreatetruecolor($canvasSide, $canvasSide);
        imagealphablending($canvas, false);
        imagesavealpha($canvas, true);
        imagefill($canvas, 0, 0, $background === null ? imagecolorallocatealpha($canvas, 0, 0, 0, 127) : imagecolorallocate($canvas, ...$background));
        imagealphablending($canvas, $background !== null);
        $offset = intdiv($canvasSide - $pictureSide, 2);
        imagecopyresampled($canvas, $image, $offset, $offset, 0, 0, $pictureSide, $pictureSide, imagesx($image), imagesy($image));
        return $canvas;
    }

    /** WebP and JPG, lowering the quality step by step until the file is under its weight cap. */
    private function encode(\GdImage $image, string $base, int $cap): void
    {
        foreach (['webp' => 80, 'jpg' => 82] as $ext => $quality) {
            $tmp = "$base.$ext.tmp";
            do {
                $ok = $ext === 'webp' ? imagewebp($image, $tmp, $quality) : (imageinterlace($image, true) !== null && imagejpeg($image, $tmp, $quality));
                if (!$ok) {
                    @unlink($tmp);
                    throw new MediaException('Il server non è riuscito a scrivere la foto. Controlla lo spazio sul disco e i permessi della cartella delle immagini.');
                }
                clearstatcache(true, $tmp);
                $quality -= 6;
            } while (filesize($tmp) > $cap && $quality >= 50);
            rename($tmp, "$base.$ext");
        }
    }

    private function png(\GdImage $image, string $file): void
    {
        if (!imagepng($image, $file . '.tmp', 9) || !rename($file . '.tmp', $file)) {
            throw new MediaException('Il server non è riuscito a scrivere l’icona. Controlla lo spazio sul disco e i permessi della cartella delle immagini.');
        }
    }

    private function prepare(string $dir): void
    {
        if (!is_dir($dir) && !@mkdir($dir, 0775, true) && !is_dir($dir)) {
            throw new MediaException('La cartella delle immagini non si può creare: controlla i permessi di public/assets/media.');
        }
        // Belt and braces: even if something else ever wrote a script here, the server would not run it.
        if (!is_file("$dir/.htaccess")) {
            @file_put_contents("$dir/.htaccess", "Options -Indexes -ExecCGI\n<FilesMatch \"\\.(php\\d?|phtml|phar|pl|py|cgi|sh)$\">\nRequire all denied\n</FilesMatch>\n<IfModule mod_php.c>\nphp_flag engine off\n</IfModule>\n");
        }
    }
}
