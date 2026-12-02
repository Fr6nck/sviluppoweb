<?php
/**
 * 9Y · Il Blog: Amministrazione → Blog (articoli, categorie e tag, libreria delle foto, impostazioni, assistente)
 * e le pagine pubbliche (/blog e /en/blog: elenco, ricerca, categorie, tag, archivi per mese, articoli, feed RSS).
 * $r è il Router creato in public/index.php.
 */

use MHW\{Auth, Blog, BlogAssistente, Db, Installer, LinguaSito, Log, RateLimit, Seo, Support, View};

// =================================================================== amministrazione

/** L'editor (nuovo, modifica, o di nuovo dopo un errore con i valori mandati). */
$editorBlog = function (array $v, ?array $a = null, array $extra = []): never {
    View::out('admin/blog_editor', [
        'v' => $v, 'a' => $a, 'categorie' => Blog::tutteLeCategorie(), 'libreria' => Blog::libreria(),
        'tuttiTag' => array_column(Blog::tuttiITag(), 'nome'), 'revisioni' => $a ? count(Blog::revisioni((int) $a['id'])) : 0,
        'auto' => $a ? Blog::autosalvataggio((int) $a['id']) : null, 'prossima' => Blog::prossimaUscita(),
        'nav' => 'blog', 'title' => $v['id'] ? 'Modifica l\'articolo' : 'Nuovo articolo',
    ] + $extra, 'layout/cms');
};
$idBlog = function (array $a): int {
    if (!ctype_digit((string) ($a['id'] ?? ''))) { http_response_code(404); View::out('pub/404', []); }
    return (int) $a['id'];
};

$r->get('/admin/blog', function () {
    Auth::requireAdmin();
    Blog::pubblicaProgrammati();
    $f = ['stato' => (string) ($_GET['stato'] ?? ''), 'categoria' => (int) ($_GET['categoria'] ?? 0), 'mese' => (string) ($_GET['mese'] ?? ''), 'q' => mb_substr(trim((string) ($_GET['q'] ?? '')), 0, 100)];
    View::out('admin/blog', ['f' => $f, 'elenco' => Blog::elencoAdmin($f, max(1, (int) ($_GET['pagina'] ?? 1))), 'conta' => Blog::contaStati(),
        'categorie' => Blog::tutteLeCategorie(), 'mesi' => Blog::mesiAdmin(), 'calendario' => Blog::calendario(8), 'prossima' => Blog::prossimaUscita(),
        'nav' => 'blog', 'title' => 'Blog'], 'layout/cms');
});

$r->get('/admin/blog/nuovo', function () use ($editorBlog) {
    Auth::requireAdmin();
    $v = Blog::moduloDaArticolo(null);
    if (($c = (int) ($_GET['categoria'] ?? 0)) && Blog::categoria($c)) $v['categoria_id'] = $c;
    // Dal calendario: «Libera · scrivi per martedì 8» porta già la data di uscita.
    if (Blog::daLocale((string) ($_GET['data'] ?? '')) !== '') $v['data'] = (string) $_GET['data'];
    $editorBlog($v);
});

/* Salva: bozza, pubblica (subito o programmata) o aggiorna. Con un errore si ridisegna l'editor con tutto quello che era scritto. */
$r->post('/admin/blog/salva', function () use ($editorBlog) {
    $admin = Auth::requireAdmin();
    $id = (int) ($_POST['id'] ?? 0);
    $prima = $id ? Blog::perEditor($id) : null;
    try {
        $esito = Blog::salva($_POST, (int) $admin['id']);
    } catch (\Throwable $e) {
        $msg = $e instanceof \RuntimeException ? $e->getMessage() : 'Non salvato (codice ' . Log::exception($e, 'blog: salva') . '). Il testo è ancora qui sotto: riprova.';
        Support::flash($msg, 'err');
        $editorBlog(Blog::moduloDaPost($_POST, $prima ?? []), $prima, ['errore' => $msg]);
    }
    Auth::audit('blog.save', null, ['id' => $esito['id'], 'stato' => $esito['stato']]);
    $msg = match ($esito['stato']) {
        'pubblicato' => $esito['uscito'] ? 'Articolo pubblicato: è sul sito.' : 'Articolo aggiornato.',
        'programmato' => 'Articolo programmato: esce ' . Blog::dataOra((string) Db::val('SELECT pubblicato_il FROM blog_articoli WHERE id = ?', [$esito['id']])) . ' (ora italiana).',
        default => 'Bozza salvata' . ($prima && in_array($prima['stato'], ['pubblicato', 'programmato'], true) ? ': l\'articolo non è più sul sito.' : '.'),
    };
    Support::flash($msg . ($esito['avvisi'] ? ' ' . implode(' ', $esito['avvisi']) : ''), $esito['avvisi'] ? 'avviso' : 'ok');
    Support::redirect('/admin/blog/' . $esito['id']);
});

