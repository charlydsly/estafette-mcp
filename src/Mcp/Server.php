<?php

declare(strict_types=1);

namespace Estafette\Mcp;

/**
 * Transport-independent MCP server (JSON-RPC 2.0).
 *
 * Speaks both generations of the protocol:
 * - 2026-07-28 (stateless): no handshake, the version travels in each
 *   request's _meta, `server/discover` describes the server;
 * - 2025-03-26 to 2025-11-25: `initialize` handshake, then requests.
 */
final class Server
{
    public const MODERN_VERSIONS = ['2026-07-28'];
    public const LEGACY_VERSIONS = ['2025-11-25', '2025-06-18', '2025-03-26'];
    public const META_PROTOCOL_VERSION = 'io.modelcontextprotocol/protocolVersion';
    /** Tool result key for extra content blocks (images, files): sent after the text, never in structuredContent. */
    public const EXTRA_CONTENT = '_content';

    private const META_VERSION = 'io.modelcontextprotocol/protocolVersion';
    private const META_SERVER_INFO = 'io.modelcontextprotocol/serverInfo';

    /** @var array<string, Tool> */
    private array $tools = [];
    /** Version agreed by a legacy `initialize` handshake (stdio keeps one per process). */
    private ?string $negotiated = null;

    /** @param iterable<Tool> $tools */
    public function __construct(
        private readonly string $name,
        private readonly string $version,
        private readonly string $instructions,
        iterable $tools = [],
        private readonly ?\Closure $logger = null,
        private readonly ?\Closure $events = null,
        private readonly ?string $principal = null,
    ) {
        foreach ($tools as $tool) {
            $this->tools[$tool->name()] = $tool;
        }
        ksort($this->tools);
    }

    /**
     * Handles one decoded JSON-RPC message (or a batch). Returns the response
     * to send back, or null for notifications.
     *
     * @param mixed $message
     * @return array<mixed>|null
     */
    public function handle(mixed $message, ?string $transportVersion = null): ?array
    {
        // Over HTTP each request is on its own: a legacy client states its version in a header.
        if ($transportVersion !== null && in_array($transportVersion, self::LEGACY_VERSIONS, true)) {
            $this->negotiated ??= $transportVersion;
        }
        if (is_array($message) && array_is_list($message) && $message !== []) {
            $responses = array_values(array_filter(array_map(fn ($m) => $this->handleOne($m), $message)));

            return $responses === [] ? null : $responses;
        }

        return $this->handleOne($message);
    }

    /**
     * Handles a raw JSON string; returns the JSON to send, or null.
     */
    public function handleJson(string $json): ?string
    {
        try {
            $message = json_decode($json, true, 512, JSON_THROW_ON_ERROR);
        } catch (\JsonException) {
            return $this->encode($this->error(null, new JsonRpcError(JsonRpcError::PARSE_ERROR, 'Parse error')));
        }
        $response = $this->handle($message);

        return $response === null ? null : $this->encode($response);
    }

    /** @return array<string, mixed>|null */
    private function handleOne(mixed $message): ?array
    {
        if (!is_array($message) || ($message['jsonrpc'] ?? null) !== '2.0' || !is_string($message['method'] ?? null)) {
            if (is_array($message) && array_key_exists('id', $message) && !isset($message['method'])) {
                return null; // A response from the client: nothing to answer.
            }

            return $this->error($message['id'] ?? null, new JsonRpcError(JsonRpcError::INVALID_REQUEST, 'Invalid Request'));
        }
        $isNotification = !array_key_exists('id', $message);
        $id = $message['id'] ?? null;
        $method = $message['method'];
        $params = is_array($message['params'] ?? null) ? $message['params'] : [];

        try {
            $version = $this->requestVersion($method, $params);
            $result = match ($method) {
                'initialize' => $this->initialize($params),
                'server/discover' => $this->discover(),
                'ping' => [],
                'tools/list' => $this->listTools($version),
                'tools/call' => $this->callTool($params),
                'resources/list' => ['resources' => []] + $this->cacheHints($version),
                'prompts/list' => ['prompts' => []] + $this->cacheHints($version),
                'events/list' => $this->events()->list(),
                'events/poll' => $this->events()->poll($params),
                'events/subscribe' => $this->events()->subscribe($this->principal, $params),
                'events/unsubscribe' => $this->events()->unsubscribe($this->principal, $params),
                'events/stream' => throw new JsonRpcError(-32026, 'Push delivery (events/stream) is not offered: use events/poll or a webhook.'),
                default => str_starts_with($method, 'notifications/')
                    ? null
                    : throw new JsonRpcError(JsonRpcError::METHOD_NOT_FOUND, 'Method not found: ' . $method),
            };
        } catch (JsonRpcError $e) {
            return $isNotification ? null : $this->error($id, $e);
        } catch (\Throwable $e) {
            $this->log('Internal error in ' . $method . ': ' . $e->getMessage());

            return $isNotification ? null : $this->error($id, new JsonRpcError(JsonRpcError::INTERNAL_ERROR, 'Internal error'));
        }

        if ($isNotification || $result === null) {
            return null;
        }
        if ($version !== null && in_array($version, self::MODERN_VERSIONS, true)) {
            $result = ['resultType' => 'complete'] + $result;
            $result['_meta'] = ($result['_meta'] ?? []) + [self::META_SERVER_INFO => $this->serverInfo()];
        }

        return ['jsonrpc' => '2.0', 'id' => $id, 'result' => $result === [] ? new \stdClass() : $result];
    }

