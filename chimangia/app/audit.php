<?php
/**
 * Registro delle azioni della console (accessi, pubblicazioni, utenti, azioni del fornitore).
 * Lo leggono il registro unico del fornitore e quello dell'amministratore del sito: stessi nomi, stessa tabella.
 */
declare(strict_types=1);

defined('CM_ROOT') || exit;

/** Nomi leggibili delle azioni registrate. */
function audit_labels(): array
{
    return [
        'accesso' => 'Accesso', 'accesso_fallito' => 'Accesso non riuscito', 'accesso_bloccato' => 'Accesso bloccato', 'uscita' => 'Uscita',
        'recupero_richiesto' => 'Recupero password richiesto', 'password_reimpostata' => 'Password reimpostata', 'profilo_modificato' => 'Profilo modificato',
        'pubblicazione' => 'Pubblicazione', 'bozza_salvata' => 'Bozza salvata', 'ripristino_in_bozza' => 'Ripristino in bozza', 'prezzi_modificati' => 'Prezzi modificati',
        'utente_creato' => 'Utente creato', 'utente_modificato' => 'Utente modificato', 'impostazioni' => 'Impostazioni modificate',
        'richiesta_stato' => 'Stato richiesta', 'richiesta_eliminata' => 'Richiesta eliminata', 'richieste_esportate' => 'Richieste esportate',
        'richieste_eliminate_automaticamente' => 'Pulizia automatica richieste', 'media_caricato' => 'Immagine caricata', 'media_eliminato' => 'Immagine eliminata',
        'backup_scaricato' => 'Backup dei contenuti scaricato', 'backup_caricato' => 'Backup dei contenuti ricaricato', 'installazione' => 'Installazione', 'email_prova' => 'Email di prova',
        'piattaforma_ingresso' => 'Fornitore: ingresso in un locale', 'piattaforma_manutenzione' => 'Fornitore: manutenzione', 'piattaforma_backup_creato' => 'Fornitore: backup creato',
        'piattaforma_backup_scaricato' => 'Fornitore: backup scaricato', 'piattaforma_backup_eliminato' => 'Fornitore: backup eliminato', 'piattaforma_immagini_scaricate' => 'Fornitore: immagini scaricate',
        'piattaforma_log_scaricato' => 'Fornitore: registro errori scaricato', 'piattaforma_log_svuotato' => 'Fornitore: registro errori svuotato', 'piattaforma_cron' => 'Fornitore: chiave del cron',
        'piattaforma_locale_eliminato' => 'Fornitore: locale eliminato', 'piattaforma_demo_eliminata' => 'Fornitore: demo eliminata', 'piattaforma_dati_esportati' => 'Fornitore: dati di un locale esportati',
        'piattaforma_staff_email' => 'Fornitore: email di accesso cambiata', 'piattaforma_titolare' => 'Fornitore: titolare cambiato', 'piattaforma_db_aggiornato' => 'Fornitore: aggiornamento del database',
    ];
}

/** Nome di un'azione, anche se non è in elenco: "piattaforma_x_y" → "Piattaforma x y". */
function audit_label(string $action): string
{
    $s = str_replace('_', ' ', $action);
    return audit_labels()[$action] ?? mb_strtoupper(mb_substr($s, 0, 1)) . mb_substr($s, 1);
}

/**
 * Una pagina del registro. $f: tipo (azione esatta), q (testo libero su dettagli e nome).
 * Restituisce [righe, totale, pagine, pagina].
 */
