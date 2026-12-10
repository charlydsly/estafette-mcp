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

require dirname(__DIR__) . '/vendor/autoload.php';

ini_set('display_errors', '0');
$log = static function (string $message): void {
    error_log('[estafette] ' . $message);
};

try {
    $app = new Application(Config::load());
    $base = (string) parse_url($app->publicUrl(), PHP_URL_PATH);
    $request = Request::fromGlobals($_SERVER, $_GET, $_POST, (string) file_get_contents('php://input'), $base);
    $app->httpApp($log)->handle($request)->send();
} catch (\Throwable $e) {
    $log($e->getMessage());
    (Response::json(['error' => 'server_error', 'error_description' => 'Estafette is not configured correctly. Run "php bin/estafette check" on the server.'], 500))->send();
}
