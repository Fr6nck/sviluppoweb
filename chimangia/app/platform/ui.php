<?php
/**
 * Piattaforma ChiMangia — impaginazione e componenti dell'interfaccia.
 * Stesso linguaggio della home: Instrument Serif per i titoli, Inter per i testi,
 * pannelli arrotondati, blu notte, crema e zafferano.
 */
declare(strict_types=1);

defined('CM_ROOT') || exit;

/* =====================================================================
 * Icone (tratto 1.8, 24 × 24)
 * ===================================================================== */

function icon(string $name, int $size = 20): string
{
    static $lib = [
        'home' => '<path d="M3 11.5 12 4l9 7.5"/><path d="M5 10v10h14V10"/>',
        'calendar' => '<rect x="3" y="5" width="18" height="16" rx="2"/><path d="M16 3v4M8 3v4M3 10h18"/>',
        'users' => '<circle cx="9" cy="8" r="3.5"/><path d="M2.5 20c.6-3.4 3.2-5.5 6.5-5.5s5.9 2.1 6.5 5.5"/><path d="M16 4.6a3.5 3.5 0 0 1 0 6.8M18.5 14.8c1.7.8 2.7 2.5 3 5.2"/>',
        'user' => '<circle cx="12" cy="8" r="4"/><path d="M4 21c.8-4 4-6.5 8-6.5s7.2 2.5 8 6.5"/>',
        'user-plus' => '<circle cx="10" cy="8" r="4"/><path d="M2 21c.8-4 4-6.5 8-6.5 1.6 0 3 .4 4.300 1"/><path d="M19 13v6M16 16h6"/>',
        'building' => '<path d="M3 21h18"/><path d="M5 21V7l7-4 7 4v14"/><path d="M9 21v-6h6v6"/>',
        'bed' => '<path d="M3 18V6M3 14h18v4M21 18v-5a3 3 0 0 0-3-3h-7v4"/><circle cx="7" cy="10.5" r="1.8"/>',
        'utensils' => '<path d="M7 3v8M4.500 3v5a2.500 2.500 0 0 0 5 0V3M7 11v10"/><path d="M17 3c-2 1.500-3 4-3 7h3v11"/>',
        'pot' => '<path d="M4 11h16v5a4 4 0 0 1-4 4H8a4 4 0 0 1-4-4z"/><path d="M2 11h20M9 7c0-1.500 1-2 1-3.500M14 7c0-1.500 1-2 1-3.500"/>',
        'inbox' => '<path d="M3 13l3-8h12l3 8v6H3z"/><path d="M3 13h5l1.500 3h5L16 13h5"/>',
        'printer' => '<path d="M7 9V4h10v5"/><rect x="4" y="9" width="16" height="8" rx="2"/><path d="M7 14h10v6H7z"/>',
        'chart' => '<path d="M4 20V4M4 20h16"/><path d="M8 16v-5M12 16V8M16 16v-3"/>',
        'settings' => '<path d="M4 6h10M18 6h2M4 12h4M12 12h8M4 18h12"/><circle cx="16" cy="6" r="2"/><circle cx="10" cy="12" r="2"/><circle cx="18" cy="18" r="2"/>',
        'key' => '<circle cx="8" cy="15" r="4"/><path d="M11 12l9-9M17 6l3 3M14 9l2 2"/>',
        'shield' => '<path d="M12 3l8 3v6c0 4.500-3.200 7.800-8 9-4.800-1.200-8-4.500-8-9V6z"/>',
        'card' => '<rect x="3" y="5" width="18" height="14" rx="2"/><path d="M3 10h18M7 15h4"/>',
        'bell' => '<path d="M6 16v-5a6 6 0 0 1 12 0v5l2 2H4z"/><path d="M10 21h4"/>',
        'check' => '<path d="M5 12.500l4.500 4.500L19 7.500"/>',
        'x' => '<path d="M6 6l12 12M18 6L6 18"/>',
        'plus' => '<path d="M12 5v14M5 12h14"/>',
        'arrow' => '<path d="M5 12h14M13 6l6 6-6 6"/>',
        'back' => '<path d="M19 12H5M11 6l-6 6 6 6"/>',
        'chev-left' => '<path d="M15 5l-7 7 7 7"/>',
        'chev-right' => '<path d="M9 5l7 7-7 7"/>',
        'clock' => '<circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/>',
        'phone' => '<path d="M5 4h4l2 5-2.500 1.500a11 11 0 0 0 5 5L15 13l5 2v4a1 1 0 0 1-1 1A16 16 0 0 1 4 5a1 1 0 0 1 1-1z"/>',
        'message' => '<path d="M4 20l1.500-4A8 8 0 1 1 9 19.500z"/>',
        'camera' => '<path d="M4 8h3l2-3h6l2 3h3v11H4z"/><circle cx="12" cy="13" r="3.500"/>',
        'copy' => '<rect x="8" y="8" width="12" height="12" rx="2"/><path d="M16 8V6a2 2 0 0 0-2-2H6a2 2 0 0 0-2 2v8a2 2 0 0 0 2 2h2"/>',
        'edit' => '<path d="M4 20h4L19 9l-4-4L4 16z"/><path d="M13.500 6.500l4 4"/>',
        'trash' => '<path d="M4 7h16M9 7V4h6v3M6 7l1 13h10l1-13M10 11v6M14 11v6"/>',
        'search' => '<circle cx="11" cy="11" r="6.500"/><path d="M16 16l4.500 4.500"/>',
        'logout' => '<path d="M10 4H5v16h5M14 8l4 4-4 4M18 12H9"/>',
        'refresh' => '<path d="M20 11a8 8 0 0 0-14.500-4M4 4v4h4M4 13a8 8 0 0 0 14.500 4M20 20v-4h-4"/>',
        'alert' => '<path d="M12 4l9 16H3z"/><path d="M12 10v4M12 17h.01"/>',
        'info' => '<circle cx="12" cy="12" r="9"/><path d="M12 11v6M12 7.500h.01"/>',
        'database' => '<ellipse cx="12" cy="6" rx="7" ry="3"/><path d="M5 6v6c0 1.700 3.100 3 7 3s7-1.300 7-3V6M5 12v6c0 1.700 3.100 3 7 3s7-1.300 7-3v-6"/>',
        'wrench' => '<path d="M15 6a4 4 0 0 0 4.500 5.500L11 20a2.100 2.100 0 0 1-3-3l8.500-8.500A4 4 0 0 1 15 6z"/>',
        'toggle' => '<rect x="2" y="7" width="20" height="10" rx="5"/><circle cx="16" cy="12" r="3"/>',
        'external' => '<path d="M14 5h5v5M19 5l-8 8M11 6H5v13h13v-6"/>',
        'sun' => '<circle cx="12" cy="12" r="4"/><path d="M12 2v2M12 20v2M2 12h2M20 12h2M5 5l1.500 1.500M17.500 17.500L19 19M5 19l1.500-1.500M17.500 6.500L19 5"/>',
        'moon' => '<path d="M20 14.500A8 8 0 0 1 9.500 4 8 8 0 1 0 20 14.500z"/>',
        'menu' => '<path d="M4 7h16M4 12h16M4 17h16"/>',
        'link' => '<path d="M10 14a4 4 0 0 0 5.700 0l3-3a4 4 0 0 0-5.700-5.700l-1 1M14 10a4 4 0 0 0-5.700 0l-3 3a4 4 0 0 0 5.700 5.700l1-1"/>',
        'history' => '<path d="M4 12a8 8 0 1 0 2.500-5.800M4 5v4h4"/><path d="M12 8v4l3 2"/>',
        'download' => '<path d="M12 4v11M7 11l5 5 5-5M5 20h14"/>',
        'upload' => '<path d="M12 16V5M7 9l5-5 5 5M5 20h14"/>',
        'eye' => '<path d="M2 12s3.500-7 10-7 10 7 10 7-3.500 7-10 7S2 12 2 12z"/><circle cx="12" cy="12" r="3"/>',
        'globe' => '<circle cx="12" cy="12" r="9"/><path d="M3 12h18M12 3c2.500 2.700 3.800 5.700 3.800 9s-1.300 6.300-3.800 9c-2.500-2.700-3.800-5.700-3.800-9S9.500 5.700 12 3z"/>',
        'list' => '<path d="M9 6h11M9 12h11M9 18h11M4.500 6h.01M4.500 12h.01M4.500 18h.01"/>',
    ];
    $d = $lib[$name] ?? $lib['info'];
    return '<svg class="ic" aria-hidden="true" focusable="false" width="' . $size . '" height="' . $size . '" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">' . $d . '</svg>';
}

