<?php

declare(strict_types=1);

namespace Estafette\Mcp;

/**
 * One MCP tool. Implementations return plain arrays; the server turns them
 * into structuredContent plus a JSON text copy for clients that only read text.
 */
interface Tool
{
    public function name(): string;

    public function title(): string;

    public function description(): string;

    /** @return array<string, mixed> JSON Schema of the arguments */
    public function inputSchema(): array;

    /** @return array<string, bool> MCP tool annotations (readOnlyHint…) */
    public function annotations(): array;

    /**
     * @param array<string, mixed> $arguments
     * @return array<string, mixed>
     * @throws ToolError for a problem the agent can fix or should report
     */
    public function call(array $arguments): array;
}
