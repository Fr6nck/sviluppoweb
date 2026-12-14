<?php
/**
 * 076 — 9Z · Avvisi a noi (14 dicembre 2026). Solo aggiunte, SQLite e MySQL; una seconda esecuzione non cambia niente.
 *
 * users.avviso_noi_at e orders.avviso_noi_at: quando è partita l'email «a noi» per quella registrazione o per quel nuovo
 * abbonamento (una volta sola; il giro dei richiami riprende per 2 giorni quelle non partite). Chi c'era già prima di
 * questa migrazione risulta già avvisato: gli avvisi valgono da adesso in poi, niente email sul passato.
 */
use MHW\Migrator;

return function (\PDO $pdo): void {
    $adesso = gmdate('Y-m-d\TH:i:s\Z');
    foreach (['users', 'orders'] as $tabella) {
        if (!Migrator::tableExists($tabella) || Migrator::columnExists($tabella, 'avviso_noi_at')) continue;
        $pdo->exec("ALTER TABLE $tabella ADD COLUMN avviso_noi_at VARCHAR(25) NULL");
        $pdo->prepare("UPDATE $tabella SET avviso_noi_at = ?")->execute([$adesso]);
    }
};
