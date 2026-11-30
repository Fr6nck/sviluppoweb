<?php
/**
 * Avvio e impaginazione del pannello di amministrazione.
 */
declare(strict_types=1);

define('CM_ROOT', dirname(__DIR__));
require_once __DIR__ . '/bootstrap.php';
require_once CM_APP . '/auth.php';
require_once CM_APP . '/csrf.php';
require_once CM_APP . '/content.php';
require_once CM_APP . '/mail.php';
require_once CM_APP . '/schema.php';
foreach (['sanitize', 'icons', 'media', 'render', 'leads', 'forms', 'editor'] as $cmLib) {
    if (is_file(CM_APP . '/' . $cmLib . '.php')) {
        require_once CM_APP . '/' . $cmLib . '.php';
    }
}

// Struttura comune dei pannelli (icone, menu, avvisi a comparsa): si carica senza avviare la piattaforma.
require_once CM_APP . '/platform/core.php';

require_installed('../');

if ((string) setting('db_version', '') !== CM_VERSION) {
    cm_migrate();
}

security_headers(admin_csp());
header('X-Robots-Tag: noindex, nofollow');
header('Cache-Control: no-store, private, max-age=0');
header('X-LiteSpeed-Cache-Control: no-cache');
header('Pragma: no-cache');
session_start_secure();

/* ---------- Messaggi flash ---------- */

function flash(string $type, string $text): void
{
    $_SESSION['flash'][] = ['type' => $type, 'text' => $text];
}

function flash_html(): string
{
    $items = $_SESSION['flash'] ?? [];
    unset($_SESSION['flash']);
    $out = '';
    foreach ($items as $f) {
        $type = in_array($f['type'] ?? '', ['ok', 'error', 'info', 'warn'], true) ? $f['type'] : 'info';
        $role = $type === 'error' ? 'alert' : 'status';
        $out .= '<div class="notice notice-' . $type . '" role="' . $role . '">' . e($f['text'] ?? '') . '</div>';
    }
    return $out;
}

/* ---------- Menu ---------- */

/** Voci del menu: [file, etichetta, ruolo minimo, gruppo, icona]. */
function admin_menu(): array
{
    return [
        ['index.php', 'Cruscotto', 'editor', '', 'home'],
        ['piattaforma.php', 'Clienti e piattaforma', 'admin', 'Piattaforma', 'shield'],
        ['sezione.php?s=header', 'Intestazione', 'editor', 'Contenuti', 'menu'],
        ['sezione.php?s=hero', 'Apertura', 'editor', 'Contenuti', 'sun'],
        ['sezione.php?s=problema', 'Il problema', 'editor', 'Contenuti', 'alert'],
        ['sezione.php?s=come_funziona', 'Come funziona', 'editor', 'Contenuti', 'info'],
        ['sezione.php?s=giornata', 'Una giornata', 'editor', 'Contenuti', 'clock'],
        ['sezione.php?s=funzioni', 'Funzioni', 'editor', 'Contenuti', 'toggle'],
        ['sezione.php?s=per_chi', 'Per chi è', 'editor', 'Contenuti', 'utensils'],
        ['prezzi.php', 'Prezzi', 'editor', 'Contenuti', 'card'],
        ['faq.php', 'Domande frequenti', 'editor', 'Contenuti', 'message'],
        ['sezione.php?s=contatti', 'Sezione contatti', 'editor', 'Contenuti', 'phone'],
        ['azienda.php', 'Dati aziendali', 'editor', 'Contenuti', 'building'],
        ['seo.php', 'SEO', 'editor', 'Contenuti', 'search'],
        ['legali.php?p=privacy', 'Privacy', 'editor', 'Contenuti', 'eye'],
        ['legali.php?p=cookie', 'Cookie', 'editor', 'Contenuti', 'list'],
        ['richieste.php', 'Richieste', 'editor', 'Gestione', 'inbox'],
        ['media.php', 'Media', 'editor', 'Gestione', 'camera'],
        ['storico.php', 'Storico e ripristino', 'editor', 'Gestione', 'refresh'],
        ['registro.php', 'Registro azioni', 'admin', 'Gestione', 'history'],
        ['utenti.php', 'Utenti', 'admin', 'Impostazioni', 'users'],
        ['impostazioni.php', 'Email e generali', 'admin', 'Impostazioni', 'settings'],
        ['backup.php', 'Backup', 'admin', 'Impostazioni', 'database'],
        ['profilo.php', 'Il mio profilo', 'editor', 'Account', 'user'],
    ];
}

