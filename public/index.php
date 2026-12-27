<?php

/**
 * Estafette: web entry point (MCP endpoint and OAuth).
 * Point the (sub)domain's document root at this public/ folder.
 */

declare(strict_types=1);

use Estafette\Application;
use Estafette\Config;
use Estafette\Http\Request;
use Estafette\Http\Response;
use Estafette\Setup\Installer;

require dirname(__DIR__) . '/vendor/autoload.php';

ini_set('display_errors', '0');
$log = static function (string $message): void {
    error_log('[estafette] ' . $message);
};

try {
    // Bound the read itself, including when a proxy omits Content-Length.
    $body = file_get_contents('php://input', false, null, 0, Request::MAX_BODY_BYTES + 1);
    if ($body === false || strlen($body) > Request::MAX_BODY_BYTES) {
        $path = (string) parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH);
        $response = $body !== false && str_ends_with(rtrim($path, '/'), '/mcp')
            ? \Estafette\Http\McpEndpoint::tooLarge()
            : Response::json(['error' => 'invalid_request', 'error_description' => 'Unreadable or oversized request.'], $body === false ? 400 : 413);
        $response->send();
        exit;
    }
    $configPath = Config::defaultPath();
    if (!is_file($configPath)) {
        // Not configured yet: serve the web installation page.
        $env = getenv('ESTAFETTE_STORAGE');
        $storage = is_string($env) && $env !== '' ? $env : dirname(__DIR__) . '/storage';
        $https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
            || strtolower((string) ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '')) === 'https';
        $host = preg_replace('/[^a-z0-9.:\[\]-]/i', '', (string) ($_SERVER['HTTP_HOST'] ?? 'localhost'));
        $uri = (string) parse_url((string) ($_SERVER['REQUEST_URI'] ?? '/'), PHP_URL_PATH);
        $base = (string) preg_replace('#/[^/]*$#', '', rtrim($uri, '/'));
        $request = Request::fromGlobals($_SERVER, $_GET, $_POST, $body, $base, $_FILES);
        (new Installer($configPath, $storage))->handle($request, ($https ? 'https' : 'http') . '://' . $host . $base)->send();
        exit;
    }
    $app = new Application(Config::load($configPath));
    $base = (string) parse_url($app->publicUrl(), PHP_URL_PATH);
    $request = Request::fromGlobals($_SERVER, $_GET, $_POST, $body, $base, $_FILES);
    $app->httpApp($log)->handle($request)->send();
} catch (\Throwable $e) {
    $log('Request failed: ' . $e::class);
    (Response::json(['error' => 'server_error', 'error_description' => 'Estafette is not configured correctly. Run "php bin/estafette check" on the server.'], 500))->send();
}