/** Simbolo ChiMangia; $light: versione chiara per i fondi blu. */
function pf_logo(int $width = 30, bool $light = false): string
{
    $svg = logo_svg($width);
    return $light ? str_replace(['stroke="#13294B"', 'stroke="#FBF7EF"'], ['stroke="#FFFFFF"', 'stroke="#13294B"'], $svg) : $svg;
}

/** Titolo: il testo tra *asterischi* diventa corsivo, come nella home. */
function ui_title(string $s): string
{
    return preg_replace('/\*([^*<>]+)\*/u', '<em>$1</em>', e($s)) ?? e($s);
}

/* =====================================================================
 * Pagina: intestazione HTML
 * ===================================================================== */

function ui_head(string $title, string $bodyClass, array $o = []): void
{
    $p = pf_prefix();
    $v = CM_VERSION;
    echo '<!doctype html><html lang="it"><head><meta charset="utf-8">'
        . '<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">'
        . '<meta name="theme-color" content="#FFFFFF">'
        . '<meta name="apple-mobile-web-app-capable" content="yes"><meta name="mobile-web-app-capable" content="yes">'
        . '<meta name="apple-mobile-web-app-title" content="' . e((string) ($o['app_title'] ?? 'ChiMangia')) . '">'
        . (empty($o['indexable']) ? '<meta name="robots" content="noindex, nofollow">' : '<meta name="description" content="' . e((string) ($o['description'] ?? '')) . '">')
        . '<title>' . e($title) . ' · ' . e((string) ($o['site'] ?? 'ChiMangia')) . '</title>'
        . '<link rel="icon" href="' . $p . 'assets/img/favicon.svg" type="image/svg+xml">'
        . '<link rel="apple-touch-icon" href="' . $p . 'assets/img/apple-touch-icon.png">'
        . (!empty($o['manifest']) ? '<link rel="manifest" href="' . e((string) $o['manifest']) . '">' : '')
        . '<link rel="preload" href="' . $p . 'assets/fonts/instrument-serif-latin-400-normal.woff2" as="font" type="font/woff2" crossorigin>'
        . '<link rel="stylesheet" href="' . $p . 'assets/css/app.css?v=' . $v . '">'
        . '<script src="' . $p . 'assets/js/vt.js?v=' . $v . '"></script>'
        . (!empty($o['css']) ? '<link rel="stylesheet" href="' . e((string) $o['css']) . '?v=' . $v . '">' : '')
        . '<script src="' . $p . 'assets/js/app.js?v=' . $v . '" defer></script>'
        . (!empty($o['js']) ? '<script src="' . e((string) $o['js']) . '?v=' . $v . '" defer></script>' : '')
        . '</head><body class="pf ' . e($bodyClass) . '">'
        . '<a class="skip" href="#contenuto">Vai al contenuto</a>';
}

/** Iniziali in un cerchio colorato: il colore dipende dal nome, sempre lo stesso per la stessa persona. */
function ui_avatar(string $name, string $class = ''): string
{
    $parts = preg_split('/\s+/u', trim($name)) ?: [];
    $ini = mb_strtoupper(mb_substr((string) ($parts[0] ?? ''), 0, 1) . (count($parts) > 1 ? mb_substr((string) end($parts), 0, 1) : ''));
    return '<span class="avatar avatar-' . (crc32(mb_strtolower(trim($name))) % 4) . ($class !== '' ? ' ' . e($class) : '') . '" aria-hidden="true">' . e($ini !== '' ? $ini : '?') . '</span>';
}

/* =====================================================================
 * Pannelli: menu laterale su computer; barra in basso e foglio «Altro» su telefono
 * ===================================================================== */

/**
 * Voci del menu del locale secondo permessi e funzioni attive.
 * @return list<array{0:string,1:string,2:string,3:int,4:string}> [file, etichetta, icona, contatore, gruppo]
 */
function staff_nav(array $me): array
{
    $v = $me['venue'];
    $vid = (int) $v['id'];
    $items = [];
    $add = static function (bool $ok, string $href, string $label, string $icon, string $group, int $count = 0) use (&$items): void {
        if ($ok) {
            $items[] = [$href, $label, $icon, $count, $group];
        }
    };
    // Quattro gruppi, nell'ordine in cui servono durante la giornata.
    $add(staff_sees_today($me), 'index.php', 'Oggi', 'sun', 'Giornata');
    $add(can('presenti', $me), 'cucina.php', 'Cucina', 'pot', 'Giornata');
    $add(can('menu', $me), 'menu.php', 'Menù e pasti', 'utensils', 'Giornata');
    $add(can('richieste', $me), 'richieste.php', 'Richieste', 'inbox', 'Giornata', requests_pending_count($vid));
    $add(can('conferma', $me), 'registrazioni.php', 'Registrazioni', 'user-plus', 'Persone', guests_pending_count($vid));
    $add(can('conferma', $me), 'ospiti.php', 'Ospiti', 'users', 'Persone');
    $add(can('societa', $me) && feature('societa', $v), 'societa.php', 'Società', 'building', 'Persone');
    $add(can('camere', $me) && feature('hotel', $v), 'camere.php', 'Camere', 'bed', 'Persone');
    $add(can('prezzi', $me) && feature('riepilogo', $v), 'riepilogo.php', 'Riepilogo mensile', 'chart', 'Conti');
    $add(can('stampe', $me), 'stampe.php', 'Prospetti e stampe', 'printer', 'Conti');
    $add(can('impostazioni', $me), 'impostazioni.php', 'Impostazioni', 'settings', 'Il locale');
    $add(can('staff', $me), 'staff.php', 'Staff e permessi', 'key', 'Il locale');
    $add(can('staff', $me), 'registro.php', 'Registro attività', 'history', 'Il locale');
    $add((int) $me['is_owner'] === 1 || $me['role'] === 'admin', 'abbonamento.php', 'Abbonamento', 'card', 'Il locale');
    $add(true, 'profilo.php', 'Il mio profilo', 'user', 'Il locale');
    return $items;
}

