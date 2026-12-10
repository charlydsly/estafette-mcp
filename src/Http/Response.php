<?php

declare(strict_types=1);

namespace Estafette\Http;

final class Response
{
    /** @param array<string, string> $headers */
    public function __construct(
        public readonly int $status = 200,
        public readonly array $headers = [],
        public readonly string $body = '',
    ) {
    }

    /** @param array<mixed>|\stdClass $data */
    public static function json(array|\stdClass $data, int $status = 200, array $headers = []): self
    {
        return new self($status, ['Content-Type' => 'application/json', 'Cache-Control' => 'no-store'] + $headers, (string) json_encode(
            $data,
            JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR,
        ));
    }

    /**
     * @param string|null $scriptNonce allows the page's own inline script, and nothing else
     * @param bool $remoteImages allows https images (a signature preview shows the sender's logo)
     */
    public static function html(string $html, int $status = 200, ?string $scriptNonce = null, bool $remoteImages = false): self
    {
        $script = $scriptNonce !== null ? " script-src 'nonce-" . $scriptNonce . "'; connect-src 'self';" : '';
        $images = $remoteImages ? " img-src 'self' data: https:;" : " img-src 'self' data:;";

        return new self($status, [
            'Content-Type' => 'text/html; charset=utf-8',
            'Cache-Control' => 'no-store',
            // Only the page's own script, if any; the page cannot be framed (clickjacking).
            'Content-Security-Policy' => "default-src 'none'; style-src 'unsafe-inline';" . $script . $images . " frame-ancestors 'none'; base-uri 'none'",
            'X-Frame-Options' => 'DENY',
            'Referrer-Policy' => 'no-referrer',
            'X-Content-Type-Options' => 'nosniff',
        ], $html);
    }

    public static function redirect(string $url): self
    {
        return new self(302, ['Location' => $url, 'Cache-Control' => 'no-store', 'Referrer-Policy' => 'no-referrer'], '');
    }

    public static function empty(int $status, array $headers = []): self
    {
        return new self($status, $headers, '');
    }

    public function withHeader(string $name, string $value): self
    {
        return new self($this->status, [$name => $value] + $this->headers, $this->body);
    }

    public function send(): void
    {
        http_response_code($this->status);
        foreach ($this->headers as $name => $value) {
            header($name . ': ' . $value);
        }
        echo $this->body;
    }
}
