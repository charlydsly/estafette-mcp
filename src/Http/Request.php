<?php

declare(strict_types=1);

namespace Estafette\Http;

/**
 * The parts of an HTTP request Estafette needs, built from PHP's globals
 * (Apache, nginx + PHP-FPM, the built-in server) or by hand in tests.
 */
final class Request
{
    /** @var array<string, string> lower-case header names */
    public readonly array $headers;

    /**
     * @param array<string, string> $headers
     * @param array<string, mixed> $query
     * @param array<string, mixed> $form
     */
    public function __construct(
        public readonly string $method,
        public readonly string $path,
        array $headers = [],
        public readonly array $query = [],
        public readonly array $form = [],
        public readonly string $body = '',
        public readonly string $clientIp = '0.0.0.0',
    ) {
        $normalized = [];
        foreach ($headers as $name => $value) {
            $normalized[strtolower($name)] = $value;
        }
        $this->headers = $normalized;
    }

    /**
     * @param array<string, mixed> $server $_SERVER
     * @param array<string, mixed> $query $_GET
     * @param array<string, mixed> $form $_POST
     * @param string $basePath path prefix of the installation (from public_url), removed from the path
     */
    public static function fromGlobals(array $server, array $query, array $form, string $body, string $basePath = ''): self
    {
        $headers = [];
        foreach ($server as $key => $value) {
            if (!is_string($value)) {
                continue;
            }
            if (str_starts_with($key, 'HTTP_')) {
                $headers[str_replace('_', '-', strtolower(substr($key, 5)))] = $value;
            } elseif (in_array($key, ['CONTENT_TYPE', 'CONTENT_LENGTH'], true)) {
                $headers[str_replace('_', '-', strtolower($key))] = $value;
            }
        }
        // Apache drops Authorization unless told otherwise; .htaccess passes it back here.
        foreach (['REDIRECT_HTTP_AUTHORIZATION', 'HTTP_AUTHORIZATION'] as $key) {
            if (!isset($headers['authorization']) && is_string($server[$key] ?? null) && $server[$key] !== '') {
                $headers['authorization'] = $server[$key];
            }
        }
        if (!isset($headers['authorization']) && function_exists('apache_request_headers')) {
            foreach (apache_request_headers() as $name => $value) {
                if (strtolower((string) $name) === 'authorization') {
                    $headers['authorization'] = (string) $value;
                }
            }
        }

        $path = (string) parse_url((string) ($server['REQUEST_URI'] ?? '/'), PHP_URL_PATH);
        $basePath = rtrim($basePath, '/');
        if ($basePath !== '' && str_starts_with($path, $basePath)) {
            $path = substr($path, strlen($basePath));
        }
        $path = '/' . ltrim(rawurldecode($path), '/');

        return new self(
            strtoupper((string) ($server['REQUEST_METHOD'] ?? 'GET')),
            $path,
            $headers,
            $query,
            $form,
            $body,
            (string) ($server['REMOTE_ADDR'] ?? '0.0.0.0'),
        );
    }

    public function header(string $name): ?string
    {
        return $this->headers[strtolower($name)] ?? null;
    }

    public function input(string $name): ?string
    {
        $value = $this->method === 'POST' ? ($this->form[$name] ?? null) : ($this->query[$name] ?? null);

        return is_string($value) ? $value : null;
    }

    public function bearerToken(): ?string
    {
        $header = $this->header('authorization');
        if ($header === null || !preg_match('/^Bearer\s+([A-Za-z0-9\-._~+\/]+=*)\s*$/i', $header, $m)) {
            return null;
        }

        return $m[1];
    }
}