/** Il cruscotto «Oggi» serve a chi gestisce ospiti, richieste o menù: chi vede solo la cucina parte da lì. */
function staff_sees_today(array $me): bool
{
    return can('conferma', $me) || can('richieste', $me) || can('menu', $me) || can('impostazioni', $me) || !can('presenti', $me);
}

/** Pagina da cui parte chi entra nel pannello del locale. */
function staff_home(array $me): string
{
    return staff_sees_today($me) ? 'index.php' : 'cucina.php';
}

/**
 * Navigazione unica della console del fornitore: clienti, sito e sistema in un solo menu,
 * sia dalle pagine in admin/ sia da quelle in superadmin/. Ogni ruolo vede solo ciò che può aprire.
 * $area: 'admin' oppure 'super' (decide come scrivere i collegamenti verso l'altra cartella).
 */
function console_nav(array $u, string $area): array
{
    $A = $area === 'admin' ? '' : '../admin/';
    $S = $area === 'super' ? '' : '../superadmin/';
    $prov = is_provider($u);
    $adm = is_admin($u);
    if (!function_exists('leads_count_new') && is_file(CM_APP . '/leads.php')) {
        require_once CM_APP . '/leads.php';
    }
    $leads = function_exists('leads_count_new') ? leads_count_new() : 0;
    $n = [];
    if ($prov) {
        $n[] = [$S . 'index.php', 'Clienti', 'building', 0, 'Piattaforma'];
        $n[] = [$S . 'funzioni.php', 'Funzioni e permessi', 'toggle', 0, 'Piattaforma'];
        $n[] = [$S . 'comunicazioni.php', 'Comunicazioni', 'message', 0, 'Piattaforma'];
    }
    $n[] = [$A . 'index.php', 'Cruscotto del sito', 'home', 0, 'Sito'];
    $n[] = [$A . 'richieste.php', 'Richieste dal sito', 'inbox', $leads, 'Sito'];
    foreach ([
        ['sezione.php?s=header', 'Intestazione', 'menu'], ['sezione.php?s=hero', 'Apertura', 'sun'], ['sezione.php?s=problema', 'Il problema', 'alert'],
        ['sezione.php?s=come_funziona', 'Come funziona', 'info'], ['sezione.php?s=giornata', 'Una giornata', 'clock'], ['sezione.php?s=funzioni', 'Funzioni', 'toggle'],
        ['sezione.php?s=per_chi', 'Per chi è', 'utensils'], ['prezzi.php', 'Prezzi', 'card'], ['faq.php', 'Domande frequenti', 'message'],
        ['sezione.php?s=contatti', 'Sezione contatti', 'phone'], ['azienda.php', 'Dati aziendali', 'building'], ['seo.php', 'SEO', 'search'],
        ['legali.php?p=privacy', 'Privacy', 'eye'], ['legali.php?p=cookie', 'Cookie', 'list'],
    ] as [$href, $label, $ic]) {
        $n[] = [$A . $href, $label, $ic, 0, '+Contenuti del sito'];      // gruppo richiudibile: quattordici voci in una
    }
    $n[] = [$A . 'media.php', 'Immagini', 'camera', 0, ''];
    $n[] = [$A . 'storico.php', 'Storico e ripristino', 'refresh', 0, ''];
    if ($prov) {
        $n[] = [$S . 'sistema.php', 'Sistema', 'wrench', 0, 'Sistema'];
        $n[] = [$S . 'backup.php', 'Backup', 'database', 0, 'Sistema'];
        $n[] = [$S . 'registro.php', 'Registro', 'history', 0, 'Sistema'];
    } elseif ($adm) {
        $n[] = [$A . 'backup.php', 'Backup dei contenuti', 'database', 0, 'Sistema'];
        $n[] = [$A . 'registro.php', 'Registro', 'history', 0, 'Sistema'];
    }
    if ($adm) {
        $n[] = [$A . 'impostazioni.php', 'Email e impostazioni', 'settings', 0, 'Sistema'];
        $n[] = [$A . 'utenti.php', 'Utenti', 'users', 0, 'Sistema'];
    }
    $n[] = [$A . 'profilo.php', 'Il mio profilo', 'user', 0, 'Account'];
    return $n;
}

/** Opzioni comuni della struttura per tutte le pagine della console (admin/ e superadmin/). */
function console_shell(array $u, string $area): array
{
    $A = $area === 'admin' ? '' : '../admin/';
    $S = $area === 'super' ? '' : '../superadmin/';
    $prov = is_provider($u);
    $nav = console_nav($u, $area);
    $leads = 0;
    foreach ($nav as $it) {
        $leads = $it[0] === $A . 'richieste.php' ? (int) $it[3] : $leads;
    }
    $banners = '';
    if ($prov && pf_maintenance()['on']) {
        $banners .= '<div class="banner banner-zaff">' . icon('wrench') . '<span>La piattaforma è in manutenzione: locali e ospiti vedono un avviso.</span><a class="btn btn-small btn-dark" href="' . $S . 'sistema.php#manutenzione">Gestisci</a></div>';
    }
    if (setting('maintenance', false)) {
        $banners .= '<div class="banner banner-zaff">' . icon('wrench') . '<span>Il sito pubblico è in manutenzione: i visitatori vedono la pagina d\'attesa.</span>'
            . (is_admin($u) ? '<a class="btn btn-small btn-dark" href="' . ($prov ? $S . 'sistema.php#manutenzione' : $A . 'impostazioni.php') . '">Gestisci</a>' : '') . '</div>';
    }
    return [
        'class' => 'pf-staff pf-console ' . ($area === 'super' ? 'pf-super' : 'pf-admin'), 'site' => 'Console ChiMangia', 'nav' => $nav,
        'tabs' => ui_tabs_pick($nav, [$S . 'index.php', $A . 'index.php', $A . 'richieste.php', $S . 'sistema.php', $A . 'media.php', $A . 'prezzi.php', $A . 'profilo.php']),
        'brand_sub' => 'Console', 'brand_note' => $prov ? 'Clienti, sito e sistema' : 'Sito web',
        'home' => $prov ? $S . 'index.php' : $A . 'index.php',
        'who' => (string) ($u['name'] ?? ''), 'role' => CM_ROLES[$u['role'] ?? 'editor'] ?? '',
        'banners' => $banners, 'bell' => $leads > 0 ? [$A . 'richieste.php', $leads] : null,
        'logout' => $A . 'logout.php', 'app_title' => 'ChiMangia',
    ];
}