/* L'anteprima di quello che c'è nell'editor, senza salvare (nuova scheda). */
$r->post('/admin/blog/anteprima', function () {
    Auth::requireAdmin();
    $id = (int) ($_POST['id'] ?? 0);
    $prima = $id ? Blog::perEditor($id) : null;
    $l = ($_POST['anteprima_lingua'] ?? '') === 'en' ? 'en' : 'it';
    $v = Blog::moduloDaPost($_POST, $prima ?? []);
    if ($l === 'en' && trim($v['en']['titolo']) === '' && !$v['en']['blocchi']) $l = 'it';
    LinguaSito::imposta($l);
    View::out('pub/blog_anteprima', ['a' => Blog::anteprima($v, $l), 'lingua' => $l, 'anteprima' => true, 'correlati' => [], 'vicini' => [null, null],
        'title' => 'Anteprima: ' . ($v[$l]['titolo'] ?: 'senza titolo')]);
});

/* La foto caricata dall'editor o dalla libreria: JSON per l'editor, altrimenti torna alla libreria. */
$r->post('/admin/blog/foto', function () {
    Auth::requireAdmin();
    $json = ($_SERVER['HTTP_X_MHW_BLOG'] ?? '') === '1';
    try {
        if (!RateLimit::hit('blog-foto:' . (int) Auth::user()['id'], 120, 3600)) throw new \RuntimeException('Troppe foto in poco tempo: aspetta qualche minuto.');
        if (empty($_FILES['foto']) || !is_array($_FILES['foto'])) throw new \RuntimeException('Scegli una foto (JPG, PNG o WebP).');
        $id = Blog::carica($_FILES['foto'], (string) ($_POST['alt'] ?? ''), (string) ($_POST['alt_en'] ?? ''));
        Auth::audit('blog.photo', null, ['id' => $id]);
        $m = Blog::immagine($id);
        if ($json) Support::json(['ok' => true, 'foto' => $m]);
        Support::flash('Foto caricata nella libreria.' . (trim((string) ($_POST['alt'] ?? '')) === '' ? ' Scrivi il testo alternativo: serve a chi non vede la foto e a Google.' : ''));
    } catch (\Throwable $e) {
        $msg = $e instanceof \RuntimeException ? $e->getMessage() : 'Foto non caricata (codice ' . Log::exception($e, 'blog: foto') . ').';
        if ($json) Support::json(['ok' => false, 'errore' => $msg], 422);
        Support::flash($msg, 'err');
    }
    Support::redirect('/admin/blog/foto');
});

$r->get('/admin/blog/foto', function () {
    Auth::requireAdmin();
    $foto = Blog::libreria();
    foreach ($foto as &$x) $x['usi'] = Blog::usiFoto((int) $x['id']);
    unset($x);
    View::out('admin/blog_foto', ['foto' => $foto, 'nav' => 'blog', 'title' => 'Blog · Libreria delle foto'], 'layout/cms');
});

$r->post('/admin/blog/foto/{id}', function (array $a) use ($idBlog) {
    Auth::requireAdmin();
    Blog::aggiornaAlt($idBlog($a), (string) ($_POST['alt'] ?? ''), (string) ($_POST['alt_en'] ?? ''));
    Support::flash('Testo alternativo salvato.');
    Support::redirect('/admin/blog/foto#foto-' . (int) $a['id']);
});

$r->post('/admin/blog/foto/{id}/elimina', function (array $a) use ($idBlog) {
    Auth::requireAdmin();
    try { Blog::eliminaFoto($idBlog($a)); Auth::audit('blog.photo.delete', null, ['id' => (int) $a['id']]); Support::flash('Foto eliminata.'); }
    catch (\RuntimeException $e) { Support::flash($e->getMessage(), 'err'); }
    Support::redirect('/admin/blog/foto');
});

$r->get('/admin/blog/categorie', function () {
    Auth::requireAdmin();
    View::out('admin/blog_categorie', ['categorie' => Blog::tutteLeCategorie(), 'tag' => Blog::tuttiITag(), 'nav' => 'blog', 'title' => 'Blog · Categorie e tag'], 'layout/cms');
});

