<?php
namespace MHW;

/**
 * 9Y — L'assistente del Blog (Amministrazione → Blog → editor): propone una bozza da un titolo o una scaletta, titoli
 * alternativi, il riassunto, titolo e descrizione per Google e la versione inglese. Usa la chiave del Concierge AI
 * (Assistente::perBlog: stesso tetto di spesa, registro con esito «blog»).
 *
 * Regole (decisione del titolare: «come assistente»):
 *  - riempie l'editor e basta: non salva, non pubblica, non programma niente. L'amministratore rilegge e decide;
 *  - non inventa numeri, leggi, prezzi, citazioni, nomi di persone o di attività reali: dove servirebbe un dato
 *    scrive «[da verificare: …]», che l'editor evidenzia e che va tolto prima di pubblicare;
 *  - di Welcome MyHouse dice solo i fatti di Amministrazione → SEO e GEO (llms.intro e llms.fatti), gli stessi
 *    che leggono gli assistenti AI esterni;
 *  - risponde in JSON; quello che arriva passa da Blog::normalizzaBlocchi come quello scritto a mano.
 */
final class BlogAssistente
{
    public const COMPITI = ['bozza' => 'bozza', 'titoli' => 'titoli', 'riassunto' => 'riassunto', 'seo' => 'testi per Google', 'inglese' => 'versione inglese'];
    public const LUNGHEZZE = ['breve' => 600, 'media' => 1000, 'lunga' => 1500];
    /** I blocchi che l'assistente può proporre (niente immagini, pulsanti e citazioni: le citazioni inventate sono il primo rischio). */
    private const TIPI_AI = ['paragrafo', 'titolo', 'elenco', 'nota', 'domanda', 'separatore'];

    public static function disponibile(): bool { return Assistente::configurato(); }

    private static function istruzioni(): string
    {
        $fatti = trim(Seo::get('llms.intro') . "\n" . Seo::get('llms.fatti'));
        return "Sei l'assistente di redazione del blog di " . (Seo::get('az.nome') ?: 'Welcome MyHouse') . ", il welcome book digitale per case vacanza, B&B, affittacamere e agriturismi in Italia.\n"
            . "Chi legge il blog: proprietari e gestori di strutture ricettive (host), spesso non tecnici.\n\n"
            . "REGOLE, SEMPRE:\n"
            . "1. Scrivi in italiano semplice e caldo, dai del tu al lettore, frasi brevi, paragrafi di 2-4 frasi. Niente frasi fatte da pubblicità, niente punti esclamativi a raffica.\n"
            . "2. Non inventare mai: numeri, percentuali, statistiche, prezzi, date, scadenze, leggi e articoli di legge, sanzioni, studi, fonti, citazioni, nomi di persone, aziende, locali o strutture reali. Se un dato servirebbe ma non sei certo, scrivi al suo posto [da verificare: cosa controllare].\n"
            . "3. Su norme e obblighi (CIN, comunicazione degli ospiti alla Questura, imposta di soggiorno, sicurezza) resta generale e invita a verificare con il Comune, la Regione o un consulente.\n"
            . "4. Parla di " . (Seo::get('az.nome') ?: 'Welcome MyHouse') . " solo con i fatti elencati qui sotto, al massimo in un paragrafo verso la fine, senza toni da venditore.\n"
            . "5. Dentro i testi usa solo **grassetto**, *corsivo* e link nella forma [testo](/percorso) verso pagine di questo sito (/registrati, /domande, /blog). Niente HTML, niente altri link, niente # per i titoli (i titoli sono blocchi a parte).\n"
            . "6. Rispondi SOLO con un oggetto JSON valido: niente testo prima o dopo, niente ```.\n\n"
            . "FATTI SU " . mb_strtoupper(Seo::get('az.nome') ?: 'Welcome MyHouse') . " (gli unici che puoi usare):\n" . ($fatti !== '' ? $fatti : '(nessuno: non parlarne)');
    }