/** Nome corto per la barra in basso. */
function ui_tab_label(string $label): string
{
    return [
        'Menù e pasti' => 'Menù', 'Prospetti e stampe' => 'Stampe', 'Il mio profilo' => 'Profilo', 'Riepilogo mensile' => 'Riepilogo',
        'Funzioni e permessi' => 'Funzioni', 'Registrazioni' => 'Nuovi', 'Cruscotto del sito' => 'Sito', 'Richieste dal sito' => 'Richieste',
        'Staff e permessi' => 'Staff', 'Email e impostazioni' => 'Impostazioni',
    ][$label] ?? $label;
}

/** Le voci della barra in basso: le prime quattro disponibili, nell'ordine di uso quotidiano. */
function ui_tabs_pick(array $nav, array $priority): array
{
    $byHref = [];
    foreach ($nav as $it) {
        $byHref[$it[0]] = $it;
    }
    $tabs = [];
    foreach ($priority as $href) {
        if (isset($byHref[$href]) && count($tabs) < 4) {
            $tabs[] = $byHref[$href];
        }
    }
    return $tabs;
}

/**
 * Raccoglie le voci consecutive dello stesso gruppo: [[titolo, richiudibile, voci], ...].
 * Un gruppo scritto «+Nome» si apre e si chiude (resta aperto quando contiene la pagina corrente).
 */
function ui_nav_groups(array $items): array
{
    $out = [];
    $last = null;
    foreach ($items as $it) {
        $g = (string) $it[4];
        if ($g !== $last) {
            $out[] = [ltrim($g, '+'), str_starts_with($g, '+'), []];
            $last = $g;
        }
        $out[count($out) - 1][2][] = $it;
    }
    return $out;
}

function ui_nav_html(array $items, string $active): string
{
    $html = '';
    foreach (ui_nav_groups($items) as [$title, $fold, $list]) {
        $links = '';
        $inside = false;
        $sum = 0;
        foreach ($list as [$href, $label, $ic, $count]) {
            $inside = $inside || $href === $active;
            $sum += (int) $count;
            $links .= '<li><a href="' . e($href) . '"' . ($href === $active ? ' aria-current="page"' : '') . '>' . icon($ic) . '<span>' . e($label) . '</span>'
                . ($count > 0 ? '<span class="count" aria-label="' . $count . ' da gestire">' . $count . '</span>' : '') . '</a></li>';
        }
        if ($fold) {
            $html .= '<details class="side-fold"' . ($inside ? ' open' : '') . '><summary>' . icon('edit') . '<span>' . e($title) . '</span>'
                . ($sum > 0 ? '<span class="count">' . $sum . '</span>' : '') . icon('chev-right', 16) . '</summary><ul>' . $links . '</ul></details>';
        } else {
            $html .= ($title !== '' ? '<p class="side-group">' . e($title) . '</p>' : '') . '<ul>' . $links . '</ul>';
        }
    }
    return $html;
}

/** Elenco a righe (foglio «Altro»): icona, nome, contatore, freccia. */
function ui_rows_nav_html(array $items, string $active): string
{
    $html = '';
    foreach (ui_nav_groups($items) as [$title, $fold, $list]) {
        $links = '';
        $inside = false;
        foreach ($list as [$href, $label, $ic, $count]) {
            $inside = $inside || $href === $active;
            $links .= '<li><a class="row-link" href="' . e($href) . '"' . ($href === $active ? ' aria-current="page"' : '') . '><span class="row-ico">' . icon($ic) . '</span>'
                . '<span class="row-text">' . e($label) . '</span>' . ($count > 0 ? '<span class="count">' . $count . '</span>' : '') . icon('chev-right', 18) . '</a></li>';
        }
        if ($fold) {
            $html .= '<details class="rows-fold"' . ($inside ? ' open' : '') . '><summary class="row-link"><span class="row-ico">' . icon('edit') . '</span><span class="row-text">' . e($title)
                . '</span><span class="small muted">' . count($list) . ' voci</span>' . icon('chev-right', 18) . '</summary><ul class="rows">' . $links . '</ul></details>';
        } else {
            $html .= ($title !== '' ? '<p class="rows-group">' . e($title) . '</p>' : '') . '<ul class="rows">' . $links . '</ul>';
        }
    }
    return $html;
}

/**
 * Apre una pagina del pannello del locale. $o: eyebrow, lead, actions (HTML), back (href), back_label, narrow (bool).
 * Il titolo accetta il corsivo tra *asterischi*.
 */
