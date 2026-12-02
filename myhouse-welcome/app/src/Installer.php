<?php
namespace MHW;

final class Installer
{
    /**
     * 9X · Il segno che l'applicazione è installata (storage/.installato). Se il database non si raggiunge più (il file
     * storage/instance.php cancellato da una sincronizzazione FTP, una password del database cambiata) il sito NON torna
     * all'installazione, che lascerebbe a chiunque creare un amministratore: mostra «database non raggiungibile».
     * Per reinstallare davvero da zero si cancella questo file a mano.
     */
    public const SEGNO = '/storage/.installato';

    public static function segnato(): bool { return is_file(MHW_APP . self::SEGNO); }

    /** Scritto all'installazione e, per i siti installati prima della 9X, alla prima richiesta con il database a posto. */
    public static function segna(): void
    {
        if (!self::segnato()) @file_put_contents(MHW_APP . self::SEGNO, gmdate('Y-m-d\TH:i:s\Z') . "\n", LOCK_EX);
    }

    /** La pagina al posto dell'installazione quando il sito è installato ma il database non risponde. */
    public static function nonRaggiungibile(): never
    {
        http_response_code(503);
        header('Content-Type: text/html; charset=utf-8');
        header('Retry-After: 300');
        exit('<!doctype html><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Sito non disponibile</title>'
           . '<div style="font-family:system-ui,sans-serif;max-width:600px;margin:48px auto;padding:24px;background:#f9edd2;color:#231b12;border-radius:14px;line-height:1.55">'
           . '<strong style="font-size:18px">Il sito non è disponibile in questo momento.</strong>'
           . '<p style="margin:12px 0 0">Il database non risponde. Riprova tra qualche minuto.</p>'
           . '<p style="margin:12px 0 0;font-size:14px">Per chi gestisce il sito: controlla che sul server ci siano ancora app/storage/instance.php e il file del database (SQLite) oppure che i dati di MySQL in config.local.php siano giusti.</p></div>');
    }

    public static function installed(): bool
    {
        try { Db::val('SELECT COUNT(*) FROM users'); return true; }
        catch (\Throwable) { return false; }
    }

    /**
     * Crea il database applicando TUTTE le migrazioni in ordine — le stesse che
     * aggiornano un database già esistente — e poi il primo amministratore.
     * Un solo percorso: un'installazione nuova e una aggiornata finiscono
     * identiche, perché passano dalle stesse istruzioni.
     */
    public static function install(string $adminEmail, string $adminPass): array
    {
        Migrator::run();
        $u = Auth::register($adminEmail, $adminPass, 'Amministrazione');
        Db::update('users', [
            'role' => 'admin',
            // L'amministratore ha appena dimostrato di avere accesso al server.
            'email_verified_at' => Support::now(),
        ], 'id = :uid', ['uid' => $u['user_id']]);
        self::segna();   // 9X
        return $u;
    }
}
