<?php
declare(strict_types=1);

namespace App\Http;

use App\App;
use App\Controller\BookingController;
use App\Controller\ContactController;
use App\Controller\PageController;

final class Kernel
{
    public function __construct(private readonly App $app)
    {
    }

    public function handle(Request $request): Response
    {
        $app = $this->app;
        $app->basePath = $request->basePath;
        $path = $request->path;

        // Machine routes first, without language.
        if ($path === '/robots.txt') {
            return $this->robots();
        }
        if ($path === '/sitemap.xml' && !$app->access()->closed()) {
            return $this->sitemap();
        }
        if (preg_match('#^/ical/([a-z0-9-]+)/([a-f0-9]{32})\.ics$#', $path, $m)) {
            return $this->icalExport($m[1], $m[2]);
        }
        if ($path === '/pagamenti/sumup') {
            return $this->paymentNotice($request);
        }
        if (preg_match('#^/soggiorno/(ARA-\d{6}-[A-Z0-9]{4})/([a-f0-9]{32})\.ics$#', $path, $m)) {
            return $this->stayCalendar($m[1], $m[2]);
        }
        if (str_starts_with($path, '/preflight/')) {
            return $this->preflight(substr($path, 11));
        }
        // The admin has no language prefix: it always speaks the owner's language.
        if ($path === '/admin' || str_starts_with($path, '/admin/')) {
            $app->setLocale($app->defaultLocale());
            return (new \App\Controller\AdminController($app))->handle($request);
        }
        // Site in preview: everything public asks for the code first. Whoever is signed in to the admin walks through,
        // so the agency and the owner can see the site they are working on.
        $access = $app->access();
        if ($access->closed() && !$access->unlocked() && (new \App\Admin\Auth($app->store()))->current() === null) {
            return (new \App\Controller\GateController($app))->handle($request);
        }
        if ($path === '/') {
            return Response::redirect($app->basePath . '/' . $app->defaultLocale() . '/', 302);
        }

        $parts = explode('/', trim($path, '/'));
        $locale = array_shift($parts);
        if (!in_array($locale, $app->locales(), true)) {
            return (new PageController($app))->notFound();
        }
        $app->setLocale($locale);
        $page = $app->routes()->match($locale, implode('/', $parts));

        return match ($page) {
            null => (new PageController($app))->notFound(),
            'contact' => (new ContactController($app))->handle($request),
            'book' => (new BookingController($app))->handle($request),
            default => (new PageController($app))->show($page),
        };
    }

    /**
     * Calendar the channels import: confirmed direct bookings and manual blocks, dates only.
     * Nights read from the channels are never published back, and neither are nights only held by
     * a payment page that is still open.
     */
    private function icalExport(string $unitId, string $token): Response
    {
        $known = in_array($unitId, array_column($this->app->content('rooms'), 'id'), true);
        if (!$known || !hash_equals($this->app->icalToken(), $token)) {
            return new Response('Not found', 404, ['Content-Type' => 'text/plain; charset=utf-8']);
        }
        $events = [];
        foreach ($this->app->availability()->periods($unitId) as $period) {
            if ($period['source'] !== 'channel' && empty($period['hold'])) {
                $events[] = ['id' => $period['source'] . '-' . $period['id'], 'from' => $period['from'], 'to' => $period['to']];
            }
        }
        $host = parse_url($this->app->baseUrl(), PHP_URL_HOST) ?: 'localhost';
        return new Response(\App\Booking\Ical::build($events, $host, 'Non disponibile'), 200, [
            'Content-Type' => 'text/calendar; charset=utf-8', 'Cache-Control' => 'no-store', 'X-Robots-Tag' => 'noindex',
        ]);
    }

    /**
     * The provider's notice that a payment changed. It is not signed, so it is believed only as a
     * hint about which payment to look at: the state is then asked to the provider itself.
     */
    private function paymentNotice(Request $request): Response
    {
        $done = new Response('', 204, ['Cache-Control' => 'no-store']);
        if ($request->method !== 'POST') {
            return new Response('Not found', 404, ['Content-Type' => 'text/plain; charset=utf-8']);
        }
        $body = json_decode((string) file_get_contents('php://input', false, null, 0, 4096), true);
        $id = is_array($body) && is_string($body['id'] ?? null) ? $body['id'] : (string) ($request->post['id'] ?? '');
        if (!preg_match('/^[A-Za-z0-9-]{8,80}$/', $id)) {
            return $done;
        }
        $row = $this->app->payments()->findByPage($id);
        if ($row !== null) {
            $this->app->payments()->settle($row);
        }
        return $done; // the same answer whether the id exists or not
    }

    /** "Add to calendar" for the guest: only while the booking is confirmed, only with the right code. */
    private function stayCalendar(string $ref, string $code): Response
    {
        $calendar = new \App\Booking\StayCalendar($this->app);
        $row = null;
        foreach ($this->app->inbox()->all() as $candidate) {
            if (($candidate['ref'] ?? '') === $ref && ($candidate['status'] === 'confirmed'
                || (($candidate['payment']['status'] ?? '') === 'paid' && !in_array($candidate['status'], ['refused', 'archived'], true)))) {
                $row = $candidate;
            }
        }
        if ($row === null || !hash_equals($calendar->code($ref), $code)) {
            return new Response('Not found', 404, ['Content-Type' => 'text/plain; charset=utf-8']);
        }
        $locale = in_array($row['lang'], $this->app->locales(), true) ? $row['lang'] : $this->app->defaultLocale();
        $t = new \App\I18n\Translator($this->app->strings($locale), $this->app->strings($this->app->defaultLocale()));
        return new Response($calendar->ics($row, $t), 200, [
            'Content-Type' => 'text/calendar; charset=utf-8', 'Content-Disposition' => 'attachment; filename="soggiorno-' . $ref . '.ics"',
            'Cache-Control' => 'no-store', 'X-Robots-Tag' => 'noindex',
        ]);
    }

    /**
     * Go-live checks for whoever has the code from .env — for hosts without a command line.
     * Without a long enough PREFLIGHT_TOKEN the address does not exist.
     */
    private function preflight(string $given): Response
    {
        $token = \App\Support\Env::get('PREFLIGHT_TOKEN');
        if (strlen($token) < \App\Support\Preflight::MIN_TOKEN || !hash_equals($token, $given)) {
            return (new PageController($this->app))->notFound();
        }
        $preflight = new \App\Support\Preflight($this->app);
        return new Response($preflight->text($preflight->run()), 200, [
            'Content-Type' => 'text/plain; charset=utf-8', 'Cache-Control' => 'no-store', 'X-Robots-Tag' => 'noindex, nofollow',
        ]);
    }

    private function robots(): Response
    {
        $body = $this->app->noindex()
            ? "User-agent: *\nDisallow: /\n"
            : "User-agent: *\nAllow: /\nSitemap: " . $this->app->baseUrl() . "/sitemap.xml\n";
        return new Response($body, 200, ['Content-Type' => 'text/plain; charset=utf-8']);
    }

    private function sitemap(): Response
    {
        $xml = '<?xml version="1.0" encoding="UTF-8"?>' . "\n" . '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">' . "\n";
        foreach ($this->app->routes()->pages() as $page) {
            foreach ($this->app->locales() as $locale) {
                $xml .= '  <url><loc>' . e($this->app->baseUrl() . route($page, [], $locale)) . "</loc></url>\n";
            }
        }
        return new Response($xml . "</urlset>\n", 200, ['Content-Type' => 'application/xml; charset=utf-8']);
    }
}