function ui_staff_start(string $title, string $active = '', array $o = []): void
{
    $me = staff_current();
    $v = $me['venue'];
    $banners = '';
    if ($me['impersonated']) {
        $banners .= '<div class="banner banner-zaff">' . icon('eye') . '<span>Stai vedendo il pannello di <strong>' . e($v['name']) . '</strong> come fornitore.</span>'
            . '<form method="post" action="logout.php">' . csrf_field() . '<button class="btn btn-small btn-dark" type="submit">Esci dal locale</button></form></div>';
    }
    $days = venue_trial_days($v);
    if ($days !== null && pf_script() !== 'abbonamento.php') {
        $banners .= '<div class="banner">' . icon('clock') . '<span>' . ($days > 0
            ? 'Prova gratuita: ' . ($days === 1 ? 'manca 1 giorno' : 'mancano ' . $days . ' giorni') . '.'
            : 'La prova gratuita è terminata.') . '</span><a class="btn btn-small btn-line" href="abbonamento.php">Attiva il piano</a></div>';
    }
    $boss = (int) $me['is_owner'] === 1 || $me['role'] === 'admin';
    $paid = venue_paid_days($v);
    if ($boss && $paid !== null && $paid <= 10 && pf_script() !== 'abbonamento.php') {
        $banners .= '<div class="banner' . ($paid < 0 ? ' banner-zaff' : '') . '">' . icon('clock') . '<span>' . ($paid >= 0
            ? 'Il piano scade ' . ($paid === 0 ? 'oggi' : ($paid === 1 ? 'domani' : 'il ' . data_it((string) $v['paid_until'], false))) . '.'
            : 'Il piano è scaduto il ' . data_it((string) $v['paid_until'], false) . ': il servizio si sospende il ' . data_it(day_add((string) $v['paid_until'], venue_grace_days()), false) . '.')
            . '</span><a class="btn btn-small btn-line" href="abbonamento.php">Rinnova</a></div>';
    }
    if ($boss && pf_script() === 'index.php' && $v['status'] === 'attivo') {
        $limit = (int) (pf_plans()[$v['plan']][1] ?? 0);
        $used = $limit > 0 ? venue_usage((int) $v['id']) : 0;
        if ($limit > 0 && $used > $limit) {
            $banners .= '<div class="banner">' . icon('users') . '<span>Questo mese hai ' . $used . ' clienti: il tuo piano ne comprende ' . $limit . '.</span><a class="btn btn-small btn-line" href="abbonamento.php">Cambia piano</a></div>';
        }
    }
    if ($v['email_verified_at'] === null && (int) $me['is_owner'] === 1 && !$me['impersonated']) {
        $banners .= '<div class="banner">' . icon('info') . '<span>Conferma la tua email: ti abbiamo scritto a <strong>' . e($me['email']) . '</strong>.</span>'
            . '<form method="post" action="profilo.php">' . csrf_field() . '<input type="hidden" name="azione" value="verifica"><button class="btn btn-small btn-line" type="submit">Invia di nuovo</button></form></div>';
    }
    $notice = setting('pf_announcement', []);
    if (!empty($notice['text']) && (empty($notice['until']) || $notice['until'] >= today())) {
        $banners .= '<div class="banner">' . icon('bell') . '<span>' . e((string) $notice['text']) . '</span></div>';
    }
    $nav = staff_nav($me);
    // Campanella: quello che aspetta lo staff (prima le richieste, poi le registrazioni).
    $waiting = 0;
    $bellHref = '';
    foreach ($nav as [$href, , , $count]) {
        if (in_array($href, ['richieste.php', 'registrazioni.php'], true) && $count > 0) {
            $waiting += $count;
            $bellHref = $bellHref !== '' ? $bellHref : $href;
        }
    }
    // Barra in basso: le quattro sezioni di ogni giorno. «Oggi» elenca registrazioni e richieste in attesa,
    // quindi il loro numero compare lì (e non nascosto dentro «Altro»).
    $tabs = ui_tabs_pick($nav, ['index.php', 'cucina.php', 'menu.php', 'ospiti.php', 'richieste.php', 'registrazioni.php', 'stampe.php', 'profilo.php']);
    $tabHrefs = array_column($tabs, 0);
    if (in_array('index.php', $tabHrefs, true)) {
        foreach ($nav as $k => $it) {
            if (in_array($it[0], ['richieste.php', 'registrazioni.php'], true) && !in_array($it[0], $tabHrefs, true)) {
                $nav[$k][5] = true;       // già contato sulla scheda «Oggi»
            }
        }
        foreach ($tabs as $k => $tb) {
            $tabs[$k][3] = $tb[0] === 'index.php' ? $waiting : $tb[3];
        }
    }
    ui_shell([
        'class' => 'pf-staff', 'title' => $title, 'site' => $v['name'], 'active' => $active, 'nav' => $nav, 'home' => staff_home($me),
        'tabs' => $tabs,
        'brand_sub' => $v['name'], 'brand_note' => feature('hotel', $v) ? 'Ospiti, camere e pasti' : 'Ospiti e pasti',
        'who' => $me['name'], 'role' => (int) $me['is_owner'] === 1 ? 'Titolare' : (pf_roles()[$me['role']] ?? ''),
        'banners' => $banners, 'bell' => $waiting > 0 ? [$bellHref, $waiting] : null, 'manifest' => 'manifest.php', 'app_title' => (string) $v['name'],
    ] + $o);
}

function ui_super_start(string $title, string $active = '', array $o = []): void
{
    $u = current_user() ?? ['name' => '', 'role' => 'fornitore'];
    ui_shell(['title' => $title, 'active' => $active] + console_shell($u, 'super') + $o);
}

/**
 * Struttura comune dei pannelli.
 * $o: class, title, site, active, nav, tabs, brand_sub, brand_note, who, role, banners, bell ([href, numero] o null),
 * back, back_label, home, eyebrow, lead, actions, narrow, logout (azione del modulo di uscita), css, js, manifest, app_title.
 */
function ui_shell(array $o): void
{
    $plain = strip_tags(str_replace('*', '', (string) $o['title']));
    $logout = (string) ($o['logout'] ?? 'logout.php');
    $home = (string) ($o['home'] ?? 'index.php');
    ui_head($plain === '' ? 'Pannello' : $plain, (string) $o['class'], ['site' => $o['site'] ?? 'ChiMangia', 'css' => $o['css'] ?? '', 'js' => $o['js'] ?? '', 'manifest' => $o['manifest'] ?? '', 'app_title' => $o['app_title'] ?? 'ChiMangia']);
    $who = (string) $o['who'];
    $start = !empty($o['back'])
        ? '<a class="appbar-back" href="' . e((string) $o['back']) . '">' . icon('chev-left', 22) . '<span>' . e((string) ($o['back_label'] ?? 'Indietro')) . '</span></a>'
        : '<a class="appbar-brand" href="' . e($home) . '" aria-label="ChiMangia, pagina iniziale">' . pf_logo(22) . '<span>ChiMangia</span></a>';
    $bell = !empty($o['bell'])
        ? '<a class="icon-btn" href="' . e((string) $o['bell'][0]) . '" aria-label="Da gestire: ' . (int) $o['bell'][1] . '">' . icon('bell', 22) . '<span class="dot">' . (int) $o['bell'][1] . '</span></a>' : '';
    $GLOBALS['pf_shell'] = $o;
    echo '<div class="shell"><aside class="side" aria-label="Menu del pannello"><div class="side-panel">'
        . '<a class="side-brand" href="' . e($home) . '">' . pf_logo(28, true) . '<span>ChiMangia</span></a>'
        . '<p class="side-venue"><em>' . e((string) $o['brand_sub']) . '</em><small>' . e((string) $o['brand_note']) . '</small></p>'
        . '<nav class="side-nav" aria-label="Sezioni">' . ui_nav_html((array) $o['nav'], (string) $o['active']) . '</nav>'
        . '<div class="side-foot">' . ui_avatar($who) . '<p class="who">' . e($who) . '<small>' . e((string) $o['role']) . '</small></p>'
        . '<form method="post" action="' . e($logout) . '">' . csrf_field() . '<button type="submit" class="icon-btn icon-btn-light" aria-label="Esci" title="Esci">' . icon('logout', 20) . '</button></form></div>'
        . '</div></aside>'
        . '<div class="main-col"><header class="appbar"><div class="appbar-start">' . $start . '</div>'
        . '<p class="appbar-title" aria-hidden="true">' . e($plain) . '</p>'
        . '<div class="appbar-end">' . $bell . '<a class="avatar-btn" href="#altro" data-sheet="altro" aria-label="Menu e account">' . ui_avatar($who) . '</a></div></header>'
        . (string) ($o['banners'] ?? '')
        . '<main id="contenuto" class="main' . (!empty($o['narrow']) ? ' main-narrow' : '') . '" tabindex="-1">'
        . '<div class="page-head"><div>' . (!empty($o['eyebrow']) ? '<p class="eyebrow">' . e((string) $o['eyebrow']) . '</p>' : '')
        . '<h1 data-title>' . ui_title((string) $o['title']) . '</h1>' . (!empty($o['lead']) ? '<p class="lead">' . e((string) $o['lead']) . '</p>' : '') . '</div>'
        . (!empty($o['actions']) ? '<div class="page-actions">' . $o['actions'] . '</div>' : '') . '</div>'
        . pf_flash_html();
}

