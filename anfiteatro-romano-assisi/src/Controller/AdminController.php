<?php
declare(strict_types=1);

namespace App\Controller;

use App\Admin\Auth;
use App\Admin\Dashboard;
use App\Admin\Form;
use App\Admin\Schema;
use App\App;
use App\Http\Request;
use App\Http\Response;
use App\Storage\ContentOverrides;
use App\Storage\Inbox;
use App\Support\Csrf;
use App\Support\Env;

/** Admin panel at /admin for two roles. Super-admin sections answer 404 (not 403) to the manager. */
final class AdminController
{
    private const SUPER_ONLY = ['/faq', '/cronologia', '/email', '/immagini', '/testi', '/accesso', '/canali', '/verifica', '/configurazione'];
    public const STATUS = ['new' => 'Nuova', 'read' => 'Letta', 'confirmed' => 'Confermata', 'refused' => 'Rifiutata', 'archived' => 'Archiviata'];

    private Auth $auth;
    private Inbox $inbox;
    /** @var array{role: string, user: string, must_change: bool}|null */
    private ?array $user = null;

    public function __construct(private readonly App $app)
    {
        $this->auth = new Auth($app->store());
        $this->inbox = new Inbox($app->store());
    }

    public function handle(Request $request): Response
    {
        $path = rtrim(substr($request->path, strlen('/admin')), '/');
        $post = $request->method === 'POST';
        // An upload over the server's limit arrives with no fields at all — not even the token. Say what happened
        // instead of "session expired".
        if ($post && !$request->post && (int) ($_SERVER['CONTENT_LENGTH'] ?? 0) > 0) {
            return $this->message('File troppo pesante', 'Il file supera il limite di questo server (' . round(\App\Media\Processor::serverLimit() / 1048576, 1) . ' MB). Torna indietro e caricane uno più leggero.', 413);
        }
        if ($post && !Csrf::check($request->post['_token'] ?? null)) {
            // 403, not 419: some servers turn 419 into 500.
            return $this->message('Sessione scaduta', 'La pagina è rimasta aperta troppo a lungo. Torna indietro, ricarica la pagina e riprova.', 403);
        }
        // The app's own files: no login, because the browser fetches them before anyone has signed in.
        if ($path === '/manifest.webmanifest') {
            return $this->manifest();
        }
        if ($path === '/sw.js') {
            return $this->serviceWorker();
        }
        if ($path === '/offline') {
            return $this->message('Sei offline', 'Non c’è connessione a internet. Le richieste sono al sicuro sul sito: riprova appena torna la rete.', 200);
        }
        if ($path === '/setup') {
            return $this->setup($request, 'manager', 'ADMIN_SETUP_TOKEN');
        }
        if ($path === '/super') {
            return $this->setup($request, 'super', 'SUPERADMIN_SETUP_TOKEN');
        }
        if ($path === '/tema' && $post) {
            return $this->theme($request);
        }
        if ($path === '/login') {
            return $this->login($request);
        }

        $this->user = $this->auth->current();
        if ($this->user === null) {
            return $this->redirect('/login');
        }
        if ($path === '/logout' && $post) {
            $this->auth->logout();
            return $this->redirect('/login');
        }
        // After a reset by the agency, the manager chooses a new password before anything else.
        if ($this->user['must_change'] && $path !== '/account') {
            return $this->redirect('/account');
        }
        if ($this->user['role'] !== 'super' && in_array(preg_replace('#^(/[a-z]+)/.*$#', '$1', $path), self::SUPER_ONLY, true)) {
            return $this->notFound();
        }
        // The agency manages every image; the owner only the photos of the apartment, from its page.
        if (preg_match('#^/(immagini|alloggio/foto)(?:/([a-z0-9-]{1,40}))?$#', $path, $m)) {
            return $this->images($request, $m[1] !== 'immagini', $m[2] ?? null);
        }

        if (preg_match('#^/richieste/([a-f0-9]{16})$#', $path, $m)) {
            return $this->request($request, $m[1]);
        }
        return match ($path) {
            '' => $this->dashboard($request),
            '/richieste' => $this->requests($request),
            '/calendario' => $this->calendar($request),
            '/casa' => $this->house($request),
            '/alloggio' => $this->unit($request),
            '/faq' => $this->faq($request),
            '/testi' => $this->texts($request),
            '/accesso' => $this->access($request),
            '/verifica' => $this->preflight($request),
            '/configurazione' => $this->configuration($request),
            '/canali' => $this->channelSwitch($request), // channel switch (test feature)
            '/cronologia' => $this->history($request),
            '/email' => $this->email($request),
            '/account' => $this->account($request),
            '/notifiche' => $post ? $this->push($request) : $this->notFound(),
            default => $this->notFound(),
        };
    }

    // ---------- accounts ----------

    /** First creation of an account, only with the setup token from .env. Anyone else sees a 404. */
    private function setup(Request $request, string $role, string $envKey): Response
    {
        $token = Env::get($envKey);
        $given = $request->str('token', 200);
        if ($token === '' || !hash_equals($token, $given) || $this->auth->exists($role)) {
            return $this->notFound();
        }
        $error = null;
        $name = '';
        if ($request->method === 'POST') {
            $name = strtolower($request->str('user', 40));
            $password = (string) ($request->post['password'] ?? '');
            $error = $password !== ($request->post['repeat'] ?? null) ? 'Le due password non coincidono.' : $this->auth->create($role, $name, $password);
            if ($error === null) {
                $this->flash('ok', 'Account creato. Ora puoi entrare. Ricorda di togliere il codice di attivazione dal file .env.');
                return $this->redirect('/login');
            }
        }
        return $this->page('setup', 'Crea l’account', ['role' => $role, 'token' => $given, 'error' => $error, 'name' => $name], $error ? 422 : 200, false);
    }

