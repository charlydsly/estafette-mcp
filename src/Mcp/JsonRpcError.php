<?php

declare(strict_types=1);

namespace Estafette\Mcp;

/**
 * A protocol-level error, returned as a JSON-RPC error object.
 */
final class JsonRpcError extends \RuntimeException
{
    public const PARSE_ERROR = -32700;
    public const INVALID_REQUEST = -32600;
    public const METHOD_NOT_FOUND = -32601;
    public const INVALID_PARAMS = -32602;
    public const INTERNAL_ERROR = -32603;
    /** MCP 2026-07-28 UnsupportedProtocolVersionError. */
    public const UNSUPPORTED_PROTOCOL_VERSION = -32022;
    public const HEADER_MISMATCH = -32020;

    /** @param array<string, mixed>|null $data */
    public function __construct(int $code, string $message, public readonly ?array $data = null)
    {
        parent::__construct($message, $code);
    }
}
