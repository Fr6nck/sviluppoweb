<?php
declare(strict_types=1);

namespace App\Support;

use App\Admin\Auth;
use App\Admin\Schema;
use App\App;

/**
 * Go-live checks, the same list for the command line, the token-protected address and the admin page.
 * Each line is "ok", "info", "warn" (decide knowingly) or "block" (do not go live like this).
 * What "production" demands is read from APP_ENV: production | staging | anything else = development.
 */
final class Preflight
{
    public const MIN_TOKEN = 24;

    /** @var list<array{group: string, label: string, status: string, detail: string}> */
    private array $rows = [];
    private string $group = '';

    public function __construct(private readonly App $app)
    {
    }

    public function environment(): string
    {
        $env = strtolower(Env::get('APP_ENV', 'local'));
        return in_array($env, ['production', 'staging'], true) ? $env : 'local';
    }

    /**
     * @param bool $network also read the channels' calendars and ask this site for files that must not be served
     * @return list<array{group: string, label: string, status: string, detail: string}>
     */
    public function run(bool $network = true): array
    {
        $this->rows = [];
        $production = $this->environment() === 'production';
        $live = $this->environment() !== 'local';
        // A must-have in production is only a warning while developing.
        $must = $production ? 'block' : 'warn';

        $this->group = 'Server';
        $this->add('PHP ' . PHP_VERSION, version_compare(PHP_VERSION, '8.2.0', '<') ? 'block' : (version_compare(PHP_VERSION, '8.3.0', '<') ? 'warn' : 'ok'),
            version_compare(PHP_VERSION, '8.2.0', '<') ? 'Serve PHP 8.2 o più recente: cambialo nel pannello dell’hosting.'
                : (version_compare(PHP_VERSION, '8.3.0', '<') ? 'Il sito è stato provato con PHP 8.3: se il pannello lo offre, scegli quello.' : ''));
        $gd = function_exists('gd_info') ? gd_info() : [];
        $this->add('Immagini (GD con JPG, PNG, WebP)', $gd && !empty($gd['JPEG Support']) && !empty($gd['PNG Support']) && !empty($gd['WebP Support']) ? 'ok' : 'block',
            $gd ? 'A GD manca il supporto di uno dei tre formati: il caricamento delle foto non funziona.' : 'Manca l’estensione GD: il caricamento delle foto non funziona.');
        $curves = function_exists('openssl_get_curve_names') ? (openssl_get_curve_names() ?: []) : [];
        $this->add('Cifratura (OpenSSL con prime256v1)', in_array('prime256v1', $curves, true) ? 'ok' : 'block', 'Senza, le notifiche sul telefono e la posta cifrata non funzionano.');
        $this->add('Collegamenti in uscita (cURL)', function_exists('curl_init') ? 'ok' : 'block', 'Senza cURL il sito non legge Booking.com e Airbnb, non apre i pagamenti e non manda notifiche.');
        $this->add('Testi (mbstring)', function_exists('mb_substr') ? 'ok' : 'block', 'Manca l’estensione mbstring.');
        $this->add('Rotazione delle foto dei telefoni (EXIF)', function_exists('exif_read_data') ? 'ok' : 'warn', 'Senza EXIF le foto scattate in verticale possono restare coricate: raddrizzale prima di caricarle.');
        $limit = \App\Media\Processor::serverLimit();
        $this->add('Caricamento foto fino a ' . round($limit / 1048576, 1) . ' MB', $limit >= 8 * 1048576 ? 'ok' : 'warn',
            'Le foto dei telefoni pesano 5–12 MB: alza upload_max_filesize e post_max_size nel pannello dell’hosting.');

        $this->group = 'Cartelle';
        $storage = $this->app->storageDir();
        foreach (['data' => 'richieste e impostazioni', 'data/history' => 'cronologia', 'sessions' => 'accessi', 'logs' => 'registro degli errori', 'mail' => 'e-mail in modalità di sviluppo'] as $dir => $what) {
            $this->add("storage/$dir scrivibile", $this->writable("$storage/$dir") ? 'ok' : 'block', "Il sito non riesce a scrivere qui ($what): controlla i permessi (755 o 775).");
        }
        $this->add('Cartella delle foto caricate scrivibile', $this->writable($this->app->mediaDir()) ? 'ok' : 'block', 'Il sito non riesce a scrivere in ' . $this->app->mediaDir() . ': controlla i permessi.');
        $version = is_file($this->app->root . '/config/versione.php') ? require $this->app->root . '/config/versione.php' : null;
        $this->add('Versione del sito', $version ? 'info' : ($live ? 'warn' : 'info'), $version ? $version['date'] . ' · ' . $version['commit'] : 'Nessuna release costruita: questi file non vengono da tools/build-release.php.');

        $this->group = 'Configurazione (.env)';
        $url = $this->app->siteUrl();
        $host = (string) parse_url($url, PHP_URL_HOST);
        $this->add('File .env', is_file($this->app->envFile()) || getenv('APP_URL') ? 'ok' : 'block', 'Manca il file .env nella cartella del sito: parti da uno dei modelli della release, oppure crealo dalla gestione, pagina Configurazione.');
        $this->add('Ambiente: ' . ['production' => 'produzione', 'staging' => 'prova', 'local' => 'sviluppo'][$this->environment()], strtolower(Env::get('APP_ENV')) === 'test' ? 'block' : 'info',
            strtolower(Env::get('APP_ENV')) === 'test' ? 'APP_ENV=test abbassa le difese (serve solo ai test automatici): usa staging o production.' : 'Deciso da APP_ENV.');
        $urlOk = $host !== '' && !str_contains($url, '[') && (!$live || str_starts_with($url, 'https://'));
        $this->add('Indirizzo del sito: ' . ($url !== '' ? $url : 'non impostato'), $urlOk ? 'ok' : ($live ? 'block' : 'warn'),
            'APP_URL deve essere l’indirizzo completo, con https:// e senza barra finale: finisce nelle e-mail, nei link di pagamento e nei calendari per Booking.com e Airbnb.');
        if (PHP_SAPI !== 'cli' && $host !== '' && isset($_SERVER['HTTP_HOST']) && strcasecmp(explode(':', $_SERVER['HTTP_HOST'])[0], $host) !== 0) {
            $this->add('APP_URL e indirizzo reale coincidono', 'warn', 'Stai aprendo il sito da ' . $_SERVER['HTTP_HOST'] . ' ma APP_URL dice ' . $host . '.');
        }
        $debug = Env::get('APP_DEBUG', '0') !== '0' || filter_var(ini_get('display_errors'), FILTER_VALIDATE_BOOLEAN);
        $this->add('Errori non mostrati ai visitatori', $debug ? $must : 'ok', 'APP_DEBUG=0 e display_errors spento: i dettagli degli errori non devono finire sulle pagine.');
        $token = Env::get('PREFLIGHT_TOKEN');
        $this->add('Codice di questa verifica', $token === '' ? 'info' : (strlen($token) >= self::MIN_TOKEN ? 'ok' : 'warn'),
            $token === '' ? 'PREFLIGHT_TOKEN vuoto: la verifica si apre solo dalla gestione o dalla riga di comando.' : 'PREFLIGHT_TOKEN è più corto di ' . self::MIN_TOKEN . ' caratteri: l’indirizzo della verifica resta spento.');

        $this->group = 'Motori di ricerca e accesso';
        $closed = $this->app->access()->closed();
        $hidden = $this->app->noindex();
        if ($production) {
            $this->add($hidden ? 'Sito nascosto a Google' : 'Sito visibile a Google', $hidden ? 'warn' : 'ok',
                $closed ? 'Il sito è chiuso dal codice di accesso: aprilo da Accesso al sito quando è pronto.' : 'APP_NOINDEX=1: metti 0 quando il sito deve comparire nelle ricerche.');
        } else {
            $this->add($hidden ? 'Sito nascosto a Google' : 'Sito visibile a Google', $hidden ? 'ok' : ($live ? 'block' : 'warn'), 'Un sito di prova non deve finire nelle ricerche: APP_NOINDEX=1.');
        }
        $this->add($closed ? 'Sito chiuso dal codice di accesso' : 'Sito aperto a tutti', $closed && $production ? 'warn' : 'info',
            $closed ? ($this->app->access()->env() !== null ? 'Deciso da SITE_ACCESS_CODE nel file .env.' : 'Deciso dalla gestione, in Accesso al sito.') : '');

        $this->group = 'Account';
        $auth = new Auth($this->app->store());
        foreach (['super' => ['dell’agenzia', 'SUPERADMIN_SETUP_TOKEN'], 'manager' => ['del gestore', 'ADMIN_SETUP_TOKEN']] as $role => [$whose, $key]) {
            $exists = $auth->exists($role);
            $this->add("Account $whose", $exists ? 'ok' : $must, "Non è ancora stato creato: serve $key nel file .env, poi l’indirizzo di attivazione.");
            if (Env::get($key) !== '') {
                $this->add("Codice di attivazione $whose", $exists ? $must : 'info', $exists ? "L’account esiste: togli $key dal file .env." : "Pronto per creare l’account. Toglilo dal file .env subito dopo.");
            }
        }

        $this->group = 'E-mail';
        $outbox = $this->app->outbox();
        $transport = $outbox->transport();
        $this->add('Invio: ' . ['log' => 'solo su file (sviluppo)', 'smtp' => 'SMTP', 'mail' => 'funzione mail() del server'][$transport] ?? $transport, $transport === 'log' ? $must : ($transport === 'mail' ? 'warn' : 'ok'),
            $transport === 'log' ? 'MAIL_TRANSPORT=log non spedisce nulla: né agli ospiti né al gestore.' : 'La funzione mail() finisce spesso nella posta indesiderata: meglio SMTP con la casella del dominio.');
        $this->add('Mittente', $outbox->fromAddress() !== '' ? 'ok' : $must, 'Manca MAIL_FROM_ADDRESS.');
        $this->add('Destinatari delle richieste: ' . count($outbox->recipients()), $outbox->recipients() ? 'ok' : $must, 'Nessuno riceve le richieste: impostali in gestione, pagina E-mail, o in MAIL_TO_ADDRESS.');
        foreach ($outbox->warnings() as $warning) {
            $this->add('Avviso sulla posta', 'warn', $warning);
        }
        if ($error = $outbox->lastError()) {
            $this->add('Ultimo invio non riuscito', 'warn', $error['at'] . ' — ' . $error['text'] . ' Rifai la prova dalla pagina E-mail.');
        }

        $this->group = 'Pagamento online';
        $payments = $this->app->payments();
        if (Env::get('PAYMENT_PROVIDER') === '') {
            $this->add('Spento: il sito raccoglie richieste senza pagamento', 'info', 'Per attivarlo: PAYMENT_PROVIDER=sumup e le chiavi nel file .env.');
        } else {
            foreach ($payments->problems() as $problem) {
                $this->add('Configurazione', 'block', $problem);
            }
            if ($payments->enabled()) {
                $test = $payments->mode() === 'test';
                $this->add('Attivo con ' . $payments->providerName() . ', modalità ' . ($test ? 'di prova' : 'reale'), $test && $production ? 'warn' : 'ok',
                    'In modalità di prova non viene incassato nulla e le prenotazioni di prova non bloccano il calendario: PAYMENT_MODE=live quando la prova è finita.');
            }
        }

        $this->group = 'Calendario e canali';
        $connected = $this->app->channelSwitch()->connected(); // channel switch (test feature)
        $this->add($connected ? 'Canali collegati' : 'Canali scollegati', $connected ? 'ok' : $must, 'Le notti occupate su Booking.com e Airbnb non bloccano il sito: ricollega dalla pagina Canali.');
        foreach ($this->app->content('rooms') as $unit) {
            $name = (string) (is_array($unit['name'] ?? null) ? ($unit['name'][$this->app->defaultLocale()] ?? $unit['id']) : ($unit['name'] ?? $unit['id']));
            $channels = $this->app->channels();
            if ($network && $connected) {
                $channels->refresh($unit['id'], true);
            }
            foreach ($channels->all($unit['id']) as $key => $state) {
                $channel = \App\Booking\ExternalCalendars::name($key);
                if ($state['url'] === null) {
                    $this->add("$name: link iCal di $channel", 'warn', "Non impostato: finché manca, una prenotazione arrivata da $channel non blocca il sito e non chiude le date sugli altri canali.");
                    continue;
                }
                $age = $state['read_at'] ? time() - $state['read_at'] : null;
                $this->add("$name: calendario di $channel leggibile", $state['error'] !== null || $age === null ? ($connected ? $must : 'info') : ($age > 7200 ? 'warn' : 'ok'),
                    $state['error'] ?? ($age === null ? 'Mai letto finora.' : 'Ultima lettura riuscita ' . round($age / 3600) . ' ore fa.'));
            }
        }

        $this->group = 'App del gestore e notifiche';
        $notifications = $this->app->notifications();
        $keyOk = false;
        try {
            $keyOk = strlen(\App\Push\WebPush::raw($notifications->publicKey())) === 65;
        } catch (\Throwable) {
        }
        $this->add('Chiavi delle notifiche', $keyOk ? 'ok' : 'block', 'Il server non riesce a creare le chiavi: controlla OpenSSL e la cartella storage/data.');
        $devices = count($notifications->devices());
        $this->add('Telefoni con le notifiche attive: ' . $devices, $devices > 0 ? 'ok' : 'warn', 'Nessun telefono riceve gli avvisi: installa l’app e attiva le notifiche da Account.');
        $this->add('Indirizzo https', str_starts_with($url, 'https://') ? 'ok' : ($live ? 'block' : 'info'), 'App e notifiche funzionano solo su https.');

        $this->group = 'Contenuti';
        $missing = Schema::missing($this->app->content('settings'), $this->app->content('rooms')[0]);
        $this->add('Dati ancora da confermare: ' . count($missing), $missing ? 'warn' : 'ok',
            $missing ? 'Sul sito compaiono come “da confermare”: ' . implode('; ', array_column($missing, 'label')) . '.' : '');

        if ($network && $live && PHP_SAPI !== 'cli-server' && $urlOk) {
            $this->group = 'File riservati';
            foreach (['/.env' => 'il file .env', '/storage/data/accounts.json' => 'i dati salvati', '/src/App.php' => 'il codice', '/../.env' => 'il file .env'] as $path => $what) {
                [$code, $body] = $this->fetch($url . $path);
                $leak = $code === 200 && (str_contains($body, 'APP_URL') || str_contains($body, '"hash"') || str_contains($body, 'namespace App'));
                $this->add("Da fuori non si legge $what ($path)", $leak ? 'block' : 'ok', 'Il server lo consegna a chiunque: il dominio deve puntare alla cartella public/, non alla cartella del sito.');
            }
        }
        return $this->rows;
    }

