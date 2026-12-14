<?php
namespace MHW;

/**
 * 9Z · Gli avvisi «a noi»: un'email all'indirizzo degli avvisi (Amministrazione → Impostazioni → Indirizzi email →
 * «Email avvisi»; vuota = l'email assistenza) a ogni nuova registrazione e a ogni nuovo abbonamento, pagato o attivato con
 * un codice omaggio. Prima non c'erano: i clienti nuovi si vedevano solo aprendo il pannello.
 *
 * Una volta sola per registrazione e per ordine (users.avviso_noi_at, orders.avviso_noi_at: migrazione 076; chi arriva
 * prima «prenota» l'invio, così la richiesta e il giro dei richiami non lo mandano due volte). Non bloccano mai chi li fa
 * partire: la registrazione lo manda a risposta chiusa, il pagamento dopo la risposta a Stripe. Quelli non partiti (posta
 * giù) li riprende il giro dei richiami, per 2 giorni. Gli account della dimostrazione e della vetrina non avvisano.
 * «Rispondi» scrive al cliente (Reply-To). I rinnovi, i cambi di piano e i bonifici confermati da noi non avvisano.
 */
final class AvvisiNoi
{
    /** Le due colonne ci sono (migrazione 076)? Prima dell'aggiornamento del database gli avvisi tacciono. */
    public static function disponibili(): bool
    {
        return Migrator::columnExists('users', 'avviso_noi_at') && Migrator::columnExists('orders', 'avviso_noi_at');
    }

    /** Un indirizzo nostro (dimostrazione, vetrina): niente avviso. */
    private static function nostro(string $email): bool
    {
        $e = mb_strtolower(trim($email));
        $vetrina = mb_strtolower(trim((string) Config::get('vetrina_email', '')));
        return $e === '' || str_ends_with($e, '@' . Demo::DOMINIO) || ($vetrina !== '' && $e === $vetrina);
    }

    /**
     * Dopo una registrazione: l'avviso parte quando la pagina è già stata data a chi si è registrato (la sessione chiusa,
     * la risposta mandata dove il server lo permette), così non aspetta la nostra posta.
     */
    public static function dopoRegistrazione(int $userId): void
    {
        if (!self::disponibili()) return;
        register_shutdown_function(static function () use ($userId): void {
            try {
                if (session_status() === PHP_SESSION_ACTIVE) session_write_close();   // la pagina seguente non aspetta questa sessione
                if (function_exists('fastcgi_finish_request')) @fastcgi_finish_request();
                elseif (function_exists('litespeed_finish_request')) @litespeed_finish_request();
                self::registrazione($userId);
            } catch (\Throwable $e) { Log::exception($e, 'avviso a noi: registrazione'); }
        });
    }