function ui_shell_end(): void
{
    $o = $GLOBALS['pf_shell'] ?? [];
    echo '</main></div></div>';
    if ($o) {
        $active = (string) $o['active'];
        $tabs = (array) ($o['tabs'] ?? []);
        $tabHrefs = array_column($tabs, 0);
        $elsewhere = 0;
        foreach ((array) $o['nav'] as $it) {
            if (!in_array($it[0], $tabHrefs, true) && empty($it[5])) {
                $elsewhere += (int) $it[3];
            }
        }
        echo '<nav class="tabbar" aria-label="Sezioni principali">';
        foreach ($tabs as [$href, $label, $ic, $count]) {
            echo '<a href="' . e($href) . '"' . ($href === $active ? ' aria-current="page"' : '') . '><span class="tab-ico">' . icon($ic, 22)
                . ($count > 0 ? '<span class="dot">' . (int) $count . '</span>' : '') . '</span><span>' . e(ui_tab_label($label)) . '</span></a>';
        }
        echo '<a href="#altro" data-sheet="altro"' . (!in_array($active, $tabHrefs, true) ? ' aria-current="page"' : '') . '><span class="tab-ico">' . icon('menu', 22)
            . ($elsewhere > 0 ? '<span class="dot">' . $elsewhere . '</span>' : '') . '</span><span>Altro</span></a></nav>';
        $who = (string) $o['who'];
        echo '<div class="bsheet" id="altro" role="dialog" aria-modal="true" aria-labelledby="altro-t"><a class="bsheet-backdrop" href="#" tabindex="-1" aria-hidden="true"></a>'
            . '<div class="bsheet-panel"><span class="bsheet-handle" aria-hidden="true"></span>'
            . '<div class="bsheet-head">' . ui_avatar($who, 'avatar-lg') . '<div class="grow"><p class="bsheet-title" id="altro-t">' . e($who) . '</p><p class="small muted">' . e((string) $o['role'] . ' · ' . $o['brand_sub']) . '</p></div>'
            . '<a class="icon-btn bsheet-close" href="#" aria-label="Chiudi">' . icon('x', 22) . '</a></div>'
            . '<nav aria-label="Tutte le sezioni">' . ui_rows_nav_html((array) $o['nav'], $active) . '</nav>'
            . '<form method="post" action="' . e((string) ($o['logout'] ?? 'logout.php')) . '" class="bsheet-logout">' . csrf_field()
            . '<button type="submit" class="btn btn-line btn-block">' . icon('logout', 18) . 'Esci</button></form></div></div>';
    }
    echo '</body></html>';
}

/* =====================================================================
 * Area ospiti (pensata per il telefono)
 * ===================================================================== */

/** $o: eyebrow, lead (HTML), back (href), back_label, nav (bool, default true). $venue serve quando l'ospite non è ancora entrato. */
function ui_guest_start(string $title, string $active = '', array $o = [], ?array $venue = null): void
{
    $me = guest_current();
    $venue ??= $me['venue'] ?? null;
    $name = (string) ($venue['name'] ?? 'ChiMangia');
    $plain = strip_tags(str_replace('*', '', $title));
    ui_head($plain, 'pf-guest', ['site' => $name, 'app_title' => $name, 'manifest' => $venue ? 'manifest.php?l=' . rawurlencode((string) $venue['slug']) : '']);
    $bell = '';
    if ($me && feature('notifiche', $venue)) {
        $n = notices_unread((int) $me['id']);
        $bell = '<a class="g-bell" href="notifiche.php" aria-label="Avvisi' . ($n > 0 ? ' (' . $n . ' nuovi)' : '') . '">' . icon('bell', 22) . ($n > 0 ? '<span class="dot">' . $n . '</span>' : '') . '</a>';
    }
    $back = !empty($o['back']) ? '<a class="g-back" href="' . e((string) $o['back']) . '">' . icon('chev-left', 22) . '<span>' . e((string) ($o['back_label'] ?? 'Indietro')) . '</span></a>' : '';
    // Barra compatta in alto: compare quando l'intestazione grande esce dallo schermo.
    echo '<header class="appbar g-appbar" aria-hidden="true"><div class="appbar-start">' . ($back !== '' ? str_replace('class="g-back"', 'class="g-back" tabindex="-1"', $back) : '<span class="g-appbar-venue">' . e($name) . '</span>') . '</div>'
        . '<p class="appbar-title">' . e($plain) . '</p><div class="appbar-end">' . str_replace('class="g-bell"', 'class="g-bell" tabindex="-1"', $bell) . '</div></header>';
    echo '<div class="g-shell"><header class="g-head" data-title>'
        . '<div class="g-top">' . ($back !== '' ? $back : '<span class="g-venue">' . e($name) . '</span>') . $bell . '</div>'
        . (!empty($o['eyebrow']) ? '<p class="g-hello">' . e((string) $o['eyebrow']) . '</p>' : '')
        . '<h1>' . ui_title($title) . '</h1>'
        . (!empty($o['lead']) ? '<p class="g-lead">' . $o['lead'] . '</p>' : '')
        . '</header><main id="contenuto" class="g-main" tabindex="-1">' . pf_flash_html();
    $GLOBALS['pf_guest_nav'] = $me && ($o['nav'] ?? true) ? $active : null;
}

function ui_guest_end(): void
{
    echo '</main><p class="g-foot">Prenotazioni con <a href="' . e(pf_prefix()) . '">ChiMangia</a></p></div>';
    $active = $GLOBALS['pf_guest_nav'] ?? null;
    if ($active !== null) {
        $me = guest_current();
        $items = [['index.php', 'Home', 'home'], ['pasti.php', feature('hotel', $me['venue']) ? 'Notti e pasti' : 'I miei pasti', 'calendar'], ['menu.php', 'Menù', 'utensils'], ['profilo.php', 'Profilo', 'user']];
        echo '<nav class="tabbar g-nav" aria-label="Menu principale">';
        foreach ($items as [$href, $label, $ic]) {
            echo '<a href="' . $href . '"' . ($href === $active ? ' aria-current="page"' : '') . '><span class="tab-ico">' . icon($ic, 22) . '</span><span>' . e($label) . '</span></a>';
        }
        echo '</nav>';
    }
    echo '</body></html>';
}

/* =====================================================================
 * Pagine di accesso e registrazione del locale (foto a tutta altezza + modulo)
 * ===================================================================== */

