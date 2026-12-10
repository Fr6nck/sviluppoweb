<?php
defined('BLACKOUT') || exit;

// URL assoluto della cartella corrente (solo per Open Graph: il resto usa percorsi relativi).
$scheme  = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https') ? 'https' : 'http';
$host    = preg_replace('/[^A-Za-z0-9.\-:\[\]]/', '', (string) ($_SERVER['HTTP_HOST'] ?? 'localhost'));
$dir     = rtrim(str_replace('\\', '/', dirname((string) ($_SERVER['SCRIPT_NAME'] ?? '/'))), '/');
$baseUrl = $scheme . '://' . $host . $dir . '/';

$og  = $C['manifesto']['photo'];
$nav = $C['nav'];
$brand = trim(mb_convert_case($nav['logo_word'], MB_CASE_TITLE, 'UTF-8') . ' ' . mb_convert_case($nav['logo_sub'], MB_CASE_TITLE, 'UTF-8'));
$v = static fn (string $f) => @filemtime(dirname(__DIR__) . '/' . $f) ?: 1;
?><!doctype html>
<html lang="it">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= tx($C['seo']['title']) ?></title>
<meta name="description" content="<?= tx($C['seo']['description']) ?>">
<meta name="theme-color" content="#12071A">
<?php if ($isPreview): ?>
<meta name="robots" content="noindex, nofollow">
<?php else: ?>
<link rel="canonical" href="<?= e($baseUrl) ?>">
<?php endif; ?>
<meta property="og:type" content="website">
<meta property="og:locale" content="it_IT">
<meta property="og:site_name" content="<?= tx(mb_convert_case($nav['logo_word'], MB_CASE_TITLE, 'UTF-8')) ?>">
<meta property="og:title" content="<?= tx($C['seo']['title']) ?>">
<meta property="og:description" content="<?= tx($C['seo']['description']) ?>">
<meta property="og:url" content="<?= e($baseUrl) ?>">
<?php if ($og['src'] !== ''): ?>
<meta property="og:image" content="<?= e($baseUrl . $og['src']) ?>.jpg">
<meta property="og:image:width" content="<?= (int) $og['w'] ?>">
<meta property="og:image:height" content="<?= (int) $og['h'] ?>">
<?php endif; ?>
<meta name="twitter:card" content="summary_large_image">
<link rel="icon" href="assets/img/favicon.svg" type="image/svg+xml">
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=Inter+Tight:ital,wght@0,500;0,600;0,700;0,800&amp;family=Inter:wght@400;500;600&amp;family=Instrument+Serif:ital@1&amp;family=JetBrains+Mono:wght@500&amp;display=swap" rel="stylesheet">
<link rel="stylesheet" href="assets/css/style.css?v=<?= $v('assets/css/style.css') ?>">
<style>:root{--accent:<?= e($C['general']['accent']) ?>}</style>
<script>(function(d){var c=' js';try{if(!(window.CSS&&CSS.supports&&CSS.supports('animation-timeline','view()')))c+=' no-sdt'}catch(e){c+=' no-sdt'}d.className+=c})(document.documentElement)</script>
<script src="assets/js/main.js?v=<?= $v('assets/js/main.js') ?>" defer></script>
</head>
<body>
<a class="skip" href="#main">Vai al contenuto</a>
<div class="page">

<!-- NAV -->
<header class="nav">
  <div class="nav__bar">
    <a href="#top" class="logo" aria-label="<?= tx($brand) ?>, home">
      <span class="logo__agent" aria-hidden="true"><span class="logo__eye"><span class="logo__pupil"></span></span><span class="logo__eye"><span class="logo__pupil"></span></span></span>
      <span class="logo__word"><?= tx($nav['logo_word']) ?><?php if ($nav['logo_sub'] !== ''): ?> <span class="logo__sub sf"><?= tx($nav['logo_sub']) ?></span><?php endif; ?></span>
    </a>
    <nav class="nav__links" aria-label="Sezioni">
<?php foreach ($nav['links'] as $l): ?>
      <a href="<?= e($l['href']) ?>"><?= tx($l['label']) ?></a>
<?php endforeach; ?>
    </nav>
    <a href="#contatti" class="lnk btn btn--nav"><?= tx($nav['cta']) ?> <span class="arr" aria-hidden="true">→</span></a>
  </div>
</header>