$r->post('/admin/blog/categorie', function () {
    Auth::requireAdmin();
    try { $id = Blog::salvaCategoria($_POST); Auth::audit('blog.category', null, ['id' => $id]); Support::flash('Categoria salvata.'); }
    catch (\RuntimeException $e) { Support::flash($e->getMessage(), 'err'); }
    Support::redirect('/admin/blog/categorie');
});

$r->post('/admin/blog/categorie/{id}/elimina', function (array $a) use ($idBlog) {
    Auth::requireAdmin();
    Blog::eliminaCategoria($idBlog($a));
    Auth::audit('blog.category.delete', null, ['id' => (int) $a['id']]);
    Support::flash('Categoria eliminata: i suoi articoli restano, senza categoria.');
    Support::redirect('/admin/blog/categorie');
});

$r->post('/admin/blog/tag/{id}', function (array $a) use ($idBlog) {
    Auth::requireAdmin();
    try { Blog::salvaTag($idBlog($a), (string) ($_POST['nome'] ?? ''), (string) ($_POST['nome_en'] ?? '')); Support::flash('Tag salvato.'); }
    catch (\RuntimeException $e) { Support::flash($e->getMessage(), 'err'); }
    Support::redirect('/admin/blog/categorie#tag');
});

$r->post('/admin/blog/tag/{id}/elimina', function (array $a) use ($idBlog) {
    Auth::requireAdmin();
    Blog::eliminaTag($idBlog($a));
    Support::flash('Tag eliminato dagli articoli.');
    Support::redirect('/admin/blog/categorie#tag');
});

$r->any('/admin/blog/impostazioni', function () {
    Auth::requireAdmin();
    $errori = [];
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        $errori = Blog::salvaImpostazioni($_POST);
        if (!$errori) {
            Auth::audit('blog.settings');
            try { Seo::scriviFile(); } catch (\Throwable $e) { Log::exception($e, 'blog: impostazioni'); }
            Support::flash('Impostazioni del blog salvate.');
            Support::redirect('/admin/blog/impostazioni');
        }
        Support::flash(implode(' ', $errori), 'err');
    }
    View::out('admin/blog_impostazioni', ['errori' => $errori, 'nav' => 'blog', 'title' => 'Blog · Impostazioni'], 'layout/cms');
});

/* L'assistente: risponde in JSON all'editor, che riempie i campi. Non salva mai niente. */
$r->post('/admin/blog/assistente', function () {
    $admin = Auth::requireAdmin();
    @set_time_limit(190);
    if (!RateLimit::hit('blog-assistente:' . (int) $admin['id'], 40, 3600)) Support::json(['ok' => false, 'errore' => 'Troppe richieste all\'assistente in un\'ora: aspetta un po\'.'], 429);
    $compito = (string) ($_POST['compito'] ?? '');
    $l = 'it';
    $x = is_array($_POST[$l] ?? null) ? $_POST[$l] : [];
    $in = ['argomento' => $_POST['argomento'] ?? '', 'scaletta' => $_POST['scaletta'] ?? '', 'lunghezza' => $_POST['lunghezza'] ?? '', 'note' => $_POST['note'] ?? '',
           'titolo' => $x['titolo'] ?? '', 'riassunto' => $x['riassunto'] ?? '', 'seo_titolo' => $x['seo_titolo'] ?? '', 'seo_descrizione' => $x['seo_descrizione'] ?? '',
           'blocchi' => is_array($x['b'] ?? null) ? array_values($x['b']) : []];
    try {
        $out = BlogAssistente::esegui($compito, $in);
        Auth::audit('blog.assistant', null, ['compito' => mb_substr($compito, 0, 20)]);
        Support::json(['ok' => true, 'risultato' => $out]);
    } catch (\Throwable $e) {
        Support::json(['ok' => false, 'errore' => $e instanceof \RuntimeException ? $e->getMessage() : 'L\'assistente non ha risposto (codice ' . Log::exception($e, 'blog: assistente') . ').'], 422);
    }
});