    private function login(Request $request): Response
    {
        if ($this->auth->current() !== null) {
            return $this->redirect('');
        }
        $error = null;
        if ($request->method === 'POST') {
            $result = $this->auth->attempt(strtolower($request->str('user', 40)), (string) ($request->post['password'] ?? ''), $_SERVER['REMOTE_ADDR'] ?? '');
            if ($result === 'ok') {
                return $this->redirect('');
            }
            $error = $result === 'locked'
                ? 'Troppi tentativi sbagliati da questa connessione. Riprova tra 15 minuti.'
                : 'Nome utente o password non corretti.';
        }
        return $this->page('login', 'Accedi', ['error' => $error], $error ? 422 : 200, false);
    }

    private function account(Request $request): Response
    {
        $errors = [];
        if ($request->method === 'POST') {
            $new = (string) ($request->post['new'] ?? '');
            if ($request->str('azione') === 'reset' && $this->user['role'] === 'super') {
                $manager = $this->auth->username('manager');
                if ($manager === null) {
                    $errors['reset'] = 'L’account del gestore non esiste ancora.';
                } elseif (!$this->auth->verify('super', (string) ($request->post['current'] ?? ''))) {
                    $errors['reset'] = 'La tua password non è corretta.';
                } elseif ($problem = $this->auth->passwordProblem($manager, $new)) {
                    $errors['reset'] = $problem;
                } else {
                    $this->auth->setPassword('manager', $new, true);
                    $this->flash('ok', 'Password del gestore cambiata. Al prossimo accesso dovrà sceglierne una sua.');
                    return $this->redirect('/account');
                }
            } else {
                if (!$this->auth->verify($this->user['role'], (string) ($request->post['current'] ?? ''))) {
                    $errors['own'] = 'La password attuale non è corretta.';
                } elseif ($new !== ($request->post['repeat'] ?? null)) {
                    $errors['own'] = 'Le due password nuove non coincidono.';
                } elseif ($problem = $this->auth->passwordProblem($this->user['user'], $new)) {
                    $errors['own'] = $problem;
                } else {
                    $this->auth->setPassword($this->user['role'], $new, false);
                    $this->flash('ok', 'Password cambiata. Le altre sessioni aperte con questo account sono state chiuse.');
                    return $this->redirect('/account');
                }
            }
        }
        $notifications = $this->app->notifications();
        return $this->page('account', 'Account', ['errors' => $errors, 'manager' => $this->auth->username('manager'),
            'devices' => $notifications->devices($this->user['role']), 'lastPush' => $notifications->last(), 'allDevices' => count($notifications->devices())], $errors ? 422 : 200);
    }

    // ---------- owner app ----------