    /**
     * The protocol version that applies to this request.
     *
     * @param array<string, mixed> $params
     */
    private function requestVersion(string $method, array $params): ?string
    {
        $requested = $params['_meta'][self::META_VERSION] ?? null;
        if (is_string($requested)) {
            if (!in_array($requested, [...self::MODERN_VERSIONS, ...self::LEGACY_VERSIONS], true)) {
                throw new JsonRpcError(
                    JsonRpcError::UNSUPPORTED_PROTOCOL_VERSION,
                    'Unsupported protocol version',
                    ['supported' => [...self::MODERN_VERSIONS, ...self::LEGACY_VERSIONS], 'requested' => $requested],
                );
            }

            return $requested;
        }
        if ($method === 'server/discover') {
            return self::MODERN_VERSIONS[0];
        }

        return $this->negotiated;
    }

    /**
     * Legacy handshake (protocol versions up to 2025-11-25).
     *
     * @param array<string, mixed> $params
     * @return array<string, mixed>
     */
    private function initialize(array $params): array
    {
        $requested = is_string($params['protocolVersion'] ?? null) ? $params['protocolVersion'] : self::LEGACY_VERSIONS[0];
        $this->negotiated = in_array($requested, self::LEGACY_VERSIONS, true) ? $requested : self::LEGACY_VERSIONS[0];

        return [
            'protocolVersion' => $this->negotiated,
            'capabilities' => $this->capabilities(),
            'serverInfo' => $this->serverInfo(),
            'instructions' => $this->instructions,
        ];
    }

    /** @return array<string, mixed> */
    private function discover(): array
    {
        return [
            'supportedVersions' => [...self::MODERN_VERSIONS, ...self::LEGACY_VERSIONS],
            'capabilities' => $this->capabilities(),
            'instructions' => $this->instructions,
            'ttlMs' => 3_600_000,
            'cacheScope' => 'private',
        ];
    }

    /** @return array<string, mixed> */
    private function listTools(?string $version): array
    {
        $tools = [];
        foreach ($this->tools as $tool) {
            $tools[] = [
                'name' => $tool->name(),
                'title' => $tool->title(),
                'description' => $tool->description(),
                'inputSchema' => $tool->inputSchema(),
                'annotations' => ['title' => $tool->title()] + $tool->annotations(),
            ];
        }

        return ['tools' => $tools] + $this->cacheHints($version);
    }