/* Le azioni su più articoli dall'elenco: cestino, ripristino, eliminazione definitiva, pubblicazione delle bozze. */
$r->post('/admin/blog/azioni', function () {
    $admin = Auth::requireAdmin();
    $ids = array_values(array_unique(array_filter(array_map('intval', (array) ($_POST['ids'] ?? [])))));
    $azione = (string) ($_POST['azione'] ?? '');
    $torna = '/admin/blog' . (($s = (string) ($_POST['torna_stato'] ?? '')) !== '' && isset(Blog::STATI[$s]) ? '?stato=' . $s : '');
    if (!$ids || !in_array($azione, ['cestina', 'ripristina', 'elimina', 'pubblica'], true)) { Support::flash('Scegli almeno un articolo e un\'azione.', 'avviso'); Support::redirect($torna); }
    $fatti = 0; $errori = [];
    foreach ($ids as $id) {
        try {
            switch ($azione) {
                case 'cestina': Blog::cestina($id); $fatti++; break;
                case 'ripristina': Blog::ripristina($id); $fatti++; break;
                case 'elimina': if (Blog::elimina($id)) $fatti++; break;
                case 'pubblica':
                    $a = Blog::perEditor($id);
                    if (!$a || $a['stato'] !== 'bozza') break;
                    $v = Blog::moduloDaArticolo($a);
                    foreach (Blog::LINGUE as $l) { $v[$l]['b'] = $v[$l]['blocchi']; unset($v[$l]['blocchi']); }
                    Blog::salva($v + ['azione' => 'pubblica'], (int) $admin['id']); $fatti++;
                    break;
            }
        } catch (\RuntimeException $e) { $errori[] = '«' . (string) Db::val("SELECT titolo FROM blog_testi WHERE articolo_id = ? AND lingua = 'it'", [$id], '#' . $id) . '»: ' . $e->getMessage(); }
    }
    Auth::audit('blog.bulk', null, ['azione' => $azione, 'n' => $fatti]);
    $nomi = ['cestina' => ['spostato nel cestino', 'spostati nel cestino'], 'ripristina' => ['ripristinato come bozza', 'ripristinati come bozza'],
             'elimina' => ['eliminato per sempre', 'eliminati per sempre'], 'pubblica' => ['pubblicato', 'pubblicati']];
    Support::flash(($fatti === 1 ? '1 articolo ' . $nomi[$azione][0] : $fatti . ' articoli ' . $nomi[$azione][1]) . '.' . ($errori ? ' Non fatti: ' . implode(' ', $errori) : ''), $errori ? 'avviso' : 'ok');
    Support::redirect($torna);
});

$r->post('/admin/blog/{id}/cestina', function (array $a) use ($idBlog) {
    Auth::requireAdmin();
    Blog::cestina($idBlog($a));
    Auth::audit('blog.trash', null, ['id' => (int) $a['id']]);
    Support::flash('Articolo spostato nel cestino: non si vede più sul sito. Lo puoi ripristinare dal cestino.');
    Support::redirect('/admin/blog');
});

$r->post('/admin/blog/{id}/ripristina', function (array $a) use ($idBlog) {
    Auth::requireAdmin();
    Blog::ripristina($idBlog($a));
    Auth::audit('blog.restore', null, ['id' => (int) $a['id']]);
    Support::flash('Articolo ripristinato come bozza: ripubblicalo dall\'editor quando vuoi.');
    Support::redirect('/admin/blog/' . (int) $a['id']);
});

$r->post('/admin/blog/{id}/elimina', function (array $a) use ($idBlog) {
    Auth::requireAdmin();
    $ok = Blog::elimina($idBlog($a));
    if ($ok) Auth::audit('blog.delete', null, ['id' => (int) $a['id']]);
    Support::flash($ok ? 'Articolo eliminato per sempre (le sue foto restano nella libreria).' : 'Si elimina per sempre solo un articolo che è nel cestino.', $ok ? 'ok' : 'err');
    Support::redirect('/admin/blog?stato=cestino');
});

$r->post('/admin/blog/{id}/duplica', function (array $a) use ($idBlog) {
    $admin = Auth::requireAdmin();
    try { $nuovo = Blog::duplica($idBlog($a), (int) $admin['id']); }
    catch (\RuntimeException $e) { Support::flash($e->getMessage(), 'err'); Support::redirect('/admin/blog'); }
    Auth::audit('blog.duplicate', null, ['id' => (int) $a['id'], 'nuovo' => $nuovo]);
    Support::flash('Copia creata come bozza: cambia titolo e testo prima di pubblicarla.');
    Support::redirect('/admin/blog/' . $nuovo);
});

