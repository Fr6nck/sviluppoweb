<?php
namespace MHW;

/**
 * L'email di benvenuto: la prima guida dell'account è online (versione 1 pubblicata). Una volta sola per account
 * (email_log, tipo «benvenuto»), di servizio: niente «non mandarmene più». In italiano, o in inglese per chi ha
 * il pannello in inglese (Pannello::linguaDi).
 *
 * Dentro: il link della guida, le tre cose da fare subito (stampare il QR, mandare il link prima dell'arrivo,
 * pubblicare le modifiche), una riga sul programma «Giudizio con sconto» («Testi e foto»: giudizio.email.aderito
 * per chi ha aderito, giudizio.email.invito per chi può ancora farlo) e il bottone per «QR & Link».
 *
 * Parte subito dopo la pubblicazione (rotta di pubblicazione, webhook di Stripe, pagina che aspetta il pagamento);
 * se lì non parte (posta giù), la riprende il giro dei richiami (Richiami::esegui → recenti()) entro FINESTRA giorni.
 * Mai alle guide di esempio, alla vetrina, ai clienti di prova (Richiami::manda), a chi aveva già una guida online.
 *
 * 9Z · Prima di questo c'è il benvenuto alla conferma dell'email («La tua guida comincia da qui», tipo «iscrizione»):
 * chi confermava l'indirizzo e non creava subito la struttura non riceveva più niente (i promemoria partono solo con una
 * struttura in bozza). Breve: l'account è attivo, i tre passi per cominciare, il bottone per il pannello. Parte a risposta
 * chiusa dalla rotta della conferma, una volta sola per account, di servizio; conta nella regola «mai due email a meno di
 * due giorni» (il primo promemoria slitta); quello non partito lo riprende il giro dei richiami entro FINESTRA_ISCRIZIONE
 * giorni. Mai a chi ha già una guida online o ha già avuto un benvenuto, alla dimostrazione, alla vetrina, ai clienti di prova.
 */
final class Benvenuto
{
    /** Giorni dalla prima pubblicazione entro cui l'email parte ancora: chi aggiorna l'applicazione non scrive ai clienti di mesi fa. */
    public const FINESTRA = 3;

