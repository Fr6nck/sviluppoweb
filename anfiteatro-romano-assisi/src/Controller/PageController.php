<?php
declare(strict_types=1);

namespace App\Controller;

use App\App;
use App\Http\Response;

class PageController
{
    public function __construct(protected readonly App $app)
    {
    }

    public function show(string $page, array $data = [], int $status = 200): Response
    {
        return new Response($this->app->view()->page($page, $data + [
            'page' => $page,
            'app' => $this->app,
            'unit' => $this->app->content('rooms')[0],
            'title' => t("meta.$page.title"),
            'description' => t("meta.$page.description"),
        ]), $status);
    }

    public function notFound(): Response
    {
        return $this->show('404', ['page' => null, 'title' => t('meta.404.title'), 'description' => ''], 404);
    }

    /** Friendly page for an expired form token. 403, not 419: some servers turn 419 into 500. */
    protected function expired(): Response
    {
        return $this->show('404', ['page' => null, 'title' => t('errors.expired_title'), 'description' => '', 'expired' => true], 403);
    }
}