    /**
     * @param array<string, mixed> $params
     * @return array<string, mixed>
     */
    private function callTool(array $params): array
    {
        $name = $params['name'] ?? null;
        if (!is_string($name) || !isset($this->tools[$name])) {
            throw new JsonRpcError(JsonRpcError::INVALID_PARAMS, 'Unknown tool: ' . (is_string($name) ? $name : '(missing)'));
        }
        $arguments = $params['arguments'] ?? [];
        if (!is_array($arguments)) {
            throw new JsonRpcError(JsonRpcError::INVALID_PARAMS, 'Tool arguments must be an object');
        }

        try {
            $result = $this->tools[$name]->call($arguments);
        } catch (ToolError $e) {
            return $this->toolFailure($e->getMessage(), 'invalid_arguments', 'Check the tool input schema.');
        } catch (\Estafette\Imap\ImapException $e) {
            // IMAP messages are written to be shown and never contain secrets.
            return match (true) {
                $e instanceof \Estafette\Mail\DraftConflict => $this->toolFailure($e->getMessage(), 'draft_conflict', 'Read the latest draft before editing.'),
                $e instanceof \Estafette\Mail\SendException => $this->toolFailure($e->getMessage(), 'delivery_error', 'Verify delivery before retrying.'),
                $e instanceof \Estafette\Imap\ConnectionException => $this->toolFailure($e->getMessage(), 'connection_error', 'Check connectivity.', (bool) ($this->tools[$name]->annotations()['readOnlyHint'] ?? false)),
                $e->getPrevious() instanceof \Estafette\Imap\ConnectionException => $this->toolFailure($e->getMessage(), 'write_uncertain', 'Check mailbox state before retrying.'),
                default => $this->toolFailure($e->getMessage(), 'mail_error', 'Refresh the folder and verify the request.'),
            };
        } catch (\Throwable $e) {
            $this->log('Tool ' . $name . ' failed: ' . $e::class . ': ' . $e->getMessage());

            return $this->toolFailure('The tool failed unexpectedly. Details are in the server log.');
        }

        $extra = is_array($result[self::EXTRA_CONTENT] ?? null) ? array_values($result[self::EXTRA_CONTENT]) : [];
        unset($result[self::EXTRA_CONTENT]);

        return [
            'content' => [[
                'type' => 'text',
                'text' => json_encode($result, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE),
            ], ...$extra],
            'structuredContent' => $result,
            'isError' => false,
        ];
    }

    /** @return array<string, mixed> */
    private function toolFailure(string $message, string $code = 'internal_error', string $suggestion = 'Check server logs.', bool $retryable = false): array
    {
        return [
            'content' => [['type' => 'text', 'text' => $message]],
            'structuredContent' => compact('code', 'retryable', 'suggestion'),
            'isError' => true,
        ];
    }

    /** @return array<string, mixed> */
    private function capabilities(): array
    {
        $capabilities = ['tools' => ['listChanged' => false]];
        if ($this->mailEvents() !== null) {
            // The extension key, plus the plain "events" key some clients (ChatGPT) look for.
            $capabilities['extensions'] = [\Estafette\Events\MailEvents::EXTENSION => ['listChanged' => false]];
            $capabilities['events'] = ['listChanged' => false];
        }

        return $capabilities;
    }

    private ?\Estafette\Events\MailEvents $mailEvents = null;
    private bool $mailEventsLoaded = false;

    private function mailEvents(): ?\Estafette\Events\MailEvents
    {
        if (!$this->mailEventsLoaded) {
            $this->mailEventsLoaded = true;
            $this->mailEvents = $this->events !== null ? ($this->events)() : null;
        }

        return $this->mailEvents;
    }

    private function events(): \Estafette\Events\MailEvents
    {
        return $this->mailEvents() ?? throw new JsonRpcError(JsonRpcError::METHOD_NOT_FOUND, 'Events are not available on this server.');
    }

    /** @return array{name: string, version: string} */
    private function serverInfo(): array
    {
        return ['name' => $this->name, 'version' => $this->version];
    }

    /** @return array<string, mixed> */
    private function cacheHints(?string $version): array
    {
        if ($version === null || !in_array($version, self::MODERN_VERSIONS, true)) {
            return [];
        }

        return ['ttlMs' => 300_000, 'cacheScope' => 'private'];
    }

    /** @return array<string, mixed> */
    private function error(mixed $id, JsonRpcError $e): array
    {
        $error = ['code' => $e->getCode(), 'message' => $e->getMessage()];
        if ($e->data !== null) {
            $error['data'] = $e->data;
        }

        return ['jsonrpc' => '2.0', 'id' => $id, 'error' => $error];
    }

    /** @param array<mixed> $response */
    private function encode(array $response): string
    {
        return json_encode($response, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);
    }

    private function log(string $message): void
    {
        if ($this->logger !== null) {
            ($this->logger)($message);
        }
    }
}
