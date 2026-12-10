<?php
/**
 * Blackout — Servizi su misura
 * Configurazione. Compilate i valori tra parentesi quadre prima di andare online.
 * Questo file non è raggiungibile dal browser (vedi .htaccess).
 */
defined('BLACKOUT') || exit;

return [

    /* ------------------------------------------------------------------
     * EMAIL DEL MODULO PREVENTIVO
     * ------------------------------------------------------------------ */

    // Chi riceve le richieste. Più indirizzi separati da virgola.
    'mail_to'        => '[EMAIL DESTINATARIO]',

    // Mittente delle email: deve essere una casella del vostro dominio
    // (es. noreply@blackout.in), altrimenti i messaggi finiscono in spam.
    'mail_from'      => 'noreply@blackout.in',
    'mail_from_name' => 'Blackout — Sito',

    /* ------------------------------------------------------------------
     * SMTP (facoltativo ma consigliato)
     * Se compilate host, utente e password viene usato SMTP al posto di mail().
     * Hostinger: host smtp.hostinger.com, porta 465, sicurezza 'ssl',
     * utente = indirizzo completo della casella, password = sua password.
     * ------------------------------------------------------------------ */
    'smtp' => [
        'host'     => '',        // es. 'smtp.hostinger.com'
        'port'     => 465,       // 465 con 'ssl', 587 con 'tls'
        'secure'   => 'ssl',     // 'ssl', 'tls' (STARTTLS) oppure '' (nessuna)
        'username' => '',        // es. 'noreply@blackout.in'
        'password' => '',
        'timeout'  => 15,
    ],

    /* ------------------------------------------------------------------
     * LINK E TESTI DELLA PAGINA
     * ------------------------------------------------------------------ */
    'calendly_url'     => '[LINK CALENDLY]',
    'privacy_url'      => '[LINK PRIVACY]',
    'tempo_risposta'   => '[X giorni lavorativi]',   // es. '2 giorni lavorativi'
    'tempo_avvio'      => '[X settimane]',           // es. '3 settimane'
    'ragione_sociale'  => 'Blackout Agency',
    'piva'             => 'P. IVA 02945910541',               // es. 'P. IVA 01234567890'
    'email_assistenza' => '[Email assistenza]',

    // Colore di accento della pagina (default del design: #D08BE3).
    // Alternative previste dal design: #F2B880, #9EC4F0, #B8F2A6
    'accent' => '#D08BE3',

    /* ------------------------------------------------------------------
     * PANNELLO ADMIN  (vostrosito/servizi/admin/)
     * I testi e le foto si modificano dal pannello: i valori qui sopra
     * (link, tempi, ragione sociale, colore) sono solo il punto di partenza.
     * ------------------------------------------------------------------ */
    // Codice per creare il primo account. Scrivete qui una parola a vostra
    // scelta, aprite /servizi/admin/ e inseritela insieme a utente e password.
    // Finché resta vuoto nessuno può creare l'account. Dopo potete svuotarlo.
    'admin_setup_code' => '',

    /* ------------------------------------------------------------------
     * SICUREZZA
     * ------------------------------------------------------------------ */
    // Chiave per firmare il modulo. Lasciate vuoto: viene generata in automatico
    // in storage/. Se preferite, incollate qui una stringa casuale lunga.
    'secret'             => '',
    'min_fill_seconds'   => 3,   // tempo minimo di compilazione
    'rate_limit_max'     => 5,   // invii massimi per IP...
    'rate_limit_window'  => 3600 // ...in questo intervallo (secondi)
];
