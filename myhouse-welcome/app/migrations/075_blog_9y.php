<?php
/**
 * 075 — 9Y · Il Blog: articoli in italiano con la versione inglese facoltativa, scritti solo dall'amministrazione.
 *  1. blog_articoli: lo stato (bozza, programmato, pubblicato, cestino), la data di pubblicazione (UTC; nel futuro =
 *     programmato), «in evidenza» (fissato in cima), la categoria e l'immagine in evidenza.
 *  2. blog_testi: i testi di un articolo per lingua (it, en): titolo, indirizzo (slug, unico per lingua), riassunto,
 *     blocchi del contenuto (JSON), testo semplice (per la ricerca, il tempo di lettura e llms-full.txt), titolo e
 *     descrizione per Google. «pubblica» = 0 tiene ferma la versione inglese finché non è pronta.
 *  3. blog_slug_vecchi: gli indirizzi cambiati, che portano (301) a quello nuovo.
 *  4. blog_categorie (nome e indirizzo nelle due lingue), blog_tag e blog_articoli_tag.
 *  5. blog_media: la libreria delle foto del blog (file nello storage, cartella «blog», con una copia ridotta per le schede).
 *  6. blog_revisioni: le versioni salvate (le ultime 30 per articolo) e il salvataggio automatico dell'editor.
 *  7. blog_impostazioni: titolo, introduzione, autore, giorno e ora delle uscite settimanali, articoli per pagina.
 * Niente articoli né categorie di esempio: il blog parte vuoto e non compare nel menu finché non c'è un articolo pubblicato.
 * Solo aggiunte, SQLite e MySQL. Una seconda esecuzione non cambia niente.
 */
use MHW\{Db, Migrator};

return function (\PDO $pdo): void {
    $id = Db::isMysql() ? 'INT NOT NULL AUTO_INCREMENT PRIMARY KEY' : 'INTEGER PRIMARY KEY AUTOINCREMENT';
    $tabelle = [
        'blog_articoli' => "CREATE TABLE blog_articoli (
            id            $id,
            stato         VARCHAR(12) NOT NULL DEFAULT 'bozza',
            stato_prima   VARCHAR(12) NOT NULL DEFAULT '',
            pubblicato_il VARCHAR(25) NULL,
            in_evidenza   INTEGER NOT NULL DEFAULT 0,
            categoria_id  INTEGER NULL,
            immagine_id   INTEGER NULL,
            creato_il     VARCHAR(25) NOT NULL DEFAULT '',
            aggiornato_il VARCHAR(25) NOT NULL DEFAULT '',
            modificato_da INTEGER NULL
        )",
        'blog_testi' => "CREATE TABLE blog_testi (
            id              $id,
            articolo_id     INTEGER NOT NULL,
            lingua          VARCHAR(2) NOT NULL,
            slug            VARCHAR(120) NOT NULL,
            titolo          VARCHAR(200) NOT NULL DEFAULT '',
            riassunto       TEXT NULL,
            contenuto       MEDIUMTEXT NULL,
            testo           MEDIUMTEXT NULL,
            parole          INTEGER NOT NULL DEFAULT 0,
            seo_titolo      VARCHAR(120) NOT NULL DEFAULT '',
            seo_descrizione VARCHAR(300) NOT NULL DEFAULT '',
            pubblica        INTEGER NOT NULL DEFAULT 1
        )",
        'blog_slug_vecchi' => "CREATE TABLE blog_slug_vecchi (
            id          $id,
            lingua      VARCHAR(2) NOT NULL,
            slug        VARCHAR(120) NOT NULL,
            articolo_id INTEGER NOT NULL,
            creato_il   VARCHAR(25) NOT NULL DEFAULT ''
        )",
        'blog_categorie' => "CREATE TABLE blog_categorie (
            id             $id,
            nome           VARCHAR(80) NOT NULL,
            nome_en        VARCHAR(80) NOT NULL DEFAULT '',
            slug           VARCHAR(80) NOT NULL,
            slug_en        VARCHAR(80) NOT NULL DEFAULT '',
            descrizione    TEXT NULL,
            descrizione_en TEXT NULL,
            posizione      INTEGER NOT NULL DEFAULT 0
        )",
        'blog_tag' => "CREATE TABLE blog_tag (
            id      $id,
            nome    VARCHAR(60) NOT NULL,
            nome_en VARCHAR(60) NOT NULL DEFAULT '',
            slug    VARCHAR(80) NOT NULL
        )",
        'blog_articoli_tag' => "CREATE TABLE blog_articoli_tag (
            articolo_id INTEGER NOT NULL,
            tag_id      INTEGER NOT NULL,
            PRIMARY KEY (articolo_id, tag_id)
        )",
        'blog_media' => "CREATE TABLE blog_media (
            id             $id,
            archivio       VARCHAR(20) NOT NULL,
            chiave         VARCHAR(255) NOT NULL,
            chiave_ridotta VARCHAR(255) NOT NULL DEFAULT '',
            larghezza      INTEGER NOT NULL DEFAULT 0,
            altezza        INTEGER NOT NULL DEFAULT 0,
            byte           INTEGER NOT NULL DEFAULT 0,
            alt            VARCHAR(250) NOT NULL DEFAULT '',
            alt_en         VARCHAR(250) NOT NULL DEFAULT '',
            nome           VARCHAR(190) NOT NULL DEFAULT '',
            creato_il      VARCHAR(25) NOT NULL DEFAULT ''
        )",
        'blog_revisioni' => "CREATE TABLE blog_revisioni (
            id          $id,
            articolo_id INTEGER NOT NULL,
            tipo        VARCHAR(8) NOT NULL DEFAULT 'salvata',
            dati        MEDIUMTEXT NOT NULL,
            utente_id   INTEGER NULL,
            creato_il   VARCHAR(25) NOT NULL DEFAULT ''
        )",
        'blog_impostazioni' => "CREATE TABLE blog_impostazioni (
            chiave VARCHAR(60) NOT NULL PRIMARY KEY,
            valore TEXT NULL
        )",
    ];
    // Gli indici nascono con la loro tabella (come nelle migrazioni di prima): una seconda esecuzione salta tutto.
    $indici = [
        'blog_articoli'    => ['CREATE INDEX idx_blog_articoli_stato ON blog_articoli(stato, pubblicato_il)'],
        'blog_testi'       => ['CREATE INDEX idx_blog_testi_articolo ON blog_testi(articolo_id, lingua)',
                               'CREATE UNIQUE INDEX uq_blog_testi_slug ON blog_testi(lingua, slug)'],
        'blog_slug_vecchi' => ['CREATE INDEX idx_blog_slug_vecchi ON blog_slug_vecchi(lingua, slug)'],
        'blog_categorie'   => ['CREATE UNIQUE INDEX uq_blog_categorie_slug ON blog_categorie(slug)'],
        'blog_tag'         => ['CREATE UNIQUE INDEX uq_blog_tag_slug ON blog_tag(slug)'],
        'blog_revisioni'   => ['CREATE INDEX idx_blog_revisioni ON blog_revisioni(articolo_id, tipo)'],
    ];
    foreach ($tabelle as $nome => $sql) {
        if (Migrator::tableExists($nome)) continue;
        // SQLite accetta MEDIUMTEXT come nome di tipo (affinità TEXT): lo stesso schema per tutti e due.
        $pdo->exec($sql);
        foreach ($indici[$nome] ?? [] as $i) $pdo->exec($i);
    }
};