$r->post('/admin/blog/{id}/autosalva', function (array $a) use ($idBlog) {
    $admin = Auth::requireAdmin();
    try { Blog::autosalva($idBlog($a), $_POST, (int) $admin['id']); }
    catch (\Throwable $e) { Support::json(['ok' => false, 'errore' => $e instanceof \RuntimeException ? $e->getMessage() : 'Salvataggio automatico non riuscito.'], 422); }
    Support::json(['ok' => true, 'ora' => (new \DateTimeImmutable('now', new \DateTimeZone(Blog::FUSO)))->format('H:i')]);
});

$r->get('/admin/blog/{id}/anteprima', function (array $a) use ($idBlog) {
    Auth::requireAdmin();
    $art = Blog::perEditor($idBlog($a));
    if (!$art) { http_response_code(404); View::out('pub/404', []); }
    $l = ($_GET['lingua'] ?? '') === 'en' && $art['testi']['en'] ? 'en' : 'it';
    LinguaSito::imposta($l);
    View::out('pub/blog_anteprima', ['a' => Blog::anteprima(Blog::moduloDaArticolo($art), $l), 'lingua' => $l, 'anteprima' => true, 'correlati' => [], 'vicini' => [null, null],
        'title' => 'Anteprima: ' . (string) ($art['testi'][$l]['titolo'] ?? '')]);
});

$r->get('/admin/blog/{id}/revisioni', function (array $a) use ($idBlog) {
    Auth::requireAdmin();
    $id = $idBlog($a);
    $art = Blog::perEditor($id);
    if (!$art) { http_response_code(404); View::out('pub/404', []); }
    $rev = Blog::revisioni($id);
    $scelta = null;
    foreach ($rev as $x) if ((int) $x['id'] === (int) ($_GET['r'] ?? 0)) $scelta = $x;
    View::out('admin/blog_revisioni', ['art' => $art, 'revisioni' => $rev, 'scelta' => $scelta ?? ($rev[1] ?? null), 'attuale' => Blog::istantanea($id),
        'nav' => 'blog', 'title' => 'Blog · Revisioni'], 'layout/cms');
});

$r->post('/admin/blog/revisioni/{id}/ripristina', function (array $a) use ($idBlog) {
    $admin = Auth::requireAdmin();
    try { $art = Blog::ripristinaRevisione($idBlog($a), (int) $admin['id']); }
    catch (\RuntimeException $e) { Support::flash($e->getMessage(), 'err'); Support::redirect('/admin/blog'); }
    Auth::audit('blog.revision.restore', null, ['revisione' => (int) $a['id'], 'id' => $art]);
    Support::flash('Revisione ripristinata: l\'articolo è tornato com\'era. La versione di prima resta tra le revisioni.');
    Support::redirect('/admin/blog/' . $art);
});

$r->get('/admin/blog/{id}', function (array $a) use ($editorBlog, $idBlog) {
    Auth::requireAdmin();
    $art = Blog::perEditor($idBlog($a));
    if (!$art) { Support::flash('Questo articolo non esiste più.', 'err'); Support::redirect('/admin/blog'); }
    $v = Blog::moduloDaArticolo($art);
    // «Ripristina il salvataggio automatico»: i valori salvati dall'editor al posto di quelli dell'ultimo salvataggio vero.
    if (($_GET['auto'] ?? '') === '1' && ($auto = Blog::autosalvataggio((int) $art['id']))) {
        $v = array_replace($v, Blog::comeModulo((array) $auto['dati']));
        Support::flash('Ripresi i testi del salvataggio automatico delle ' . substr(Blog::aLocale((string) $auto['creato_il']), 11) . ': controlla e salva.', 'avviso');
    }
    $editorBlog($v, $art);
});

// =================================================================== sito pubblico

$guardBlog = function (string $lingua): void {
    if (!Installer::installed()) { if (Installer::segnato()) Installer::nonRaggiungibile(); Support::redirect('/installa'); }
    LinguaSito::imposta($lingua);
    $u = Auth::user();
    // Spento in Impostazioni: il sito non lo mostra (l'amministratore lo vede lo stesso, per controllare prima di accenderlo).
    if (!Blog::attivo() && !($u && ($u['role'] ?? '') === 'admin' && Blog::disponibile())) { http_response_code(404); View::out('pub/404', []); }
    Blog::pubblicaProgrammati();
};