    /** @param list<array{status: string}> $rows @return array{block: int, warn: int} */
    public static function totals(array $rows): array
    {
        $count = array_count_values(array_column($rows, 'status'));
        return ['block' => $count['block'] ?? 0, 'warn' => $count['warn'] ?? 0];
    }

    /** Plain text for the command line and the token address. */
    public function text(array $rows): string
    {
        $marks = ['ok' => '[ OK ]', 'info' => '[INFO]', 'warn' => '[ATTENZIONE]', 'block' => '[BLOCCA]'];
        $out = 'Verifica prima della pubblicazione — ' . $this->app->setting('name') . ' — ' . date('d/m/Y H:i') . "\n";
        $group = '';
        foreach ($rows as $row) {
            if ($row['group'] !== $group) {
                $group = $row['group'];
                $out .= "\n$group\n";
            }
            $out .= '  ' . $marks[$row['status']] . ' ' . $row['label'] . ($row['detail'] !== '' && $row['status'] !== 'ok' ? "\n         " . $row['detail'] : '') . "\n";
        }
        $totals = self::totals($rows);
        return $out . "\n" . ($totals['block'] > 0 ? "NON PUBBLICARE: {$totals['block']} " . ($totals['block'] === 1 ? 'punto blocca' : 'punti bloccano') . ' la pubblicazione'
            : 'Nessun blocco') . ", {$totals['warn']} " . ($totals['warn'] === 1 ? 'punto' : 'punti') . " da valutare.\n";
    }