    /** La prima guida dell'account (versione 1 più vecchia, guide vere), con la data della prima pubblicazione. */
    private static function primaGuida(int $accountId): ?array
    {
        return Db::one('SELECT p.*, v.published_at AS prima_pubblicazione FROM guide_versions v JOIN properties p ON p.id = v.property_id
                        WHERE v.version = 1 AND p.account_id = ? AND p.is_demo = 0 ORDER BY v.published_at, v.id', [$accountId]);
    }

    /** 9O · Il benvenuto è dovuto adesso? La prima guida (online da meno di FINESTRA giorni) e l'utente, o null. */
    public static function dovuto(int $accountId, ?int $t = null): ?array
    {
        if (!Richiami::disponibili() || $accountId <= 0) return null;
        if (Db::one("SELECT id FROM email_log WHERE account_id = ? AND kind = 'benvenuto'", [$accountId])) return null;
        $p = self::primaGuida($accountId);
        if (!$p || $p['status'] !== 'published' || !empty($p['archived_at'])) return null;
        $quando = (int) strtotime((string) $p['prima_pubblicazione']);
        if (($t ?? time()) - $quando > self::FINESTRA * 86400) return null;
        $u = Db::one("SELECT u.*, a.id AS acc_id FROM accounts a JOIN users u ON u.id = a.user_id WHERE a.id = ? AND u.role = 'host'", [$accountId]);
        if (!$u || str_ends_with(mb_strtolower((string) $u['email']), '@' . Demo::DOMINIO)) return null;
        // La vetrina (e chi ha guide di esempio) non riceve il benvenuto.
        if (Db::val('SELECT id FROM properties WHERE account_id = ? AND is_demo > 0', [$accountId])) return null;
        return ['guida' => $p, 'utente' => $u];
    }

    /** Il benvenuto è partito dentro l'email «La tua guida è online» (9O): si segna, così non riparte da solo. */
    public static function segna(int $accountId): void
    {
        try { Db::insert('email_log', ['account_id' => $accountId, 'kind' => 'benvenuto', 'ref' => 'primo', 'token' => bin2hex(random_bytes(24)), 'sent_at' => Support::now()]); }
        catch (\Throwable) { }   // già segnato
    }

    /** Le tre cose da fare adesso (un paragrafo, a capo tra le voci). */
    public static function coseDaFare(string $lingua): string
    {
        return $lingua === 'en'
            ? "Three things to do now:\n1. Print the QR code: in “QR & Link” there is a ready-made PDF sheet for the entrance or the table.\n"
              . "2. Send the link before arrival: in “QR & Link” the message is already written, in every language of the guide, to paste into WhatsApp or the booking platform chat.\n"
              . "3. When you change something, publish the changes: the link and the QR code stay the same."
            : "Tre cose da fare adesso:\n1. Stampa il QR: in «QR & Link» c'è il foglio pronto in PDF, da mettere all'ingresso o sul tavolo.\n"
              . "2. Manda il link prima dell'arrivo: in «QR & Link» il messaggio è già scritto, in ogni lingua della guida, da incollare su WhatsApp o nella chat del portale.\n"
              . "3. Quando cambi qualcosa, pubblica le modifiche: il link e il QR restano gli stessi.";
    }

    /** Manda l'email se è il momento (prima guida online da meno di FINESTRA giorni) e non è già partita. Non solleva mai. */
    public static function forse(int $accountId, ?int $t = null): bool
    {
        try {
            $d = self::dovuto($accountId, $t);
            if (!$d) return false;
            ['guida' => $p, 'utente' => $u] = $d;
            $lingua = Pannello::linguaDi($u, $accountId);
            return Richiami::manda($accountId, (string) $u['email'], (string) $u['name'], 'benvenuto', 'primo', self::testo($accountId, $p, $lingua), $lingua);
        } catch (\Throwable $e) {
            Log::exception($e, 'email di benvenuto');
            return false;
        }
    }

    /** Le prime guide degli ultimi FINESTRA giorni ancora senza benvenuto (il giro dei richiami). @return int quante partite */
    public static function recenti(?int $t = null): int
    {
        if (!Richiami::disponibili()) return 0;
        $da = gmdate('Y-m-d\TH:i:s\Z', ($t ?? time()) - self::FINESTRA * 86400);
        $n = 0;
        foreach (Db::all("SELECT DISTINCT p.account_id FROM guide_versions v JOIN properties p ON p.id = v.property_id
                          WHERE v.version = 1 AND p.is_demo = 0 AND v.published_at > ?
                            AND NOT EXISTS (SELECT 1 FROM email_log e WHERE e.account_id = p.account_id AND e.kind = 'benvenuto')", [$da]) as $r) {
            if (self::forse((int) $r['account_id'], $t)) $n++;
        }
        return $n;
    }

    /** [oggetto, testo, bottone, indirizzo, nota, scelte] per Richiami::manda: il bottone porta a «QR & Link», sotto «Apri la guida». */
    public static function testo(int $accountId, array $p, string $lingua): array
    {
        $en = $lingua === 'en';
        $nome = (string) $p['name'];
        $guida = Support::baseUrl() . '/g/' . $p['slug'];
        $corpo = $en
            ? "welcome to Welcome MyHouse. The guide for $nome is online now: guests open it on their phone, with no app and no sign-up."
            : "ti diamo il benvenuto in Welcome MyHouse. La guida di $nome è online da adesso: gli ospiti la aprono dal telefono, senza app e senza registrarsi.";
        $corpo .= "\n\n" . self::coseDaFare($lingua);
        $riga = self::rigaGiudizio($accountId, $lingua);
        if ($riga !== '') $corpo .= "\n\n" . $riga;
        return [$en ? "The guide for $nome is online" : "La guida di $nome è online", $corpo,
                $en ? 'Open QR & Link' : 'Apri QR & Link', Support::baseUrl() . '/pannello/' . (int) $p['id'] . '/qr',
                $en ? 'Any questions? Just reply to this email: our support team will answer.' : 'Una domanda? Rispondi a questa email: ti risponde l\'assistenza.',
                [[$en ? 'Open the guide' : 'Apri la guida', $guida]]];
    }

    /**
     * La riga sul programma «Giudizio con sconto», dalla sua chiave di «Testi e foto» (una sola, IT e EN), in testo semplice.
     * Chi ha aderito (e non si è ritirato): giudizio.email.aderito. Chi può ancora aderire: giudizio.email.invito. Gli altri: niente.
     */
    public static function rigaGiudizio(int $accountId, string $lingua): string
    {
        if (!Giudizi::disponibili()) return '';
        $acc = Db::one('SELECT * FROM accounts WHERE id = ?', [$accountId]);
        if (!$acc) return '';
        $sch = Vetrina::scheda($accountId);
        if (!empty($acc['giudizio_adesione']) && $sch && empty($sch['ritirato_at'])) $k = 'giudizio.email.aderito';
        elseif (Giudizi::puoAderire($acc) && !(Omaggi::disponibili() && Omaggi::daUsare($acc))) $k = 'giudizio.email.invito';
        else return '';
        $t = TestiSito::get($k, $lingua === 'en' ? 'en' : 'it');
        $t = preg_replace(['/\*\*(.+?)\*\*/s', '/\[([^\]]+)\]\(([^)\s]+)\)/'], ['$1', '$1 ($2)'], $t);
        return trim(strtr((string) $t, ['{giudizio}' => Giudizi::percentuale() . '%', '{link}' => Support::baseUrl() . '/giudizio']));
    }

    // ------------------------------------------------------------------ 9Z · il benvenuto alla conferma dell'email

    /** Giorni dalla conferma dell'email entro cui il benvenuto parte ancora (posta giù alla conferma; conferma dal cambio password). */
    public const FINESTRA_ISCRIZIONE = 2;
    /** Solo gli account nuovi: chi è iscritto da più giorni di così e conferma un indirizzo cambiato non è «appena arrivato». */
    private const ISCRITTO_DA = 30;

    /** Dalla rotta della conferma: il benvenuto parte quando la pagina è già stata data a chi ha confermato. */
    public static function dopoConferma(int $userId): void
    {
        if (!Richiami::disponibili()) return;
        Support::dopoLaRisposta(static function () use ($userId): void {
            $aid = (int) Db::val('SELECT id FROM accounts WHERE user_id = ?', [$userId], 0);
            if ($aid > 0) self::iscrizione($aid);
        }, 'benvenuto alla conferma');
    }

    /** Il benvenuto alla conferma è dovuto adesso? L'utente (con acc_id e codice_omaggio_id), o null. */
    private static function iscrizioneDovuta(int $accountId, ?int $t = null): ?array
    {
        if (!Richiami::disponibili() || $accountId <= 0) return null;
        if (Db::one("SELECT id FROM email_log WHERE account_id = ? AND kind IN ('iscrizione', 'benvenuto')", [$accountId])) return null;
        $u = Db::one("SELECT u.*, a.id AS acc_id, a.codice_omaggio_id FROM accounts a JOIN users u ON u.id = a.user_id WHERE a.id = ? AND u.role = 'host'", [$accountId]);
        if (!$u || empty($u['email_verified_at']) || str_ends_with(mb_strtolower((string) $u['email']), '@' . Demo::DOMINIO)) return null;
        $t ??= time();
        if ($t - (int) strtotime((string) $u['email_verified_at']) > self::FINESTRA_ISCRIZIONE * 86400) return null;
        if ($t - (int) strtotime((string) $u['created_at']) > self::ISCRITTO_DA * 86400) return null;
        // Chi ha già una guida online ha l'altro benvenuto; la vetrina (e chi ha guide di esempio) nessuno dei due.
        if (Db::val("SELECT id FROM properties WHERE account_id = ? AND (is_demo > 0 OR status = 'published')", [$accountId])) return null;
        return $u;
    }

    /** Manda il benvenuto alla conferma se è dovuto e non è già partito. Non solleva mai. */
    public static function iscrizione(int $accountId, ?int $t = null): bool
    {
        try {
            $u = self::iscrizioneDovuta($accountId, $t);
            if (!$u) return false;
            $lingua = Pannello::linguaDi($u, $accountId);
            return Richiami::manda($accountId, (string) $u['email'], (string) $u['name'], 'iscrizione', 'primo', self::testoIscrizione($lingua, !empty($u['codice_omaggio_id'])), $lingua);
        } catch (\Throwable $e) {
            Log::exception($e, 'benvenuto alla conferma');
            return false;
        }
    }

    /** Le conferme degli ultimi FINESTRA_ISCRIZIONE giorni ancora senza benvenuto (il giro dei richiami). @return int quanti partiti */
    public static function iscrizioniRecenti(?int $t = null): int
    {
        if (!Richiami::disponibili()) return 0;
        $da = gmdate('Y-m-d\TH:i:s\Z', ($t ?? time()) - self::FINESTRA_ISCRIZIONE * 86400);
        $n = 0;
        foreach (Db::all("SELECT a.id FROM users u JOIN accounts a ON a.user_id = u.id
                          WHERE u.role = 'host' AND u.email_verified_at > ?
                            AND NOT EXISTS (SELECT 1 FROM email_log e WHERE e.account_id = a.id AND e.kind IN ('iscrizione', 'benvenuto'))", [$da]) as $r) {
            if (self::iscrizione((int) $r['id'], $t)) $n++;
        }
        return $n;
    }

    /**
     * [oggetto, testo, bottone, indirizzo, nota] per Richiami::manda. Con un codice omaggio prenotato non si parla di pagare.
     * Le frasi sono quelle del sito: «La crei e la provi gratis», «Paghi solo quando pubblichi», «senza app».
     */
    public static function testoIscrizione(string $lingua, bool $omaggio = false): array
    {
        $en = $lingua === 'en';
        $corpo = $en
            ? 'welcome to Welcome MyHouse. Your account is active: you create and try your guide for free' . ($omaggio ? '.' : ', and you pay only when you publish it.')
              . "\n\nHow to start:\n1. Add your property: name, check-in and check-out, Wi-Fi, house rules and your local tips. The setup guides you one step at a time.\n"
              . "2. Look at the preview: it is the guide as your guests will open it on their phone, with no app and no sign-up.\n"
              . '3. When it is ready, publish it: you get the link and the QR code to print.'
            : 'ti diamo il benvenuto in Welcome MyHouse. Il tuo account è attivo: la guida la crei e la provi gratis' . ($omaggio ? '.' : ', paghi solo quando la pubblichi.')
              . "\n\nCome cominciare:\n1. Inserisci la struttura: nome, arrivo e partenza, Wi-Fi, regole e i tuoi consigli sulla zona. La procedura ti guida un passo alla volta.\n"
              . "2. Guarda l'anteprima: è la guida come la apriranno i tuoi ospiti dal telefono, senza app e senza registrarsi.\n"
              . '3. Quando è pronta, pubblicala: ricevi il link e il QR da stampare.';
        return [$en ? 'Your guide starts here' : 'La tua guida comincia da qui', $corpo,
                $en ? 'Prepare your guide' : 'Prepara la tua guida', Support::baseUrl() . '/pannello',
                $en ? 'Any questions? Just reply to this email: our support team will answer.' : 'Una domanda? Rispondi a questa email: ti risponde l\'assistenza.'];
    }
}
