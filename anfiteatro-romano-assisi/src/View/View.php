<?php
declare(strict_types=1);

namespace App\View;

/** Plain PHP templates: a page rendered inside the layout, partials included by name. */
final class View
{
    public function __construct(private readonly string $dir)
    {
    }

    public function page(string $template, array $data = []): string
    {
        $data['content'] = $this->render('pages/' . $template, $data);
        return $this->render('layout', $data);
    }

    public function partial(string $name, array $data = []): string
    {
        return $this->render('partials/' . $name, $data);
    }

    public function render(string $template, array $data = []): string
    {
        $view = $this;
        extract($data, EXTR_SKIP);
        ob_start();
        try {
            require "$this->dir/$template.php";
            return (string) ob_get_contents();
        } finally {
            ob_end_clean();
        }
    }
}