/** $o: eyebrow, lead, photo (chiave della libreria), quote, indexable, description. */
function ui_auth_start(string $title, array $o = []): void
{
    $p = pf_prefix();
    ui_head(strip_tags(str_replace('*', '', $title)), 'pf-auth', $o);
    echo '<div class="auth"><aside class="auth-side">' . photo_picture((string) ($o['photo'] ?? 'brigata'), '', $p, '(max-width: 960px) 100vw, 50vw', true)
        . '<a class="auth-logo" href="' . e($p) . '" aria-label="ChiMangia, torna al sito">' . pf_logo(34, true) . '<span>ChiMangia</span></a>'
        . '<p class="auth-quote">' . ui_title((string) ($o['quote'] ?? 'Sai chi mangia, prima di *accendere i fornelli.*')) . '</p></aside>'
        . '<main class="auth-main" id="contenuto" tabindex="-1"><div class="auth-box">'
        . '<a class="auth-logo-m" href="' . e($p) . '">' . pf_logo(30) . '<span>ChiMangia</span></a>'
        . (!empty($o['eyebrow']) ? '<p class="eyebrow">' . e((string) $o['eyebrow']) . '</p>' : '')
        . '<h1>' . ui_title($title) . '</h1>' . (!empty($o['lead']) ? '<p class="lead">' . e((string) $o['lead']) . '</p>' : '')
        . pf_flash_html();
}

function ui_auth_end(): void
{
    echo '</div></main></div></body></html>';
}

/** Pagina essenziale per messaggi ed errori. */
function ui_plain_page(string $title, string $html): void
{
    ui_head($title, 'pf-plain');
    echo '<main class="plain" id="contenuto"><a class="auth-logo-m" href="' . e(pf_prefix()) . '">' . pf_logo(30) . '<span>ChiMangia</span></a>'
        . '<h1>' . ui_title($title) . '</h1>' . $html . '</main></body></html>';
}

/** $link: [indirizzo, etichetta] del pulsante di ritorno (per le pagine in cui «indietro» riporterebbe allo stesso messaggio). */
function ui_die(string $title, string $text, int $code = 200, array $link = ['index.php', 'Torna indietro']): never
{
    if ($code !== 200) {
        http_response_code($code);
    }
    ui_plain_page($title, '<p class="lead">' . e($text) . '</p><p><a class="btn btn-line" href="' . e((string) $link[0]) . '">' . icon('back', 16) . e((string) $link[1]) . '</a></p>');
    exit;
}

/* =====================================================================
 * Componenti
 * ===================================================================== */

/**
 * Campo di un modulo. $o: type (text, email, tel, password, number, time, date, textarea, select),
 * required, hint, placeholder, autocomplete, options (select), attrs (HTML già pronto), id, rows, error.
 */
function ui_field(string $name, string $label, string $value = '', array $o = []): string
{
    $type = (string) ($o['type'] ?? 'text');
    $id = (string) ($o['id'] ?? 'f-' . preg_replace('/[^a-z0-9]+/i', '-', $name));
    $req = !empty($o['required']);
    $hintId = !empty($o['hint']) ? $id . '-h' : '';
    $common = ' id="' . e($id) . '" name="' . e($name) . '"' . ($req ? ' required' : '')
        . (isset($o['placeholder']) ? ' placeholder="' . e((string) $o['placeholder']) . '"' : '')
        . (isset($o['autocomplete']) ? ' autocomplete="' . e((string) $o['autocomplete']) . '"' : '')
        . ($hintId !== '' ? ' aria-describedby="' . e($hintId) . '"' : '') . (isset($o['attrs']) ? ' ' . $o['attrs'] : '');
    if ($type === 'textarea') {
        $control = '<textarea rows="' . (int) ($o['rows'] ?? 3) . '"' . $common . '>' . e($value) . '</textarea>';
    } elseif ($type === 'select') {
        $control = '<select' . $common . '>';
        foreach ((array) ($o['options'] ?? []) as $k => $lab) {
            $control .= '<option value="' . e((string) $k) . '"' . ((string) $k === $value ? ' selected' : '') . '>' . e((string) $lab) . '</option>';
        }
        $control .= '</select>';
    } else {
        $control = '<input type="' . e($type) . '" value="' . e($value) . '"' . $common . '>';
    }
    return '<div class="field' . (!empty($o['class']) ? ' ' . e((string) $o['class']) : '') . '"><label for="' . e($id) . '">' . e($label)
        . ($req ? ' <span class="req" aria-hidden="true">*</span>' : '') . '</label>' . $control
        . ($hintId !== '' ? '<p class="hint" id="' . e($hintId) . '">' . e((string) $o['hint']) . '</p>' : '') . '</div>';
}

/** Casella di spunta con etichetta (HTML ammesso nell'etichetta: passare testo già con escape). */
function ui_check(string $name, string $labelHtml, bool $checked = false, bool $required = false, string $value = '1'): string
{
    $id = 'c-' . preg_replace('/[^a-z0-9]+/i', '-', $name . '-' . $value);
    return '<label class="check" for="' . e($id) . '"><input type="checkbox" id="' . e($id) . '" name="' . e($name) . '" value="' . e($value) . '"'
        . ($checked ? ' checked' : '') . ($required ? ' required' : '') . '><span>' . $labelHtml . '</span></label>';
}

/** Interruttore (una casella di spunta con aspetto da interruttore). */
function ui_switch(string $name, string $label, bool $on, string $desc = '', string $value = '1'): string
{
    $id = 's-' . preg_replace('/[^a-z0-9]+/i', '-', $name . '-' . $value);
    return '<label class="switch" for="' . e($id) . '"><span class="switch-text"><strong>' . e($label) . '</strong>' . ($desc !== '' ? '<small>' . e($desc) . '</small>' : '') . '</span>'
        . '<input type="checkbox" id="' . e($id) . '" name="' . e($name) . '" value="' . e($value) . '"' . ($on ? ' checked' : '') . '><span class="switch-track" aria-hidden="true"></span></label>';
}

/**
 * Gruppo di pastiglie selezionabili. $options: valore => etichetta. $type: checkbox (più scelte) o radio (una).
 */
function ui_chips(string $name, array $options, array $selected, string $type = 'checkbox', string $class = ''): string
{
    $html = '<div class="chips ' . e($class) . '">';
    $i = 0;
    foreach ($options as $val => $label) {
        $id = 'ch-' . preg_replace('/[^a-z0-9]+/i', '-', $name) . '-' . (++$i);
        $html .= '<label class="chip" for="' . $id . '"><input type="' . $type . '" id="' . $id . '" name="' . e($name) . '" value="' . e((string) $val) . '"'
            . (in_array((string) $val, array_map('strval', $selected), true) ? ' checked' : '') . '><span>' . e((string) $label) . '</span></label>';
    }
    return $html . '</div>';
}

/** Etichetta piccola. $tone: '' (linea), diet (blu pieno), zaff, ok, warn, err, soft. */
function ui_tag(string $label, string $tone = ''): string
{
    return '<span class="tag' . ($tone !== '' ? ' tag-' . e($tone) : '') . '">' . e($label) . '</span>';
}

