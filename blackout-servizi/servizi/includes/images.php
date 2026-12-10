<?php
/**
 * Importazione delle foto caricate dal pannello: il file viene sempre
 * ricodificato (JPG + WebP) con GD, quindi nulla di ciò che arriva
 * dal browser finisce sul server così com'è.
 */
defined('BLACKOUT') || exit;

const IMAGE_MAX_SIDE   = 2400;       // lato lungo massimo, in pixel
const IMAGE_MAX_BYTES  = 20971520;   // 20 MB
const IMAGE_MAX_PIXELS = 50000000;   // 50 megapixel

/** @return array{ok:bool,message?:string,image?:array} */
function image_import(string $tmp): array
{
    $fail = static fn (string $m) => ['ok' => false, 'message' => $m];

    if (!extension_loaded('gd')) {
        return $fail('Sul server manca l’estensione GD: attivatela dal pannello hosting (PHP → estensioni).');
    }
    if (!is_file($tmp) || filesize($tmp) > IMAGE_MAX_BYTES) {
        return $fail('Il file è troppo grande (massimo 20 MB).');
    }
    $info = @getimagesize($tmp);
    if (!$info) {
        return $fail('Il file non è un’immagine valida. Usate JPG, PNG o WebP.');
    }
    [$w, $h, $type] = $info;
    if ($w < 1 || $h < 1 || $w * $h > IMAGE_MAX_PIXELS) {
        return $fail('L’immagine è troppo grande: riducetela sotto i 50 megapixel.');
    }
    $src = match ($type) {
        IMAGETYPE_JPEG => @imagecreatefromjpeg($tmp),
        IMAGETYPE_PNG  => @imagecreatefrompng($tmp),
        IMAGETYPE_WEBP => function_exists('imagecreatefromwebp') ? @imagecreatefromwebp($tmp) : false,
        IMAGETYPE_GIF  => @imagecreatefromgif($tmp),
        default        => false,
    };
    if (!$src) {
        return $fail('Formato non supportato. Usate JPG, PNG o WebP.');
    }

    // Le foto dei telefoni sono spesso ruotate tramite EXIF.
    if ($type === IMAGETYPE_JPEG && function_exists('exif_read_data')) {
        $o = (int) (@exif_read_data($tmp)['Orientation'] ?? 1);
        $angle = [3 => 180, 6 => -90, 8 => 90][$o] ?? 0;
        if ($angle) {
            $rot = imagerotate($src, $angle, 0);
            if ($rot) {
                imagedestroy($src);
                $src = $rot;
                $w = imagesx($src);
                $h = imagesy($src);
            }
        }
    }

    $scale = min(1, IMAGE_MAX_SIDE / max($w, $h));
    $nw = max(1, (int) round($w * $scale));
    $nh = max(1, (int) round($h * $scale));
    $dst = imagecreatetruecolor($nw, $nh);
    // Le trasparenze vengono appoggiate sul colore scuro della pagina.
    imagefill($dst, 0, 0, imagecolorallocate($dst, 0x12, 0x07, 0x1A));
    imagecopyresampled($dst, $src, 0, 0, 0, 0, $nw, $nh, $w, $h);
    imagedestroy($src);

    if (!is_dir(UPLOAD_DIR) && !@mkdir(UPLOAD_DIR, 0755, true)) {
        imagedestroy($dst);
        return $fail('Impossibile creare la cartella assets/uploads: controllate i permessi.');
    }
    $name = 'foto-' . date('Ymd') . '-' . bin2hex(random_bytes(5));
    $base = UPLOAD_DIR . '/' . $name;
    imageinterlace($dst, true);
    $ok = @imagejpeg($dst, $base . '.jpg', 84);
    if ($ok && function_exists('imagewebp')) {
        @imagewebp($dst, $base . '.webp', 80);
        if (is_file($base . '.webp') && filesize($base . '.webp') === 0) {
            @unlink($base . '.webp');
        }
    }
    imagedestroy($dst);
    if (!$ok) {
        return $fail('Impossibile salvare la foto: controllate i permessi di assets/uploads.');
    }
    return ['ok' => true, 'image' => ['src' => 'assets/uploads/' . $name, 'w' => $nw, 'h' => $nh]];
}

/** Elimina una foto caricata (mai quelle originali in assets/img). */
function image_delete(string $src): bool
{
    if (!preg_match('~^assets/uploads/[A-Za-z0-9_\-]{1,80}$~', $src)) {
        return false;
    }
    $base = SITE_DIR . '/' . $src;
    @unlink($base . '.webp');
    return @unlink($base . '.jpg');
}