function audit_page(array $f, int $page, int $per = 50): array
{
    $where = ['1 = 1'];
    $args = [];
    if (!is_provider()) {
        $where[] = "a.action NOT LIKE 'piattaforma\\_%'";      // le azioni sui clienti le vede solo il Fornitore
    }
    if (($f['tipo'] ?? '') !== '') {
        $where[] = 'a.action = ?';
        $args[] = (string) $f['tipo'];
    }
    if (($f['q'] ?? '') !== '') {
        $like = '%' . addcslashes((string) $f['q'], '%_\\') . '%';
        $where[] = '(a.details LIKE ? OR u.name LIKE ? OR a.action LIKE ?)';
        array_push($args, $like, $like, '%' . addcslashes(str_replace(' ', '_', (string) $f['q']), '%\\') . '%');
    }
    $from = ' FROM ' . t('audit_log') . ' a LEFT JOIN ' . t('users') . ' u ON u.id = a.user_id WHERE ' . implode(' AND ', $where);
    $total = (int) q_value('SELECT COUNT(*)' . $from, $args);
    $pages = max(1, (int) ceil($total / $per));
    $page = max(1, min($pages, $page));
    $rows = q('SELECT a.*, u.name' . $from . ' ORDER BY a.id DESC LIMIT ' . $per . ' OFFSET ' . (($page - 1) * $per), $args)->fetchAll();
    return [$rows, $total, $pages, $page];
}

/** Azioni presenti nel registro (per il filtro), con il loro nome. */
function audit_actions_used(): array
{
    $out = [];
    foreach (q('SELECT DISTINCT action FROM ' . t('audit_log') . ' ORDER BY action')->fetchAll(PDO::FETCH_COLUMN) as $a) {
        if (!is_provider() && str_starts_with((string) $a, 'piattaforma_')) {
            continue;
        }
        $out[(string) $a] = audit_label((string) $a);
    }
    asort($out);
    return $out;
}

/** Filtri e tabella del registro della console. $base: indirizzo della pagina con i parametri fissi (finisce con ? oppure &). */
function audit_table_html(string $base, string $formAction, array $hidden = []): string
{
    $f = ['tipo' => get_param('tipo'), 'q' => clean_text(get_param('q'), 80)];
    $used = audit_actions_used();
    if (!isset($used[$f['tipo']])) {
        $f['tipo'] = '';
    }
    [$rows, $total, $pages, $page] = audit_page($f, (int) get_param('pag'));
    $h = '<form method="get" action="' . e($formAction) . '" class="row filters" role="search">';
    foreach ($hidden as $k => $v) {
        $h .= '<input type="hidden" name="' . e((string) $k) . '" value="' . e((string) $v) . '">';
    }
    $h .= '<label class="sr-only" for="f-tipo">Tipo di azione</label><select class="grow" id="f-tipo" name="tipo" data-autosubmit><option value="">Tutte le azioni</option>';
    foreach ($used as $k => $lab) {
        $h .= '<option value="' . e($k) . '"' . ($k === $f['tipo'] ? ' selected' : '') . '>' . e($lab) . '</option>';
    }
    $h .= '</select><label class="sr-only" for="f-q">Cerca nel registro</label><input class="grow" type="search" id="f-q" name="q" value="' . e($f['q']) . '" placeholder="Cerca per persona o dettagli">'
        . '<button type="submit" class="btn btn-line">' . icon('search', 18) . 'Cerca</button></form>';
    if (!$rows) {
        return $h . ui_empty('Nessuna azione registrata con questi filtri.', 'history');
    }
    $h .= '<div class="table-wrap"><table class="table stack-sm"><thead><tr><th scope="col">Quando</th><th scope="col">Chi</th><th scope="col">Azione</th><th scope="col">Dettagli</th></tr></thead><tbody>';
    foreach ($rows as $r) {
        $h .= '<tr><td data-th="Quando" class="nowrap">' . e(data_it((string) $r['created_at'])) . '</td><td data-th="Chi">' . e((string) ($r['name'] ?? '—')) . '</td>'
            . '<td data-th="Azione">' . e(audit_label((string) $r['action'])) . '</td><td data-th="Dettagli">' . e(str_limit((string) $r['details'], 200)) . '</td></tr>';
    }
    $qs = http_build_query(array_filter(['tipo' => $f['tipo'], 'q' => $f['q']], static fn ($x) => $x !== ''));
    return $h . '</tbody></table></div><p class="small muted">' . ($total === 1 ? '1 azione' : $total . ' azioni') . '. Gli indirizzi IP sono conservati solo in forma cifrata.</p>'
        . ui_pager($page, $pages, $base . ($qs !== '' ? $qs . '&' : '') . 'pag=');
}
