<?php
/**
 * Contenuti della pagina (testi del design) e generatori dei motivi a pixel.
 * Riproducono la logica di renderVals() del design.
 */
defined('BLACKOUT') || exit;

const ACC = 'var(--accent)';
const SC  = ['#EBC6F2', '#D08BE3', '#A548BF', '#6E2A7E', '#3B1640'];

/* ---------- Hero: campo di pixel costruito dai bot (9 × 36) ---------- */
function hero_field(): array
{
    $out = [];
    $R = 9; $CO = 36;
    for ($r = 0; $r < $R; $r++) {
        for ($c = 0; $c < $CO; $c++) {
            $h  = min($R, 1 + intdiv($c, 4));
            $on = $r >= $R - $h;
            $out[] = $on
                ? ['c' => SC[min(4, intdiv($r, 2))], 'd' => round($c * 0.22 + ($R - $r) * 0.18, 2) . 's']
                : null;
        }
    }
    return $out;
}

/* ---------- Hero: feed "Attività in corso" ---------- */
$FEED = [
    ['who' => 'Ricerca ·',  't' => 'trovati 3 nuovi contatti nella nicchia',          'c' => '#F4E6F1'],
    ['who' => 'Email ·',    't' => 'bozza pronta, in attesa di approvazione',          'c' => ACC],
    ['who' => 'Email ·',    't' => 'approvata da M.R., partita alle 09:41',            'c' => ACC],
    ['who' => 'Analisi ·',  't' => 'aperta e letta due volte: segnalata al team',      'c' => '#A548BF'],
    ['who' => 'Recap ·',    't' => 'messaggio WhatsApp programmato per domani',        'c' => '#EBC6F2'],
    ['who' => 'Ricerca ·',  't' => 'aggiornato il foglio condiviso, 12 righe nuove',   'c' => '#F4E6F1'],
    ['who' => 'Report ·',   't' => 'bozza del report mensile in preparazione',         'c' => '#A548BF'],
];
$FEED_OPACITY = [1, 0.7, 0.45];
/** Le 3 righe visibili al tick indicato (stessa formula del design). */
function feed_rows(array $feed, int $tick): array
{
    $n = count($feed);
    return array_map(fn ($k) => $feed[($tick + 10 - $k) % $n], [0, 1, 2]);
}

/* ---------- Marquee ---------- */
$MARQUEE = ['Ricerca contatti', 'Email con il vostro marchio', 'Aperture e clic tracciati', 'Recap su WhatsApp', 'Piano editoriale', 'LinkedIn', 'Blog e newsletter', 'Report mensile', 'Supervisione umana'];

/* ---------- Manifesto: parole (le ultime 9 in colore accento) ---------- */
$MANIFESTO = 'Non vendiamo pacchetti. Ascoltiamo come lavorate, capiamo chi sono i vostri clienti e costruiamo intorno a voi un sistema che li trova, li contatta e vi tiene presenti. Ogni giorno. Con la vostra voce. Sotto il vostro controllo.';
function manifesto_words(string $text): array
{
    $w = explode(' ', $text);
    $n = count($w);
    $out = [];
    foreach ($w as $i => $t) {
        $out[] = ['t' => $t, 'c' => $i >= $n - 9 ? ACC : '#F4E6F1'];
    }
    return $out;
}

/* ---------- Chip "Nessun altro dovrebbe decidere…" ---------- */
$OWNS = ['I vostri dati', 'Il vostro marchio', 'I vostri contatti', 'Il vostro tono', 'Cosa parte e quando', 'I vostri risultati'];

