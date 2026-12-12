<?php
declare(strict_types=1);

namespace App\Http;

final class Response
{
    /** @param array<string, string> $headers */
    public function __construct(
        private readonly string $body = '',
        private readonly int $status = 200,
        private array $headers = [],
    ) {
    }

    public static function redirect(string $url, int $status = 303): self
    {
        return new self('', $status, ['Location' => $url]);
    }

    public function send(): void
    {
        http_response_code($this->status);
        $this->headers += [
            'Content-Type' => 'text/html; charset=utf-8',
            // Strict by default: nothing from other hosts, no inline scripts or styles. Only the site itself may
            // show a page in a frame: the admin does, to preview a text while it is being edited.
            'Content-Security-Policy' => "default-src 'self'; img-src 'self' data:; object-src 'none'; base-uri 'self'; form-action 'self'; frame-ancestors 'self'",
            'X-Content-Type-Options' => 'nosniff',
            'X-Frame-Options' => 'SAMEORIGIN',
            'Referrer-Policy' => 'strict-origin-when-cross-origin',
            'Permissions-Policy' => 'geolocation=(), camera=(), microphone=()',
            // Pages carry CSRF tokens: shared-hosting caches must not store them.
            'Cache-Control' => 'no-cache, private',
            'X-LiteSpeed-Cache-Control' => 'no-cache',
        ];
        foreach ($this->headers as $name => $value) {
            header("$name: $value");
        }
        echo $this->body;
    }
}