    private function add(string $label, string $status, string $detail = ''): void
    {
        $this->rows[] = ['group' => $this->group, 'label' => $label, 'status' => $status, 'detail' => $status === 'ok' ? '' : $detail];
    }

    private function writable(string $dir): bool
    {
        if (!is_dir($dir) && !@mkdir($dir, 0775, true) && !is_dir($dir)) {
            return false;
        }
        $probe = $dir . '/.verifica-' . bin2hex(random_bytes(4));
        $ok = @file_put_contents($probe, 'x') !== false;
        @unlink($probe);
        return $ok;
    }

    /** @return array{0: int, 1: string} */
    private function fetch(string $url): array
    {
        $curl = curl_init($url);
        curl_setopt_array($curl, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 5, CURLOPT_CONNECTTIMEOUT => 5, CURLOPT_PATH_AS_IS => true,
            CURLOPT_PROTOCOLS => CURLPROTO_HTTPS | CURLPROTO_HTTP, CURLOPT_RANGE => '0-2000', CURLOPT_USERAGENT => 'preflight/1.0']);
        $body = curl_exec($curl);
        $code = (int) curl_getinfo($curl, CURLINFO_RESPONSE_CODE);
        curl_close($curl);
        return [$code, is_string($body) ? $body : ''];
    }
}