/* ---------- Servizi (pilastri) con icona a pixel 12 × 10 ---------- */
$PIXEL_PAL = ['X' => '#12071A', 'O' => '#A548BF', 'o' => '#D08BE3', 'H' => '#6E2A7E', '.' => null];
$PILLARS = [
    ['t' => 'Trovare i clienti giusti', 's' => 'Ricerca, selezione e valutazione dei contatti nella vostra nicchia.',
     'd' => 'Individuiamo aziende e professionisti che corrispondono al vostro cliente ideale e li trasformiamo in una banca dati ordinata, valutata e pronta all’uso, anche per il vostro team telefonico.',
     'tags' => ['Ricerca per settore e area', 'Valutazione dei contatti', 'Liste per chi chiama'],
     'g' => ['............', '...XXXX.....', '..XOOOOX....', '.XOOooOOX...', '.XOOooOOX...', '.XOOOOOOX...', '..XOOOOX....', '...XXXXHH...', '.......HHH..', '........HH..']],
    ['t' => 'Contattarli e seguirli', 's' => 'Email con la vostra immagine, ricontatti e recap automatici.',
     'd' => 'Messaggi costruiti sul vostro tono e sulla vostra immagine, ricontatti programmati e la possibilità di sapere chi ha letto e chi ha mostrato interesse.',
     'tags' => ['Email con il vostro marchio', 'Aperture e clic tracciati', 'Recap su WhatsApp'],
     'g' => ['............', '.XXXXXXXXXX.', '.XOX....XOX.', '.X.OX..XO.X.', '.X..OXXO..X.', '.X...oo...X.', '.X........X.', '.XXXXXXXXXX.', '............', '....HH.HH...']],
    ['t' => 'Restare presenti', 's' => 'Social, LinkedIn, blog e newsletter coordinati.',
     'd' => 'Una presenza costante sui canali che contano per il vostro mercato, coerente con ciò che i clienti ricevono in email e al telefono.',
     'tags' => ['Piano editoriale social', 'LinkedIn', 'Blog e newsletter'],
     'g' => ['............', '.........XX.', '.........XX.', '......OO.XX.', '......OO.XX.', '...oo.OO.XX.', '...oo.OO.XX.', 'HH.oo.OO.XX.', 'HH.oo.OO.XX.', '............']],
    ['t' => 'Misurare e correggere', 's' => 'Un report mensile chiaro e decisioni condivise.',
     'd' => 'Ogni mese un documento: cosa è stato fatto, cosa ha funzionato, cosa cambiamo. Le decisioni le prendete voi, con i numeri davanti.',
     'tags' => ['Report mensile', 'Piano del mese successivo', 'Revisione condivisa'],
     'g' => ['..XXXXXXX...', '..X.....XX..', '..X.HHHH.X..', '..X......X..', '..X....O.X..', '..X..o.O.X..', '..X.oo.O.X..', '..X.oo.O.X..', '..XXXXXXXX..', '............']],
];
function pillar_cells(array $glyph, array $pal): array
{
    $out = [];
    foreach ($glyph as $r => $row) {
        foreach (str_split($row) as $c => $ch) {
            $out[] = ['c' => $pal[$ch] ?? null, 'd' => (($r + $c) * 24) . 'ms'];
        }
    }
    return $out;
}

/* ---------- Soluzioni: schede con motivo a pixel 6 × 4 ---------- */
function case_pixels(int $seed, array $cols): array
{
    $o = [];
    for ($r = 0; $r < 4; $r++) {
        for ($c = 0; $c < 6; $c++) {
            $v = ($c * 5 + $r * 3 + $seed) % 7;
            $o[] = $v < 1 + $r ? $cols[min(count($cols) - 1, $r)] : null;
        }
    }
    return $o;
}
$CASES = [
    ['l' => 'Software B2B', 't' => 'Una piattaforma software doveva fissare dimostrazioni in videochiamata con professionisti del settore.',
     'o' => 'demo prenotate in agenda',
     'b' => ['Banca dati raccolta con il team telefonico', 'Email mirate per segmento', 'Recap su WhatsApp a chi non risponde', 'Prenotazione diretta della chiamata'],
     'bg' => '#F4E6F1', 'fg' => '#12071A', 'ln' => '#CDB6CA', 'dot' => '#6E2A7E', 'chip' => '#12071A', 'chipFg' => '#F4E6F1',
     'px' => case_pixels(1, ['#D08BE3', '#A548BF', '#6E2A7E', '#12071A'])],
    ['l' => 'Servizi in abbonamento', 't' => 'Un servizio in abbonamento voleva acquisire clienti senza passare dal telefono.',
     'o' => 'conversione diretta online',
     'b' => ['Una nicchia precisa su cui concentrarsi', 'Email e social sullo stesso messaggio', 'Cadenza programmata per settimane'],
     'bg' => ACC, 'fg' => '#12071A', 'ln' => '#12071A', 'dot' => '#12071A', 'chip' => '#12071A', 'chipFg' => '#F4E6F1',
     'px' => case_pixels(3, ['#F4E6F1', '#EBC6F2', '#6E2A7E', '#12071A'])],
    ['l' => 'Vendita telefonica', 't' => 'Un prodotto che si vende solo con una telefonata.',
     'o' => 'più chiamate utili ogni giorno',
     'b' => ['Liste aggiornate ogni giorno', 'Foglio condiviso con le sole colonne utili', 'Nessuna analisi superflua'],
     'bg' => '#2A1730', 'fg' => '#F4E6F1', 'ln' => '#4A2E50', 'dot' => ACC, 'chip' => ACC, 'chipFg' => '#12071A',
     'px' => case_pixels(5, ['#3B1640', '#6E2A7E', '#A548BF', '#D08BE3'])],
];