    /** L'avviso «Nuovo cliente registrato». @return bool partito adesso */
    public static function registrazione(int $userId): bool
    {
        try {
            if (!self::disponibili() || ($a = Support::avvisi()) === '') return false;
            $u = Db::one("SELECT u.*, a.id AS acc_id, a.intended_package_version_id, a.intended_quantity, a.intended_discount_code_id
                          FROM users u JOIN accounts a ON a.user_id = u.id WHERE u.id = ? AND u.role = 'host'", [$userId]);
            if (!$u || !empty($u['avviso_noi_at']) || self::nostro((string) $u['email'])) return false;
            if (Db::run('UPDATE users SET avviso_noi_at = ? WHERE id = ? AND avviso_noi_at IS NULL', [Support::now(), $userId]) !== 1) return false;

            $aid = (int) $u['acc_id'];
            $nome = trim((string) $u['name']) ?: (string) $u['email'];
            $dati = ['Lingua: ' . (Pannello::linguaDi($u, $aid) === 'en' ? 'inglese' : 'italiano')];
            if (($pv = !empty($u['intended_package_version_id']) ? Plans::version((int) $u['intended_package_version_id']) : null)) {
                $n = max(1, (int) ($u['intended_quantity'] ?? 1));
                $dati[] = 'Piano scelto: ' . self::piano($pv) . ($n > 1 ? " · $n strutture" : '');
            }
            if (!empty($u['intended_discount_code_id']) && Sconti::disponibili()
                && ($cod = (string) Db::val('SELECT code FROM discount_codes WHERE id = ?', [(int) $u['intended_discount_code_id']], '')) !== '') $dati[] = 'Codice sconto: ' . $cod;
            $codice = Codici::cliente($aid);
            if ($codice !== '') $dati[] = 'Codice cliente: ' . $codice;
            $par = [
                $nome . ' (' . $u['email'] . ') ha appena creato un account su Welcome MyHouse.'
                    . (empty($u['email_verified_at']) ? ' Deve ancora confermare l\'email.' : ''),
                implode(' · ', $dati),
            ];
            $ok = self::manda($a, (string) $u['email'], 'Nuovo cliente registrato: ' . $nome, 'Nuova registrazione', $par, $aid);
            if (!$ok) Db::run('UPDATE users SET avviso_noi_at = NULL WHERE id = ?', [$userId]);   // lo riprende il giro dei richiami
            return $ok;
        } catch (\Throwable $e) {
            Log::exception($e, 'avviso a noi: registrazione');
            return false;
        }
    }

    /**
     * L'avviso «Nuovo abbonamento» per un ordine nuovo pagato con Stripe (o attivato con un codice omaggio: oggi non paga,
     * il primo addebito è alla fine dei mesi gratis). @return bool partito adesso
     */
    public static function abbonamento(int $orderId): bool
    {
        try {
            if (!self::disponibili() || ($a = Support::avvisi()) === '') return false;
            $o = Db::one('SELECT * FROM orders WHERE id = ?', [$orderId]);
            if (!$o || $o['status'] !== 'paid' || ($o['kind'] ?? 'new') !== 'new' || ($o['provider'] ?? 'stripe') !== 'stripe' || !empty($o['avviso_noi_at'])) return false;
            $aid = (int) $o['account_id'];
            $u = Db::one('SELECT u.* FROM accounts a JOIN users u ON u.id = a.user_id WHERE a.id = ?', [$aid]);
            if (!$u || self::nostro((string) $u['email'])) return false;
            if (Db::run('UPDATE orders SET avviso_noi_at = ? WHERE id = ? AND avviso_noi_at IS NULL', [Support::now(), $orderId]) !== 1) return false;

            $nome = trim((string) $u['name']) ?: (string) $u['email'];
            $s = Db::one("SELECT * FROM subscriptions WHERE account_id = ? AND status IN ('active','trialing') ORDER BY id DESC", [$aid]);
            $pv = Plans::version((int) $o['package_version_id']);
            $piano = $pv ? self::piano($pv) : '';
            $n = max(1, (int) ($s['quantity'] ?? $o['quantity'] ?? 1));
            $valuta = (string) ($o['currency'] ?? 'EUR');
            $p = !empty($o['property_id']) ? Db::one('SELECT name, city FROM properties WHERE id = ? AND account_id = ?', [(int) $o['property_id'], $aid]) : null;
            $struttura = $p ? ' per «' . $p['name'] . '»' . (trim((string) $p['city']) !== '' ? ' (' . trim((string) $p['city']) . ')' : '') : '';
            $listino = (int) $o['amount_cents']; $sconto = max(0, (int) ($o['discount_cents'] ?? 0)); $netto = max(0, $listino - $sconto);
            $omaggio = $s && $s['status'] === 'trialing' && !empty($s['omaggio_fino']);
            $fine = $s ? Support::date((string) $s['current_period_end']) : '';

            if ($omaggio) {
                $importo = 'In omaggio fino al ' . $fine . ': oggi non paga, il primo addebito sarà di ' . Support::money($listino, $valuta) . ' + IVA.';
            } else {
                $cod = !empty($o['discount_code_id']) && Sconti::disponibili() ? (string) Db::val('SELECT code FROM discount_codes WHERE id = ?', [(int) $o['discount_code_id']], '') : '';
                $importo = 'Pagato: ' . Support::money($netto, $valuta) . ' + IVA'
                         . ($sconto > 0 ? ' (listino ' . Support::money($listino, $valuta) . ', sconto ' . Support::money($sconto, $valuta) . ($cod !== '' ? ' con il codice ' . $cod : '') . ')' : '')
                         . '.' . ($fine !== '' ? ' Si rinnova il ' . $fine . '.' : '');
            }
            $rif = array_filter(['Codice cliente: ' . Codici::cliente($aid), ($cp = Codici::pagamento($orderId)) !== '' ? 'Pagamento: ' . $cp : ''], fn($x) => !str_ends_with($x, ': '));
            $par = [
                $nome . ' (' . $u['email'] . ') ha attivato il piano ' . $piano . ($n > 1 ? " · $n strutture" : '') . $struttura . '.',
                $importo,
            ];
            if ($rif) $par[] = implode(' · ', $rif);
            $oggetto = $omaggio ? 'Nuovo abbonamento in omaggio: ' . $piano . ' — ' . $nome
                                : 'Nuovo abbonamento: ' . $piano . ' · ' . Support::money($netto, $valuta) . ' + IVA — ' . $nome;
            $ok = self::manda($a, (string) $u['email'], $oggetto, $omaggio ? 'Nuovo abbonamento in omaggio' : 'Nuovo abbonamento', $par, $aid);
            if (!$ok) Db::run('UPDATE orders SET avviso_noi_at = NULL WHERE id = ?', [$orderId]);   // lo riprende il giro dei richiami
            return $ok;
        } catch (\Throwable $e) {
            Log::exception($e, 'avviso a noi: abbonamento');
            return false;
        }
    }

    /** Il giro dei richiami: registrazioni e abbonamenti nuovi degli ultimi 2 giorni ancora senza avviso (posta giù al primo tentativo). */
    public static function recenti(?int $t = null): int
    {
        if (!self::disponibili() || Support::avvisi() === '') return 0;
        $da = gmdate('Y-m-d\TH:i:s\Z', ($t ?? time()) - 2 * 86400);
        $n = 0;
        foreach (Db::all("SELECT id FROM users WHERE role = 'host' AND avviso_noi_at IS NULL AND created_at >= ? ORDER BY id", [$da]) as $u) {
            if (self::registrazione((int) $u['id'])) $n++;
        }
        foreach (Db::all("SELECT id FROM orders WHERE status = 'paid' AND provider = 'stripe' AND kind = 'new' AND avviso_noi_at IS NULL AND updated_at >= ? ORDER BY id", [$da]) as $o) {
            if (self::abbonamento((int) $o['id'])) $n++;
        }
        return $n;
    }

    /** Il nome del piano di una versione del listino («Plus»). */
    private static function piano(array $pv): string
    {
        return (string) (Db::val('SELECT name FROM packages WHERE id = ?', [(int) ($pv['package_id'] ?? 0)]) ?? '') ?: (string) ($pv['name'] ?? '');
    }

    /** L'email a noi, con «Apri la scheda cliente» e il Reply-To al cliente. */
    private static function manda(string $a, string $cliente, string $oggetto, string $titolo, array $par, int $accountId): bool
    {
        return (bool) Mailer::conRispostaA($cliente, fn() => Mailer::manda($a, $oggetto, $titolo, $par,
            ['Apri la scheda cliente', Support::baseUrl() . '/admin/cliente/' . $accountId], 'Rispondi a questa email per scrivere a ' . $cliente . '.'));
    }
}