/** Le pagine elenco: tutti gli articoli, una categoria, un tag, un mese, una ricerca. */
$elencoBlog = function (string $lingua, string $tipo, ?array $cosa = null, string $mese = '') use ($guardBlog): never {
    $guardBlog($lingua);
    $en = $lingua === 'en';
    $q = $tipo === 'tutti' ? mb_substr(trim((string) ($_GET['q'] ?? '')), 0, 100) : '';
    if ($q !== '') $tipo = 'cerca';
    $filtri = match ($tipo) { 'categoria' => ['categoria' => (int) $cosa['id']], 'tag' => ['tag' => (int) $cosa['id']], 'mese' => ['mese' => $mese], 'cerca' => ['q' => $q], default => [] };
    $pagina = max(1, (int) ($_GET['pagina'] ?? 1));
    $elenco = Blog::elenco($lingua, $filtri, $pagina);
    if ($tipo !== 'cerca' && $elenco['totale'] === 0 && $tipo !== 'tutti') { http_response_code(404); View::out('pub/404', []); }
    if ($tipo === 'tutti' && $elenco['totale'] === 0 && $en) { http_response_code(404); View::out('pub/404', []); }
    $titoloBlog = Blog::imp($en ? 'titolo_en' : 'titolo');
    [$h1, $sopra, $descr, $percorso] = match ($tipo) {
        'categoria' => [Blog::nomeCategoria($cosa, $lingua), $en ? 'Category' : 'Categoria', trim((string) ($en ? ($cosa['descrizione_en'] ?: '') : ($cosa['descrizione'] ?? ''))), Blog::percorsoCategoria($lingua, $cosa)],
        'tag' => ['#' . Blog::nomeTag($cosa, $lingua), 'Tag', '', Blog::percorsoTag($lingua, $cosa)],
        'mese' => [Blog::nomeMese($mese, $lingua), $en ? 'Archive' : 'Archivio', '', Blog::percorsoMese($lingua, $mese)],
        'cerca' => [($en ? 'Search: ' : 'Cerca: ') . '«' . $q . '»', $titoloBlog, '', Blog::base($lingua)],
        default => [$titoloBlog, '', Blog::imp($en ? 'intro_en' : 'intro'), Blog::base($lingua)],
    };
    $nomeSito = Seo::get('az.nome') ?: 'Welcome MyHouse';
    $pag = $elenco['pagina'] > 1 ? ($en ? ' · page ' : ' · pagina ') . $elenco['pagina'] : '';
    $pk = $en ? 'en-blog' : 'blog';
    $titolo = $tipo === 'tutti' && $elenco['pagina'] === 1 ? Seo::titolo($pk, $titoloBlog . ' | ' . $nomeSito) : $h1 . $pag . ' · ' . $titoloBlog . ' | ' . $nomeSito;
    if ($tipo === 'tutti' && ($d = trim(Seo::get("p.$pk.descrizione"))) !== '') $descr = $d;
    // Nei motori: la prima pagina del blog e le categorie; tag, mesi, ricerche e pagine successive no (noindex, follow).
    $indicizza = in_array($tipo, ['tutti', 'categoria'], true) && $elenco['pagina'] === 1 && ($tipo !== 'tutti' || Seo::indicizza($pk));
    $percorsoPagina = $percorso . ($elenco['pagina'] > 1 ? '?pagina=' . $elenco['pagina'] : '');
    $sito = Seo::assoluto('/');
    $briciole = [['@type' => 'ListItem', 'position' => 1, 'name' => $nomeSito, 'item' => Seo::assoluto($en ? '/en' : '/')],
                 ['@type' => 'ListItem', 'position' => 2, 'name' => $titoloBlog, 'item' => Seo::assoluto(Blog::base($lingua))]];
    if ($tipo !== 'tutti' && $tipo !== 'cerca') $briciole[] = ['@type' => 'ListItem', 'position' => 3, 'name' => $h1, 'item' => Seo::assoluto($percorso)];
    $json = [['@context' => 'https://schema.org', '@graph' => [
        ['@type' => $tipo === 'tutti' ? 'Blog' : 'CollectionPage', '@id' => Seo::assoluto($percorso) . '#pagina', 'url' => Seo::assoluto($percorso), 'name' => $h1,
         'description' => $descr, 'inLanguage' => $en ? 'en-GB' : 'it-IT', 'isPartOf' => ['@id' => $sito . '#sito'], 'publisher' => ['@id' => $sito . '#organizzazione']],
        ['@type' => 'BreadcrumbList', 'itemListElement' => $briciole]]]];
    $gemelli = $tipo === 'tutti' && Blog::quanti('it') > 0 && Blog::quanti('en') > 0 ? ['it' => '/blog', 'en' => '/en/blog'] : [];
    $feed = '<link rel="alternate" type="application/rss+xml" title="' . Support::e($titoloBlog . ' · ' . $nomeSito) . '" href="' . Support::e(Seo::assoluto(Blog::feed($lingua))) . "\">\n";
    View::out('pub/blog', [
        'lingua' => $lingua, 'tipo' => $tipo, 'h1' => $h1, 'sopra' => $sopra, 'intro' => $descr, 'q' => $q, 'elenco' => $elenco, 'percorso' => $percorso,
        'categorie' => Blog::categorieConArticoli($lingua), 'tagUsati' => Blog::tagUsati($lingua, 24), 'mesi' => Blog::mesi($lingua),
        'coppiaLingue' => $gemelli ?: null,
        'testaSeo' => Seo::testa(['titolo' => $titolo, 'descrizione' => $descr, 'percorso' => $percorsoPagina, 'indicizza' => $indicizza, 'lingua' => $lingua,
                                  'gemelli' => $gemelli, 'json' => $json, 'extra' => $feed]),
    ]);
};

