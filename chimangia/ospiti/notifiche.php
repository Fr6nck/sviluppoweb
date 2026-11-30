<?php
/** Avvisi del locale per l'ospite. Aprendo la pagina, quelli nuovi risultano letti. */
declare(strict_types=1);

require dirname(__DIR__) . '/app/platform/core.php';
pf_boot('guest', '../');
require __DIR__ . '/_comuni.php';

$me = guest_require();
$rows = q('SELECT * FROM ' . t('notices') . ' WHERE guest_id = ? AND venue_id = ? ORDER BY id DESC LIMIT 50', [$me['id'], $me['venue_id']])->fetchAll();
// Si segnano come letti prima di disegnare la pagina: la campanella torna pulita.
q('UPDATE ' . t('notices') . ' SET read_at = ? WHERE guest_id = ? AND read_at IS NULL', [now(), $me['id']]);

/** "oggi alle 18:30", "ieri alle 9:15", "sab 28 nov alle 18:30". */
function g_when(string $datetime): string
{
    $ts = (int) strtotime($datetime);
    $day = date('Y-m-d', $ts);
    $at = ' alle ' . date('G:i', $ts);
    if ($day === today()) {
        return 'oggi' . $at;
    }
    if ($day === day_add(today(), -1)) {
        return 'ieri' . $at;
    }
    return day_it($day, 'short') . $at;
}

/** Icona dell'avviso secondo il suo contenuto. */
function g_notice_icon(string $title): string
{
    $t = mb_strtolower($title);
    return match (true) {
        str_contains($t, 'menù') => 'utensils',
        str_contains($t, 'variante') => 'edit',
        str_contains($t, 'disdett') || str_contains($t, 'non ') => 'x',
        str_contains($t, 'notte') => 'bed',
        str_contains($t, 'confermat') || str_contains($t, 'accettat') || str_contains($t, 'aspettiamo') => 'check',
        default => 'bell',
    };
}

ui_guest_start('I tuoi *avvisi*', '', ['back' => 'index.php', 'back_label' => 'Home']);
if (!$rows) {
    echo '<div class="card">' . ui_empty('Nessun avviso per ora. Qui trovi le novità del locale: menù pronti, conferme, risposte alle tue richieste.', 'bell') . '</div>';
} else {
    echo '<ul class="g-notices">';
    foreach ($rows as $n) {
        $href = g_href((string) $n['href']);
        $new = $n['read_at'] === null;
        $inner = '<span class="g-notice-ico" aria-hidden="true">' . icon(g_notice_icon((string) $n['title']), 20) . '</span>'
            . '<span class="g-notice-text"><strong>' . e((string) $n['title']) . '</strong>' . ($new ? '<span class="sr-only"> (nuovo)</span>' : '')
            . ((string) $n['body'] !== '' ? '<span class="g-notice-body">' . e((string) $n['body']) . '</span>' : '')
            . '<time datetime="' . e(date('c', (int) strtotime((string) $n['created_at']))) . '">' . e(g_when((string) $n['created_at'])) . '</time></span>'
            . ($new ? '<span class="g-notice-dot" aria-hidden="true"></span>' : '') . ($href !== '' ? icon('chev-right', 18) : '');
        echo '<li class="g-notice' . ($new ? ' is-new' : '') . '">' . ($href !== '' ? '<a href="' . e($href) . '">' . $inner . '</a>' : '<div>' . $inner . '</div>') . '</li>';
    }
    echo '</ul>';
}
ui_guest_end();
