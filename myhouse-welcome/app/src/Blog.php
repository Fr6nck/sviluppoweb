<?php
namespace MHW;

/**
 * 9Y — Il Blog di Welcome MyHouse: articoli settimanali scritti dall'amministrazione (un solo autore, il nome si sceglie
 * in Blog → Impostazioni), in italiano e, se c'è, in inglese (/blog e /en/blog). Niente commenti.
 *
 * Come funziona (decisioni del titolare, novembre 2026):
 *  - stati come in WordPress: bozza, programmato (data nel futuro: esce da solo), pubblicato, cestino (si ripristina);
 *    un articolo programmato si vede appena passa la sua ora anche senza cron (la condizione è sulla data), e il giro dei
 *    Richiami lo segna «pubblicato», riscrive sitemap e llms.txt e avvisa IndexNow;
 *  - il contenuto è una lista di blocchi (paragrafo, titolo, elenco, immagine, citazione, riquadro, pulsante, domanda e
 *    risposta, separatore) salvata in JSON; nel testo solo **grassetto**, *corsivo* e [link](indirizzo): niente HTML
 *    scritto a mano, quindi niente da ripulire;
 *  - categorie (una per articolo, nome e indirizzo nelle due lingue) e tag; immagine in evidenza e foto dalla libreria
 *    del blog (blog_media, file nello storage); revisioni (le ultime 30) e salvataggio automatico dell'editor;
 *  - gli indirizzi cambiati portano a quello nuovo (301), come fa WordPress;
 *  - l'assistente (Anthropic, la chiave del Concierge AI) propone bozza, titoli, riassunto, testi per Google e la
 *    versione inglese: riempie l'editor, non salva e non pubblica mai niente da solo (BlogAssistente).
 * Le date sono salvate in UTC (come Support::now) e si mostrano e si scrivono nell'ora italiana (FUSO).
 */
final class Blog
{
    public const LINGUE = ['it', 'en'];
    public const STATI = ['bozza' => 'Bozza', 'programmato' => 'Programmato', 'pubblicato' => 'Pubblicato', 'cestino' => 'Nel cestino'];
    public const TIPI = ['paragrafo' => 'Paragrafo', 'titolo' => 'Titolo', 'elenco' => 'Elenco', 'immagine' => 'Immagine', 'citazione' => 'Citazione',
                         'nota' => 'Riquadro', 'pulsante' => 'Pulsante', 'domanda' => 'Domanda e risposta', 'separatore' => 'Separatore'];
    public const FUSO = 'Europe/Rome';
    public const REVISIONI_MAX = 30;
    public const PAROLE_MINUTO = 200;
    public const TITOLO_MAX = 200, RIASSUNTO_MAX = 400, BLOCCHI_MAX = 300, TESTO_MAX = 20000, TAG_MAX = 20;
    /** Gli indirizzi che non possono essere un articolo (sono pagine del blog). */
    public const RISERVATI = ['feed', 'categoria', 'tag', 'archivio', 'cerca', 'category', 'archive', 'search', 'pagina', 'page'];
    public const GIORNI = [1 => 'lunedì', 2 => 'martedì', 3 => 'mercoledì', 4 => 'giovedì', 5 => 'venerdì', 6 => 'sabato', 7 => 'domenica'];
    private const MESI = ['it' => ['gennaio', 'febbraio', 'marzo', 'aprile', 'maggio', 'giugno', 'luglio', 'agosto', 'settembre', 'ottobre', 'novembre', 'dicembre'],
                          'en' => ['January', 'February', 'March', 'April', 'May', 'June', 'July', 'August', 'September', 'October', 'November', 'December']];

    // ------------------------------------------------------------------ impostazioni

    public static function disponibile(): bool { return Migrator::tableExists('blog_articoli'); }

    /** I valori di serie di Blog → Impostazioni. */
    public static function predefinite(): array
    {
        return [
            'attivo' => '1', 'titolo' => 'Blog', 'titolo_en' => 'Blog',
            'intro' => 'Idee, consigli pratici e novità per chi ospita: case vacanza, B&B, affittacamere e agriturismi.',
            'intro_en' => 'Ideas, practical tips and news for hosts: holiday homes, B&Bs, guesthouses and farm stays.',
            'autore' => 'Redazione Welcome MyHouse', 'autore_bio' => '', 'autore_bio_en' => '',
            'per_pagina' => '9', 'giorno' => '2', 'ora' => '09:00', 'cta' => '1', 'indexnow' => '1',
        ];
    }

    private static ?array $imp = null;

    public static function imp(string $k): string
    {
        if (self::$imp === null) {
            self::$imp = [];
            if (Migrator::tableExists('blog_impostazioni')) foreach (Db::all('SELECT chiave, valore FROM blog_impostazioni') as $x) self::$imp[$x['chiave']] = (string) $x['valore'];
        }
        return self::$imp[$k] ?? (self::predefinite()[$k] ?? '');
    }