/* ---------- Metodo ---------- */
$STEPS = [
    ['k' => 'Primo incontro', 't' => 'Ascolto',     'c' => '#12071A', 'd' => 'Un incontro con chi conosce prodotto e mercato. Raccogliamo materiali, obiettivi e vincoli.'],
    ['k' => 'Proposta',       't' => 'Progetto',    'c' => '#6E2A7E', 'd' => 'Nicchia, canali, messaggi e un obiettivo misurabile. Ricevete una proposta scritta e un preventivo voce per voce.'],
    ['k' => 'Avvio',          't' => 'Attivazione', 'c' => '#A548BF', 'd' => 'Il sistema entra in funzione. Ogni comunicazione passa da una verifica umana prima di partire.'],
    ['k' => 'Ogni mese',      't' => 'Revisione',   'c' => '#D08BE3', 'd' => 'Un documento con piano e risultati. Insieme decidiamo cosa rafforzare e cosa cambiare.'],
];

/* ---------- FAQ ---------- */
$FAQS = [
    ['q' => 'Perché non ci sono prezzi?', 'a' => 'Perché ogni sistema è diverso. Il costo dipende da canali, volumi e obiettivi: dopo il primo incontro ricevete un preventivo dettagliato, voce per voce.'],
    ['q' => 'È tutto automatico?', 'a' => 'No. La tecnologia prepara e ricorda; le persone approvano e decidono. Nulla raggiunge un vostro cliente senza un passaggio umano.'],
    ['q' => 'Dobbiamo cambiare i nostri strumenti?', 'a' => 'No. Partiamo da ciò che usate già e ci adattiamo ai vostri processi interni.'],
    ['q' => 'Chi approva quello che viene inviato?', 'a' => 'Decidete voi: una persona del vostro team, il nostro referente, oppure entrambi. Nulla parte senza approvazione.'],
    ['q' => 'Quanto tempo serve per partire?', 'a' => 'Dipende dalla complessità del progetto. Di norma il sistema è operativo entro {tempo_avvio} dall’approvazione della proposta.'],
];

/* ---------- Form: obiettivi ---------- */
$GOALS = ['Nuovi contatti qualificati', 'Appuntamenti e demo', 'Riattivare contatti esistenti', 'Presenza del marchio', 'Altro, ne parliamo'];

/* ---------- Footer: dissolvenza di pixel (3 × 36) ---------- */
function footer_dissolve(): array
{
    $o = [];
    for ($r = 0; $r < 3; $r++) {
        for ($c = 0; $c < 36; $c++) {
            $v = ($c * 11 + $r * 7) % 9;
            $o[] = $v < 2 + $r * 3 ? SC[min(4, 2 - $r + ($v % 2))] : null;
        }
    }
    return $o;
}

/* ---------- Helper di markup ---------- */

/** Robottino: corpo arrotondato con due occhi che sbattono. */
function bot(int $w, int $h, int $rad, string $bg, int $eye, int $ex, int $ey, string $eyeCol = '#12071A', string $inner = ''): string
{
    $eyeStyle = "top:{$ey}px;width:{$eye}px;height:{$eye}px;background:{$eyeCol}";
    return "<span class=\"bot\" style=\"width:{$w}px;height:{$h}px;border-radius:{$rad}px;background:{$bg}\">{$inner}"
        . "<span class=\"eye\" style=\"left:{$ex}px;{$eyeStyle}\"></span>"
        . "<span class=\"eye\" style=\"right:{$ex}px;{$eyeStyle}\"></span></span>";
}

/** Griglia di pixel colorati (null = trasparente). */
function pixel_cells(array $cells, string $cls = ''): string
{
    $html = '';
    foreach ($cells as $cell) {
        if ($cell === null) {
            $html .= '<span></span>';
        } elseif (is_string($cell)) {
            $html .= '<span style="background:' . $cell . '"></span>';
        } elseif ($cell['c'] === null) {
            $html .= '<span></span>';
        } else {
            $html .= '<span class="' . $cls . '" style="background:' . $cell['c'] . ';animation-delay:' . $cell['d'] . '"></span>';
        }
    }
    return $html;
}

/** <picture> con WebP + JPG. */
function picture(string $name, int $w, int $h, string $alt, string $pos = '', bool $lazy = true, bool $decorative = false): string
{
    $src = 'assets/img/' . $name;
    $style = $pos !== '' ? ' style="object-position:' . $pos . '"' : '';
    $aria = $decorative ? ' aria-hidden="true"' : '';
    $load = $lazy ? ' loading="lazy"' : ' fetchpriority="high"';
    return '<picture><source type="image/webp" srcset="' . $src . '.webp">'
        . '<img class="cover" src="' . $src . '.jpg" width="' . $w . '" height="' . $h . '" alt="' . e($alt) . '"'
        . $aria . $load . ' decoding="async"' . $style . '></picture>';
}