$articoloBlog = function (string $lingua, string $slug) use ($guardBlog): never {
    $guardBlog($lingua);
    $a = Blog::articolo($lingua, $slug);
    if (!$a) {
        if (($nuovo = Blog::slugNuovo($lingua, $slug)) !== null) { header('Location: ' . Support::url(Blog::percorso($lingua, $nuovo)), true, 301); exit; }
        http_response_code(404); View::out('pub/404', []);
    }
    $en = $lingua === 'en';
    $nomeSito = Seo::get('az.nome') ?: 'Welcome MyHouse';
    $base = $a['seo_titolo'] !== '' ? $a['seo_titolo'] : $a['titolo'];
    $titolo = mb_strlen($base . ' | ' . $nomeSito) <= 70 ? $base . ' | ' . $nomeSito : $base;
    $descr = $a['seo_descrizione'] !== '' ? $a['seo_descrizione'] : ($a['riassunto'] !== '' ? $a['riassunto'] : mb_substr(preg_replace('/\s+/u', ' ', $a['testo']) ?? '', 0, 155));
    $url = Seo::assoluto($a['percorso']);
    $sito = Seo::assoluto('/');
    $autore = Blog::imp('autore');
    $img = $a['immagine'];
    $post = array_filter([
        '@type' => 'BlogPosting', '@id' => $url . '#articolo', 'mainEntityOfPage' => $url, 'url' => $url, 'headline' => mb_substr($a['titolo'], 0, 110),
        'description' => $descr, 'inLanguage' => $en ? 'en-GB' : 'it-IT', 'datePublished' => $a['pubblicato_il'],
        'dateModified' => $a['aggiornato_il'] > $a['pubblicato_il'] ? $a['aggiornato_il'] : $a['pubblicato_il'],
        'author' => $autore === $nomeSito || str_contains($autore, $nomeSito) ? ['@id' => $sito . '#organizzazione'] : ['@type' => 'Person', 'name' => $autore],
        'publisher' => ['@id' => $sito . '#organizzazione'], 'isPartOf' => ['@id' => Seo::assoluto(Blog::base($lingua)) . '#pagina'],
        'image' => $img ? Seo::conOrigine($img['url']) : '', 'articleSection' => $a['categoria']['nome'] ?? '',
        'keywords' => implode(', ', array_column($a['tag'], 'nome')), 'wordCount' => $a['parole'],
    ], fn($x) => $x !== '' && $x !== [] && $x !== 0);
    $briciole = [['@type' => 'ListItem', 'position' => 1, 'name' => $nomeSito, 'item' => Seo::assoluto($en ? '/en' : '/')],
                 ['@type' => 'ListItem', 'position' => 2, 'name' => Blog::imp($en ? 'titolo_en' : 'titolo'), 'item' => Seo::assoluto(Blog::base($lingua))]];
    if ($a['categoria']) $briciole[] = ['@type' => 'ListItem', 'position' => 3, 'name' => $a['categoria']['nome'], 'item' => Seo::assoluto($a['categoria']['percorso'])];
    $briciole[] = ['@type' => 'ListItem', 'position' => count($briciole) + 1, 'name' => $a['titolo'], 'item' => $url];
    $json = [['@context' => 'https://schema.org', '@graph' => [$post, ['@type' => 'BreadcrumbList', 'itemListElement' => $briciole]]]];
    if ($a['domande']) $json[] = ['@context' => 'https://schema.org', '@type' => 'FAQPage', 'inLanguage' => $en ? 'en-GB' : 'it-IT',
        'mainEntity' => array_map(fn($d) => ['@type' => 'Question', 'name' => $d[0], 'acceptedAnswer' => ['@type' => 'Answer', 'text' => $d[1]]], $a['domande'])];
    $gemelli = $a['gemello'] ? [$lingua => $a['percorso'], ($en ? 'it' : 'en') => $a['gemello']] : [];
    $titoloBlog = Blog::imp($en ? 'titolo_en' : 'titolo');
    $feed = '<link rel="alternate" type="application/rss+xml" title="' . Support::e($titoloBlog . ' · ' . $nomeSito) . '" href="' . Support::e(Seo::assoluto(Blog::feed($lingua))) . "\">\n";
    View::out('pub/blog_articolo', [
        'a' => $a, 'lingua' => $lingua, 'anteprima' => false, 'correlati' => Blog::correlati($a, 3), 'vicini' => Blog::vicini($a),
        'coppiaLingue' => $gemelli ? ['it' => $gemelli['it'], 'en' => $gemelli['en']] : null,
        'testaSeo' => Seo::testa(['titolo' => $titolo, 'titolo_social' => $a['titolo'], 'descrizione' => $descr, 'percorso' => $a['percorso'], 'indicizza' => Blog::attivo(),
            'lingua' => $lingua, 'gemelli' => $gemelli, 'immagine' => $img,
            'articolo' => ['pubblicato' => $a['pubblicato_il'], 'modificato' => $a['aggiornato_il'], 'sezione' => $a['categoria']['nome'] ?? '', 'tag' => array_column($a['tag'], 'nome')],
            'json' => $json, 'extra' => $feed]),
    ]);
};