    /** Salva Blog → Impostazioni (solo le chiavi conosciute). @return string[] gli errori */
    public static function salvaImpostazioni(array $in): array
    {
        $errori = [];
        $v = [];
        foreach (['titolo' => 60, 'titolo_en' => 60, 'intro' => 300, 'intro_en' => 300, 'autore' => 80, 'autore_bio' => 400, 'autore_bio_en' => 400] as $k => $max) {
            $v[$k] = mb_substr(trim(preg_replace('/[\x00-\x09\x0B-\x1F\x7F]/u', '', (string) ($in[$k] ?? '')) ?? ''), 0, $max);
        }
        if ($v['titolo'] === '') $v['titolo'] = 'Blog';
        if ($v['titolo_en'] === '') $v['titolo_en'] = 'Blog';
        if ($v['autore'] === '') $errori[] = 'Scrivi il nome dell\'autore (per esempio «Redazione Welcome MyHouse»).';
        $pp = (int) ($in['per_pagina'] ?? 9);
        $v['per_pagina'] = (string) max(3, min(30, $pp));
        $g = (int) ($in['giorno'] ?? 2);
        $v['giorno'] = (string) (isset(self::GIORNI[$g]) ? $g : 2);
        $ora = (string) ($in['ora'] ?? '09:00');
        if (!preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $ora)) { $errori[] = 'L\'ora delle uscite si scrive come 09:00.'; $ora = self::imp('ora'); }
        $v['ora'] = $ora;
        foreach (['attivo', 'cta', 'indexnow'] as $k) $v[$k] = !empty($in[$k]) ? '1' : '0';
        if ($errori) return $errori;
        Db::tx(function () use ($v) {
            foreach ($v as $k => $x) {
                Db::run('DELETE FROM blog_impostazioni WHERE chiave = ?', [$k]);
                Db::insert('blog_impostazioni', ['chiave' => $k, 'valore' => $x]);
            }
        });
        self::$imp = null;
        return [];
    }

    public static function perPagina(): int { return max(3, min(30, (int) self::imp('per_pagina') ?: 9)); }

    /** Il blog si vede sul sito (acceso in Impostazioni). */
    public static function attivo(): bool { return self::disponibile() && self::imp('attivo') === '1'; }

    /** Il link «Blog» nel menu e nel piè di pagina: blog acceso e almeno un articolo pubblicato in quella lingua. */
    public static function nelMenu(string $lingua = 'it'): bool
    {
        static $c = [];
        if (!self::attivo()) return false;
        return $c[$lingua] ??= self::quanti($lingua) > 0;
    }

    // ------------------------------------------------------------------ percorsi

    public static function base(string $lingua): string { return $lingua === 'en' ? '/en/blog' : '/blog'; }

    public static function percorso(string $lingua, string $slug): string { return self::base($lingua) . '/' . rawurlencode($slug); }

    public static function percorsoCategoria(string $lingua, array $c): string
    {
        return $lingua === 'en' ? '/en/blog/category/' . rawurlencode((string) ($c['slug_en'] ?: $c['slug'])) : '/blog/categoria/' . rawurlencode((string) $c['slug']);
    }

    public static function percorsoTag(string $lingua, array $t): string { return self::base($lingua) . '/tag/' . rawurlencode((string) $t['slug']); }

    public static function percorsoMese(string $lingua, string $mese): string
    {
        [$a, $m] = explode('-', $mese);
        return self::base($lingua) . ($lingua === 'en' ? '/archive/' : '/archivio/') . $a . '/' . $m;
    }

    public static function feed(string $lingua): string { return self::base($lingua) . '/feed'; }

    // ------------------------------------------------------------------ date

    /** «2026-12-08T09:00» (ora italiana, dal campo datetime-local) → UTC come Support::now(); '' se non è una data. */
    public static function daLocale(string $v): string
    {
        $v = trim($v);
        if (!preg_match('/^\d{4}-\d{2}-\d{2}[T ]\d{2}:\d{2}$/', $v)) return '';
        try { $d = new \DateTimeImmutable(str_replace(' ', 'T', $v), new \DateTimeZone(self::FUSO)); }
        catch (\Throwable $e) { return ''; }
        return $d->setTimezone(new \DateTimeZone('UTC'))->format('Y-m-d\TH:i:s\Z');
    }

    /** UTC → il valore del campo datetime-local in ora italiana («2026-12-08T09:00»). */
    public static function aLocale(?string $iso): string
    {
        if (!$iso || !($t = strtotime($iso))) return '';
        return (new \DateTimeImmutable('@' . $t))->setTimezone(new \DateTimeZone(self::FUSO))->format('Y-m-d\TH:i');
    }

    /** «8 dicembre 2026» / «8 December 2026», in ora italiana. */
    public static function data(?string $iso, string $lingua = 'it'): string
    {
        if (!$iso || !($t = strtotime($iso))) return '';
        $d = (new \DateTimeImmutable('@' . $t))->setTimezone(new \DateTimeZone(self::FUSO));
        return (int) $d->format('j') . ' ' . self::MESI[$lingua === 'en' ? 'en' : 'it'][(int) $d->format('n') - 1] . ' ' . $d->format('Y');
    }

    /** «8 dicembre 2026, 09:00» (per l'amministrazione). */
    public static function dataOra(?string $iso): string
    {
        if (!$iso || !($t = strtotime($iso))) return '';
        return self::data($iso) . ', ' . (new \DateTimeImmutable('@' . $t))->setTimezone(new \DateTimeZone(self::FUSO))->format('H:i');
    }

    /** «Novembre 2026» / «November 2026» da «2026-11». */
    public static function nomeMese(string $mese, string $lingua = 'it'): string
    {
        [$a, $m] = array_map('intval', explode('-', $mese . '-0'));
        if ($m < 1 || $m > 12) return $mese;
        return ucfirst(self::MESI[$lingua === 'en' ? 'en' : 'it'][$m - 1]) . ' ' . $a;
    }

    /** Il primo e l'ultimo istante (UTC) di un mese in ora italiana: [da, a). */
    private static function intervalloMese(string $mese): ?array
    {
        if (!preg_match('/^(\d{4})-(\d{2})$/', $mese, $m) || (int) $m[2] < 1 || (int) $m[2] > 12) return null;
        $fuso = new \DateTimeZone(self::FUSO);
        $da = new \DateTimeImmutable($m[1] . '-' . $m[2] . '-01T00:00:00', $fuso);
        $utc = new \DateTimeZone('UTC');
        return [$da->setTimezone($utc)->format('Y-m-d\TH:i:s\Z'), $da->modify('+1 month')->setTimezone($utc)->format('Y-m-d\TH:i:s\Z')];
    }

    // ------------------------------------------------------------------ indirizzi (slug)

    public static function slug(string $s, int $max = 80): string
    {
        $s = \iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', str_replace(['’', "'"], ' ', $s)) ?: $s;
        $s = trim(strtolower(preg_replace('/[^a-zA-Z0-9]+/', '-', $s) ?? ''), '-');
        if (strlen($s) > $max) { $s = substr($s, 0, $max); $s = strrpos($s, '-') > 20 ? substr($s, 0, (int) strrpos($s, '-')) : $s; }
        return trim($s, '-');
    }

    /** Un indirizzo libero in quella lingua (né di un altro articolo né riservato): «titolo», poi «titolo-2»… */
    public static function slugUnico(string $lingua, string $base, int $articoloId = 0): string
    {
        $base = self::slug($base) ?: 'articolo';
        if (in_array($base, self::RISERVATI, true) || ctype_digit($base)) $base .= '-articolo';
        $s = $base; $n = 2;
        while (Db::val('SELECT id FROM blog_testi WHERE lingua = ? AND slug = ? AND articolo_id <> ?', [$lingua, $s, $articoloId])) $s = $base . '-' . $n++;
        return $s;
    }

    // ------------------------------------------------------------------ lettura pubblica

    /** La condizione «si vede sul sito» (con un segnaposto per adesso). */
    private static function visibile(string $a = 'a', string $t = 't'): string
    {
        return "$a.stato IN ('pubblicato', 'programmato') AND $a.pubblicato_il IS NOT NULL AND $a.pubblicato_il <= ? AND $t.pubblica = 1 AND $t.titolo <> ''";
    }

    /** Quanti articoli si vedono in quella lingua. */
    public static function quanti(string $lingua): int
    {
        if (!self::disponibile()) return 0;
        return (int) Db::val('SELECT COUNT(*) FROM blog_articoli a JOIN blog_testi t ON t.articolo_id = a.id AND t.lingua = ? WHERE ' . self::visibile(), [$lingua, Support::now()], 0);
    }

    /** Gli articoli programmati la cui ora è passata diventano «pubblicato» (dal giro dei Richiami e dalle pagine del blog). */
    public static function pubblicaProgrammati(): int
    {
        if (!self::disponibile()) return 0;
        $ora = Support::now();
        $ids = array_map('intval', array_column(Db::all("SELECT id FROM blog_articoli WHERE stato = 'programmato' AND pubblicato_il <= ?", [$ora]), 'id'));
        if (!$ids) return 0;
        Db::run("UPDATE blog_articoli SET stato = 'pubblicato' WHERE stato = 'programmato' AND pubblicato_il <= ?", [$ora]);
        self::dopoPubblicazione($ids, false);
        return count($ids);
    }

    /** Dopo una pubblicazione: sitemap, llms.txt come file veri e l'avviso IndexNow con gli indirizzi degli articoli. */
    public static function dopoPubblicazione(array $ids, bool $daRichiesta = true): void
    {
        try { Seo::scriviFile($daRichiesta); } catch (\Throwable $e) { Log::exception($e, 'Blog: file SEO'); }
        if (self::imp('indexnow') !== '1' || !str_starts_with(Seo::dominio(), 'https://')) return;
        $percorsi = [];
        foreach ($ids as $id) {
            foreach (Db::all('SELECT t.lingua, t.slug FROM blog_testi t JOIN blog_articoli a ON a.id = t.articolo_id WHERE t.articolo_id = ? AND ' . self::visibile(), [(int) $id, Support::now()]) as $x) {
                $percorsi[] = self::percorso($x['lingua'], $x['slug']);
            }
        }
        if ($percorsi) {
            $percorsi[] = self::base('it');
            try { Seo::avvisaIndexNow($percorsi); } catch (\Throwable $e) { Log::exception($e, 'Blog: IndexNow'); }
        }
    }

    /** Le colonne che servono alle schede e alle pagine. */
    private const COLONNE = 'a.id, a.stato, a.pubblicato_il, a.in_evidenza, a.categoria_id, a.immagine_id, a.creato_il, a.aggiornato_il,
        t.lingua, t.slug, t.titolo, t.riassunto, t.parole, t.seo_titolo, t.seo_descrizione';

    /**
     * Gli articoli visibili, filtrati e a pagine. $filtri: categoria (id), tag (id), mese («2026-11»), q (ricerca).
     * @return array{articoli:array,totale:int,pagina:int,pagine:int}
     */
    public static function elenco(string $lingua, array $filtri = [], int $pagina = 1, ?int $perPagina = null, int $escludi = 0): array
    {
        $perPagina ??= self::perPagina();
        $where = self::visibile(); $args = [$lingua, Support::now()];
        if (!empty($filtri['categoria'])) { $where .= ' AND a.categoria_id = ?'; $args[] = (int) $filtri['categoria']; }
        if (!empty($filtri['tag'])) { $where .= ' AND a.id IN (SELECT articolo_id FROM blog_articoli_tag WHERE tag_id = ?)'; $args[] = (int) $filtri['tag']; }
        if (!empty($filtri['mese']) && ($int = self::intervalloMese((string) $filtri['mese']))) { $where .= ' AND a.pubblicato_il >= ? AND a.pubblicato_il < ?'; array_push($args, ...$int); }
        if ($escludi > 0) { $where .= ' AND a.id <> ?'; $args[] = $escludi; }
        foreach (self::parole((string) ($filtri['q'] ?? '')) as $p) {
            $like = '%' . strtr($p, ['!' => '!!', '%' => '!%', '_' => '!_']) . '%';
            $where .= " AND (t.titolo LIKE ? ESCAPE '!' OR t.riassunto LIKE ? ESCAPE '!' OR t.testo LIKE ? ESCAPE '!')";
            array_push($args, $like, $like, $like);
        }
        $da = 'FROM blog_articoli a JOIN blog_testi t ON t.articolo_id = a.id AND t.lingua = ? WHERE ' . $where;
        $totale = (int) Db::val('SELECT COUNT(*) ' . $da, $args, 0);
        $pagine = max(1, (int) ceil($totale / $perPagina));
        $pagina = min(max(1, $pagina), $pagine);
        // «In evidenza» in cima, solo nell'elenco senza filtri (come in WordPress).
        $ordine = array_filter($filtri) ? 'a.pubblicato_il DESC, a.id DESC' : 'a.in_evidenza DESC, a.pubblicato_il DESC, a.id DESC';
        $righe = Db::all('SELECT ' . self::COLONNE . ' ' . $da . ' ORDER BY ' . $ordine . ' LIMIT ' . (int) $perPagina . ' OFFSET ' . (int) (($pagina - 1) * $perPagina), $args);
        return ['articoli' => array_map(fn($r) => self::scheda($r), $righe), 'totale' => $totale, 'pagina' => $pagina, 'pagine' => $pagine];
    }

    /** Le parole di una ricerca (al massimo 6, almeno 2 lettere). */
    public static function parole(string $q): array
    {
        $q = mb_substr(trim($q), 0, 100);
        if ($q === '') return [];
        $p = array_values(array_filter(preg_split('/\s+/u', $q) ?: [], fn($x) => mb_strlen($x) >= 2));
        return array_slice($p, 0, 6);
    }

    /** I dati di una scheda (elenchi, correlati, feed). */
    public static function scheda(array $r): array
    {
        $l = (string) $r['lingua'];
        $cat = self::categoria((int) ($r['categoria_id'] ?? 0));
        return [
            'id' => (int) $r['id'], 'lingua' => $l, 'titolo' => (string) $r['titolo'], 'slug' => (string) $r['slug'],
            'percorso' => self::percorso($l, (string) $r['slug']), 'riassunto' => (string) ($r['riassunto'] ?? ''),
            'pubblicato_il' => (string) $r['pubblicato_il'], 'aggiornato_il' => (string) $r['aggiornato_il'],
            'data' => self::data((string) $r['pubblicato_il'], $l), 'minuti' => self::minuti((int) $r['parole']),
            'in_evidenza' => (bool) $r['in_evidenza'],
            'categoria' => $cat ? ['nome' => self::nomeCategoria($cat, $l), 'percorso' => self::percorsoCategoria($l, $cat)] : null,
            'immagine' => self::immagine((int) ($r['immagine_id'] ?? 0), $l),
        ];
    }

    /** Un articolo visibile per indirizzo, con tutto quello che serve alla pagina; null se non c'è. */
    public static function articolo(string $lingua, string $slug): ?array
    {
        if (!self::disponibile()) return null;
        $r = Db::one('SELECT ' . self::COLONNE . ', t.contenuto, t.testo FROM blog_articoli a JOIN blog_testi t ON t.articolo_id = a.id AND t.lingua = ?
                      WHERE t.slug = ? AND ' . self::visibile(), [$lingua, $slug, Support::now()]);
        return $r ? self::completo($r) : null;
    }

    /** L'articolo come lo vedrebbe un visitatore, dai valori dell'editor non ancora salvati (l'anteprima). */
    public static function anteprima(array $v, string $lingua): array
    {
        $t = $v[$lingua];
        $blocchi = self::normalizzaBlocchi((array) $t['blocchi']);
        $testo = self::testo($blocchi);
        $data = self::daLocale((string) $v['data']) ?: Support::now();
        $x = self::completo(['id' => (int) $v['id'], 'lingua' => $lingua, 'titolo' => $t['titolo'] !== '' ? $t['titolo'] : ($lingua === 'en' ? '(no title)' : '(senza titolo)'),
            'slug' => $t['slug'] !== '' ? $t['slug'] : (self::slug($t['titolo']) ?: 'anteprima'), 'riassunto' => $t['riassunto'], 'pubblicato_il' => $data, 'aggiornato_il' => $data,
            'parole' => self::contaParole($testo), 'in_evidenza' => (int) $v['in_evidenza'], 'categoria_id' => (int) $v['categoria_id'], 'immagine_id' => (int) $v['immagine_id'],
            'seo_titolo' => $t['seo_titolo'], 'seo_descrizione' => $t['seo_descrizione'], 'stato' => (string) $v['stato'],
            'contenuto' => json_encode($blocchi, JSON_UNESCAPED_UNICODE), 'testo' => $testo]);
        $x['tag'] = array_map(fn($n) => ['id' => 0, 'nome' => $n, 'slug' => self::slug($n), 'percorso' => self::percorsoTag($lingua, ['slug' => self::slug($n)])],
                              array_values(array_filter(array_map('trim', explode(',', (string) $v['tag'])))));
        $x['gemello'] = null;
        return $x;
    }

    /** Il nuovo indirizzo di un indirizzo cambiato (per il 301), o null. */
    public static function slugNuovo(string $lingua, string $slug): ?string
    {
        if (!self::disponibile()) return null;
        $id = (int) Db::val('SELECT articolo_id FROM blog_slug_vecchi WHERE lingua = ? AND slug = ? ORDER BY id DESC', [$lingua, $slug], 0);
        if (!$id) return null;
        $nuovo = Db::val('SELECT t.slug FROM blog_testi t JOIN blog_articoli a ON a.id = t.articolo_id WHERE t.articolo_id = ? AND t.lingua = ? AND ' . self::visibile(), [$id, $lingua, Support::now()]);
        return $nuovo !== null && $nuovo !== $slug ? (string) $nuovo : null;
    }

    /** Scheda + contenuto, indice, tag, gemello nell'altra lingua, FAQ. */
    public static function completo(array $r): array
    {
        $l = (string) $r['lingua'];
        $blocchi = json_decode((string) ($r['contenuto'] ?? ''), true) ?: [];
        $x = self::scheda($r) + [
            'blocchi' => $blocchi, 'html' => self::html($blocchi, $l), 'indice' => self::indice($blocchi),
            'domande' => self::domande($blocchi), 'parole' => (int) $r['parole'], 'testo' => (string) ($r['testo'] ?? ''),
            'seo_titolo' => (string) $r['seo_titolo'], 'seo_descrizione' => (string) $r['seo_descrizione'],
            'tag' => self::tagDi((int) $r['id'], $l), 'stato' => (string) $r['stato'],
        ];
        $x['gemello'] = self::gemello((int) $r['id'], $l === 'en' ? 'it' : 'en');
        return $x;
    }

    /** L'indirizzo dello stesso articolo nell'altra lingua, se si vede. */
    public static function gemello(int $id, string $lingua): ?string
    {
        $s = Db::val('SELECT t.slug FROM blog_testi t JOIN blog_articoli a ON a.id = t.articolo_id WHERE t.articolo_id = ? AND t.lingua = ? AND ' . self::visibile(), [$id, $lingua, Support::now()]);
        return $s !== null ? self::percorso($lingua, (string) $s) : null;
    }

    /** Fino a $n articoli simili: stessi tag (contano di più), stessa categoria, poi i più recenti. */
    public static function correlati(array $art, int $n = 3): array
    {
        $l = $art['lingua'];
        $tag = array_column($art['tag'], 'id');
        $punti = [];
        if ($tag) {
            $seg = implode(',', array_fill(0, count($tag), '?'));
            foreach (Db::all("SELECT articolo_id, COUNT(*) AS n FROM blog_articoli_tag WHERE tag_id IN ($seg) AND articolo_id <> ? GROUP BY articolo_id", array_merge($tag, [$art['id']])) as $x) {
                $punti[(int) $x['articolo_id']] = 2 * (int) $x['n'];
            }
        }
        $cand = Db::all('SELECT ' . self::COLONNE . ' FROM blog_articoli a JOIN blog_testi t ON t.articolo_id = a.id AND t.lingua = ? WHERE ' . self::visibile() . ' AND a.id <> ?
                         ORDER BY a.pubblicato_il DESC LIMIT 60', [$l, Support::now(), $art['id']]);
        $catId = (int) Db::val('SELECT categoria_id FROM blog_articoli WHERE id = ?', [$art['id']], 0);
        usort($cand, function ($a, $b) use ($punti, $catId) {
            $pa = ($punti[(int) $a['id']] ?? 0) + ($catId && (int) $a['categoria_id'] === $catId ? 1 : 0);
            $pb = ($punti[(int) $b['id']] ?? 0) + ($catId && (int) $b['categoria_id'] === $catId ? 1 : 0);
            return $pb <=> $pa ?: strcmp((string) $b['pubblicato_il'], (string) $a['pubblicato_il']);
        });
        return array_map(fn($r) => self::scheda($r), array_slice($cand, 0, $n));
    }

    /** L'articolo prima e quello dopo, in ordine di data. @return array{0:?array,1:?array} [precedente (più vecchio), successivo (più nuovo)] */
    public static function vicini(array $art): array
    {
        $l = $art['lingua']; $d = $art['pubblicato_il']; $ora = Support::now();
        $base = 'SELECT ' . self::COLONNE . ' FROM blog_articoli a JOIN blog_testi t ON t.articolo_id = a.id AND t.lingua = ? WHERE ' . self::visibile() . ' AND a.id <> ? AND ';
        $prima = Db::one($base . '(a.pubblicato_il < ? OR (a.pubblicato_il = ? AND a.id < ?)) ORDER BY a.pubblicato_il DESC, a.id DESC LIMIT 1', [$l, $ora, $art['id'], $d, $d, $art['id']]);
        $dopo = Db::one($base . '(a.pubblicato_il > ? OR (a.pubblicato_il = ? AND a.id > ?)) ORDER BY a.pubblicato_il ASC, a.id ASC LIMIT 1', [$l, $ora, $art['id'], $d, $d, $art['id']]);
        return [$prima ? self::scheda($prima) : null, $dopo ? self::scheda($dopo) : null];
    }

    // ------------------------------------------------------------------ categorie, tag, archivi

    private static ?array $categorie = null;

    /** Tutte le categorie, nell'ordine scelto. */
    public static function categorie(): array
    {
        if (self::$categorie === null) {
            self::$categorie = [];
            if (self::disponibile()) foreach (Db::all('SELECT * FROM blog_categorie ORDER BY posizione, nome') as $c) self::$categorie[(int) $c['id']] = $c;
        }
        return self::$categorie;
    }

    public static function categoria(int $id): ?array { return $id > 0 ? (self::categorie()[$id] ?? null) : null; }

    public static function nomeCategoria(array $c, string $lingua): string { return $lingua === 'en' && trim((string) $c['nome_en']) !== '' ? (string) $c['nome_en'] : (string) $c['nome']; }

    public static function categoriaDaSlug(string $lingua, string $slug): ?array
    {
        foreach (self::categorie() as $c) if (($lingua === 'en' ? ($c['slug_en'] ?: $c['slug']) : $c['slug']) === $slug) return $c;
        return null;
    }

    /** Le categorie con almeno un articolo visibile in quella lingua, con il numero. */
    public static function categorieConArticoli(string $lingua): array
    {
        $n = [];
        foreach (Db::all('SELECT a.categoria_id, COUNT(*) AS n FROM blog_articoli a JOIN blog_testi t ON t.articolo_id = a.id AND t.lingua = ? WHERE ' . self::visibile() . ' AND a.categoria_id IS NOT NULL GROUP BY a.categoria_id', [$lingua, Support::now()]) as $x) $n[(int) $x['categoria_id']] = (int) $x['n'];
        $out = [];
        foreach (self::categorie() as $id => $c) if (($n[$id] ?? 0) > 0) $out[] = ['id' => $id, 'nome' => self::nomeCategoria($c, $lingua), 'percorso' => self::percorsoCategoria($lingua, $c), 'n' => $n[$id]];
        return $out;
    }

    public static function tagDaSlug(string $slug): ?array { return Db::one('SELECT * FROM blog_tag WHERE slug = ?', [$slug]); }

    public static function nomeTag(array $t, string $lingua): string { return $lingua === 'en' && trim((string) $t['nome_en']) !== '' ? (string) $t['nome_en'] : (string) $t['nome']; }

    /** I tag di un articolo. */
    public static function tagDi(int $id, string $lingua = 'it'): array
    {
        return array_map(fn($t) => ['id' => (int) $t['id'], 'nome' => self::nomeTag($t, $lingua), 'slug' => $t['slug'], 'percorso' => self::percorsoTag($lingua, $t)],
            Db::all('SELECT g.* FROM blog_tag g JOIN blog_articoli_tag x ON x.tag_id = g.id WHERE x.articolo_id = ? ORDER BY g.nome', [$id]));
    }

    /** I tag più usati negli articoli visibili, con il numero. */
    public static function tagUsati(string $lingua, int $max = 30): array
    {
        return array_map(fn($t) => ['nome' => self::nomeTag($t, $lingua), 'percorso' => self::percorsoTag($lingua, $t), 'n' => (int) $t['n']],
            Db::all('SELECT g.id, g.nome, g.nome_en, g.slug, COUNT(*) AS n FROM blog_tag g JOIN blog_articoli_tag x ON x.tag_id = g.id JOIN blog_articoli a ON a.id = x.articolo_id
                     JOIN blog_testi t ON t.articolo_id = a.id AND t.lingua = ? WHERE ' . self::visibile() . ' GROUP BY g.id, g.nome, g.nome_en, g.slug ORDER BY n DESC, g.nome LIMIT ' . (int) $max, [$lingua, Support::now()]));
    }

    /** Gli archivi per mese (ora italiana) con il numero di articoli, i più recenti prima. */
    public static function mesi(string $lingua): array
    {
        $n = [];
        foreach (Db::all('SELECT a.pubblicato_il FROM blog_articoli a JOIN blog_testi t ON t.articolo_id = a.id AND t.lingua = ? WHERE ' . self::visibile(), [$lingua, Support::now()]) as $x) {
            $m = substr(self::aLocale((string) $x['pubblicato_il']), 0, 7);
            if ($m !== '') $n[$m] = ($n[$m] ?? 0) + 1;
        }
        krsort($n);
        $out = [];
        foreach ($n as $m => $q) $out[] = ['mese' => $m, 'nome' => self::nomeMese($m, $lingua), 'percorso' => self::percorsoMese($lingua, $m), 'n' => $q];
        return $out;
    }

    // ------------------------------------------------------------------ blocchi

    /**
     * I blocchi come arrivano dall'editor (o dall'assistente) → la lista pulita da salvare. Quelli vuoti spariscono;
     * $avvisi raccoglie quello che non si è potuto tenere (un pulsante senza un indirizzo valido).
     */
    public static function normalizzaBlocchi(array $grezzi, array &$avvisi = []): array
    {
        $out = [];
        foreach ($grezzi as $b) {
            if (!is_array($b) || count($out) >= self::BLOCCHI_MAX) continue;
            $t = fn(string $k, int $max = self::TESTO_MAX) => mb_substr(trim(str_replace(["\r\n", "\r"], "\n", (string) (is_scalar($b[$k] ?? null) ? $b[$k] : ''))), 0, $max);
            $tipo = (string) ($b['tipo'] ?? '');
            $x = null;
            switch ($tipo) {
                case 'paragrafo': case 'nota':
                    if (($s = $t('testo')) !== '') $x = ['tipo' => $tipo, 'testo' => $s];
                    break;
                case 'titolo':
                    if (($s = $t('testo', 200)) !== '') $x = ['tipo' => 'titolo', 'livello' => (int) ($b['livello'] ?? 2) === 3 ? 3 : 2, 'testo' => str_replace("\n", ' ', $s)];
                    break;
                case 'elenco':
                    $voci = is_array($b['voci'] ?? null) ? $b['voci'] : preg_split('/\n/', $t('voci'));
                    $voci = array_values(array_filter(array_map(fn($v) => mb_substr(trim(preg_replace('/^\s*(?:[-*•]|\d+[.)])\s+/u', '', is_scalar($v) ? (string) $v : '') ?? ''), 0, 1000), (array) $voci), fn($v) => $v !== ''));
                    if ($voci) $x = ['tipo' => 'elenco', 'numerato' => !empty($b['numerato']), 'voci' => array_slice($voci, 0, 50)];
                    break;
                case 'immagine':
                    if (($m = (int) ($b['media'] ?? 0)) > 0) $x = ['tipo' => 'immagine', 'media' => $m, 'didascalia' => str_replace("\n", ' ', $t('didascalia', 300))];
                    break;
                case 'citazione':
                    if (($s = $t('testo', 2000)) !== '') $x = ['tipo' => 'citazione', 'testo' => $s, 'autore' => str_replace("\n", ' ', $t('autore', 120))];
                    break;
                case 'pulsante':
                    $s = str_replace("\n", ' ', $t('testo', 80)); $u = $t('url', 500);
                    if ($s === '' && $u === '') break;
                    if ($s !== '' && ($ok = self::link($u)) !== '') { $x = ['tipo' => 'pulsante', 'testo' => $s, 'url' => $ok]; break; }
                    $avvisi[] = 'Il pulsante «' . ($s !== '' ? $s : $u) . '» non ha ' . ($s === '' ? 'il testo' : 'un indirizzo valido (https://…, oppure una pagina del sito come /registrati)') . ': non è stato salvato.';
                    break;
                case 'domanda':
                    $d = str_replace("\n", ' ', $t('domanda', 300)); $r = $t('risposta', 3000);
                    if ($d !== '' && $r !== '') $x = ['tipo' => 'domanda', 'domanda' => $d, 'risposta' => $r];
                    elseif ($d !== '' || $r !== '') $avvisi[] = 'Una «Domanda e risposta» senza ' . ($d === '' ? 'la domanda' : 'la risposta') . ' non è stata salvata.';
                    break;
                case 'separatore':
                    $x = ['tipo' => 'separatore'];
                    break;
            }
            if ($x) $out[] = $x;
        }
        return $out;
    }

    /** Un indirizzo accettato in un link o in un pulsante: una pagina del sito (/…), un'ancora (#…), mailto:, tel: o http(s). '' se no. */
    public static function link(string $u): string
    {
        $u = trim($u);
        if ($u === '') return '';
        if (preg_match('#^/(?!/)[^\s<>"]*$#', $u) || preg_match('#^\#[A-Za-z0-9_-]{1,80}$#', $u)) return $u;
        if (preg_match('#^mailto:[^\s<>"@]+@[^\s<>"@]+$#i', $u) || preg_match('#^tel:\+?[0-9 ]{4,20}$#i', $u)) return $u;
        if (!preg_match('#^https?://#i', $u)) return '';
        return Support::safeUrl($u);
    }

    /** L'href di un link salvato: le pagine del sito con la cartella dell'installazione davanti. */
    public static function href(string $u): string { return str_starts_with($u, '/') ? Support::url($u) : $u; }

    /** Il testo di un blocco in HTML: escape, poi **grassetto**, *corsivo*, [link](indirizzo) e gli a capo. */
    public static function inline(string $s): string
    {
        $h = Support::e($s);
        $h = (string) preg_replace_callback('/\[([^\]\n]{1,300})\]\(([^)\s]{1,500})\)/u', function ($m) {
            $u = self::link(html_entity_decode($m[2], ENT_QUOTES | ENT_HTML5, 'UTF-8'));
            if ($u === '') return $m[1];
            $fuori = preg_match('#^https?://#i', $u) === 1 && !self::nostro($u);
            return '<a href="' . Support::e(self::href($u)) . '"' . ($fuori ? ' rel="noopener"' : '') . '>' . $m[1] . '</a>';
        }, $h);
        $h = (string) preg_replace('/\*\*(?=\S)(.+?)(?<=\S)\*\*/us', '<strong>$1</strong>', $h);
        $h = (string) preg_replace('/(?<![*\p{L}\p{N}])\*(?=[^\s*])(.+?)(?<=[^\s*])\*(?![*\p{L}\p{N}])/us', '<em>$1</em>', $h);
        return nl2br($h, false);
    }

    /** Il testo senza segni (**, *, [..](..)): per la ricerca, il conteggio delle parole e i file per gli assistenti. */
    public static function semplice(string $s): string
    {
        $s = (string) preg_replace('/\[([^\]\n]{1,300})\]\(([^)\s]{1,500})\)/u', '$1', $s);
        $s = (string) preg_replace('/\*\*(.+?)\*\*/us', '$1', $s);
        return (string) preg_replace('/(?<![*\p{L}\p{N}])\*(?=[^\s*])(.+?)(?<=[^\s*])\*(?![*\p{L}\p{N}])/us', '$1', $s);
    }

    /** Un indirizzo di questo sito (dominio salvato o indirizzo di adesso)? */
    private static function nostro(string $u): bool
    {
        $h = strtolower((string) parse_url($u, PHP_URL_HOST));
        foreach ([Seo::dominio(), Support::baseUrl()] as $b) if ($b !== '' && $h === strtolower((string) parse_url($b, PHP_URL_HOST))) return true;
        return false;
    }

    /** Le ancore dei titoli (per l'indice e per i link «#…»): stesse in html() e in indice(). */
    private static function ancore(array $blocchi): array
    {
        $usate = []; $out = [];
        foreach ($blocchi as $i => $b) {
            if (($b['tipo'] ?? '') !== 'titolo') continue;
            $a = self::slug(self::semplice((string) $b['testo']), 60) ?: 'sezione';
            $base = $a; $n = 2;
            while (isset($usate[$a])) $a = $base . '-' . $n++;
            $usate[$a] = true; $out[$i] = $a;
        }
        return $out;
    }

    /** L'indice dell'articolo: i titoli di livello 2. @return array<array{id:string,testo:string}> */
    public static function indice(array $blocchi): array
    {
        $a = self::ancore($blocchi); $out = [];
        foreach ($blocchi as $i => $b) if (($b['tipo'] ?? '') === 'titolo' && (int) ($b['livello'] ?? 2) === 2) $out[] = ['id' => $a[$i], 'testo' => self::semplice((string) $b['testo'])];
        return $out;
    }

    /** Le domande e risposte (per i dati strutturati FAQPage). */
    public static function domande(array $blocchi): array
    {
        $out = [];
        foreach ($blocchi as $b) if (($b['tipo'] ?? '') === 'domanda') $out[] = [self::semplice((string) $b['domanda']), self::semplice((string) $b['risposta'])];
        return $out;
    }

    /** I blocchi in HTML per la pagina dell'articolo (e per il feed). */
    public static function html(array $blocchi, string $lingua = 'it'): string
    {
        $a = self::ancore($blocchi); $h = '';
        foreach ($blocchi as $i => $b) {
            switch ($b['tipo'] ?? '') {
                case 'paragrafo':
                    foreach (preg_split('/\n\s*\n/', (string) $b['testo']) ?: [] as $p) if (trim($p) !== '') $h .= '<p>' . self::inline(trim($p)) . "</p>\n";
                    break;
                case 'titolo':
                    $n = (int) ($b['livello'] ?? 2) === 3 ? 3 : 2;
                    $h .= '<h' . $n . ' id="' . Support::e($a[$i]) . '">' . self::inline((string) $b['testo']) . '</h' . $n . ">\n";
                    break;
                case 'elenco':
                    $tag = !empty($b['numerato']) ? 'ol' : 'ul';
                    $h .= "<$tag>" . implode('', array_map(fn($v) => '<li>' . self::inline((string) $v) . '</li>', (array) $b['voci'])) . "</$tag>\n";
                    break;
                case 'immagine':
                    $m = self::immagine((int) $b['media'], $lingua);
                    if (!$m) break;
                    $h .= '<figure class="articolo__figura"><img src="' . Support::e($m['url']) . '"'
                        . ($m['url_piccola'] !== $m['url'] && $m['larghezza'] > 0 ? ' srcset="' . Support::e($m['url_piccola']) . ' ' . $m['larghezza_piccola'] . 'w, ' . Support::e($m['url']) . ' ' . $m['larghezza'] . 'w" sizes="(max-width: 760px) 100vw, 720px"' : '')
                        . ' alt="' . Support::e($m['alt']) . '"' . ($m['larghezza'] ? ' width="' . $m['larghezza'] . '" height="' . $m['altezza'] . '"' : '') . ' loading="lazy" decoding="async">'
                        . (trim((string) ($b['didascalia'] ?? '')) !== '' ? '<figcaption>' . self::inline((string) $b['didascalia']) . '</figcaption>' : '') . "</figure>\n";
                    break;
                case 'citazione':
                    $h .= '<blockquote class="articolo__citazione"><p>' . self::inline((string) $b['testo']) . '</p>'
                        . (trim((string) ($b['autore'] ?? '')) !== '' ? '<footer>' . Support::e((string) $b['autore']) . '</footer>' : '') . "</blockquote>\n";
                    break;
                case 'nota':
                    $h .= '<div class="articolo__nota" role="note"><p>' . self::inline((string) $b['testo']) . "</p></div>\n";
                    break;
                case 'pulsante':
                    $h .= '<p class="articolo__pulsante"><a class="btn" href="' . Support::e(self::href((string) $b['url'])) . '"'
                        . (preg_match('#^https?://#i', (string) $b['url']) && !self::nostro((string) $b['url']) ? ' rel="noopener"' : '') . '>' . Support::e((string) $b['testo']) . "</a></p>\n";
                    break;
                case 'domanda':
                    $h .= '<section class="articolo__domanda"><h3>' . self::inline((string) $b['domanda']) . '</h3>';
                    foreach (preg_split('/\n\s*\n/', (string) $b['risposta']) ?: [] as $p) if (trim($p) !== '') $h .= '<p>' . self::inline(trim($p)) . '</p>';
                    $h .= "</section>\n";
                    break;
                case 'separatore':
                    $h .= "<hr class=\"articolo__separatore\">\n";
                    break;
            }
        }
        return $h;
    }

    /** Il testo semplice dei blocchi (ricerca, parole, llms-full.txt). */
    public static function testo(array $blocchi): string
    {
        $p = [];
        foreach ($blocchi as $b) {
            $p[] = match ($b['tipo'] ?? '') {
                'paragrafo', 'nota', 'titolo' => self::semplice((string) $b['testo']),
                'elenco' => implode("\n", array_map(fn($v) => '- ' . self::semplice((string) $v), (array) $b['voci'])),
                'citazione' => '«' . self::semplice((string) $b['testo']) . '»' . (($b['autore'] ?? '') !== '' ? ' — ' . $b['autore'] : ''),
                'domanda' => self::semplice((string) $b['domanda']) . "\n" . self::semplice((string) $b['risposta']),
                'immagine' => (string) ($b['didascalia'] ?? ''),
                'pulsante' => (string) $b['testo'],
                default => '',
            };
        }
        return trim(implode("\n\n", array_filter($p, fn($x) => trim($x) !== '')));
    }

    public static function contaParole(string $testo): int { return preg_match_all('/[\p{L}\p{N}]+(?:[\'’][\p{L}]+)?/u', $testo); }

    public static function minuti(int $parole): int { return max(1, (int) round($parole / self::PAROLE_MINUTO)); }

    // ------------------------------------------------------------------ libreria delle foto

    private static array $media = [];

    /** Una foto della libreria, con gli indirizzi (grande e per le schede) e il testo alternativo nella lingua. */
    public static function immagine(int $id, string $lingua = 'it'): ?array
    {
        if ($id <= 0 || !self::disponibile()) return null;
        if (!array_key_exists($id, self::$media)) self::$media[$id] = Db::one('SELECT * FROM blog_media WHERE id = ?', [$id]);
        $m = self::$media[$id];
        if (!$m) return null;
        // Gli indirizzi delle foto del blog sono del sito e non scadono (/blog/foto/12-g.jpg, «p» la copia ridotta): con S3
        // quelli dell'archivio sono firmati e valgono un'ora, e /media/ porta il divieto di indicizzazione delle guide. Un
        // blog pubblico (Google, feed RSS, link condivisi) ha bisogno di indirizzi che restano: li serve Blog::fotoBytes.
        $est = fn(string $k) => strtolower(pathinfo($k, PATHINFO_EXTENSION)) ?: 'jpg';
        $url = Support::url('/blog/foto/' . $id . '-g.' . $est((string) $m['chiave']));
        $piccola = $m['chiave_ridotta'] !== '' ? Support::url('/blog/foto/' . $id . '-p.' . $est((string) $m['chiave_ridotta'])) : $url;
        // La copia ridotta ha il lato lungo di 800 px: la sua larghezza serve a srcset.
        $w = (int) $m['larghezza']; $h = (int) $m['altezza'];
        $wPiccola = $piccola !== $url && $w > 0 && $h > 0 ? (int) round($w * min(1, 800 / max($w, $h))) : $w;
        return ['id' => $id, 'url' => $url, 'url_piccola' => $piccola, 'larghezza_piccola' => $wPiccola, 'larghezza' => (int) $m['larghezza'], 'altezza' => (int) $m['altezza'],
                'alt' => $lingua === 'en' && trim((string) $m['alt_en']) !== '' ? (string) $m['alt_en'] : (string) $m['alt'],
                'alt_it' => (string) $m['alt'], 'alt_en' => (string) $m['alt_en'], 'nome' => (string) $m['nome'], 'byte' => (int) $m['byte'], 'creato_il' => (string) $m['creato_il']];
    }

    /**
     * I byte di una foto del blog per /blog/foto/{id}-{g|p}.{est}: dalla copia su disco (storage/cache/blog), altrimenti
     * dall'archivio (disco o S3), tenendone una copia. Una foto caricata non cambia più: la copia vale per sempre.
     * @return array{0:string,1:string}|null [byte, tipo]
     */
    public static function fotoBytes(int $id, string $variante, string $est): ?array
    {
        if ($id <= 0 || !self::disponibile()) return null;
        $m = Db::one('SELECT archivio, chiave, chiave_ridotta FROM blog_media WHERE id = ?', [$id]);
        if (!$m) return null;
        $chiave = (string) ($variante === 'p' && $m['chiave_ridotta'] !== '' ? $m['chiave_ridotta'] : $m['chiave']);
        $vera = strtolower(pathinfo($chiave, PATHINFO_EXTENSION)) ?: 'jpg';
        $tipo = ['jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg', 'png' => 'image/png', 'webp' => 'image/webp'][$vera] ?? null;
        if ($tipo === null || $vera !== strtolower($est)) return null;
        $dir = MHW_APP . '/storage/cache/blog';
        $f = $dir . '/' . $id . '-' . ($variante === 'p' ? 'p' : 'g') . '-' . substr(sha1($chiave), 0, 10) . '.' . $vera;
        if (is_file($f) && ($b = @file_get_contents($f)) !== false && $b !== '') return [$b, $tipo];
        try { $b = Storages::for((string) $m['archivio'])->get($chiave); }
        catch (\Throwable $e) { Log::exception($e, 'Blog::fotoBytes'); return null; }
        if ($b === '') return null;
        if (!is_dir($dir)) @mkdir($dir, 0775, true);
        $tmp = $f . '.' . bin2hex(random_bytes(4));
        if (@file_put_contents($tmp, $b, LOCK_EX) === false || !@rename($tmp, $f)) @unlink($tmp);   // senza copia si serve lo stesso
        return [$b, $tipo];
    }

    /** Tutta la libreria, le più recenti prima. */
    public static function libreria(): array
    {
        if (!self::disponibile()) return [];
        return array_values(array_filter(array_map(fn($x) => self::immagine((int) $x['id']), Db::all('SELECT id FROM blog_media ORDER BY id DESC'))));
    }

    /** Carica una foto nella libreria (stessi controlli delle altre foto del sito) e ne restituisce l'id. */
    public static function carica(array $file, string $alt = '', string $altEn = ''): int
    {
        [$archivio, $chiave, $ridotta, $w, $h, $byte] = Media::storeFreeImageConRidotta($file, 'blog', 800);
        $nome = mb_substr(preg_replace('/[^\p{L}\p{N}._ -]+/u', '-', (string) ($file['name'] ?? '')) ?: 'foto', 0, 190);
        return Db::insert('blog_media', ['archivio' => $archivio, 'chiave' => $chiave, 'chiave_ridotta' => $ridotta, 'larghezza' => $w, 'altezza' => $h, 'byte' => $byte,
            'alt' => mb_substr(trim($alt), 0, 250), 'alt_en' => mb_substr(trim($altEn), 0, 250), 'nome' => $nome, 'creato_il' => Support::now()]);
    }

    public static function aggiornaAlt(int $id, string $alt, string $altEn): void
    {
        Db::update('blog_media', ['alt' => mb_substr(trim($alt), 0, 250), 'alt_en' => mb_substr(trim($altEn), 0, 250)], 'id = :bid', ['bid' => $id]);
        unset(self::$media[$id]);
    }

    /** Dove si usa una foto: articoli che la hanno in evidenza o in un blocco (anche nel cestino). @return array<array{id:int,titolo:string}> */
    public static function usiFoto(int $id): array
    {
        $ids = array_map('intval', array_column(Db::all('SELECT id FROM blog_articoli WHERE immagine_id = ?', [$id]), 'id'));
        foreach (Db::all('SELECT articolo_id FROM blog_testi WHERE contenuto LIKE ? OR contenuto LIKE ?', ['%"media":' . $id . ',%', '%"media":' . $id . '}%']) as $x) $ids[] = (int) $x['articolo_id'];
        $ids = array_values(array_unique($ids));
        return array_map(fn($a) => ['id' => $a, 'titolo' => (string) Db::val("SELECT titolo FROM blog_testi WHERE articolo_id = ? AND lingua = 'it'", [$a], '')], $ids);
    }

    /** Toglie una foto dalla libreria e dallo storage, solo se nessun articolo la usa. */
    public static function eliminaFoto(int $id): void
    {
        if (self::usiFoto($id)) throw new \RuntimeException('La foto è usata in un articolo: toglila prima dall\'articolo.');
        $m = Db::one('SELECT * FROM blog_media WHERE id = ?', [$id]);
        if (!$m) return;
        try {
            $s = Storages::for((string) $m['archivio']);
            $s->delete((string) $m['chiave']);
            if ($m['chiave_ridotta'] !== '') $s->delete((string) $m['chiave_ridotta']);
        } catch (\Throwable $e) { Log::exception($e, 'Blog::eliminaFoto'); }
        foreach (glob(MHW_APP . '/storage/cache/blog/' . $id . '-[gp]-*') ?: [] as $copia) @unlink($copia);
        Db::run('DELETE FROM blog_media WHERE id = ?', [$id]);
        unset(self::$media[$id]);
    }

    // ------------------------------------------------------------------ amministrazione: lettura

    /** Un articolo per l'editor: la riga, i testi delle due lingue (o null), i tag (nomi). */
    public static function perEditor(int $id): ?array
    {
        $a = Db::one('SELECT * FROM blog_articoli WHERE id = ?', [$id]);
        if (!$a) return null;
        $a['testi'] = ['it' => null, 'en' => null];
        foreach (Db::all('SELECT * FROM blog_testi WHERE articolo_id = ?', [$id]) as $t) {
            $t['blocchi'] = json_decode((string) $t['contenuto'], true) ?: [];
            $a['testi'][$t['lingua']] = $t;
        }
        $a['tag'] = array_column(Db::all('SELECT g.nome FROM blog_tag g JOIN blog_articoli_tag x ON x.tag_id = g.id WHERE x.articolo_id = ? ORDER BY g.nome', [$id]), 'nome');
        return $a;
    }

    /**
     * I valori dell'editor. Da un articolo salvato ($a di perEditor, o null per uno nuovo): id, stato, data (ora italiana),
     * categoria_id, immagine_id, in_evidenza, tag («a, b»), it/en con titolo, slug, riassunto, seo_titolo, seo_descrizione,
     * blocchi e pubblica.
     */
    public static function moduloDaArticolo(?array $a): array
    {
        $v = ['id' => (int) ($a['id'] ?? 0), 'stato' => (string) ($a['stato'] ?? 'bozza'), 'data' => self::aLocale($a['pubblicato_il'] ?? null),
              'categoria_id' => (int) ($a['categoria_id'] ?? 0), 'immagine_id' => (int) ($a['immagine_id'] ?? 0), 'in_evidenza' => (int) ($a['in_evidenza'] ?? 0),
              'tag' => implode(', ', (array) ($a['tag'] ?? []))];
        foreach (self::LINGUE as $l) {
            $t = $a['testi'][$l] ?? null;
            $v[$l] = ['titolo' => (string) ($t['titolo'] ?? ''), 'slug' => (string) ($t['slug'] ?? ''), 'riassunto' => (string) ($t['riassunto'] ?? ''),
                      'seo_titolo' => (string) ($t['seo_titolo'] ?? ''), 'seo_descrizione' => (string) ($t['seo_descrizione'] ?? ''),
                      'blocchi' => (array) ($t['blocchi'] ?? []), 'pubblica' => $t ? (int) $t['pubblica'] : ($l === 'it' ? 1 : 0)];
        }
        return $v;
    }

    /** I valori dell'editor da quello che è arrivato col modulo: dopo un errore si ridisegna tutto, senza perdere una parola. */
    public static function moduloDaPost(array $in, array $prima): array
    {
        $s = fn(array $x, string $k) => is_scalar($x[$k] ?? null) ? (string) $x[$k] : '';
        $v = ['id' => (int) ($in['id'] ?? 0), 'stato' => $prima['stato'] ?? 'bozza', 'data' => $s($in, 'data'), 'categoria_id' => (int) ($in['categoria_id'] ?? 0),
              'immagine_id' => (int) ($in['immagine_id'] ?? 0), 'in_evidenza' => !empty($in['in_evidenza']) ? 1 : 0, 'tag' => $s($in, 'tag')];
        foreach (self::LINGUE as $l) {
            $x = is_array($in[$l] ?? null) ? $in[$l] : [];
            $v[$l] = ['titolo' => $s($x, 'titolo'), 'slug' => $s($x, 'slug'), 'riassunto' => $s($x, 'riassunto'), 'seo_titolo' => $s($x, 'seo_titolo'),
                      'seo_descrizione' => $s($x, 'seo_descrizione'), 'blocchi' => array_values(array_filter(is_array($x['b'] ?? null) ? $x['b'] : [], 'is_array')),
                      'pubblica' => $l === 'it' || !empty($x['pubblica']) ? 1 : 0];
        }
        return $v;
    }

    /** L'elenco di Amministrazione → Blog: filtri stato, categoria, mese, q; a pagine da 30. */
    public static function elencoAdmin(array $f, int $pagina = 1): array
    {
        $where = '1 = 1'; $args = [];
        $stato = (string) ($f['stato'] ?? '');
        if ($stato === 'cestino') $where .= " AND a.stato = 'cestino'";
        elseif (isset(self::STATI[$stato])) { $where .= ' AND a.stato = ?'; $args[] = $stato; }
        else $where .= " AND a.stato <> 'cestino'";
        if (!empty($f['categoria'])) { $where .= ' AND a.categoria_id = ?'; $args[] = (int) $f['categoria']; }
        if (!empty($f['mese']) && ($int = self::intervalloMese((string) $f['mese']))) { $where .= ' AND COALESCE(a.pubblicato_il, a.creato_il) >= ? AND COALESCE(a.pubblicato_il, a.creato_il) < ?'; array_push($args, ...$int); }
        foreach (self::parole((string) ($f['q'] ?? '')) as $p) {
            $like = '%' . strtr($p, ['!' => '!!', '%' => '!%', '_' => '!_']) . '%';
            $where .= " AND a.id IN (SELECT articolo_id FROM blog_testi WHERE titolo LIKE ? ESCAPE '!' OR testo LIKE ? ESCAPE '!')";
            array_push($args, $like, $like);
        }
        $totale = (int) Db::val('SELECT COUNT(*) FROM blog_articoli a WHERE ' . $where, $args, 0);
        $pagine = max(1, (int) ceil($totale / 30)); $pagina = min(max(1, $pagina), $pagine);
        $righe = Db::all("SELECT a.*, t.titolo, t.slug, t.parole, e.titolo AS titolo_en, e.slug AS slug_en, e.pubblica AS pubblica_en
                          FROM blog_articoli a LEFT JOIN blog_testi t ON t.articolo_id = a.id AND t.lingua = 'it' LEFT JOIN blog_testi e ON e.articolo_id = a.id AND e.lingua = 'en'
                          WHERE $where ORDER BY CASE a.stato WHEN 'programmato' THEN 0 WHEN 'bozza' THEN 1 ELSE 2 END, COALESCE(a.pubblicato_il, a.aggiornato_il) DESC, a.id DESC
                          LIMIT 30 OFFSET " . (($pagina - 1) * 30), $args);
        foreach ($righe as &$r) $r['tag'] = array_column(self::tagDi((int) $r['id']), 'nome');
        unset($r);
        return ['righe' => $righe, 'totale' => $totale, 'pagina' => $pagina, 'pagine' => $pagine];
    }

    /** Quanti articoli per stato (le linguette dell'elenco). */
    public static function contaStati(): array
    {
        $n = array_fill_keys(array_keys(self::STATI), 0);
        foreach (Db::all('SELECT stato, COUNT(*) AS n FROM blog_articoli GROUP BY stato') as $x) $n[$x['stato']] = (int) $x['n'];
        $n['tutti'] = $n['bozza'] + $n['programmato'] + $n['pubblicato'];
        return $n;
    }

    /** I mesi con articoli (per il filtro dell'elenco). */
    public static function mesiAdmin(): array
    {
        $m = [];
        foreach (Db::all('SELECT COALESCE(pubblicato_il, creato_il) AS d FROM blog_articoli') as $x) if (($k = substr(self::aLocale((string) $x['d']), 0, 7)) !== '') $m[$k] = self::nomeMese($k);
        krsort($m);
        return $m;
    }

    // ------------------------------------------------------------------ calendario delle uscite

    /** La prossima uscita libera: il giorno e l'ora delle Impostazioni, nella prima settimana senza articoli pubblicati o programmati. */
    public static function prossimaUscita(?int $adesso = null): \DateTimeImmutable
    {
        $fuso = new \DateTimeZone(self::FUSO);
        $ora = (new \DateTimeImmutable('@' . ($adesso ?? time())))->setTimezone($fuso);
        [$hh, $mm] = array_map('intval', explode(':', self::imp('ora') ?: '09:00'));
        $giorno = (int) self::imp('giorno') ?: 2;
        $lunedi = $ora->modify('monday this week')->setTime(0, 0);
        for ($i = 0; $i < 104; $i++) {
            $inizio = $lunedi->modify("+$i week");
            $uscita = $inizio->modify('+' . ($giorno - 1) . ' day')->setTime($hh, $mm);
            if ($uscita <= $ora) continue;
            if (!self::articoliSettimana($inizio)) return $uscita;
        }
        return $lunedi->modify('+104 week')->modify('+' . ($giorno - 1) . ' day')->setTime($hh, $mm);
    }

    /** Gli articoli pubblicati o programmati nella settimana che comincia con $lunedi (ora italiana). */
    public static function articoliSettimana(\DateTimeImmutable $lunedi): array
    {
        $utc = new \DateTimeZone('UTC');
        return Db::all("SELECT a.id, a.stato, a.pubblicato_il, t.titolo FROM blog_articoli a LEFT JOIN blog_testi t ON t.articolo_id = a.id AND t.lingua = 'it'
                        WHERE a.stato IN ('pubblicato', 'programmato') AND a.pubblicato_il >= ? AND a.pubblicato_il < ? ORDER BY a.pubblicato_il",
            [$lunedi->setTimezone($utc)->format('Y-m-d\TH:i:s\Z'), $lunedi->modify('+1 week')->setTimezone($utc)->format('Y-m-d\TH:i:s\Z')]);
    }

    /** Le prossime $n settimane (da questa): per il calendario in cima all'elenco. */
    public static function calendario(int $n = 8, ?int $adesso = null): array
    {
        $fuso = new \DateTimeZone(self::FUSO);
        $lunedi = (new \DateTimeImmutable('@' . ($adesso ?? time())))->setTimezone($fuso)->modify('monday this week')->setTime(0, 0);
        $out = [];
        for ($i = 0; $i < $n; $i++) {
            $l = $lunedi->modify("+$i week");
            $out[] = ['lunedi' => $l, 'articoli' => self::articoliSettimana($l)];
        }
        return $out;
    }

    // ------------------------------------------------------------------ amministrazione: scrittura

    /**
     * Salva l'editor. $in: id, azione (bozza | pubblica | aggiorna), data (datetime-local, ora italiana), categoria_id,
     * tag («a, b»), immagine_id, in_evidenza, it[…] ed en[…] (titolo, slug, riassunto, seo_titolo, seo_descrizione,
     * b[chiave][…] i blocchi, en[pubblica]). @return array{id:int,stato:string,avvisi:string[],uscito:bool}
     */
    public static function salva(array $in, int $utenteId): array
    {
        $id = (int) ($in['id'] ?? 0);
        $prima = $id > 0 ? self::perEditor($id) : null;
        if ($id > 0 && !$prima) throw new \RuntimeException('Questo articolo non esiste più.');
        $avvisi = [];
        $testi = [];
        foreach (self::LINGUE as $l) {
            $x = is_array($in[$l] ?? null) ? $in[$l] : [];
            $riga = fn(string $k, int $max) => mb_substr(trim(preg_replace('/\s+/u', ' ', (string) (is_scalar($x[$k] ?? null) ? $x[$k] : '')) ?? ''), 0, $max);
            $blocchi = self::normalizzaBlocchi(is_array($x['b'] ?? null) ? $x['b'] : [], $avvisi);
            $testi[$l] = [
                'titolo' => $riga('titolo', self::TITOLO_MAX), 'slug' => self::slug($riga('slug', 120)),
                'riassunto' => mb_substr(trim(str_replace(["\r\n", "\r"], "\n", (string) (is_scalar($x['riassunto'] ?? null) ? $x['riassunto'] : ''))), 0, self::RIASSUNTO_MAX),
                'seo_titolo' => $riga('seo_titolo', 120), 'seo_descrizione' => $riga('seo_descrizione', 300),
                'blocchi' => $blocchi, 'pubblica' => $l === 'it' || !empty($x['pubblica']) ? 1 : 0,
            ];
        }
        if ($testi['it']['titolo'] === '') throw new \RuntimeException('Scrivi il titolo in italiano: senza, l\'articolo non si salva (anche come bozza).');
        $haEn = $testi['en']['titolo'] !== '' || $testi['en']['blocchi'] || $testi['en']['riassunto'] !== '';
        if ($haEn && $testi['en']['titolo'] === '') throw new \RuntimeException('La versione inglese ha il testo ma non il titolo: scrivilo, oppure svuota la versione inglese.');
        if ($haEn && $testi['en']['pubblica'] && !$testi['en']['blocchi']) { $testi['en']['pubblica'] = 0; $avvisi[] = 'La versione inglese non ha ancora il testo: resta ferma (non si vede) finché non la completi.'; }

        // Lo stato e la data.
        $azione = (string) ($in['azione'] ?? 'bozza');
        $statoPrima = $prima ? (string) $prima['stato'] : 'bozza';
        if ($statoPrima === 'cestino') throw new \RuntimeException('L\'articolo è nel cestino: ripristinalo prima di modificarlo.');
        $data = self::daLocale((string) ($in['data'] ?? ''));
        $ora = Support::now();
        if ($azione === 'pubblica' || ($azione === 'aggiorna' && in_array($statoPrima, ['pubblicato', 'programmato'], true))) {
            if (!$testi['it']['blocchi']) throw new \RuntimeException('L\'articolo non ha ancora il testo: aggiungi almeno un blocco prima di pubblicarlo.');
            if ($data === '') $data = $statoPrima === 'pubblicato' && $prima['pubblicato_il'] ? (string) $prima['pubblicato_il'] : $ora;
            $stato = $data > $ora ? 'programmato' : 'pubblicato';
            // L'assistente segna i dati da controllare con «[da verificare: …]»: niente esce finché ce n'è uno.
            $daVerificare = 0;
            foreach (self::LINGUE as $l) if ($l === 'it' || ($haEn && $testi[$l]['pubblica'])) {
                $daVerificare += preg_match_all('/\[(da verificare|to be checked)\b/iu', json_encode($testi[$l], JSON_UNESCAPED_UNICODE) ?: '');
            }
            if ($daVerificare > 0) throw new \RuntimeException('Nel testo ' . ($daVerificare === 1 ? 'c\'è ancora un punto' : 'ci sono ancora ' . $daVerificare . ' punti') . ' «[da verificare: …]» (o «[to be checked: …]»): controlla quei dati, correggili e togli le parentesi prima di pubblicare. Puoi salvarlo come bozza.');
        } else {
            $stato = 'bozza';   // «Salva bozza», anche da pubblicato: l'articolo torna bozza e sparisce dal sito
        }

        $categoria = (int) ($in['categoria_id'] ?? 0);
        if ($categoria && !self::categoria($categoria)) $categoria = 0;
        $immagine = (int) ($in['immagine_id'] ?? 0);
        if ($immagine && !Db::val('SELECT id FROM blog_media WHERE id = ?', [$immagine])) $immagine = 0;
        $nomiTag = array_slice(array_values(array_unique(array_filter(array_map(fn($t) => mb_substr(trim(preg_replace('/\s+/u', ' ', $t) ?? ''), 0, 60), explode(',', (string) ($in['tag'] ?? ''))), fn($t) => $t !== '' && self::slug($t) !== ''))), 0, self::TAG_MAX);

        $uscito = false;
        $id = Db::tx(function () use ($id, $prima, $testi, $haEn, $stato, $data, $categoria, $immagine, $nomiTag, $in, $utenteId, $ora, &$uscito) {
            // Una bozza tiene la data scritta nel campo (vuota = «appena la pubblichi»), come in WordPress.
            $riga = ['stato' => $stato, 'pubblicato_il' => $stato === 'bozza' ? ($data !== '' ? $data : null) : $data, 'in_evidenza' => !empty($in['in_evidenza']) ? 1 : 0,
                     'categoria_id' => $categoria ?: null, 'immagine_id' => $immagine ?: null, 'aggiornato_il' => $ora, 'modificato_da' => $utenteId ?: null];
            if ($prima) Db::update('blog_articoli', $riga, 'id = :bid', ['bid' => $id]);
            else $id = Db::insert('blog_articoli', $riga + ['creato_il' => $ora]);
            $uscito = $stato === 'pubblicato' && (!$prima || $prima['stato'] !== 'pubblicato');

            foreach (self::LINGUE as $l) {
                $t = $testi[$l];
                $vecchio = $prima['testi'][$l] ?? null;
                if ($l === 'en' && !$haEn) {
                    if ($vecchio) Db::run("DELETE FROM blog_testi WHERE articolo_id = ? AND lingua = 'en'", [$id]);
                    continue;
                }
                $slug = self::slugUnico($l, $t['slug'] !== '' ? $t['slug'] : $t['titolo'], $id);
                $testo = self::testo($t['blocchi']);
                $dati = ['slug' => $slug, 'titolo' => $t['titolo'], 'riassunto' => $t['riassunto'], 'contenuto' => json_encode($t['blocchi'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
                         'testo' => $testo, 'parole' => self::contaParole($testo), 'seo_titolo' => $t['seo_titolo'], 'seo_descrizione' => $t['seo_descrizione'], 'pubblica' => $t['pubblica']];
                if ($vecchio) {
                    // L'indirizzo cambiato di un articolo già uscito: il vecchio porta al nuovo (301).
                    if ($vecchio['slug'] !== $slug && $prima && in_array((string) $prima['stato'], ['pubblicato', 'programmato'], true)) {
                        Db::insert('blog_slug_vecchi', ['lingua' => $l, 'slug' => $vecchio['slug'], 'articolo_id' => $id, 'creato_il' => $ora]);
                    }
                    Db::update('blog_testi', $dati, 'id = :bid', ['bid' => (int) $vecchio['id']]);
                } else {
                    Db::insert('blog_testi', $dati + ['articolo_id' => $id, 'lingua' => $l]);
                }
                Db::run('DELETE FROM blog_slug_vecchi WHERE lingua = ? AND slug = ?', [$l, $slug]);
            }

            Db::run('DELETE FROM blog_articoli_tag WHERE articolo_id = ?', [$id]);
            foreach ($nomiTag as $nome) {
                $s = self::slug($nome);
                $tid = (int) Db::val('SELECT id FROM blog_tag WHERE slug = ?', [$s], 0) ?: Db::insert('blog_tag', ['nome' => $nome, 'slug' => $s]);
                if (!Db::val('SELECT tag_id FROM blog_articoli_tag WHERE articolo_id = ? AND tag_id = ?', [$id, $tid])) Db::insert('blog_articoli_tag', ['articolo_id' => $id, 'tag_id' => $tid]);
            }
            self::revisione($id, 'salvata', $utenteId);
            Db::run("DELETE FROM blog_revisioni WHERE articolo_id = ? AND tipo = 'auto'", [$id]);
            return $id;
        });
        if ($stato === 'pubblicato' || $statoPrima === 'pubblicato') self::dopoPubblicazione($uscito ? [$id] : [], true);
        return ['id' => $id, 'stato' => $stato, 'avvisi' => $avvisi, 'uscito' => $uscito];
    }

    /** Lo stato di adesso di un articolo, come lo salva una revisione. */
    public static function istantanea(int $id): array
    {
        $a = self::perEditor($id);
        if (!$a) return [];
        $testi = [];
        foreach (self::LINGUE as $l) {
            $t = $a['testi'][$l];
            if ($t) $testi[$l] = ['titolo' => $t['titolo'], 'slug' => $t['slug'], 'riassunto' => (string) $t['riassunto'], 'seo_titolo' => $t['seo_titolo'],
                                  'seo_descrizione' => $t['seo_descrizione'], 'blocchi' => $t['blocchi'], 'pubblica' => (int) $t['pubblica']];
        }
        return ['categoria_id' => (int) $a['categoria_id'], 'immagine_id' => (int) $a['immagine_id'], 'in_evidenza' => (int) $a['in_evidenza'], 'tag' => $a['tag'], 'testi' => $testi];
    }

    /** Salva una revisione (lo stato di adesso); tiene le ultime REVISIONI_MAX. */
    private static function revisione(int $id, string $tipo, int $utenteId): void
    {
        Db::insert('blog_revisioni', ['articolo_id' => $id, 'tipo' => $tipo, 'dati' => json_encode(self::istantanea($id), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
                                      'utente_id' => $utenteId ?: null, 'creato_il' => Support::now()]);
        $tenere = array_column(Db::all("SELECT id FROM blog_revisioni WHERE articolo_id = ? AND tipo = 'salvata' ORDER BY id DESC LIMIT " . self::REVISIONI_MAX, [$id]), 'id');
        if (count($tenere) >= self::REVISIONI_MAX) Db::run("DELETE FROM blog_revisioni WHERE articolo_id = ? AND tipo = 'salvata' AND id < ?", [$id, (int) min($tenere)]);
    }

    /** Le revisioni di un articolo, le più recenti prima. */
    public static function revisioni(int $id): array
    {
        return array_map(function ($r) {
            $d = json_decode((string) $r['dati'], true) ?: [];
            $r['titolo'] = (string) ($d['testi']['it']['titolo'] ?? '');
            $r['parole'] = self::contaParole(self::testo((array) ($d['testi']['it']['blocchi'] ?? [])));
            $r['dati'] = $d;
            return $r;
        }, Db::all("SELECT r.*, u.name AS utente FROM blog_revisioni r LEFT JOIN users u ON u.id = r.utente_id WHERE r.articolo_id = ? AND r.tipo = 'salvata' ORDER BY r.id DESC", [$id]));
    }

    /**
     * Le differenze tra due istantanee in una lingua, riga per riga (titolo, riassunto, testo): [['=', riga] | ['-', riga] | ['+', riga]].
     * Un confronto semplice (sottosequenza comune più lunga), come la pagina delle revisioni di WordPress.
     */
    public static function confronta(array $prima, array $dopo, string $lingua = 'it'): array
    {
        $righe = function (array $d) use ($lingua): array {
            $t = (array) ($d['testi'][$lingua] ?? []);
            if (!$t) return [];
            $r = ['Titolo: ' . ($t['titolo'] ?? ''), 'Riassunto: ' . ($t['riassunto'] ?? '')];
            foreach (preg_split('/\n+/', self::testo((array) ($t['blocchi'] ?? []))) ?: [] as $x) if (trim($x) !== '') $r[] = trim($x);
            return array_slice($r, 0, 600);
        };
        $a = $righe($prima); $b = $righe($dopo);
        $n = count($a); $m = count($b);
        $l = array_fill(0, $n + 1, array_fill(0, $m + 1, 0));
        for ($i = $n - 1; $i >= 0; $i--) for ($j = $m - 1; $j >= 0; $j--) $l[$i][$j] = $a[$i] === $b[$j] ? $l[$i + 1][$j + 1] + 1 : max($l[$i + 1][$j], $l[$i][$j + 1]);
        $out = []; $i = 0; $j = 0;
        while ($i < $n && $j < $m) {
            if ($a[$i] === $b[$j]) { $out[] = ['=', $a[$i]]; $i++; $j++; }
            elseif ($l[$i + 1][$j] >= $l[$i][$j + 1]) $out[] = ['-', $a[$i++]];
            else $out[] = ['+', $b[$j++]];
        }
        while ($i < $n) $out[] = ['-', $a[$i++]];
        while ($j < $m) $out[] = ['+', $b[$j++]];
        return $out;
    }

    /** Il salvataggio automatico dell'editor, se è più recente dell'ultimo salvataggio vero. */
    public static function autosalvataggio(int $id): ?array
    {
        $r = Db::one("SELECT * FROM blog_revisioni WHERE articolo_id = ? AND tipo = 'auto' ORDER BY id DESC LIMIT 1", [$id]);
        if (!$r) return null;
        // Ogni salvataggio vero toglie quello automatico: se c'è, è più recente (anche nello stesso secondo).
        $agg = (string) Db::val('SELECT aggiornato_il FROM blog_articoli WHERE id = ?', [$id], '');
        if ((string) $r['creato_il'] < $agg) return null;
        $r['dati'] = json_decode((string) $r['dati'], true) ?: [];
        return $r;
    }

    /** Salvataggio automatico dall'editor (ogni due minuti, solo se qualcosa è cambiato): una riga sola per articolo. */
    public static function autosalva(int $id, array $in, int $utenteId): void
    {
        if (!Db::val('SELECT id FROM blog_articoli WHERE id = ?', [$id])) throw new \RuntimeException('Articolo inesistente.');
        $testi = [];
        foreach (self::LINGUE as $l) {
            $x = is_array($in[$l] ?? null) ? $in[$l] : [];
            $s = fn(string $k, int $max) => mb_substr(trim((string) (is_scalar($x[$k] ?? null) ? $x[$k] : '')), 0, $max);
            $testi[$l] = ['titolo' => $s('titolo', self::TITOLO_MAX), 'slug' => self::slug($s('slug', 120)), 'riassunto' => $s('riassunto', self::RIASSUNTO_MAX),
                          'seo_titolo' => $s('seo_titolo', 120), 'seo_descrizione' => $s('seo_descrizione', 300),
                          'blocchi' => self::normalizzaBlocchi(is_array($x['b'] ?? null) ? $x['b'] : []), 'pubblica' => $l === 'it' || !empty($x['pubblica']) ? 1 : 0];
        }
        $dati = ['categoria_id' => (int) ($in['categoria_id'] ?? 0), 'immagine_id' => (int) ($in['immagine_id'] ?? 0), 'in_evidenza' => !empty($in['in_evidenza']) ? 1 : 0,
                 'tag' => array_values(array_filter(array_map('trim', explode(',', (string) ($in['tag'] ?? ''))))), 'testi' => $testi];
        Db::tx(function () use ($id, $dati, $utenteId) {
            Db::run("DELETE FROM blog_revisioni WHERE articolo_id = ? AND tipo = 'auto'", [$id]);
            Db::insert('blog_revisioni', ['articolo_id' => $id, 'tipo' => 'auto', 'dati' => json_encode($dati, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), 'utente_id' => $utenteId ?: null, 'creato_il' => Support::now()]);
        });
    }

    /** Una revisione (o un salvataggio automatico) come valori dell'editor: la stessa forma di $_POST, da rimettere nel modulo. */
    public static function comeModulo(array $dati): array
    {
        $out = ['categoria_id' => (int) ($dati['categoria_id'] ?? 0), 'immagine_id' => (int) ($dati['immagine_id'] ?? 0), 'in_evidenza' => (int) ($dati['in_evidenza'] ?? 0),
                'tag' => implode(', ', (array) ($dati['tag'] ?? []))];
        foreach (self::LINGUE as $l) {
            $t = (array) ($dati['testi'][$l] ?? []);
            $out[$l] = ['titolo' => (string) ($t['titolo'] ?? ''), 'slug' => (string) ($t['slug'] ?? ''), 'riassunto' => (string) ($t['riassunto'] ?? ''),
                        'seo_titolo' => (string) ($t['seo_titolo'] ?? ''), 'seo_descrizione' => (string) ($t['seo_descrizione'] ?? ''),
                        'blocchi' => (array) ($t['blocchi'] ?? []), 'pubblica' => (int) ($t['pubblica'] ?? ($l === 'it' ? 1 : 0))];
        }
        return $out;
    }

    /** Rimette un articolo com'era in una revisione (lo stato resta quello di adesso); la versione di adesso resta tra le revisioni. */
    public static function ripristinaRevisione(int $revisioneId, int $utenteId): int
    {
        $r = Db::one("SELECT * FROM blog_revisioni WHERE id = ? AND tipo = 'salvata'", [$revisioneId]);
        if (!$r) throw new \RuntimeException('Revisione inesistente.');
        $id = (int) $r['articolo_id'];
        $a = Db::one('SELECT * FROM blog_articoli WHERE id = ?', [$id]);
        if (!$a) throw new \RuntimeException('Articolo inesistente.');
        $m = self::comeModulo(json_decode((string) $r['dati'], true) ?: []);
        foreach (self::LINGUE as $l) { $m[$l]['b'] = $m[$l]['blocchi']; unset($m[$l]['blocchi']); }
        $azione = in_array((string) $a['stato'], ['pubblicato', 'programmato'], true) ? 'aggiorna' : 'bozza';
        self::salva($m + ['id' => $id, 'azione' => $azione, 'data' => self::aLocale((string) $a['pubblicato_il'])], $utenteId);
        return $id;
    }

    public static function cestina(int $id): void
    {
        $a = Db::one('SELECT stato FROM blog_articoli WHERE id = ?', [$id]);
        if (!$a || $a['stato'] === 'cestino') return;
        Db::update('blog_articoli', ['stato' => 'cestino', 'stato_prima' => $a['stato'], 'aggiornato_il' => Support::now()], 'id = :bid', ['bid' => $id]);
        if (in_array($a['stato'], ['pubblicato', 'programmato'], true)) self::dopoPubblicazione([], true);
    }

    /** Dal cestino torna bozza (come in WordPress): si ripubblica dall'editor. */
    public static function ripristina(int $id): void
    {
        Db::update('blog_articoli', ['stato' => 'bozza', 'stato_prima' => '', 'aggiornato_il' => Support::now()], "id = :bid AND stato = 'cestino'", ['bid' => $id]);
    }

    /** Eliminazione definitiva, solo dal cestino: testi, tag, revisioni e indirizzi vecchi. Le foto restano nella libreria. */
    public static function elimina(int $id): bool
    {
        if (!Db::val("SELECT id FROM blog_articoli WHERE id = ? AND stato = 'cestino'", [$id])) return false;
        Db::tx(function () use ($id) {
            foreach (['blog_testi', 'blog_articoli_tag', 'blog_revisioni', 'blog_slug_vecchi'] as $t) Db::run("DELETE FROM $t WHERE articolo_id = ?", [$id]);
            Db::run('DELETE FROM blog_articoli WHERE id = ?', [$id]);
        });
        return true;
    }

    /** Una copia come bozza (titoli con «(copia)», indirizzi nuovi, stessi tag e foto). */
    public static function duplica(int $id, int $utenteId): int
    {
        $a = self::perEditor($id);
        if (!$a) throw new \RuntimeException('Articolo inesistente.');
        $m = self::comeModulo(self::istantanea($id));
        foreach (self::LINGUE as $l) {
            if ($m[$l]['titolo'] === '') continue;
            $m[$l]['titolo'] = mb_substr($m[$l]['titolo'] . ($l === 'en' ? ' (copy)' : ' (copia)'), 0, self::TITOLO_MAX);
            $m[$l]['slug'] = '';
        }
        foreach (self::LINGUE as $l) { $m[$l]['b'] = $m[$l]['blocchi']; unset($m[$l]['blocchi']); }
        return self::salva($m + ['id' => 0, 'azione' => 'bozza'], $utenteId)['id'];
    }

    // ------------------------------------------------------------------ categorie e tag (amministrazione)

    public static function salvaCategoria(array $in): int
    {
        $id = (int) ($in['id'] ?? 0);
        $nome = mb_substr(trim((string) ($in['nome'] ?? '')), 0, 80);
        if ($nome === '') throw new \RuntimeException('Scrivi il nome della categoria.');
        $nomeEn = mb_substr(trim((string) ($in['nome_en'] ?? '')), 0, 80);
        $slug = self::slug(trim((string) ($in['slug'] ?? '')) ?: $nome);
        if ($slug === '') throw new \RuntimeException('Il nome della categoria deve avere almeno una lettera o un numero.');
        if (Db::val('SELECT id FROM blog_categorie WHERE slug = ? AND id <> ?', [$slug, $id])) throw new \RuntimeException('C\'è già una categoria con l\'indirizzo «' . $slug . '».');
        $slugEn = self::slug(trim((string) ($in['slug_en'] ?? '')) ?: $nomeEn);
        $dati = ['nome' => $nome, 'nome_en' => $nomeEn, 'slug' => $slug, 'slug_en' => $slugEn,
                 'descrizione' => mb_substr(trim((string) ($in['descrizione'] ?? '')), 0, 500), 'descrizione_en' => mb_substr(trim((string) ($in['descrizione_en'] ?? '')), 0, 500),
                 'posizione' => (int) ($in['posizione'] ?? 0)];
        if ($id > 0) Db::update('blog_categorie', $dati, 'id = :bid', ['bid' => $id]);
        else $id = Db::insert('blog_categorie', $dati);
        self::$categorie = null;
        return $id;
    }

    /** Elimina una categoria: i suoi articoli restano, senza categoria. */
    public static function eliminaCategoria(int $id): void
    {
        Db::run('UPDATE blog_articoli SET categoria_id = NULL WHERE categoria_id = ?', [$id]);
        Db::run('DELETE FROM blog_categorie WHERE id = ?', [$id]);
        self::$categorie = null;
    }

    public static function salvaTag(int $id, string $nome, string $nomeEn): void
    {
        $nome = mb_substr(trim($nome), 0, 60);
        if ($nome === '') throw new \RuntimeException('Il tag non può restare senza nome.');
        $slug = self::slug($nome);
        if ($slug === '') throw new \RuntimeException('Il nome del tag deve avere almeno una lettera o un numero.');
        if (Db::val('SELECT id FROM blog_tag WHERE slug = ? AND id <> ?', [$slug, $id])) throw new \RuntimeException('C\'è già un tag «' . $nome . '».');
        Db::update('blog_tag', ['nome' => $nome, 'nome_en' => mb_substr(trim($nomeEn), 0, 60), 'slug' => $slug], 'id = :bid', ['bid' => $id]);
    }

    public static function eliminaTag(int $id): void
    {
        Db::run('DELETE FROM blog_articoli_tag WHERE tag_id = ?', [$id]);
        Db::run('DELETE FROM blog_tag WHERE id = ?', [$id]);
    }

    /** Tutti i tag con il numero di articoli (anche bozze). */
    public static function tuttiITag(): array
    {
        return Db::all('SELECT g.*, (SELECT COUNT(*) FROM blog_articoli_tag x WHERE x.tag_id = g.id) AS n FROM blog_tag g ORDER BY g.nome');
    }

    /** Tutte le categorie con il numero di articoli (anche bozze, non il cestino). */
    public static function tutteLeCategorie(): array
    {
        return Db::all("SELECT c.*, (SELECT COUNT(*) FROM blog_articoli a WHERE a.categoria_id = c.id AND a.stato <> 'cestino') AS n FROM blog_categorie c ORDER BY c.posizione, c.nome");
    }

    // ------------------------------------------------------------------ feed, sitemap, file per gli assistenti

    /** Il feed RSS 2.0 degli ultimi 20 articoli in quella lingua, con il testo intero. */
    public static function rss(string $lingua): string
    {
        $x = fn(string $s) => htmlspecialchars($s, ENT_XML1 | ENT_QUOTES, 'UTF-8');
        $titolo = self::imp($lingua === 'en' ? 'titolo_en' : 'titolo') . ' · ' . (Seo::get('az.nome') ?: 'Welcome MyHouse');
        $elenco = self::elenco($lingua, [], 1, 20)['articoli'];
        $ultima = $elenco ? max(array_map(fn($a) => strtotime($a['aggiornato_il'] ?: $a['pubblicato_il']) ?: 0, $elenco)) : time();
        // Nel feed gli indirizzi sono assoluti (anche ognuno di quelli di srcset).
        $assoluti = fn(string $h) => (string) preg_replace_callback('/\b(href|src|srcset)="([^"]*)"/', fn($m) => $m[1] . '="' . Support::e(implode(', ', array_map(
            fn($u) => str_starts_with(trim($u), '/') ? Seo::conOrigine(trim($u)) : trim($u), explode(',', html_entity_decode($m[2], ENT_QUOTES | ENT_HTML5, 'UTF-8'))))) . '"', $h);
        $t = '<?xml version="1.0" encoding="UTF-8"?>' . "\n"
           . '<rss version="2.0" xmlns:atom="http://www.w3.org/2005/Atom" xmlns:content="http://purl.org/rss/1.0/modules/content/" xmlns:dc="http://purl.org/dc/elements/1.1/">' . "\n<channel>\n"
           . '<title>' . $x($titolo) . "</title>\n<link>" . $x(Seo::assoluto(self::base($lingua))) . "</link>\n"
           . '<description>' . $x(self::imp($lingua === 'en' ? 'intro_en' : 'intro')) . "</description>\n<language>" . ($lingua === 'en' ? 'en-GB' : 'it-IT') . "</language>\n"
           . '<lastBuildDate>' . gmdate(DATE_RSS, $ultima) . "</lastBuildDate>\n"
           . '<atom:link href="' . $x(Seo::assoluto(self::feed($lingua))) . '" rel="self" type="application/rss+xml"/>' . "\n";
        foreach ($elenco as $s) {
            $a = self::articolo($lingua, $s['slug']);
            if (!$a) continue;
            $url = Seo::assoluto($a['percorso']);
            $img = $a['immagine'] ? '<p><img src="' . Support::e($a['immagine']['url']) . '" alt="' . Support::e($a['immagine']['alt']) . '"></p>' : '';
            $t .= "<item>\n<title>" . $x($a['titolo']) . "</title>\n<link>" . $x($url) . "</link>\n<guid isPermaLink=\"true\">" . $x($url) . "</guid>\n"
                . '<pubDate>' . gmdate(DATE_RSS, strtotime($a['pubblicato_il']) ?: time()) . "</pubDate>\n<dc:creator>" . $x(self::imp('autore')) . "</dc:creator>\n"
                . ($a['categoria'] ? '<category>' . $x($a['categoria']['nome']) . "</category>\n" : '')
                . implode('', array_map(fn($g) => '<category>' . $x($g['nome']) . "</category>\n", $a['tag']))
                . '<description>' . $x($a['riassunto'] !== '' ? $a['riassunto'] : mb_substr($a['testo'], 0, 300)) . "</description>\n"
                . '<content:encoded><![CDATA[' . str_replace(']]>', ']]]]><![CDATA[>', $assoluti($img . $a['html'])) . "]]></content:encoded>\n</item>\n";
        }
        return $t . "</channel>\n</rss>\n";
    }

    /** Le righe della sitemap: articoli (con la lingua gemella) e categorie con articoli. @return array<array{0:string,1:string,2:array}> [percorso, lastmod, [lingua => percorso]] */
    public static function perSitemap(): array
    {
        if (!self::attivo()) return [];
        $out = [];
        $righe = Db::all('SELECT a.id, a.pubblicato_il, a.aggiornato_il, t.lingua, t.slug FROM blog_articoli a JOIN blog_testi t ON t.articolo_id = a.id
                          WHERE ' . self::visibile() . ' ORDER BY a.pubblicato_il DESC', [Support::now()]);
        $per = [];
        foreach ($righe as $r) $per[(int) $r['id']][$r['lingua']] = $r;
        foreach ($per as $lingue) {
            $alt = count($lingue) > 1 ? array_map(fn($r) => self::percorso($r['lingua'], $r['slug']), $lingue) : [];
            foreach ($lingue as $r) $out[] = [self::percorso($r['lingua'], $r['slug']), substr((string) ($r['aggiornato_il'] ?: $r['pubblicato_il']), 0, 10), $alt];
        }
        foreach (self::LINGUE as $l) foreach (self::categorieConArticoli($l) as $c) $out[] = [$c['percorso'], '', []];
        return $out;
    }

    /** La data dell'ultimo articolo uscito (per il lastmod di /blog). */
    public static function ultimaUscita(string $lingua): string
    {
        return substr((string) Db::val('SELECT MAX(a.pubblicato_il) FROM blog_articoli a JOIN blog_testi t ON t.articolo_id = a.id AND t.lingua = ? WHERE ' . self::visibile(), [$lingua, Support::now()], ''), 0, 10);
    }
}