    private function manifest(): Response
    {
        $base = $this->app->basePath . '/admin';
        $images = $this->app->images();
        // The agency may have uploaded the client's own icon: the app on the phone uses it too.
        // (The small one-colour badge of the notifications stays the original: a colour logo would show as a grey square.)
        $sizes = ['icon-192.png' => '192', 'icon-512.png' => '512', 'icon-maskable-512.png' => 'maskable'];
        $icon = fn (string $file): string => (isset($sizes[$file]) ? $images->iconUrl($sizes[$file]) : null) ?? $this->app->basePath . '/assets/img/app/' . $file;
        return new Response((string) json_encode([
            'id' => $base, 'name' => 'Gestione ' . $this->app->setting('name'), 'short_name' => 'Gestione', 'lang' => 'it',
            // No trailing slash: admin links have none, and the scope must contain them.
            'start_url' => $base, 'scope' => $base, 'display' => 'standalone', 'background_color' => '#9c3f2a', 'theme_color' => '#9c3f2a',
            'icons' => [
                ['src' => $icon('icon-192.png'), 'sizes' => '192x192', 'type' => 'image/png', 'purpose' => 'any'],
                ['src' => $icon('icon-512.png'), 'sizes' => '512x512', 'type' => 'image/png', 'purpose' => 'any'],
                ['src' => $icon('icon-maskable-512.png'), 'sizes' => '512x512', 'type' => 'image/png', 'purpose' => 'maskable'],
                ['src' => $icon('badge-96.png'), 'sizes' => '96x96', 'type' => 'image/png', 'purpose' => 'monochrome'],
            ],
        ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE), 200, ['Content-Type' => 'application/manifest+json; charset=utf-8', 'Cache-Control' => 'no-cache']);
    }

    private function serviceWorker(): Response
    {
        $base = $this->app->basePath . '/admin';
        $appIcon = $this->app->images()->iconUrl('192') ?? asset('img/app/icon-192.png');
        $shell = [asset('css/admin.css'), $appIcon];
        $js = strtr((string) file_get_contents($this->app->root . '/resources/sw.js'), [
            '__BASE__' => $base, '__SHELL__' => json_encode($shell, JSON_UNESCAPED_SLASHES), '__VERSION__' => substr(md5(implode('|', $shell)), 0, 8),
            '__ICON__' => $appIcon, '__BADGE__' => asset('img/app/badge-96.png'),
        ]);
        return new Response($js, 200, [
            'Content-Type' => 'text/javascript; charset=utf-8', 'Cache-Control' => 'no-cache',
            // The file sits at /admin/sw.js, whose default scope is /admin/ — but admin pages are /admin and /admin/richieste.
            'Service-Worker-Allowed' => $base,
        ]);
    }

    /** Phone notifications: called by the app's script (answers JSON) and by the forms on the account page. */
    private function push(Request $request): Response
    {
        $notifications = $this->app->notifications();
        $role = $this->user['role'];
        $json = static fn (array $data, int $status = 200): Response => new Response((string) json_encode($data), $status, ['Content-Type' => 'application/json', 'Cache-Control' => 'no-store']);
        switch ($request->str('azione')) {
            case 'stato': // does the server know this browser's subscription?
                $device = $notifications->find($request->str('endpoint', 1000));
                return $json(['known' => $device !== null && $device['role'] === $role, 'id' => $device['id'] ?? null]);
            case 'iscrivi':
                $error = $notifications->subscribe($role, $request->str('endpoint', 1001), $request->str('p256dh', 200), $request->str('auth', 100), (string) ($_SERVER['HTTP_USER_AGENT'] ?? ''));
                return $json($error === null ? ['ok' => true] : ['ok' => false, 'error' => $error], $error === null ? 200 : 422);
            case 'disattiva':
                $notifications->remove($role, null, $request->str('endpoint', 1000));
                return $json(['ok' => true]);
            case 'rimuovi':
                $notifications->remove($role, $request->str('id', 20));
                $this->flash('ok', 'Dispositivo tolto: non riceverà più notifiche.');
                return $this->redirect('/account#notifiche');
            case 'prova':
                $result = $notifications->send('Notifica di prova', 'Le notifiche del sito arrivano su questo dispositivo.', '/admin/account#notifiche', 'prova', $role);
                $this->flash($result['total'] > 0 && $result['delivered'] === $result['total'] ? 'ok' : 'error', $result['total'] === 0
                    ? 'Nessun dispositivo attivo per questo account: prima attiva le notifiche su un telefono.'
                    : "Notifica di prova consegnata ai servizi di notifica per {$result['delivered']} di {$result['total']} dispositivi." . ($result['delivered'] < $result['total'] ? ' Guarda qui sotto la risposta per ogni dispositivo.' : ' Dovrebbe comparire entro pochi secondi.'));
                return $this->redirect('/account#notifiche');
        }
        return $this->notFound();
    }

    private function theme(Request $request): Response
    {
        $theme = $request->str('tema') === 'dark' ? 'dark' : 'light';
        $back = $request->str('back', 200);
        $response = $this->redirect(preg_match('#^(/[a-z0-9/-]*)?$#', $back) ? $back : '');
        // Read by the server on the next page, so the right theme is there from the first paint.
        setcookie('ara_theme', $theme, ['expires' => time() + 31536000, 'path' => '/', 'samesite' => 'Lax', 'httponly' => true]);
        return $response;
    }

    // ---------- sections ----------

    private function dashboard(Request $request): Response
    {
        $inbox = $this->counted();
        $mode = $request->str('grafico') === 'mesi' ? 'mesi' : 'giorni';
        $stats = new Dashboard($inbox);
        return $this->page('dashboard', 'Bacheca', [
            'stats' => $stats, 'mode' => $mode, 'series' => $stats->series($mode), 'latest' => array_slice($inbox, 0, 5),
            'missing' => $this->missing(), 'payments' => $this->app->payments(), 'unit' => $this->app->content('rooms')[0],
        ]);
    }

    private function requests(Request $request): Response
    {
        $q = mb_strtolower($request->str('q', 80));
        $status = $request->str('stato', 20);
        $rows = array_filter($this->inbox->all(), static function (array $row) use ($q, $status): bool {
            if ($status !== '' && $row['status'] !== $status) {
                return false;
            }
            $haystack = mb_strtolower(implode(' ', [$row['name'] ?? '', $row['first_name'] ?? '', $row['last_name'] ?? '', $row['email'] ?? '', $row['ref'] ?? '', $row['unit'] ?? '']));
            return $q === '' || str_contains($haystack, $q);
        });
        return $this->page('requests', 'Richieste', ['payments' => $this->app->payments(), 'rows' => $rows, 'q' => $request->str('q', 80), 'status' => $status]);
    }

    private function request(Request $request, string $id): Response
    {
        $row = $this->inbox->find($id);
        if ($row === null) {
            return $this->notFound();
        }
        if ($request->method === 'POST') {
            if ($request->str('azione') === 'elimina') {
                if ($request->str('conferma') !== '1') {
                    $this->flash('error', 'Per eliminare spunta la casella di conferma.');
                    return $this->redirect("/richieste/$id");
                }
                $this->inbox->delete($id);
                $this->flash('ok', 'Richiesta eliminata.');
                return $this->redirect('/richieste');
            }
            if ($request->str('azione') === 'verifica' && isset($row['payment'])) {
                $result = $this->app->payments()->settle($row);
                $state = \App\Payment\Payments::state($result['row']);
                $this->flash($result['error'] ? 'error' : 'ok', $result['error']
                    ? 'Non sono riuscito a chiedere a ' . $this->app->payments()->providerName() . ': ' . $result['error']
                    : ($result['changed'] ? 'Stato aggiornato dal fornitore: ' : 'Nessuna novità dal fornitore: ') . mb_strtolower(\App\Payment\Payments::LABELS[$state]) . '.');
                return $this->redirect("/richieste/$id");
            }
            $status = $request->str('stato', 20);
            // Confirming closes the nights on the site and for the channels: never over nights already taken.
            if ($status === 'confirmed' && $row['type'] === 'booking' && $row['status'] !== 'confirmed') {
                $this->app->channels()->refresh($row['unit']);
                if (!$this->app->availability()->isFree($row['unit'], $row['arrivo'], $row['partenza'], $id)) {
                    $this->flash('error', 'Non posso confermare: una o più di queste notti sono già occupate. Guarda il calendario.');
                    return $this->redirect("/richieste/$id");
                }
            }
            $this->inbox->setStatus($id, $status);
            $confirming = $status === 'confirmed' && $row['type'] === 'booking' && $row['status'] !== 'confirmed';
            if ($confirming && $request->str('avvisa') === '1') {
                $error = $this->app->outbox()->send($this->app->messages()->bookingConfirmed(['status' => 'confirmed'] + $row));
                if ($error === null) {
                    $this->inbox->mark($id, ['confirmation_sent' => date('c')]);
                    $this->flash('ok', 'Prenotazione confermata. L’ospite ha ricevuto l’e-mail di conferma con il calendario.');
                } else {
                    $this->flash('error', 'Prenotazione confermata, ma l’e-mail all’ospite non è partita (' . $error . '). Scrivigli tu con «Rispondi per e-mail».');
                }
            } else {
                $this->flash('ok', $confirming ? 'Prenotazione confermata. Nessuna e-mail inviata all’ospite, come hai scelto.' : 'Stato aggiornato.');
            }
            return $this->redirect("/richieste/$id");
        }
        if ($row['status'] === 'new') {
            $this->inbox->setStatus($id, 'read'); // opening marks as read
            $row['status'] = 'read';
        }
        return $this->page('request', $row['type'] === 'booking' ? 'Richiesta ' . $row['ref'] : 'Messaggio', ['row' => $row, 'payments' => $this->app->payments()]);
    }

    private function calendar(Request $request): Response
    {
        $unit = $this->app->content('rooms')[0];
        $channels = $this->app->channels();
        $month = \DateTimeImmutable::createFromFormat('!Y-m', $request->str('mese', 7)) ?: new \DateTimeImmutable('first day of this month midnight');
        $back = '/calendario?mese=' . $month->format('Y-m');
        $blockError = null;
        $linkError = null; // [channel, message]
        $old = [];
        if ($request->method === 'POST') {
            switch ($request->str('azione')) {
                case 'aggiorna':
                    if (!$this->app->channelSwitch()->connected()) { // channel switch (test feature)
                        $this->flash('error', 'I canali sono scollegati: non ho letto nulla. Li ricollega l’agenzia dalla pagina Canali.');
                        return $this->redirect($back);
                    }
                    $channels->refresh($unit['id'], true);
                    $failed = [];
                    foreach ($channels->all($unit['id']) as $key => $state) {
                        if ($state['url'] !== null && $state['error'] !== null) {
                            $failed[] = \App\Booking\ExternalCalendars::name($key);
                        }
                    }
                    $this->flash($failed ? 'error' : 'ok', $failed
                        ? implode(' e ', $failed) . ' non ' . (count($failed) > 1 ? 'hanno' : 'ha') . ' risposto: restano valide le ultime notti lette.'
                        : 'Calendari dei canali aggiornati.');
                    return $this->redirect($back);
                case 'link':
                    $key = $request->str('canale', 20);
                    if (!isset(\App\Booking\ExternalCalendars::CHANNELS[$key])) {
                        return $this->redirect($back);
                    }
                    $name = \App\Booking\ExternalCalendars::name($key);
                    $url = $request->str('url', 600);
                    if ($url === '') {
                        $channels->setUrl($unit['id'], $key, null);
                        $this->flash('ok', "Collegamento con $name tolto. Le notti lette da $name non bloccano più il sito.");
                        return $this->redirect($back . '#canale-' . $key);
                    }
                    if (($problem = $channels->linkProblem($url, $key, $this->app->icalToken())) === null) {
                        $channels->setUrl($unit['id'], $key, $url);
                        $error = $channels->state($unit['id'], $key)['error'];
                        $this->flash($error ? 'error' : 'ok', $error ? "Link di $name salvato, ma la prima lettura non è riuscita: " . $error : "Link di $name salvato e calendario letto.");
                        return $this->redirect($back . '#canale-' . $key);
                    }
                    $linkError = [$key, $problem];
                    $old['url'][$key] = $url;
                    break;
                case 'blocca':
                    $old = ['from' => $request->str('dal', 10), 'to' => $request->str('al', 10), 'note' => preg_replace('/\s+/u', ' ', $request->str('nota', 200))];
                    if (($blockError = $this->app->blocks()->add($unit['id'], $old['from'], $old['to'], $old['note'])) === null) {
                        $this->flash('ok', 'Date bloccate: da subito non sono più prenotabili dal sito.');
                        return $this->redirect($back . '#blocchi');
                    }
                    break;
                case 'sblocca':
                    $this->app->blocks()->remove($request->str('id', 20));
                    $this->flash('ok', 'Blocco tolto.');
                    return $this->redirect($back . '#blocchi');
            }
        } else {
            $channels->refresh($unit['id']);
        }
        $availability = $this->app->availability();
        $first = $month->modify('first day of this month');
        $blocks = [];
        foreach ($this->app->blocks()->all() as $block) {
            $blocks[] = $block + ['overlap' => $availability->channelOverlap($unit['id'], $block)];
        }
        $exportUrls = [];
        foreach (array_keys(\App\Booking\ExternalCalendars::CHANNELS) as $key) {
            $exportUrls[$key] = $this->app->icalUrl($unit['id'], $key);
        }
        return $this->page('calendar', 'Calendario', [
            'unit' => $unit, 'month' => $first, 'nights' => $availability->nights($unit['id'], $first->format('Y-m-d'), $first->modify('+1 month')->format('Y-m-d')),
            'periods' => $availability->periods($unit['id']), 'channels' => $channels->all($unit['id']), 'blocks' => $blocks,
            'blockError' => $blockError, 'linkError' => $linkError, 'old' => $old, 'exportUrls' => $exportUrls,
        ], $blockError || $linkError ? 422 : 200);
    }

    private function house(Request $request): Response
    {
        $sections = Schema::house();
        $errors = [];
        $values = null;
        if ($request->method === 'POST') {
            [$values, $errors] = Form::parse($sections, (array) ($request->post['f'] ?? []), $this->app->locales());
            if (!$errors) {
                $this->app->overrides()->save('settings', $values, $this->app->baseContent('settings'));
                $this->flash('ok', 'Modifiche salvate. Sono già visibili sul sito.');
                return $this->redirect('/casa');
            }
        }
        return $this->page('form', 'La casa', [
            'intro' => 'Contatti, orari e regole. Un campo vuoto compare sul sito come «da confermare».',
            'action' => '/casa', 'sections' => $sections, 'errors' => $errors,
            'values' => $values, 'source' => $this->app->content('settings'),
        ], $errors ? 422 : 200);
    }

    private function unit(Request $request): Response
    {
        $unit = $this->app->content('rooms')[0];
        $super = $this->user['role'] === 'super';
        $sections = Schema::unit($super, (int) $unit['occupancy']['max']);
        $errors = [];
        $values = null;
        if ($request->method === 'POST') {
            [$values, $errors] = Form::parse($sections, (array) ($request->post['f'] ?? []), $this->app->locales());
            if (!$errors) {
                // Lowering the capacity removes the rates above the new maximum.
                $newMax = $values['occupancy.max'] ?? $unit['occupancy']['max'];
                for ($guests = (int) $newMax + 1; $guests <= 6; $guests++) {
                    $values["rates.$guests"] = null;
                }
                $this->app->overrides()->save('rooms.' . $unit['id'], $values, $this->app->baseContent('rooms')[0]);
                $this->flash('ok', 'Modifiche salvate. Sono già visibili sul sito.');
                return $this->redirect('/alloggio');
            }
        }
        return $this->page('form', 'Alloggio e tariffe', [
            'intro' => 'I dati dell’appartamento e le tariffe a notte per numero di ospiti. Le tariffe non compaiono sul sito: servono per rispondere alle richieste e, più avanti, al calcolo automatico.',
            'action' => '/alloggio', 'sections' => $sections, 'errors' => $errors, 'values' => $values, 'source' => $unit,
        ], $errors ? 422 : 200);
    }

    private function faq(Request $request): Response
    {
        $list = array_values($this->app->content('faq'));
        $errors = [];
        $draft = null;
        if ($request->method === 'POST') {
            $action = $request->str('azione');
            $i = (int) $request->str('i');
            $item = ['q' => [], 'a' => []];
            foreach ($this->app->locales() as $locale) {
                $item['q'][$locale] = mb_substr(trim((string) ($request->post['q'][$locale] ?? '')), 0, 200);
                $item['a'][$locale] = mb_substr(trim((string) ($request->post['a'][$locale] ?? '')), 0, 1500);
            }
            $complete = !in_array('', $item['q'], true) && !in_array('', $item['a'], true);
            if ($action === 'ripristina') {
                $this->app->overrides()->replace('faq', null);
                $this->flash('ok', 'Domande originali ripristinate.');
                return $this->redirect('/faq');
            }
            if (in_array($action, ['salva', 'aggiungi'], true) && !$complete) {
                $errors[$action === 'aggiungi' ? 'new' : $i] = 'Scrivi domanda e risposta in tutte le lingue del sito.';
                $draft = $item;
            } elseif ($action === 'aggiungi') {
                $list[] = $item;
            } elseif (isset($list[$i])) {
                if ($action === 'salva') {
                    $list[$i] = $item;
                } elseif ($action === 'elimina') {
                    array_splice($list, $i, 1);
                } elseif (in_array($action, ['su', 'giu'], true) && isset($list[$j = $i + ($action === 'su' ? -1 : 1)])) {
                    [$list[$i], $list[$j]] = [$list[$j], $list[$i]];
                }
            }
            if (!$errors) {
                $this->app->overrides()->replace('faq', $list === $this->app->baseContent('faq') ? null : $list);
                $this->flash('ok', 'Domande aggiornate.');
                return $this->redirect('/faq');
            }
        }
        return $this->page('faq', 'Domande frequenti', ['list' => $list, 'errors' => $errors, 'draft' => $draft,
            'changed' => isset($this->app->overrides()->all()['faq'])], $errors ? 422 : 200);
    }

    private function history(Request $request): Response
    {
        if ($request->method === 'POST') {
            $ok = $this->app->overrides()->restore($request->str('versione', 30));
            $this->flash($ok ? 'ok' : 'error', $ok ? 'Versione ripristinata. Il ripristino è a sua volta una nuova versione.' : 'Versione non trovata.');
            return $this->redirect('/cronologia');
        }
        $versions = [];
        foreach ($this->app->store()->versions(ContentOverrides::ARCHIVE) as $version) {
            $data = $this->app->store()->version(ContentOverrides::ARCHIVE, $version['id']) ?? [];
            $count = 0;
            foreach ($data as $key => $changes) {
                $count += in_array($key, ['faq', \App\Media\Images::KEY], true) ? 1 : count($changes);
            }
            $versions[] = $version + ['count' => $count];
        }
        return $this->page('history', 'Cronologia', ['versions' => $versions]);
    }

    // ---------- go-live checks ----------

    private function preflight(Request $request): Response
    {
        $preflight = new \App\Support\Preflight($this->app);
        // Reading the channels takes a few seconds: only when asked, with the button.
        $rows = $preflight->run($request->method === 'POST');
        return $this->page('preflight', 'Verifica prima della pubblicazione', [
            'rows' => $rows, 'totals' => \App\Support\Preflight::totals($rows), 'environment' => $preflight->environment(), 'full' => $request->method === 'POST',
        ]);
    }

    // ---------- configuration (.env editor) ----------

    private function configuration(Request $request): Response
    {
        $environment = $this->app->environment();
        $errors = [];
        $draft = [];
        if ($request->method === 'POST') {
            if (!$environment->writable()) {
                $this->flash('error', 'Il sito non può scrivere il file .env: nulla è stato cambiato.');
                return $this->redirect('/configurazione');
            }
            $restore = $request->str('azione') === 'ripristina';
            $values = is_array($request->post['v'] ?? null) ? $request->post['v'] : [];
            $draft = array_filter($values, 'is_string');
            // The password comes first: without it this page says nothing about what would be accepted.
            if (!$this->auth->verify('super', (string) ($request->post['password'] ?? ''))) {
                // The session is already signed in, so the login limit does not count these tries: after a few, sign out.
                $_SESSION['config_bad'] = ($_SESSION['config_bad'] ?? 0) + 1;
                if ($_SESSION['config_bad'] >= 5) {
                    $this->auth->logout();
                    $this->flash('error', 'Troppe password sbagliate: per sicurezza la sessione è stata chiusa.');
                    return $this->redirect('/login');
                }
                $errors[$restore ? 'restore' : 'password'] = 'La tua password non è corretta: nulla è stato cambiato.';
            } elseif ($restore) {
                unset($_SESSION['config_bad']);
                $problem = $environment->restore($request->str('copia', 40), $this->user['user']);
                if ($problem === null) {
                    $this->flash('ok', 'Configurazione ripristinata. Anche il file di prima è stato messo tra le copie.');
                    return $this->redirect('/configurazione');
                }
                $errors['restore'] = $problem;
            } else {
                unset($_SESSION['config_bad']);
                [$changes, $errors] = $environment->parse($values, is_array($request->post['svuota'] ?? null) ? $request->post['svuota'] : []);
                if (!$errors) {
                    $problem = $environment->save($changes, $this->user['user']);
                    if ($problem === null) {
                        // Key names only: a value never goes into the session or the log.
                        $this->flash('ok', $changes ? 'Salvato: ' . implode(', ', array_keys($changes)) . '. Il file di prima è tra le copie qui sotto.' : 'Nessuna modifica da salvare.');
                        return $this->redirect('/configurazione');
                    }
                    $errors['password'] = $problem;
                }
            }
        }
        return $this->page('configuration', 'Configurazione', [
            'environment' => $environment, 'fields' => $environment->fields(), 'state' => $environment->state(), 'errors' => $errors, 'draft' => $draft,
            'warnings' => $environment->warnings(['manager' => $this->auth->exists('manager'), 'super' => $this->auth->exists('super')]),
        ], $errors ? 422 : 200);
    }

    // ---------- site access (preview gate) ----------

    private function access(Request $request): Response
    {
        $access = $this->app->access();
        $error = null;
        $draft = null;
        if ($request->method === 'POST') {
            if ($access->env() !== null) {
                $this->flash('error', 'L’accesso è deciso dal file .env (SITE_ACCESS_CODE): da qui non si può cambiare.');
                return $this->redirect('/accesso');
            }
            if ($request->str('azione') === 'genera') {
                // Proposed, not saved: the agency reads it, then decides.
                $draft = ['on' => $request->str('stato') === 'on', 'code' => \App\Support\Access::suggest()];
            } else {
                $on = $request->str('stato') === 'on';
                $draft = ['on' => $on, 'code' => $request->str('codice', 80)];
                $error = $on && $draft['code'] === '' ? 'Per chiudere il sito serve un codice: scrivilo o fattene proporre uno.' : $access->save($on, $draft['code']);
                if ($error === null) {
                    $this->flash('ok', $on ? 'Sito chiuso dal codice. Chi lo aveva già inserito con un codice diverso deve reinserirlo.' : 'Sito aperto a tutti.');
                    return $this->redirect('/accesso');
                }
            }
        }
        return $this->page('access', 'Accesso al sito', ['access' => $access, 'draft' => $draft ?? $access->saved(), 'error' => $error], $error ? 422 : 200);
    }

    // ---------- channel switch (test feature): delete this method with the files listed in ChannelSwitch.php ----------

    private function channelSwitch(Request $request): Response
    {
        $switch = $this->app->channelSwitch();
        $channels = $this->app->channels();
        $units = $this->app->content('rooms');
        if ($request->method === 'POST') {
            if ($request->str('azione') === 'scollega') {
                if ($request->str('capito') !== '1') {
                    $this->flash('error', 'Prima di scollegare, spunta la casella: conferma che hai capito cosa succede.');
                    return $this->redirect('/canali#azione');
                }
                $switch->disconnect($this->user['user']);
                $this->flash('ok', 'Canali scollegati. Le notti lette da Booking.com e Airbnb non bloccano più il sito; i link sono rimasti salvati.');
            } elseif ($request->str('azione') === 'ricollega') {
                $errors = $switch->reconnect($channels, array_column($units, 'id'), $this->user['user']);
                $this->flash($errors ? 'error' : 'ok', $errors
                    ? 'Canali ricollegati, ma la lettura non è riuscita: ' . implode(' ', $errors) . ' Il sito riprova da solo; intanto controlla il calendario.'
                    : 'Canali ricollegati e calendari riletti adesso.');
            }
            return $this->redirect('/canali');
        }
        $rows = [];
        foreach ($units as $unit) {
            $kept = array_values(array_filter($this->app->availability()->periods($unit['id']),
                static fn (array $p): bool => $p['source'] !== 'channel' && empty($p['hold']) && $p['to'] > date('Y-m-d')));
            $rows[] = ['unit' => $unit, 'states' => $channels->all($unit['id']), 'kept' => $kept];
        }
        return $this->page('channels', 'Canali (funzione di prova)', ['switch' => $switch->state(), 'rows' => $rows]);
    }

    // ---------- images and texts ----------

    private function images(Request $request, bool $ownerPage, ?string $id): Response
    {
        $images = $this->app->images();
        $home = $ownerPage ? '/alloggio/foto' : '/immagini';
        $photo = $id === null ? null : $images->photo($id);
        if ($id !== null && $photo === null) {
            return $this->notFound();
        }
        if ($request->method === 'POST') {
            $back = $id === null ? $home : "$home/$id";
            try {
                switch ($request->str('azione', 20)) {
                    case 'carica':
                        $back = $home . '/' . $images->add($_FILES['foto'] ?? null, (array) ($request->post['alt'] ?? []), isset($request->post['galleria']));
                        $done = 'Foto caricata. Qui sotto puoi controllare la descrizione e l’inquadratura, poi scegliere dove farla comparire.';
                        break;
                    case 'sostituisci':
                        $images->replace((string) $id, $_FILES['foto'] ?? null);
                        $done = 'Foto sostituita: è già cambiata in tutti i punti del sito in cui compare.';
                        break;
                    case 'descrivi':
                        // The credit is a matter of rights: the agency writes it.
                        $images->describe((string) $id, (array) ($request->post['alt'] ?? []), $ownerPage ? null : $request->str('credito', 200),
                            (int) $request->str('fx', 3), (int) $request->str('fy', 3));
                        $done = 'Modifiche salvate.';
                        break;
                    case 'ripristina':
                        $images->restore((string) $id);
                        $done = 'Foto originale ripristinata, con la sua descrizione.';
                        break;
                    case 'elimina':
                        $images->delete((string) $id);
                        [$back, $done] = [$home . '#foto', 'Foto eliminata dal sito.'];
                        break;
                    case 'posti':
                        $images->place((array) ($request->post['posto'] ?? []), $ownerPage);
                        [$back, $done] = [$home . '#posti', 'Salvato: le foto scelte sono già sul sito.'];
                        break;
                    case 'galleria':
                        $images->arrange($request->str('mossa', 10), $request->str('foto_id', 40));
                        [$back, $done] = [$home . '#galleria', 'Galleria aggiornata.'];
                        break;
                    case 'icona':
                    case 'icona-originale':
                        if ($ownerPage) {
                            return $this->notFound();
                        }
                        $request->str('azione') === 'icona' ? $images->setIcon($_FILES['icona'] ?? null) : $images->restoreIcon();
                        [$back, $done] = [$home . '#icona', 'Icona aggiornata. I browser la tengono in memoria a lungo: per vederla subito apri il sito in una finestra anonima.'];
                        break;
                    default:
                        return $this->notFound();
                }
                $this->flash('ok', $done);
            } catch (\App\Media\MediaException $refused) {
                $this->flash('error', $refused->getMessage());
            }
            return $this->redirect($back);
        }
        $shared = ['home' => $home, 'ownerPage' => $ownerPage, 'images' => $images, 'limit' => \App\Media\Processor::serverLimit()];
        if ($photo !== null) {
            return $this->page('image', 'Foto', $shared + ['photo' => $photo, 'used' => $images->usedIn($photo['id'])]);
        }
        return $this->page('images', $ownerPage ? 'Foto dell’appartamento' : 'Immagini', $shared);
    }

    private function texts(Request $request): Response
    {
        $texts = new \App\Admin\Texts($this->app);
        $groups = $texts->groups();
        $locale = $request->str('lingua', 5);
        $locale = in_array($locale, $this->app->locales(), true) ? $locale : $this->app->defaultLocale();
        $group = $request->str('pagina', 30);
        $group = isset($groups[$group]) ? $group : (string) array_key_first($groups);
        $here = '/testi?' . http_build_query(['pagina' => $group, 'lingua' => $locale]);
        $errors = [];
        $draft = [];
        if ($request->method === 'POST') {
            $key = $request->str('ripristina', 120);
            if ($key !== '') {
                // Only inside the page being edited: the button cannot be bent into wiping another page.
                if ($key === $group || str_starts_with($key, $group . '.')) {
                    $texts->restore($locale, $key);
                    $this->flash('ok', $key === $group ? 'Testi originali di questa pagina ripristinati.' : 'Testo originale ripristinato.');
                }
                return $this->redirect($here);
            }
            $draft = array_filter((array) ($request->post['t'] ?? []), 'is_string');
            $errors = $texts->save($group, $locale, $draft);
            if (!$errors) {
                $this->flash('ok', 'Testi salvati. Sono già sul sito.');
                return $this->redirect($here);
            }
        }
        $this->app->setLocale($locale); // the preview link and the language names follow the language being edited
        $preview = $groups[$group][1] === null ? null : route($groups[$group][1], [], $locale);
        $this->app->setLocale($this->app->defaultLocale());
        return $this->page('texts', 'Testi del sito', [
            'groups' => $groups, 'group' => $group, 'locale' => $locale, 'families' => $texts->strings($group, $locale),
            'counts' => $texts->changedCounts($locale), 'errors' => $errors, 'draft' => $draft, 'preview' => $preview, 'here' => $here,
        ], $errors ? 422 : 200);
    }

    /** Who receives the requests, how mail is sent, and a test message (agency only). */
    private function email(Request $request): Response
    {
        $outbox = $this->app->outbox();
        $errors = [];
        $old = null;
        if ($request->method === 'POST') {
            if ($request->str('azione') === 'prova') {
                // One test a minute: enough to try a fix, too slow to turn the button into a mail cannon.
                $last = (int) ($this->app->store()->read('mail')['last_test'] ?? 0);
                if (time() - $last < 60) {
                    $this->flash('error', 'Hai appena inviato una prova: aspetta ' . (60 - (time() - $last)) . ' secondi e riprova.');
                    return $this->redirect('/email#prova');
                }
                $this->app->store()->update('mail', static fn (array $m): array => ['last_test' => time()] + $m);
                $error = $outbox->send($this->app->messages()->test($this->user['user']));
                $this->flash($error ? 'error' : 'ok', $error
                    ? 'Il messaggio di prova non è partito. Dove si è fermato: ' . $error
                    : ($outbox->transport() === 'log'
                        ? 'Messaggio di prova salvato in storage/mail (modalità di sviluppo: non è partito davvero).'
                        : 'Messaggio di prova consegnato al server di posta per ' . implode(', ', $outbox->recipients()) . '. Controlla che arrivi, anche nella posta indesiderata.'));
                return $this->redirect('/email#prova');
            }
            $old = array_slice(array_map(static fn ($v): string => trim((string) $v), (array) ($request->post['destinatari'] ?? [])), 0, \App\Mail\Outbox::MAX_RECIPIENTS);
            $list = [];
            foreach ($old as $i => $address) {
                if ($address === '') {
                    continue;
                }
                if (!filter_var($address, FILTER_VALIDATE_EMAIL) || strlen($address) > 190) {
                    $errors[$i] = 'Scrivi un indirizzo e-mail valido, per esempio nome@esempio.it.';
                } elseif (!in_array(strtolower($address), $list, true)) {
                    $list[] = strtolower($address);
                }
            }
            if (!$errors) {
                $outbox->saveRecipients($list);
                $this->flash('ok', $list ? 'Destinatari salvati.' : 'Elenco svuotato: vale l’indirizzo di riserva del file .env, se c’è.');
                return $this->redirect('/email');
            }
        }
        return $this->page('email', 'E-mail', [
            'saved' => $old ?? $outbox->savedRecipients(), 'active' => $outbox->recipients(), 'errors' => $errors,
            'summary' => $outbox->summary(), 'warnings' => $outbox->warnings(), 'lastError' => $outbox->lastError(),
        ], $errors ? 422 : 200);
    }

    // ---------- helpers ----------

    /** The inbox without unfinished payments and without test bookings once payments are live. */
    private function counted(): array
    {
        $payments = $this->app->payments();
        return array_values(array_filter($this->inbox->all(), static fn (array $row): bool => $payments->counts($row)));
    }

    /** @return list<array{label: string, url: string}> */
    private function missing(): array
    {
        $unit = $this->app->content('rooms')[0];
        $missing = Schema::missing($this->app->content('settings'), $unit);
        foreach ($this->app->channels()->all($unit['id']) as $key => $state) {
            if ($state['url'] === null) {
                $missing[] = ['label' => 'Calendario: link iCal di ' . \App\Booking\ExternalCalendars::name($key), 'url' => '/admin/calendario#canale-' . $key];
            }
        }
        if (!$this->app->outbox()->recipients()) {
            // Only the agency can open the e-mail page; the owner is told who to ask.
            $missing[] = $this->user['role'] === 'super'
                ? ['label' => 'E-mail: chi riceve le richieste', 'url' => '/admin/email']
                : ['label' => 'E-mail: chi riceve le richieste (lo imposta l’agenzia)', 'url' => '/admin#da-completare'];
        }
        return $missing;
    }

    private function page(string $template, string $title, array $data = [], int $status = 200, bool $chrome = true): Response
    {
        $view = $this->app->view();
        $flash = $_SESSION['flash'] ?? null;
        unset($_SESSION['flash']);
        $shared = ['app' => $this->app, 'user' => $this->user, 'title' => $title, 'base' => $this->app->basePath . '/admin'];
        $theme = $_COOKIE['ara_theme'] ?? '';
        return new Response($view->render('admin/layout', $shared + [
            'content' => $view->render("admin/$template", $data + $shared),
            'chrome' => $chrome && $this->user !== null, 'flash' => $flash,
            'theme' => in_array($theme, ['light', 'dark'], true) ? $theme : '',
            'newCount' => $chrome && $this->user ? (new Dashboard($this->counted()))->newCount() : 0,
            'missingCount' => $chrome && $this->user ? count($this->missing()) : 0,
            'vapid' => $chrome && $this->user ? $this->app->notifications()->publicKey() : '',
            'notices' => $chrome && $this->user ? $this->notices($template) : [],
        ]), $status, ['Cache-Control' => 'no-store', 'X-Robots-Tag' => 'noindex, nofollow',
            // Public pages may be shown inside the texts editor (same site only); admin pages inside nothing at all.
            'X-Frame-Options' => 'DENY', 'Content-Security-Policy' => "default-src 'self'; img-src 'self' data:; object-src 'none'; base-uri 'self'; form-action 'self'; frame-ancestors 'none'"]);
    }

    /**
     * Things both accounts must not forget while they last, shown above the page.
     * @return list<array{text: string, url: ?string, link: ?string}>
     */
    private function notices(string $template): array
    {
        $super = $this->user['role'] === 'super';
        $notices = [];
        // channel switch (test feature)
        if (!$this->app->channelSwitch()->connected()) {
            $notices[] = ['text' => 'Canali scollegati: le prenotazioni di Booking.com e Airbnb non bloccano le notti sul sito. Rischio di doppie prenotazioni.',
                'url' => $super ? '/canali' : null, 'link' => $super ? 'Ricollega' : null];
        }
        if ($template === 'dashboard' && $this->app->access()->closed()) {
            $notices[] = ['text' => 'Il sito è in anteprima: i visitatori vedono solo la pagina con il codice di accesso. Tu, da qui, lo vedi normalmente.',
                'url' => $super ? '/accesso' : null, 'link' => $super ? 'Accesso al sito' : null];
        }
        return $notices;
    }

    private function message(string $title, string $text, int $status): Response
    {
        $this->user ??= $this->auth->current();
        return $this->page('message', $title, ['text' => $text], $status, false);
    }

    private function notFound(): Response
    {
        return $this->message('Pagina non trovata', 'Questa pagina non esiste.', 404);
    }

    private function redirect(string $path): Response
    {
        return new Response('', 303, ['Location' => $this->app->basePath . '/admin' . $path, 'Cache-Control' => 'no-store']);
    }

    private function flash(string $type, string $text): void
    {
        $_SESSION['flash'] = [$type, $text];
    }
}