function ui_kpi(string $label, string|int $value, string $sub = '', string $tone = ''): string
{
    return '<div class="kpi' . ($tone !== '' ? ' kpi-' . e($tone) : '') . '"><p class="kpi-label">' . e($label) . '</p><p class="kpi-num">' . e((string) $value) . '</p>'
        . ($sub !== '' ? '<p class="kpi-sub">' . e($sub) . '</p>' : '') . '</div>';
}

function ui_empty(string $text, string $ic = 'check'): string
{
    return '<div class="empty">' . icon($ic, 26) . '<p>' . e($text) . '</p></div>';
}

/** Schede a segmenti (collegamenti). $items: [href, etichetta, attiva, contatore opzionale]. */
function ui_seg(array $items, string $label = 'Viste'): string
{
    $html = '<nav class="seg" aria-label="' . e($label) . '">';
    foreach ($items as $it) {
        $html .= '<a href="' . e((string) $it[0]) . '"' . (!empty($it[2]) ? ' aria-current="true"' : '') . '>' . e((string) $it[1])
            . (isset($it[3]) ? ' <span class="seg-n">' . (int) $it[3] . '</span>' : '') . '</a>';
    }
    return $html . '</nav>';
}

/** Navigazione tra i giorni: ← data →, con il collegamento a oggi. $base: es. "cucina.php?p=cena&g=". */
function ui_day_nav(string $day, string $base): string
{
    return '<div class="day-nav"><a class="round" href="' . e($base . day_add($day, -1)) . '" aria-label="Giorno precedente">' . icon('chev-left', 18) . '</a>'
        . '<span class="day-nav-label">' . e(day_it($day, 'full')) . '</span>'
        . '<a class="round" href="' . e($base . day_add($day, 1)) . '" aria-label="Giorno successivo">' . icon('chev-right', 18) . '</a>'
        . ($day !== today() ? '<a class="btn btn-small btn-line" href="' . e($base . today()) . '">Oggi</a>' : '') . '</div>';
}

/** Pulsante dentro un piccolo modulo POST (azioni rapide nelle tabelle). */
function ui_post_btn(string $action, array $fields, string $label, string $class = 'btn btn-small btn-line', string $confirm = ''): string
{
    $html = '<form method="post" action="' . e($action) . '" class="inline-form"' . ($confirm !== '' ? ' data-confirm="' . e($confirm) . '"' : '') . '>' . csrf_field();
    foreach ($fields as $k => $v) {
        $html .= '<input type="hidden" name="' . e((string) $k) . '" value="' . e((string) $v) . '">';
    }
    return $html . '<button type="submit" class="' . e($class) . '">' . $label . '</button></form>';
}

/** Tabella permesso × ruolo con le caselle da spuntare. */
function ui_perm_matrix(array $perms): string
{
    $html = '<div class="table-wrap"><table class="table matrix"><thead><tr><th scope="col">Permesso</th>';
    foreach (pf_roles() as $role) {
        // Su schermi stretti resta la sigla; il nome intero rimane per i lettori di schermo.
        $html .= '<th scope="col"><span class="m-long">' . e($role) . '</span><span class="m-short" aria-hidden="true">' . e(mb_substr($role, 0, 3)) . '.</span></th>';
    }
    $html .= '</tr></thead><tbody>';
    foreach (pf_perms() as $p => $label) {
        $html .= '<tr><td>' . e($label) . '</td>';
        foreach (pf_roles() as $r => $role) {
            $k = $p . ':' . $r;
            $html .= '<td>' . ui_check('perm[' . $k . ']', '<span class="sr-only">' . e($label . ' · ' . $role) . '</span>', !empty($perms[$k])) . '</td>';
        }
        $html .= '</tr>';
    }
    return $html . '</tbody></table></div>';
}

/** Legge la tabella dei permessi inviata con il modulo: "permesso:ruolo" => bool, per tutte le combinazioni. */
function perm_matrix_read(): array
{
    $in = is_array($_POST['perm'] ?? null) ? $_POST['perm'] : [];
    $out = [];
    foreach (array_keys(pf_perms()) as $p) {
        foreach (array_keys(pf_roles()) as $r) {
            $out[$p . ':' . $r] = isset($in[$p . ':' . $r]);
        }
    }
    return $out;
}

/** Invia un file CSV adatto a Excel (separatore ";", BOM UTF-8). */
function csv_download(string $filename, array $header, array $rows): never
{
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="' . $filename . '"');
    $out = fopen('php://output', 'wb');
    fwrite($out, "\xEF\xBB\xBF");
    $safe = static fn ($v) => is_string($v) && preg_match('/^[=+\-@\t\r]/', $v) ? "'" . $v : $v;   // niente formule nei fogli di calcolo
    fputcsv($out, $header, ';', '"', '');
    foreach ($rows as $row) {
        fputcsv($out, array_map($safe, $row), ';', '"', '');
    }
    fclose($out);
    exit;
}

/** Pagine di un elenco lungo: precedente, «Pagina 2 di 17», successiva. $base finisce con "pag=". */
function ui_pager(int $page, int $pages, string $base): string
{
    if ($pages <= 1) {
        return '';
    }
    $link = static fn (int $to, string $icon, string $label, bool $on): string => $on
        ? '<a class="round" href="' . e($base . $to) . '" aria-label="' . $label . '" rel="' . ($to < $page ? 'prev' : 'next') . '">' . icon($icon, 18) . '</a>'
        : '<span class="round-gap"></span>';
    return '<nav class="pager" aria-label="Pagine dell\'elenco">' . $link($page - 1, 'chev-left', 'Pagina precedente', $page > 1)
        . '<span class="pager-label">Pagina ' . $page . ' di ' . $pages . '</span>' . $link($page + 1, 'chev-right', 'Pagina successiva', $page < $pages) . '</nav>';
}

/** Etichette di diete e note di un ospite. */
function ui_guest_tags(array $tags): string
{
    $html = '';
    foreach ($tags as $t) {
        $html .= ui_tag((string) $t['label'], $t['type'] === 'diet' ? 'diet' : 'soft');
    }
    return $html;
}

/** Giorno valido dalla query (?g=AAAA-MM-GG), altrimenti oggi. */
function ui_day_param(string $key = 'g'): string
{
    $d = get_param($key);
    return valid_day($d) ? $d : today();
}

function ui_meal_param(?array $venue = null, string $key = 'p'): string
{
    $m = get_param($key);
    if (isset(PF_MEALS[$m])) {
        return $m;
    }
    // Di mattina si lavora sul pranzo, dal primo pomeriggio sulla cena.
    $meals = (array) ($venue['settings']['meals'] ?? ['pranzo', 'cena']);
    $guess = (int) date('G') < 14 ? 'pranzo' : 'cena';
    return in_array($guess, $meals, true) ? $guess : (string) ($meals[0] ?? 'pranzo');
}
