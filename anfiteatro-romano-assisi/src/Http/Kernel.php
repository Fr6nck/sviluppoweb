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
        if ($path === '/sitemap.xml') {
            return $this->sitemap();
        }
        // The admin has no language prefix: it always speaks the owner's language.
        if ($path === '/admin' || str_starts_with($path, '/admin/')) {
            $app->setLocale($app->defaultLocale());
            return (new \App\Controller\AdminController($app))->handle($request);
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
