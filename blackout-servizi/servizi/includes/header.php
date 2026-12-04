<?php
defined('BLACKOUT') || exit;

// URL assoluto della cartella corrente (solo per Open Graph: il resto usa percorsi relativi).
$scheme  = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https') ? 'https' : 'http';
$host    = preg_replace('/[^A-Za-z0-9.\-:\[\]]/', '', (string) ($_SERVER['HTTP_HOST'] ?? 'localhost'));
$dir     = rtrim(str_replace('\\', '/', dirname((string) ($_SERVER['SCRIPT_NAME'] ?? '/'))), '/');
$baseUrl = $scheme . '://' . $host . $dir . '/';

$title = 'Blackout — Marketing e sviluppo commerciale su misura';
$desc  = 'Sistemi di marketing su misura che trovano i clienti giusti, li contattano con il messaggio giusto e vi tengono presenti. Supervisione umana a ogni passaggio.';
$v = static fn (string $f) => @filemtime(dirname(__DIR__) . '/' . $f) ?: 1;
?><!doctype html>
<html lang="it">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= e($title) ?></title>
<meta name="description" content="<?= e($desc) ?>">
<meta name="theme-color" content="#12071A">
<link rel="canonical" href="<?= e($baseUrl) ?>">
<meta property="og:type" content="website">
<meta property="og:locale" content="it_IT">
<meta property="og:site_name" content="Blackout">
<meta property="og:title" content="<?= e($title) ?>">
<meta property="og:description" content="<?= e($desc) ?>">
<meta property="og:url" content="<?= e($baseUrl) ?>">
<meta property="og:image" content="<?= e($baseUrl) ?>assets/img/foto1.jpg">
<meta property="og:image:width" content="1600">
<meta property="og:image:height" content="900">
<meta name="twitter:card" content="summary_large_image">
<link rel="icon" href="assets/img/favicon.svg" type="image/svg+xml">
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=Inter+Tight:ital,wght@0,500;0,600;0,700;0,800&amp;family=Inter:wght@400;500;600&amp;family=Instrument+Serif:ital@1&amp;family=JetBrains+Mono:wght@500&amp;display=swap" rel="stylesheet">
<link rel="stylesheet" href="assets/css/style.css?v=<?= $v('assets/css/style.css') ?>">
<style>:root{--accent:<?= e($config['accent']) ?>}</style>
<script>(function(d){var c=' js';try{if(!(window.CSS&&CSS.supports&&CSS.supports('animation-timeline','view()')))c+=' no-sdt'}catch(e){c+=' no-sdt'}d.className+=c})(document.documentElement)</script>
<script src="assets/js/main.js?v=<?= $v('assets/js/main.js') ?>" defer></script>
</head>
<body>
<a class="skip" href="#main">Vai al contenuto</a>
<div class="page">

<!-- NAV -->
<header class="nav">
  <div class="nav__bar">
    <a href="#top" class="logo" aria-label="Blackout Agenti, home">
      <span class="logo__agent" aria-hidden="true"><span class="logo__eye"><span class="logo__pupil"></span></span><span class="logo__eye"><span class="logo__pupil"></span></span></span>
      <span class="logo__word">BLACKOUT <span class="logo__sub sf">agenti</span></span>
    </a>
    <nav class="nav__links" aria-label="Sezioni">
      <a href="#manifesto">Approccio</a>
      <a href="#sistema">Il sistema</a>
      <a href="#servizi">Servizi</a>
      <a href="#soluzioni">Soluzioni</a>
      <a href="#metodo">Metodo</a>
      <a href="#faq">FAQ</a>
    </nav>
    <a href="#contatti" class="lnk btn btn--nav">Parliamone <span class="arr" aria-hidden="true">→</span></a>
  </div>
</header>