    /** Il formato dei blocchi, uguale per bozza e traduzione. */
    private const FORMATO_BLOCCHI = "Tipi di blocco ammessi (in \"blocchi\", nell'ordine in cui si leggono):\n"
        . "{\"tipo\":\"paragrafo\",\"testo\":\"...\"}\n"
        . "{\"tipo\":\"titolo\",\"livello\":2,\"testo\":\"...\"}  (livello 2 per le sezioni, 3 per le sottosezioni)\n"
        . "{\"tipo\":\"elenco\",\"numerato\":false,\"voci\":[\"...\",\"...\"]}\n"
        . "{\"tipo\":\"nota\",\"testo\":\"un consiglio pratico in evidenza\"}\n"
        . "{\"tipo\":\"domanda\",\"domanda\":\"...\",\"risposta\":\"...\"}  (domande frequenti, in fondo)\n";

    /**
     * Esegue un compito. $in: argomento, scaletta, lunghezza, note (bozza); titolo, riassunto, seo_titolo, seo_descrizione,
     * blocchi (array) dell'articolo in italiano (gli altri). @return array il risultato pulito, pronto per l'editor
     */
    public static function esegui(string $compito, array $in): array
    {
        if (!isset(self::COMPITI[$compito])) throw new \RuntimeException('Compito sconosciuto.');
        if (!self::disponibile()) throw new \RuntimeException('L\'assistente non è configurato: manca la chiave API di Anthropic (Amministrazione → Impostazioni → Concierge AI).');
        $s = fn(string $k, int $max) => mb_substr(trim((string) (is_scalar($in[$k] ?? null) ? $in[$k] : '')), 0, $max);
        $blocchi = Blog::normalizzaBlocchi(is_array($in['blocchi'] ?? null) ? $in['blocchi'] : []);
        $testo = mb_substr(Blog::testo($blocchi), 0, 24000);
        $titolo = $s('titolo', Blog::TITOLO_MAX);

        switch ($compito) {
            case 'bozza':
                $argomento = $s('argomento', 300);
                if ($argomento === '') throw new \RuntimeException('Scrivi l\'argomento o il titolo dell\'articolo che vuoi.');
                $parole = self::LUNGHEZZE[$s('lunghezza', 10)] ?? self::LUNGHEZZE['media'];
                $r = "COMPITO: bozza\nScrivi la bozza di un articolo per il blog.\nArgomento o titolo: $argomento\n"
                   . 'Scaletta o punti da toccare: ' . ($s('scaletta', 3000) ?: '(nessuna: decidi tu i punti più utili per un host)') . "\n"
                   . "Lunghezza: circa $parole parole.\n"
                   . (($n = $s('note', 1000)) !== '' ? "Note della redazione: $n\n" : '')
                   . "\nStruttura: un'apertura che dica subito al lettore cosa ci guadagna; da 3 a 6 sezioni, ognuna con un titolo di livello 2; dove aiuta un elenco o un riquadro con un consiglio pratico; "
                   . "se l'argomento lo suggerisce, 2 o 3 domande e risposte in fondo; una chiusura breve.\n\n"
                   . self::FORMATO_BLOCCHI
                   . "\nRispondi con: {\"titolo\":\"al massimo 70 caratteri\",\"riassunto\":\"1-2 frasi, al massimo 280 caratteri\",\"seo_titolo\":\"al massimo 60 caratteri, senza il nome del sito\",\"seo_descrizione\":\"tra 120 e 155 caratteri\",\"blocchi\":[...]}";
                $j = self::chiedi($r, 'bozza', (int) min(8000, 2500 + $parole * 3), 'medium');
                return self::articolo($j, true);

            case 'titoli':
                if ($titolo === '' && $testo === '') throw new \RuntimeException('Scrivi almeno il titolo o un po\' di testo: l\'assistente parte da lì.');
                $r = "COMPITO: titoli\nProponi 5 titoli alternativi per questo articolo: chiari e concreti, che dicano al lettore cosa trova, al massimo 70 caratteri, senza punto esclamativo e senza esagerazioni. "
                   . "Varia lo stile (una domanda, un «come fare», una promessa concreta); un numero solo se l'articolo ha davvero quell'elenco.\n"
                   . "Titolo di adesso: " . ($titolo ?: '(nessuno)') . "\nArticolo:\n" . ($testo ?: '(ancora vuoto)') . "\n\nRispondi con: {\"titoli\":[\"...\",\"...\",\"...\",\"...\",\"...\"]}";
                $j = self::chiedi($r, 'titoli', 800);
                $t = array_values(array_filter(array_map(fn($x) => mb_substr(trim(is_scalar($x) ? (string) $x : ''), 0, Blog::TITOLO_MAX), (array) ($j['titoli'] ?? [])), fn($x) => $x !== ''));
                if (!$t) throw new \RuntimeException('L\'assistente non ha proposto titoli: riprova.');
                return ['titoli' => array_slice($t, 0, 8)];

            case 'riassunto':
                if ($testo === '') throw new \RuntimeException('L\'articolo non ha ancora il testo: scrivilo (o fai la bozza) e poi chiedi il riassunto.');
                $r = "COMPITO: riassunto\nScrivi il riassunto dell'articolo: 1 o 2 frasi, al massimo 280 caratteri, che dicano cosa impara chi legge. Non cominciare con «In questo articolo».\n"
                   . "Titolo: $titolo\nArticolo:\n$testo\n\nRispondi con: {\"riassunto\":\"...\"}";
                $j = self::chiedi($r, 'riassunto', 600);
                $x = mb_substr(trim((string) ($j['riassunto'] ?? '')), 0, Blog::RIASSUNTO_MAX);
                if ($x === '') throw new \RuntimeException('L\'assistente non ha scritto il riassunto: riprova.');
                return ['riassunto' => $x];

            case 'seo':
                if ($testo === '' && $titolo === '') throw new \RuntimeException('Scrivi almeno il titolo o il testo: l\'assistente parte da lì.');
                $r = "COMPITO: seo\nScrivi il titolo e la descrizione per i risultati di Google di questo articolo.\n"
                   . "seo_titolo: al massimo 60 caratteri, con la parola chiave principale verso l'inizio, senza il nome del sito.\n"
                   . "seo_descrizione: tra 120 e 155 caratteri, concreta, che inviti a leggere senza esagerare.\n"
                   . "Titolo: $titolo\nRiassunto: " . $s('riassunto', 400) . "\nArticolo:\n" . mb_substr($testo, 0, 8000) . "\n\nRispondi con: {\"seo_titolo\":\"...\",\"seo_descrizione\":\"...\"}";
                $j = self::chiedi($r, 'seo', 600);
                $st = mb_substr(trim((string) ($j['seo_titolo'] ?? '')), 0, 120); $sd = mb_substr(trim((string) ($j['seo_descrizione'] ?? '')), 0, 300);
                if ($st === '' && $sd === '') throw new \RuntimeException('L\'assistente non ha scritto i testi per Google: riprova.');
                return ['seo_titolo' => $st, 'seo_descrizione' => $sd];

            case 'inglese':
                if ($titolo === '' || !$blocchi) throw new \RuntimeException('Per la versione inglese servono il titolo e il testo in italiano.');
                $origine = ['titolo' => $titolo, 'riassunto' => $s('riassunto', 400), 'seo_titolo' => $s('seo_titolo', 120), 'seo_descrizione' => $s('seo_descrizione', 300), 'blocchi' => $blocchi];
                $r = "COMPITO: inglese\nTraduci in inglese britannico questo articolo (JSON) per host stranieri che hanno una struttura in Italia. Tono naturale, non letterale.\n"
                   . "Tieni la stessa struttura: stessi blocchi, stesso numero, stesso ordine. Traduci solo i testi (titolo, riassunto, seo_titolo, seo_descrizione, testo, voci, domanda, risposta, didascalia, autore); "
                   . "lascia uguali \"tipo\", \"livello\", \"numerato\", \"media\" e \"url\". Nei link [testo](indirizzo) traduci il testo e lascia l'indirizzo. «[da verificare: …]» diventa «[to be checked: …]». "
                   . "Non aggiungere e non togliere niente. seo_titolo al massimo 60 caratteri, seo_descrizione tra 120 e 155 (se in italiano sono vuoti, scrivili tu).\n\n"
                   . "L'ARTICOLO:\n" . json_encode($origine, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)
                   . "\n\nRispondi con lo stesso JSON tradotto: {\"titolo\":\"...\",\"riassunto\":\"...\",\"seo_titolo\":\"...\",\"seo_descrizione\":\"...\",\"blocchi\":[...]}";
                $j = self::chiedi($r, 'inglese', (int) min(12000, 1500 + Blog::contaParole($testo) * 3));
                $out = self::articolo($j, false);
                // I campi che non sono testo restano quelli dell'italiano (foto, indirizzi, livelli), se i blocchi corrispondono.
                if (count($out['blocchi']) === count($blocchi)) {
                    foreach ($out['blocchi'] as $i => &$b) {
                        if (($b['tipo'] ?? '') !== ($blocchi[$i]['tipo'] ?? '')) { $b = $blocchi[$i]; continue; }
                        foreach (['media', 'url', 'livello', 'numerato'] as $k) if (array_key_exists($k, $blocchi[$i])) $b[$k] = $blocchi[$i][$k];
                    }
                    unset($b);
                }
                $out['blocchi'] = self::percorsiInglesi($out['blocchi']);
                return $out;
        }
        return [];
    }

