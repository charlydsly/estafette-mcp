<?php

declare(strict_types=1);

namespace Estafette\Http;

use Estafette\Mcp\JsonRpcError;
use Estafette\Mcp\Server;

/**
 * MCP over Streamable HTTP: one JSON-RPC message per POST, answered with a
 * single JSON object. Stateless: no session ids, no GET stream.
 *
 * Follows the 2026-07-28 revision (mirrored headers checked against the
 * body) and still answers clients of 2025-03-26 to 2025-11-25.
 */
final class McpEndpoint
{
    /** @param \Closure(?string, ?string): Server $server built only once the request is accepted, for the connected agent */
    public function __construct(private readonly \Closure $server)
    {
    }

    public function handle(Request $request, ?string $principal = null, ?string $family = null): Response
    {
        if ($request->method !== 'POST') {
            return Response::empty(405, ['Allow' => 'POST']);
        }
        if (strlen($request->body) > Request::MAX_BODY_BYTES) {
            return self::tooLarge();
        }
        try {
            $message = json_decode($request->body, true, 64, JSON_THROW_ON_ERROR);
        } catch (\JsonException) {
            return self::error(400, null, JsonRpcError::PARSE_ERROR, 'Parse error');
        }
        if (!is_array($message) || array_is_list($message)) {
            return self::error(400, null, JsonRpcError::INVALID_REQUEST, 'The body must be a single JSON-RPC request or notification');
        }
        $id = $message['id'] ?? null;
        $method = is_string($message['method'] ?? null) ? $message['method'] : null;
        $params = is_array($message['params'] ?? null) ? $message['params'] : [];
        $bodyVersion = $params['_meta'][Server::META_PROTOCOL_VERSION] ?? null;
        $headerVersion = $request->header('mcp-protocol-version');
        $modern = is_string($bodyVersion) || ($headerVersion !== null && in_array($headerVersion, Server::MODERN_VERSIONS, true));

        if ($modern && $method !== null) {
            $mismatch = $this->headerMismatch($request, $method, $params, is_string($bodyVersion) ? $bodyVersion : null);
            if ($mismatch !== null) {
                return self::error(400, $id, JsonRpcError::HEADER_MISMATCH, $mismatch);
            }
        }

        $response = ($this->server)($principal, $family)->handle($message, $headerVersion);
        if ($response === null) {
            return Response::empty(202);
        }
        $status = 200;
        $code = $response['error']['code'] ?? null;
        if ($code === JsonRpcError::UNSUPPORTED_PROTOCOL_VERSION || $code === JsonRpcError::INVALID_REQUEST || $code === JsonRpcError::PARSE_ERROR) {
            $status = 400;
        } elseif ($modern && $code === JsonRpcError::METHOD_NOT_FOUND) {
            $status = 404;
        }

        return Response::json($response, $status);
    }

    /** @param array<string, mixed> $params */
    private function headerMismatch(Request $request, string $method, array $params, ?string $bodyVersion): ?string
    {
        $headerVersion = $request->header('mcp-protocol-version');
        if ($headerVersion === null) {
            return 'Missing MCP-Protocol-Version header';
        }
        if ($bodyVersion !== null && $headerVersion !== $bodyVersion) {
            return sprintf("Header mismatch: MCP-Protocol-Version '%s' does not match body value '%s'", $headerVersion, $bodyVersion);
        }
        $headerMethod = $request->header('mcp-method');
        if ($headerMethod === null) {
            return 'Missing Mcp-Method header';
        }
        if ($headerMethod !== $method) {
            return sprintf("Header mismatch: Mcp-Method '%s' does not match body value '%s'", $headerMethod, $method);
        }
        if (in_array($method, ['tools/call', 'resources/read', 'prompts/get', 'events/poll', 'events/stream', 'events/subscribe', 'events/unsubscribe'], true)) {
            $bodyName = $params['name'] ?? $params['uri'] ?? null;
            $headerName = $request->header('mcp-name');
            if ($headerName === null) {
                return 'Missing Mcp-Name header';
            }
            if (preg_match('/^=\?base64\?(.*)\?=$/', $headerName, $m)) {
                $decoded = base64_decode($m[1], true);
                if ($decoded === false) {
                    return 'Malformed Mcp-Name header';
                }
                $headerName = $decoded;
            }
            if (!is_string($bodyName) || $headerName !== $bodyName) {
                return 'Header mismatch: Mcp-Name does not match the body';
            }
        }

        return null;
    }

    public static function tooLarge(): Response
    {
        return self::error(413, null, JsonRpcError::INVALID_REQUEST, 'Request too large');
    }

    private static function error(int $status, mixed $id, int $code, string $message): Response
    {
        $error = ['jsonrpc' => '2.0', 'error' => ['code' => $code, 'message' => $message]];
        if ($id !== null) {
            $error = ['jsonrpc' => '2.0', 'id' => $id, 'error' => $error['error']];
        }

        return Response::json($error, $status);
    }
}