/**
 * Voci per la struttura comune dei pannelli: [href, etichetta, icona, contatore, gruppo].
 * Solo le pagine che esistono e che il ruolo può aprire.
 */
function admin_nav(array $user): array
{
    $newLeads = function_exists('leads_count_new') ? leads_count_new() : 0;
    $nav = [];
    foreach (admin_menu() as [$href, $label, $role, $group, $ic]) {
        $file = (string) strtok($href, '?');
        if (!is_file(CM_ROOT . '/admin/' . $file)) {
            continue; // pagina non ancora disponibile
        }
        if ($role === 'admin' && ($user['role'] ?? '') !== 'admin') {
            continue;
        }
        $nav[] = [$href, $label, $ic, $href === 'richieste.php' ? $newLeads : 0, $group];
    }
    return $nav;
}

/* ---------- Impaginazione ---------- */

/** Collegamento al sito pubblico, in una nuova scheda (azione standard delle pagine del pannello). */
function admin_site_link(): string
{
    return '<a class="btn btn-small btn-line" href="../" target="_blank" rel="noopener">' . icon('external', 16) . 'Vedi il sito<span class="sr-only"> (si apre in una nuova scheda)</span></a>';
}

/**
 * Apre una pagina del pannello del sito con la struttura comune dei pannelli.
 * $o: eyebrow, lead, actions (HTML, prima di «Vedi il sito»), back (href), back_label, narrow.
 */
function admin_header(string $title, string $active = '', array $o = []): void
{
    $u = current_user() ?? ['name' => '', 'role' => 'editor'];
    $nav = admin_nav($u);
    $newLeads = 0;
    foreach ($nav as $it) {
        if ($it[0] === 'richieste.php') {
            $newLeads = (int) $it[3];
        }
    }
    $banners = setting('maintenance', false)
        ? '<div class="banner banner-zaff">' . icon('wrench') . '<span>Modalità manutenzione attiva: il pubblico vede la pagina d\'attesa.</span>'
            . (($u['role'] ?? '') === 'admin' ? '<a class="btn btn-small btn-dark" href="impostazioni.php">Gestisci</a>' : '') . '</div>'
        : '';
    ui_shell([
        'class' => 'pf-staff pf-admin', 'title' => $title, 'site' => 'Pannello del sito', 'active' => $active, 'nav' => $nav,
        'tabs' => ui_tabs_pick($nav, ['index.php', 'richieste.php', 'sezione.php?s=hero', 'media.php', 'prezzi.php', 'profilo.php']),
        'brand_sub' => 'Sito web', 'brand_note' => 'Pannello dei contenuti',
        'who' => (string) ($u['name'] ?? ''), 'role' => CM_ROLES[$u['role'] ?? 'editor'] ?? '',
        'banners' => $banners, 'bell' => $newLeads > 0 ? ['richieste.php', $newLeads] : null,
        'logout' => 'logout.php', 'css' => '../assets/css/admin.css', 'js' => '../assets/js/admin.js', 'app_title' => 'ChiMangia',
        'actions' => (string) ($o['actions'] ?? '') . admin_site_link(),
    ] + array_intersect_key($o, array_flip(['eyebrow', 'lead', 'back', 'back_label', 'narrow'])));
}

function admin_footer(): void
{
    ui_shell_end();
}

/** Pagina semplice per accesso, recupero password ed errori: foto a sinistra, come l'accesso dei locali. */
function admin_auth_page_start(string $title): void
{
    ui_auth_start($title, [
        'eyebrow' => 'Pannello del sito', 'photo' => 'sera', 'css' => '../assets/css/admin.css', 'js' => '../assets/js/admin.js',
        'quote' => 'I contenuti del sito, *senza toccare il codice.*',
    ]);
}

function admin_auth_page_end(): void
{
    ui_auth_end();
}

function admin_message_page(string $title, string $text): never
{
    if (current_user()) {
        admin_header($title);
        echo '<section class="card stack-s"><p class="lead">' . e($text) . '</p><div><a class="btn btn-line" href="index.php">' . icon('back', 16) . 'Torna al cruscotto</a></div></section>';
        admin_footer();
    } else {
        admin_auth_page_start($title);
        echo '<p class="lead">' . e($text) . '</p><p><a class="btn btn-line" href="login.php">Vai all\'accesso</a></p>';
        admin_auth_page_end();
    }
    exit;
}

function admin_forbidden(): never
{
    admin_message_page('Accesso non consentito', 'Questa pagina è riservata agli amministratori.');
}
