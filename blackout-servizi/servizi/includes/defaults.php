<?php
/**
 * Contenuti predefiniti della landing (quelli del design approvato).
 * Il pannello admin salva le modifiche in storage/content.json:
 * questo file resta come base e come "ripristina originale".
 */
defined('BLACKOUT') || exit;

function content_defaults(array $config): array
{
    $img = static fn (string $n, int $w, int $h, string $alt, string $pos = '50% 50%') =>
        ['src' => 'assets/img/' . $n, 'w' => $w, 'h' => $h, 'alt' => $alt, 'pos' => $pos];

    return [
        'general' => [
            'accent'           => (string) $config['accent'],
            'calendly_url'     => (string) $config['calendly_url'],
            'privacy_url'      => (string) $config['privacy_url'],
            'tempo_risposta'   => (string) $config['tempo_risposta'],
            'tempo_avvio'      => (string) $config['tempo_avvio'],
            'ragione_sociale'  => (string) $config['ragione_sociale'],
            'piva'             => (string) $config['piva'],
            'email_assistenza' => (string) $config['email_assistenza'],
        ],
        'seo' => [
            'title'       => 'Blackout — Marketing e sviluppo commerciale su misura',
            'description' => 'Sistemi di marketing su misura che trovano i clienti giusti, li contattano con il messaggio giusto e vi tengono presenti. Supervisione umana a ogni passaggio.',
        ],
        'nav' => [
            'logo_word' => 'BLACKOUT',
            'logo_sub'  => 'agenti',
            'links' => [
                ['label' => 'Approccio',  'href' => '#manifesto'],
                ['label' => 'Il sistema', 'href' => '#sistema'],
                ['label' => 'Servizi',    'href' => '#servizi'],
                ['label' => 'Soluzioni',  'href' => '#soluzioni'],
                ['label' => 'Metodo',     'href' => '#metodo'],
                ['label' => 'FAQ',        'href' => '#faq'],
            ],
            'cta' => 'Parliamone',
        ],
        'hero' => [
            'eyebrow' => 'Marketing e sviluppo commerciale su misura',
            'title'   => "Il vostro marketing,\n*progettato* intorno\nalla vostra azienda.",
            'lead'    => 'Sistemi su misura che trovano i clienti giusti, li contattano con il messaggio giusto e vi tengono presenti nel tempo. Tecnologia proprietaria al lavoro ogni giorno. Persone che supervisionano ogni passaggio.',
            'cta1'    => 'Raccontateci la vostra esigenza',
            'cta2'    => 'Guardate il sistema al lavoro',
            'feed_title' => 'Attività in corso',
            'feed' => [
                ['who' => 'Ricerca ·', 'text' => 'trovati 3 nuovi contatti nella nicchia',        'color' => 'chiaro'],
                ['who' => 'Email ·',   'text' => 'bozza pronta, in attesa di approvazione',        'color' => 'accento'],
                ['who' => 'Email ·',   'text' => 'approvata da M.R., partita alle 09:41',          'color' => 'accento'],
                ['who' => 'Analisi ·', 'text' => 'aperta e letta due volte: segnalata al team',    'color' => 'viola'],
                ['who' => 'Recap ·',   'text' => 'messaggio WhatsApp programmato per domani',      'color' => 'rosa'],
                ['who' => 'Ricerca ·', 'text' => 'aggiornato il foglio condiviso, 12 righe nuove', 'color' => 'chiaro'],
                ['who' => 'Report ·',  'text' => 'bozza del report mensile in preparazione',       'color' => 'viola'],
            ],
        ],
        'marquee' => [
            'items' => ['Ricerca contatti', 'Email con il vostro marchio', 'Aperture e clic tracciati', 'Recap su WhatsApp', 'Piano editoriale', 'LinkedIn', 'Blog e newsletter', 'Report mensile', 'Supervisione umana'],
        ],
        'manifesto' => [
            'label' => '01 — Il nostro approccio',
            'text'  => 'Non vendiamo pacchetti. Ascoltiamo come lavorate, capiamo chi sono i vostri clienti e costruiamo intorno a voi un sistema che li trova, li contatta e vi tiene presenti. Ogni *giorno. Con la vostra voce. Sotto il vostro controllo.*',
            'photo' => $img('foto1', 1600, 900, 'Una professionista concentrata lavora al computer la sera, in un ufficio in penombra', '72% 45%'),
            'badge' => 'Bozza pronta · in attesa del vostro sì',
            'lead'  => 'La tecnologia prepara, cerca, scrive e ricorda. Le persone decidono. Ogni messaggio che esce porta il vostro nome, e prima di uscire è passato sotto occhi umani.',
            'owns_intro' => 'Nessun altro dovrebbe decidere al posto vostro su',
            'owns'  => ['I vostri dati', 'Il vostro marchio', 'I vostri contatti', 'Il vostro tono', 'Cosa parte e quando', 'I vostri risultati'],
        ],
        'sistema' => [
            'label' => '02 — Il sistema al lavoro',
            'title' => "Mentre leggete,\n*qualcuno lavora.*",
            'lead'  => "Tre agent, sempre attivi. Ogni contatto passa dall'uno all'altro finché non diventa una conversazione. Anteprima illustrativa.",
            'bg'    => $img('sfondo', 1920, 1080, '', '50% 50%'),
            'stations' => [
                ['label' => 'Agent 1', 'title' => 'Trova',    'desc' => 'Cerca nella nicchia, valuta, mette in fila.',              'start' => 128, 'step' => 3,   'unit' => 'contatti trovati'],
                ['label' => 'Agent 2', 'title' => 'Contatta', 'desc' => 'Scrive con la vostra voce, aspetta il vostro sì, parte.',  'start' => 61,  'step' => 2,   'unit' => 'email lette'],
                ['label' => 'Agent 3', 'title' => 'Segue',    'desc' => 'Ricorda, ricontatta, passa la palla a una persona.',       'start' => 14,  'step' => 0.5, 'unit' => 'conversazioni aperte'],
            ],
            'note' => 'I numeri in questa sezione sono una simulazione a scopo illustrativo. Quelli veri li trovate ogni mese nel vostro report.',
        ],
        'servizi' => [
            'label' => '03 — Cosa costruiamo',
            'title' => "Non pacchetti.\n*Sistemi.*",
            'lead'  => 'Ogni elemento si combina con gli altri. Si parte da uno, si cresce quando i risultati lo giustificano. Toccate una riga per aprirla.',
            'pillars' => [
                ['title' => 'Trovare i clienti giusti', 'subtitle' => 'Ricerca, selezione e valutazione dei contatti nella vostra nicchia.',
                 'desc' => 'Individuiamo aziende e professionisti che corrispondono al vostro cliente ideale e li trasformiamo in una banca dati ordinata, valutata e pronta all’uso, anche per il vostro team telefonico.',
                 'tags' => ['Ricerca per settore e area', 'Valutazione dei contatti', 'Liste per chi chiama'], 'icon' => 'lente'],
                ['title' => 'Contattarli e seguirli', 'subtitle' => 'Email con la vostra immagine, ricontatti e recap automatici.',
                 'desc' => 'Messaggi costruiti sul vostro tono e sulla vostra immagine, ricontatti programmati e la possibilità di sapere chi ha letto e chi ha mostrato interesse.',
                 'tags' => ['Email con il vostro marchio', 'Aperture e clic tracciati', 'Recap su WhatsApp'], 'icon' => 'busta'],
                ['title' => 'Restare presenti', 'subtitle' => 'Social, LinkedIn, blog e newsletter coordinati.',
                 'desc' => 'Una presenza costante sui canali che contano per il vostro mercato, coerente con ciò che i clienti ricevono in email e al telefono.',
                 'tags' => ['Piano editoriale social', 'LinkedIn', 'Blog e newsletter'], 'icon' => 'grafico'],
                ['title' => 'Misurare e correggere', 'subtitle' => 'Un report mensile chiaro e decisioni condivise.',
                 'desc' => 'Ogni mese un documento: cosa è stato fatto, cosa ha funzionato, cosa cambiamo. Le decisioni le prendete voi, con i numeri davanti.',
                 'tags' => ['Report mensile', 'Piano del mese successivo', 'Revisione condivisa'], 'icon' => 'report'],
            ],
        ],
        'soluzioni' => [
            'label' => '04 — Esempi di soluzioni costruite',
            'title' => "Esigenze diverse.\n*Sistemi diversi.*",
            'lead'  => 'Quattro progetti reali, quattro combinazioni diverse. Scorrete per vederli.',
            'photo' => $img('foto2', 1800, 1202, 'Un imprenditore riflette davanti al computer, con appunti e post-it sulla scrivania', '30% 50%'),
            'caption' => 'Ogni progetto parte da una conversazione.',
            'goal_prefix' => 'Obiettivo:',
            'cases' => [
                ['label' => 'Software B2B', 'title' => 'Una piattaforma software doveva fissare dimostrazioni in videochiamata con professionisti del settore.',
                 'goal' => 'demo prenotate in agenda', 'theme' => 'chiaro',
                 'bullets' => ['Banca dati raccolta con il team telefonico', 'Email mirate per segmento', 'Recap su WhatsApp a chi non risponde', 'Prenotazione diretta della chiamata']],
                ['label' => 'Servizi in abbonamento', 'title' => 'Un servizio in abbonamento voleva acquisire clienti senza passare dal telefono.',
                 'goal' => 'conversione diretta online', 'theme' => 'accento',
                 'bullets' => ['Una nicchia precisa su cui concentrarsi', 'Email e social sullo stesso messaggio', 'Cadenza programmata per settimane']],
                ['label' => 'Vendita telefonica', 'title' => 'Un prodotto che si vende solo con una telefonata.',
                 'goal' => 'più chiamate utili ogni giorno', 'theme' => 'scuro',
                 'bullets' => ['Liste aggiornate ogni giorno', 'Foglio condiviso con le sole colonne utili', 'Nessuna analisi superflua']],
                ['label' => 'Gestione social', 'title' => "Un'azienda voleva che i social smettessero di essere una vetrina e iniziassero a portare clienti.",
                 'goal' => 'social che generano nuovi clienti', 'theme' => 'rosa',
                 'bullets' => ['Piano editoriale costruito sugli obiettivi commerciali', 'Contenuti prodotti ogni settimana: testi, grafiche e brevi video', 'Ogni post approvato prima della pubblicazione', 'Chi interagisce viene accompagnato verso una richiesta di contatto']],
            ],
            'cta_title' => 'E il vostro?',
            'cta_link'  => 'Costruiamolo insieme',
        ],
        'metodo' => [
            'label' => '05 — Il metodo',
            'title' => 'Prima capiamo come lavorate. Poi costruiamo il *funnel* per voi.',
            'photo' => $img('foto3', 1600, 1066, 'Colleghi a un tavolo discutono una planimetria su fogli di carta', '50% 30%'),
            'steps' => [
                ['k' => 'Primo incontro', 'title' => 'Ascolto',     'desc' => 'Un incontro con chi conosce prodotto e mercato. Raccogliamo materiali, obiettivi e vincoli.'],
                ['k' => 'Proposta',       'title' => 'Progetto',    'desc' => 'Nicchia, canali, messaggi e un obiettivo misurabile. Ricevete una proposta scritta e un preventivo voce per voce.'],
                ['k' => 'Avvio',          'title' => 'Attivazione', 'desc' => 'Il sistema entra in funzione. Ogni comunicazione passa da una verifica umana prima di partire.'],
                ['k' => 'Ogni mese',      'title' => 'Revisione',   'desc' => 'Un documento con piano e risultati. Insieme decidiamo cosa rafforzare e cosa cambiare.'],
            ],
        ],
        'garanzie' => [
            'rule_label' => 'La regola che non cambia',
            'rule_title' => 'Nulla parte *senza* il vostro sì.',
            'rule_text'  => 'Approvate voi, delegate a noi, o entrambi. Ogni messaggio porta il vostro marchio e la vostra voce.',
            'bot_label'  => 'in attesa…',
            'photo'      => $img('foto4', 1200, 1500, 'Ritratto della referente dedicata, sorridente, a braccia conserte', '50% 22%'),
            'photo_tag'  => 'Il vostro referente',
            'tiles' => [
                ['title' => 'Un referente dedicato',     'text' => 'Una persona che conosce il vostro progetto e risponde delle sue prestazioni.'],
                ['title' => 'Dati di vostra proprietà',  'text' => 'Contatti e risultati restano vostri, in fogli condivisi a cui accedete quando volete.'],
                ['title' => 'Si integra con il team',    'text' => 'Accanto a commerciali e marketing interni, senza sostituirli né complicare i processi.'],
                ['title' => 'Riservatezza',              'text' => 'Strategie, listini e contatti restano tra voi e noi.'],
            ],
        ],
        'faq' => [
            'label' => '06 — Domande',
            'title' => 'Domande *frequenti*',
            'items' => [
                ['q' => 'Perché non ci sono prezzi?', 'a' => 'Perché ogni sistema è diverso. Il costo dipende da canali, volumi e obiettivi: dopo il primo incontro ricevete un preventivo dettagliato, voce per voce.'],
                ['q' => 'È tutto automatico?', 'a' => 'No. La tecnologia prepara e ricorda; le persone approvano e decidono. Nulla raggiunge un vostro cliente senza un passaggio umano.'],
                ['q' => 'Dobbiamo cambiare i nostri strumenti?', 'a' => 'No. Partiamo da ciò che usate già e ci adattiamo ai vostri processi interni.'],
                ['q' => 'Chi approva quello che viene inviato?', 'a' => 'Decidete voi: una persona del vostro team, il nostro referente, oppure entrambi. Nulla parte senza approvazione.'],
                ['q' => 'Quanto tempo serve per partire?', 'a' => 'Dipende dalla complessità del progetto. Di norma il sistema è operativo entro [N] settimane dall’approvazione della proposta.'],
            ],
        ],
        'contatti' => [
            'label' => 'Preventivo su misura',
            'title' => 'Raccontateci la vostra *esigenza.*',
            'lead'  => 'Bastano poche righe. Vi ricontattiamo per un primo incontro e, se deciderete di lavorare insieme, vi presenteremo una proposta costruita sulla vostra azienda.',
            'call_label' => '',
            'f_nome' => 'Nome e cognome', 'f_ruolo' => 'Ruolo in azienda', 'f_azienda' => 'Azienda',
            'f_sito' => 'Sito web', 'f_email' => 'Email aziendale', 'f_telefono' => 'Telefono',
            'goals_label' => 'Obiettivi (anche più di uno)',
            'goals' => ['Nuovi contatti qualificati', 'Appuntamenti e demo', 'Riattivare contatti esistenti', 'Presenza del marchio', 'Altro, ne parliamo'],
            'desc_label' => 'Descriveteci la situazione',
            'desc_placeholder' => 'Cosa vendete, a chi, e cosa vorreste ottenere nei prossimi mesi',
            'consent' => "Ho letto l'*informativa sulla privacy* e acconsento al trattamento dei dati per essere ricontattato.",
            'note'    => '',
            'submit'  => 'Inviate la richiesta',
            'ok_label' => 'Richiesta inviata',
            'ok_title' => 'Grazie, *ci sentiamo presto.*',
            'ok_text'  => 'Abbiamo ricevuto la vostra richiesta. Vi rispondiamo entro {tempo_risposta}.',
            'err_label' => 'Invio non riuscito',
            'err_title' => 'Qualcosa *non è andato.*',
            'err_text'  => 'La richiesta non è partita. Riprovate tra poco.',
            'back_label' => 'Torna al modulo',
        ],
        'footer' => [
            'col1_title' => 'Servizi',
            'col1' => [
                ['label' => 'Trovare i clienti',     'href' => '#servizi'],
                ['label' => 'Contattare e seguire',  'href' => '#servizi'],
                ['label' => 'Restare presenti',      'href' => '#servizi'],
            ],
            'col2_title' => 'Blackout',
            'col2' => [
                ['label' => 'Metodo',    'href' => '#metodo'],
                ['label' => 'Soluzioni', 'href' => '#soluzioni'],
                ['label' => 'Contatti',  'href' => '#contatti'],
            ],
            'legal' => '© 2026 Blackout Agency · P. IVA 02945910541',
            'privacy_label' => 'Privacy',
        ],
    ];
}