    /** La chiamata e la lettura del JSON (anche se arriva tra ``` o con due righe intorno). */
    private static function chiedi(string $richiesta, string $cosa, int $maxToken, string $sforzo = 'low'): array
    {
        $testo = Assistente::perBlog(self::istruzioni(), $richiesta, self::COMPITI[$cosa] ?? $cosa, $maxToken, $sforzo);
        $a = strpos($testo, '{'); $b = strrpos($testo, '}');
        $j = $a !== false && $b !== false && $b > $a ? json_decode(substr($testo, $a, $b - $a + 1), true) : null;
        if (!is_array($j)) throw new \RuntimeException('La risposta dell\'assistente non si legge (non è nel formato atteso): riprova.');
        return $j;
    }

    /** Titolo, riassunto, testi per Google e blocchi puliti (dalla bozza: solo i tipi ammessi per l'assistente). */
    private static function articolo(array $j, bool $soloTipiAi): array
    {
        $grezzi = array_values(array_filter((array) ($j['blocchi'] ?? []), 'is_array'));
        if ($soloTipiAi) $grezzi = array_values(array_filter($grezzi, fn($b) => in_array((string) ($b['tipo'] ?? ''), self::TIPI_AI, true)));
        $blocchi = Blog::normalizzaBlocchi($grezzi);
        if (!$blocchi) throw new \RuntimeException('L\'assistente non ha scritto il testo: riprova.');
        $t = fn(string $k, int $max) => mb_substr(trim(preg_replace('/\s+/u', ' ', is_scalar($j[$k] ?? null) ? (string) $j[$k] : '') ?? ''), 0, $max);
        return ['titolo' => $t('titolo', Blog::TITOLO_MAX), 'riassunto' => $t('riassunto', Blog::RIASSUNTO_MAX), 'seo_titolo' => $t('seo_titolo', 120),
                'seo_descrizione' => $t('seo_descrizione', 300), 'blocchi' => $blocchi, 'da_verificare' => substr_count(json_encode($blocchi, JSON_UNESCAPED_UNICODE) ?: '', '[da verificare')];
    }

    /** Nella versione inglese i link alle pagine del sito che hanno la gemella inglese puntano a quella (/registrati → /en/register). */
    private static function percorsiInglesi(array $blocchi): array
    {
        $mappa = fn(string $u) => LinguaSito::COPPIE[$u] ?? $u;
        $nel = fn(string $s) => (string) preg_replace_callback('/\]\((\/[^)\s]*)\)/', fn($m) => '](' . $mappa($m[1]) . ')', $s);
        foreach ($blocchi as &$b) {
            foreach (['testo', 'risposta', 'didascalia'] as $k) if (isset($b[$k]) && is_string($b[$k])) $b[$k] = $nel($b[$k]);
            if (isset($b['voci'])) $b['voci'] = array_map(fn($v) => $nel((string) $v), (array) $b['voci']);
            if (($b['tipo'] ?? '') === 'pulsante' && isset($b['url'])) $b['url'] = $mappa((string) $b['url']);
        }
        unset($b);
        return $blocchi;
    }
}
