<?php
/**
 * Schema dei contenuti: descrive sezioni e campi modificabili dal pannello admin.
 * Serve sia per disegnare i moduli sia per validare ciò che viene salvato.
 *
 * Tipi di campo: text, textarea, rich (testo con *corsivo colorato* e a capo),
 * url, color, number, select, image, strings (elenco di testi), list (elenco di schede).
 */
defined('BLACKOUT') || exit;

function content_schema(): array
{
    $t  = static fn (string $k, string $label, string $help = '') => ['k' => $k, 'type' => 'text', 'label' => $label, 'help' => $help];
    $ta = static fn (string $k, string $label, string $help = '') => ['k' => $k, 'type' => 'textarea', 'label' => $label, 'help' => $help];
    $r  = static fn (string $k, string $label, string $help = 'Mettete tra *asterischi* le parole in corsivo colorato. A capo = nuova riga.') => ['k' => $k, 'type' => 'rich', 'label' => $label, 'help' => $help];
    $u  = static fn (string $k, string $label, string $help = '') => ['k' => $k, 'type' => 'url', 'label' => $label, 'help' => $help];
    $im = static fn (string $k, string $label, string $help = '') => ['k' => $k, 'type' => 'image', 'label' => $label, 'help' => $help];
    $st = static fn (string $k, string $label, string $item = 'Voce', string $help = '') => ['k' => $k, 'type' => 'strings', 'label' => $label, 'item' => $item, 'help' => $help];
    $sel = static fn (string $k, string $label, array $opts) => ['k' => $k, 'type' => 'select', 'label' => $label, 'options' => $opts];
    $ls = static fn (string $k, string $label, string $item, string $titleKey, array $fields, array $o = []) =>
        ['k' => $k, 'type' => 'list', 'label' => $label, 'item' => $item, 'titleKey' => $titleKey, 'fields' => $fields] + $o;

    $anchors = 'Un indirizzo (https://…) oppure una sezione della pagina: #manifesto, #sistema, #servizi, #soluzioni, #metodo, #faq, #contatti.';
    $vars = 'Potete usare {tempo_risposta}, {tempo_avvio}, {ragione_sociale}, {piva}, {email_assistenza}, {anno}.';
    $link = [$t('label', 'Testo'), $u('href', 'Collegamento', $anchors)];

    return [
        ['key' => 'general', 'title' => 'Impostazioni generali', 'desc' => 'Link, dati aziendali e colore', 'anchor' => 'top', 'fields' => [
            ['k' => 'accent', 'type' => 'color', 'label' => 'Colore di accento', 'help' => 'Colore di pulsanti e parole evidenziate. Originale: #D08BE3.'],
            $u('calendly_url', 'Link per prenotare una chiamata', 'Es. il vostro link Calendly.'),
            $u('privacy_url', 'Link informativa privacy'),
            $t('tempo_risposta', 'Tempo di risposta', 'Es. «2 giorni lavorativi». Compare nel modulo e nella conferma.'),
            $t('tempo_avvio', 'Tempo di avvio', 'Facoltativo: compare solo se scrivete {tempo_avvio} in un testo.'),
            $t('ragione_sociale', 'Ragione sociale'),
            $t('piva', 'Partita IVA', 'Es. «P. IVA 01234567890».'),
            $t('email_assistenza', 'Email di assistenza', 'Compare nel footer.'),
        ]],
        ['key' => 'seo', 'title' => 'Google e condivisione', 'desc' => 'Titolo e descrizione della pagina', 'anchor' => 'top', 'fields' => [
            $t('title', 'Titolo della pagina', 'Compare nella scheda del browser e su Google.'),
            $ta('description', 'Descrizione', 'Circa 150 caratteri: compare su Google e quando si condivide il link.'),
        ]],
        ['key' => 'nav', 'title' => 'Menu e logo', 'desc' => 'Barra in alto', 'anchor' => 'top', 'fields' => [
            $t('logo_word', 'Logo: nome'),
            $t('logo_sub', 'Logo: seconda parola', 'In corsivo colorato. Lasciate vuoto per toglierla.'),
            $ls('links', 'Voci del menu', 'Voce', 'label', $link),
            $t('cta', 'Pulsante in alto a destra'),
        ]],
        ['key' => 'hero', 'title' => 'Apertura', 'desc' => 'Titolo principale e attività in corso', 'anchor' => 'top', 'fields' => [
            $t('eyebrow', 'Riga sopra il titolo'),
            $r('title', 'Titolo'),
            $ta('lead', 'Testo introduttivo'),
            $t('cta1', 'Pulsante principale'),
            $t('cta2', 'Pulsante secondario'),
            $t('feed_title', 'Titolo del riquadro attività'),
            $ls('feed', 'Attività che scorrono', 'Attività', 'text', [
                $t('who', 'Chi', 'Es. «Email ·»'),
                $t('text', 'Cosa'),
                $sel('color', 'Colore del robottino', ['chiaro' => 'Chiaro', 'accento' => 'Accento', 'viola' => 'Viola', 'rosa' => 'Rosa']),
            ], ['min' => 3]),
        ]],
        ['key' => 'marquee', 'title' => 'Fascia scorrevole', 'desc' => 'Parole che scorrono sotto l’apertura', 'anchor' => 'top', 'fields' => [
            $st('items', 'Parole', 'Parola'),
        ]],
        ['key' => 'manifesto', 'title' => 'Approccio', 'desc' => 'Manifesto, foto e punti fermi', 'anchor' => 'manifesto', 'fields' => [
            $t('label', 'Etichetta'),
            $ta('text', 'Testo del manifesto', 'Mettete tra *asterischi* la parte finale da colorare.'),
            $im('photo', 'Foto'),
            $t('badge', 'Etichetta sulla foto'),
            $ta('lead', 'Testo accanto alla foto'),
            $t('owns_intro', 'Frase sopra i punti'),
            $st('owns', 'Punti', 'Punto'),
        ]],
        ['key' => 'sistema', 'title' => 'Il sistema al lavoro', 'desc' => 'I quattro agenti con i contatori', 'anchor' => 'sistema', 'fields' => [
            $t('label', 'Etichetta'),
            $r('title', 'Titolo'),
            $ta('lead', 'Testo'),
            $im('bg', 'Immagine di sfondo', 'Viene scurita da una sfumatura.'),
            $ls('stations', 'Agenti', 'Agente', 'title', [
                $t('label', 'Nome dell’agente'),
                $t('title', 'Titolo'),
                $ta('desc', 'Descrizione'),
                ['k' => 'start', 'type' => 'number', 'label' => 'Numero di partenza', 'min' => 0, 'max' => 999999, 'step' => 1],
                ['k' => 'step', 'type' => 'number', 'label' => 'Aumento ogni 2,6 secondi', 'min' => 0, 'max' => 1000, 'step' => 0.5, 'help' => '0,5 = sale di 1 ogni due scatti.'],
                $t('unit', 'Testo accanto al numero'),
            ], ['fixed' => true]),
            $ta('note', 'Nota sotto gli agenti'),
        ]],
        ['key' => 'pannello', 'title' => 'Pannello cliente', 'desc' => 'La dimostrazione animata del pannello', 'anchor' => 'pannello', 'fields' => [
            $t('label', 'Etichetta'),
            $r('title', 'Titolo'),
            $ta('lead', 'Testo'),
            $ls('points', 'Voci accanto al pannello', 'Voce', 'title', [
                $t('title', 'Titolo'),
                $ta('text', 'Testo'),
            ], ['fixed' => true]),
            $ta('note', 'Nota sotto il pannello', 'Le schermate sono un esempio fisso: da qui si cambiano solo i testi accanto.'),
        ]],
        ['key' => 'servizi', 'title' => 'Servizi', 'desc' => 'Le righe apribili', 'anchor' => 'servizi', 'fields' => [
            $t('label', 'Etichetta'),
            $r('title', 'Titolo'),
            $ta('lead', 'Testo'),
            $ls('pillars', 'Servizi', 'Servizio', 'title', [
                $t('title', 'Titolo'),
                $t('subtitle', 'Sottotitolo'),
                $ta('desc', 'Descrizione'),
                $st('tags', 'Etichette', 'Etichetta'),
                $sel('icon', 'Icona a pixel', ['lente' => 'Lente', 'busta' => 'Busta', 'grafico' => 'Grafico', 'report' => 'Report', 'agent' => 'Agente']),
            ], ['min' => 1]),
        ]],
        ['key' => 'soluzioni', 'title' => 'Soluzioni', 'desc' => 'Schede degli esempi', 'anchor' => 'soluzioni', 'fields' => [
            $t('label', 'Etichetta'),
            $r('title', 'Titolo'),
            $ta('lead', 'Testo'),
            $im('photo', 'Foto della prima scheda', 'Viene mostrata in verticale: scegliete il punto da tenere al centro.'),
            $t('caption', 'Didascalia sulla foto'),
            $t('goal_prefix', 'Parola prima dell’obiettivo'),
            $ls('cases', 'Progetti', 'Progetto', 'label', [
                $t('label', 'Settore'),
                $ta('title', 'Descrizione del progetto'),
                $st('bullets', 'Cosa abbiamo fatto', 'Punto'),
                $t('goal', 'Obiettivo'),
                $sel('theme', 'Colore della scheda', ['chiaro' => 'Chiara', 'accento' => 'Accento', 'scuro' => 'Scura', 'rosa' => 'Rosa']),
            ]),
            $t('cta_title', 'Ultima scheda: titolo'),
            $t('cta_link', 'Ultima scheda: collegamento'),
        ]],
        ['key' => 'metodo', 'title' => 'Metodo', 'desc' => 'I passi di lavoro', 'anchor' => 'metodo', 'fields' => [
            $t('label', 'Etichetta'),
            $r('title', 'Titolo'),
            $im('photo', 'Foto'),
            $ls('steps', 'Passi', 'Passo', 'title', [
                $t('k', 'Quando'),
                $t('title', 'Titolo'),
                $ta('desc', 'Descrizione'),
            ], ['min' => 1]),
        ]],
        ['key' => 'garanzie', 'title' => 'Garanzie', 'desc' => 'La regola, il referente e i riquadri', 'anchor' => 'garanzie', 'fields' => [
            $t('rule_label', 'Riquadro grande: etichetta'),
            $r('rule_title', 'Riquadro grande: titolo', 'Mettete tra *asterischi* le parole in corsivo.'),
            $ta('rule_text', 'Riquadro grande: testo'),
            $t('bot_label', 'Fumetto del robottino'),
            $im('photo', 'Foto del referente'),
            $t('photo_tag', 'Etichetta sulla foto'),
            $ls('tiles', 'Riquadri', 'Riquadro', 'title', [
                $t('title', 'Titolo'),
                $ta('text', 'Testo'),
            ]),
        ]],
        ['key' => 'faq', 'title' => 'Domande frequenti', 'desc' => 'Domande e risposte', 'anchor' => 'faq', 'fields' => [
            $t('label', 'Etichetta'),
            $r('title', 'Titolo'),
            $ls('items', 'Domande', 'Domanda', 'q', [
                $t('q', 'Domanda'),
                $ta('a', 'Risposta', $vars),
            ]),
        ]],
        ['key' => 'contatti', 'title' => 'Modulo preventivo', 'desc' => 'Testi, campi e messaggi del modulo', 'anchor' => 'contatti', 'fields' => [
            $t('label', 'Etichetta'),
            $r('title', 'Titolo'),
            $ta('lead', 'Testo'),
            $t('call_label', 'Link per prenotare la chiamata', 'Lasciate vuoto per non mostrarlo.'),
            $t('f_nome', 'Campo: nome'),
            $t('f_ruolo', 'Campo: ruolo'),
            $t('f_azienda', 'Campo: azienda'),
            $t('f_sito', 'Campo: sito web'),
            $t('f_email', 'Campo: email'),
            $t('f_telefono', 'Campo: telefono'),
            $t('goals_label', 'Obiettivi: etichetta'),
            $st('goals', 'Obiettivi tra cui scegliere', 'Obiettivo', 'Chi compila può sceglierne più di uno.'),
            $t('desc_label', 'Campo descrizione: etichetta'),
            $t('desc_placeholder', 'Campo descrizione: suggerimento'),
            $ta('consent', 'Testo del consenso privacy', 'Le parole tra *asterischi* diventano il link all’informativa.'),
            $t('note', 'Nota accanto al pulsante', 'Lasciate vuoto per non mostrarla. ' . $vars),
            $t('submit', 'Pulsante di invio'),
            $t('ok_label', 'Conferma: etichetta'),
            $r('ok_title', 'Conferma: titolo'),
            $ta('ok_text', 'Conferma: testo', $vars),
            $t('err_label', 'Errore: etichetta'),
            $r('err_title', 'Errore: titolo'),
            $ta('err_text', 'Errore: testo'),
            $t('back_label', 'Errore: pulsante per tornare'),
        ]],
        ['key' => 'footer', 'title' => 'Piè di pagina', 'desc' => 'Collegamenti e dati legali', 'anchor' => 'footer', 'fields' => [
            $t('col1_title', 'Prima colonna: titolo'),
            $ls('col1', 'Prima colonna: collegamenti', 'Collegamento', 'label', $link),
            $t('col2_title', 'Seconda colonna: titolo'),
            $ls('col2', 'Seconda colonna: collegamenti', 'Collegamento', 'label', $link),
            $t('legal', 'Riga legale', $vars),
            $t('privacy_label', 'Testo del link privacy'),
        ]],
    ];
}
