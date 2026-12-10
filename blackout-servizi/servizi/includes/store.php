<?php
/**
 * Archivio dei contenuti: lettura, validazione e salvataggio in storage/.
 *   storage/content.json   contenuti pubblicati
 *   storage/draft.json     bozza per l'anteprima del pannello admin
 *   storage/backups/       versioni precedenti (le ultime 30)
 */
defined('BLACKOUT') || exit;

require_once __DIR__ . '/defaults.php';
require_once __DIR__ . '/schema.php';

const CONTENT_FILE = STORAGE_DIR . '/content.json';
const DRAFT_FILE   = STORAGE_DIR . '/draft.json';
const BACKUP_DIR   = STORAGE_DIR . '/backups';
const UPLOAD_DIR   = __DIR__ . '/../assets/uploads';
const SITE_DIR     = __DIR__ . '/..';
const BACKUP_KEEP  = 30;

/** Testo pulito: niente caratteri di controllo, lunghezza limitata. */
function clean_text(mixed $v, int $max, bool $multiline): string
{
    if (!is_string($v) && !is_int($v) && !is_float($v)) {
        return '';
    }
    $v = str_replace(["\r\n", "\r"], "\n", (string) $v);
    $v = preg_replace($multiline ? '/[\x00-\x09\x0B-\x1F\x7F]+/u' : '/[\x00-\x1F\x7F]+/u', $multiline ? '' : ' ', $v) ?? '';
    return mb_substr(trim($v), 0, $max, 'UTF-8');
}

/** Collegamento sicuro: https, http, mailto, tel, ancora o percorso relativo. */
function clean_url(mixed $v): string
{
    $v = clean_text($v, 500, false);
    if ($v === '' || preg_match('~^(https?://|mailto:|tel:|#|/|\./|\?)~i', $v) || preg_match('/^\[.*\]$/', $v)) {
        return $v;
    }
    if (preg_match('~^[a-z][a-z0-9+.\-]*:~i', $v)) {
        return ''; // schema non ammesso (es. javascript:)
    }
    return preg_match('~^[\w.\-]+\.[a-z]{2,}(/.*)?$~i', $v) ? 'https://' . $v : $v;
}

/** Immagine: deve puntare a un file esistente in assets/img o assets/uploads. */
function clean_image(mixed $v, array $default): array
{
    $v = is_array($v) ? $v : [];
    $src = is_string($v['src'] ?? null) ? $v['src'] : '';
    if (!preg_match('~^assets/(img|uploads)/[A-Za-z0-9_\-]{1,80}$~', $src) || !is_file(SITE_DIR . '/' . $src . '.jpg')) {
        $src = $default['src'] ?? '';
        $v = $default;
    }
    $pos = is_string($v['pos'] ?? null) && preg_match('/^\d{1,3}(\.\d)?% \d{1,3}(\.\d)?%$/', $v['pos']) ? $v['pos'] : '50% 50%';
    return [
        'src' => $src,
        'w'   => max(1, min(10000, (int) ($v['w'] ?? 0))),
        'h'   => max(1, min(10000, (int) ($v['h'] ?? 0))),
        'alt' => clean_text($v['alt'] ?? '', 300, false),
        'pos' => $pos,
    ];
}

/** Valore vuoto per un campo (per le nuove voci di un elenco). */
function field_blank(array $f): mixed
{
    return match ($f['type']) {
        'number'  => $f['min'] ?? 0,
        'select'  => array_key_first($f['options']),
        'color'   => '#D08BE3',
        'image'   => ['src' => '', 'w' => 1, 'h' => 1, 'alt' => '', 'pos' => '50% 50%'],
        'strings', 'list' => [],
        default   => '',
    };
}

/**
 * Valida un gruppo di campi. Le chiavi mancanti prendono il valore predefinito,
 * così i contenuti salvati restano validi anche quando lo schema si arricchisce.
 */
function sanitize_fields(array $fields, mixed $in, array $defaults): array
{
    $in  = is_array($in) ? $in : [];
    $out = [];
    foreach ($fields as $f) {
        $k   = $f['k'];
        $def = $defaults[$k] ?? field_blank($f);
        if (!array_key_exists($k, $in)) {
            $out[$k] = $def;
            continue;
        }
        $v = $in[$k];
        switch ($f['type']) {
            case 'text':
                $out[$k] = clean_text($v, 400, false);
                break;
            case 'textarea':
            case 'rich':
                $out[$k] = clean_text($v, 5000, true);
                break;
            case 'url':
                $out[$k] = clean_url($v);
                break;
            case 'color':
                $out[$k] = is_string($v) && preg_match('/^#[0-9a-fA-F]{6}$/', $v) ? strtoupper($v) : (is_string($def) ? $def : '#D08BE3');
                break;
            case 'number':
                $n = is_numeric($v) ? (float) $v : (float) $def;
                $n = max((float) ($f['min'] ?? 0), min((float) ($f['max'] ?? 1e9), $n));
                $out[$k] = floor($n) == $n ? (int) $n : round($n, 2);
                break;
            case 'select':
                $out[$k] = is_string($v) && isset($f['options'][$v]) ? $v : (isset($f['options'][$def]) ? $def : array_key_first($f['options']));
                break;
            case 'image':
                $out[$k] = clean_image($v, is_array($def) ? $def : []);
                break;
            case 'strings':
                $list = [];
                foreach (is_array($v) ? array_slice(array_values($v), 0, 40) : [] as $s) {
                    $s = clean_text($s, 300, false);
                    if ($s !== '') {
                        $list[] = $s;
                    }
                }
                $out[$k] = $list;
                break;
            case 'list':
                $items = is_array($v) ? array_slice(array_values($v), 0, 40) : [];
                $defItems = is_array($def) ? array_values($def) : [];
                if (!empty($f['fixed'])) {
                    $items = array_slice(array_pad($items, count($defItems), null), 0, count($defItems));
                }
                $list = [];
                foreach ($items as $i => $item) {
                    $list[] = sanitize_fields($f['fields'], $item, !empty($f['fixed']) ? ($defItems[$i] ?? []) : []);
                }
                if (count($list) < (int) ($f['min'] ?? 0)) {
                    $list = $defItems;
                }
                $out[$k] = $list;
                break;
        }
    }
    return $out;
}

