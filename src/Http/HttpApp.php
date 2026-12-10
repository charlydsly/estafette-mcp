<?php

declare(strict_types=1);

namespace Estafette\Http;

use Estafette\OAuth\AuthorizationServer;

/**
 * Routes the web requests: the MCP endpoint (protected by OAuth), the
 * discovery documents, the OAuth endpoints and the settings page.
 */
final class HttpApp
{
    public function __construct(
        private readonly AuthorizationServer $oauth,
        private readonly McpEndpoint $mcp,
        private readonly ?\Closure $logger = null,
        /** @var (\Closure(Request): Response)|null the settings page */
        private readonly ?\Closure $settings = null,
    ) {
    }

    public function handle(Request $request): Response
    {
        try {
            $response = $this->route($request);
        } catch (\Throwable $e) {
            if ($this->logger !== null) {
                ($this->logger)('HTTP error on ' . $request->path . ': ' . $e->getMessage());
            }
            $response = Response::json(['error' => 'server_error', 'error_description' => 'Internal error'], 500);
        }

        return $response->withHeader('X-Content-Type-Options', 'nosniff');
    }

    private function route(Request $request): Response
    {
        $path = rtrim($request->path, '/');
        if ($path === '') {
            $path = '/';
        }

        // Discovery documents can be read from any origin.
        $discovery = match (true) {
            $path === '/.well-known/oauth-protected-resource',
            $path === '/.well-known/oauth-protected-resource/mcp',
            str_starts_with($path, '/.well-known/oauth-protected-resource/') => $this->oauth->protectedResourceMetadata(),
            $path === '/.well-known/oauth-authorization-server',
            $path === '/.well-known/openid-configuration',
            str_starts_with($path, '/.well-known/oauth-authorization-server/'),
            str_starts_with($path, '/.well-known/openid-configuration/') => $this->oauth->authorizationServerMetadata(),
            default => null,
        };
        if ($discovery !== null) {
            if ($request->method === 'OPTIONS') {
                return Response::empty(204, self::cors());
            }

            return Response::json($discovery, 200, ['Cache-Control' => 'public, max-age=3600'] + self::cors());
        }

        return match ($path) {
            '/mcp' => $this->mcpRequest($request),
            '/authorize' => $this->oauth->authorize($request),
            '/token' => $this->oauth->token($request),
            '/register' => $this->oauth->register($request),
            '/revoke' => $this->oauth->revoke($request),
            '/settings' => $this->settings !== null ? ($this->settings)($request) : Response::json(['error' => 'not_found'], 404),
            '/' => Response::json(['name' => 'Estafette', 'mcp_endpoint' => $this->oauth->resource()]),
            default => Response::json(['error' => 'not_found'], 404),
        };
    }

    private function mcpRequest(Request $request): Response
    {
        // DNS rebinding protection: a browser page from another site cannot talk to the endpoint.
        $origin = $request->header('origin');
        if ($origin !== null && AuthorizationServer::canonical($origin) !== self::origin($this->oauth->issuer())) {
            return Response::json(['jsonrpc' => '2.0', 'error' => ['code' => -32600, 'message' => 'Origin not allowed']], 403);
        }
        $token = null;
        if ($request->method === 'POST') {
            $token = $this->oauth->authenticate($request);
            if ($token === null) {
                return $this->oauth->challenge($request);
            }
        }

        return $this->mcp->handle($request, isset($token['client_id']) ? (string) $token['client_id'] : null);
    }

    private static function origin(string $url): string
    {
        $parts = parse_url($url);

        return strtolower(($parts['scheme'] ?? 'https') . '://' . ($parts['host'] ?? '')) . (isset($parts['port']) ? ':' . $parts['port'] : '');
    }

    /** @return array<string, string> */
    private static function cors(): array
    {
        return ['Access-Control-Allow-Origin' => '*', 'Access-Control-Allow-Methods' => 'GET, OPTIONS', 'Access-Control-Allow-Headers' => 'MCP-Protocol-Version'];
    }
}