$feedBlog = function (string $lingua) use ($guardBlog): never {
    $guardBlog($lingua);
    header('Content-Type: application/rss+xml; charset=utf-8');
    header('X-Content-Type-Options: nosniff');
    echo Blog::rss($lingua); exit;
};

/* Le foto del blog a un indirizzo del sito che non scade (Blog::immagine): senza sessione né cookie (public/index.php),
   con la cache lunga del browser e senza il divieto di indicizzazione delle guide. La stessa per /blog e /en/blog. */
$r->get('/blog/foto/{nome}', function (array $a) {
    if (!preg_match('/^(\d{1,9})-(g|p)\.(jpg|jpeg|png|webp)$/', (string) $a['nome'], $m) || !Installer::installed()
        || !($f = Blog::fotoBytes((int) $m[1], $m[2], $m[3]))) { http_response_code(404); exit; }
    foreach (['Cache-Control', 'Pragma', 'Expires', 'X-LiteSpeed-Cache-Control'] as $h) header_remove($h);
    header('Content-Type: ' . $f[1]);
    header('Cache-Control: public, max-age=31536000, immutable');
    header('X-Content-Type-Options: nosniff');
    header('Content-Length: ' . strlen($f[0]));
    echo $f[0]; exit;
});

foreach (['it' => ['/blog', '/categoria/', '/archivio/'], 'en' => ['/en/blog', '/category/', '/archive/']] as $lin => [$base, $cat, $arch]) {
    $r->get($base, fn() => $elencoBlog($lin, 'tutti'));
    $r->get($base . '/feed', fn() => $feedBlog($lin));
    $r->get($base . $cat . '{slug}', function (array $a) use ($lin, $elencoBlog, $guardBlog) {
        $guardBlog($lin);
        $c = Blog::categoriaDaSlug($lin, (string) $a['slug']);
        if (!$c) { http_response_code(404); View::out('pub/404', []); }
        $elencoBlog($lin, 'categoria', $c);
    });
    $r->get($base . '/tag/{slug}', function (array $a) use ($lin, $elencoBlog, $guardBlog) {
        $guardBlog($lin);
        $t = Blog::tagDaSlug((string) $a['slug']);
        if (!$t) { http_response_code(404); View::out('pub/404', []); }
        $elencoBlog($lin, 'tag', $t);
    });
    $r->get($base . $arch . '{anno}/{mese}', function (array $a) use ($lin, $elencoBlog) {
        if (!preg_match('/^\d{4}$/', (string) $a['anno']) || !preg_match('/^(0[1-9]|1[0-2])$/', (string) $a['mese'])) { http_response_code(404); View::out('pub/404', []); }
        $elencoBlog($lin, 'mese', null, $a['anno'] . '-' . $a['mese']);
    });
    $r->get($base . '/{slug}', fn(array $a) => $articoloBlog($lin, (string) $a['slug']));
}