/** Valida l'intero contenuto rispetto allo schema. */
function content_sanitize(mixed $data, array $config): array
{
    $data = is_array($data) ? $data : [];
    $defaults = content_defaults($config);
    $out = [];
    foreach (content_schema() as $section) {
        $out[$section['key']] = sanitize_fields($section['fields'], $data[$section['key']] ?? [], $defaults[$section['key']] ?? []);
    }
    return $out;
}

function read_json(string $file): ?array
{
    if (!is_file($file)) {
        return null;
    }
    $d = json_decode((string) @file_get_contents($file), true);
    return is_array($d) ? $d : null;
}

/** Scrittura atomica (file temporaneo + rename). */
function write_json(string $file, array $data): bool
{
    $dir = dirname($file);
    if (!is_dir($dir) && !@mkdir($dir, 0750, true)) {
        return false;
    }
    $tmp = $file . '.' . bin2hex(random_bytes(4)) . '.tmp';
    $json = json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT);
    if ($json === false || @file_put_contents($tmp, $json, LOCK_EX) === false) {
        @unlink($tmp);
        return false;
    }
    if (!@rename($tmp, $file)) {
        @unlink($tmp);
        return false;
    }
    return true;
}

/** Contenuti da mostrare: pubblicati, oppure la bozza se richiesta ed esiste. */
function content_load(array $config, bool $draft = false): array
{
    $stored = $draft ? (read_json(DRAFT_FILE) ?? read_json(CONTENT_FILE)) : read_json(CONTENT_FILE);
    return content_sanitize($stored['content'] ?? [], $config);
}

/** Pubblica i contenuti, conservando la versione precedente tra i backup. */
function content_save(array $content, array $config, string $user): bool
{
    $content = content_sanitize($content, $config);
    if (is_file(CONTENT_FILE)) {
        if (!is_dir(BACKUP_DIR)) {
            @mkdir(BACKUP_DIR, 0750, true);
        }
        @copy(CONTENT_FILE, BACKUP_DIR . '/content-' . date('Ymd-His') . '-' . bin2hex(random_bytes(2)) . '.json');
        $old = glob(BACKUP_DIR . '/content-*.json') ?: [];
        rsort($old);
        foreach (array_slice($old, BACKUP_KEEP) as $f) {
            @unlink($f);
        }
    }
    $ok = write_json(CONTENT_FILE, ['saved_at' => date('c'), 'saved_by' => $user, 'content' => $content]);
    if ($ok) {
        @unlink(DRAFT_FILE);
    }
    return $ok;
}

/** Elenco delle versioni salvate (dalla più recente). */
function content_versions(): array
{
    $out = [];
    $cur = read_json(CONTENT_FILE);
    if ($cur) {
        $out[] = ['id' => 'current', 'at' => $cur['saved_at'] ?? '', 'by' => $cur['saved_by'] ?? '', 'current' => true];
    }
    $files = glob(BACKUP_DIR . '/content-*.json') ?: [];
    rsort($files);
    foreach ($files as $f) {
        $d = read_json($f);
        $out[] = ['id' => basename($f, '.json'), 'at' => $d['saved_at'] ?? date('c', (int) filemtime($f)), 'by' => $d['saved_by'] ?? '', 'current' => false];
    }
    $out[] = ['id' => 'original', 'at' => '', 'by' => '', 'current' => !$cur, 'original' => true];
    return $out;
}

/** Contenuto di una versione ('original' = testi del design). */
function content_version(string $id, array $config): ?array
{
    if ($id === 'original') {
        return content_sanitize([], $config);
    }
    if ($id === 'current') {
        return content_load($config);
    }
    if (!preg_match('/^content-\d{8}-\d{6}-[a-f0-9]{4}$/', $id)) {
        return null;
    }
    $d = read_json(BACKUP_DIR . '/' . $id . '.json');
    return $d ? content_sanitize($d['content'] ?? [], $config) : null;
}

/** Tutti i percorsi immagine usati in un contenuto. */
function content_image_srcs(array $content): array
{
    $found = [];
    array_walk_recursive($content, static function ($v, $k) use (&$found) {
        if ($k === 'src' && is_string($v) && $v !== '') {
            $found[$v] = true;
        }
    });
    return array_keys($found);
}

/** Libreria immagini: foto originali + caricate. */
function media_list(array $content): array
{
    $used = array_flip(content_image_srcs($content));
    $out = [];
    foreach (['uploads' => true, 'img' => false] as $dir => $deletable) {
        $files = glob(SITE_DIR . '/assets/' . $dir . '/*.jpg') ?: [];
        usort($files, static fn ($a, $b) => filemtime($b) <=> filemtime($a));
        foreach ($files as $f) {
            $src = 'assets/' . $dir . '/' . basename($f, '.jpg');
            $size = @getimagesize($f);
            $out[] = [
                'src' => $src, 'w' => (int) ($size[0] ?? 1), 'h' => (int) ($size[1] ?? 1),
                'kb' => (int) round(filesize($f) / 1024), 'used' => isset($used[$src]), 'deletable' => $deletable,
                'v' => (int) filemtime($f),
            ];
        }
    }
    return $out;
}
