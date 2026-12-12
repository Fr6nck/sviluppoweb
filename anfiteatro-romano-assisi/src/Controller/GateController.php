<?php
declare(strict_types=1);

namespace App\Controller;

use App\App;
use App\Http\Request;
use App\Http\Response;
use App\Support\Csrf;

/** The page shown instead of the site while it is in preview: it asks for the access code and shows nothing else. */
final class GateController
{
    public function __construct(private readonly App $app)
    {
    }

    public function handle(Request $request): Response
    {
        $app = $this->app;
        $first = explode('/', trim($request->path, '/'))[0];
        $app->setLocale(in_array($first, $app->locales(), true) ? $first : $app->defaultLocale());
        $error = null;
        // Only the gate's own form is read here: a contact or booking form sent while the site is closed is not processed.
        if ($request->method === 'POST' && isset($request->post['access_code'])) {
            if (!Csrf::check($request->post['_token'] ?? null)) {
                $error = t('gate.expired');
            } else {
                $result = $app->access()->attempt((string) $request->str('access_code', 80), $_SERVER['REMOTE_ADDR'] ?? '');
                if ($result === 'ok') {
                    // Back to the page that was asked for, now open.
                    return new Response('', 303, ['Location' => $app->basePath . ($request->path === '/' ? '/' : $request->path)
                        . ($request->query ? '?' . http_build_query($request->query) : ''), 'Cache-Control' => 'no-store']);
                }
                $error = t($result === 'locked' ? 'gate.locked' : 'gate.wrong');
            }
        }
        $body = $app->view()->render('gate', ['app' => $app, 'error' => $error, 'action' => $app->basePath . $request->path
            . ($request->query ? '?' . http_build_query($request->query) : '')]);
        // 200 (or 422 after a wrong code), never 401/403: some hosts replace those pages with their own.
        return new Response($body, $error ? 422 : 200, ['Cache-Control' => 'no-store', 'X-Robots-Tag' => 'noindex, nofollow']);
    }
}
