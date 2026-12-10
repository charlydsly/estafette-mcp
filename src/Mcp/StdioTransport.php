<?php

declare(strict_types=1);

namespace Estafette\Mcp;

/**
 * MCP over stdio: one JSON-RPC message per line on stdin and stdout.
 * Anything else (logs) goes to stderr, never to stdout.
 *
 * Used for local clients (Claude Code, Claude Desktop, IDEs). Remote agents
 * use the HTTP transport (src/Http/McpEndpoint.php).
 */
final class StdioTransport
{
    /**
     * @param resource $input
     * @param resource $output
     */
    public function __construct(
        private readonly Server $server,
        private $input = STDIN,
        private $output = STDOUT,
    ) {
    }

    public function run(): void
    {
        while (($line = fgets($this->input)) !== false) {
            $line = trim($line);
            if ($line === '') {
                continue;
            }
            $response = $this->server->handleJson($line);
            if ($response !== null) {
                fwrite($this->output, $response . "\n");
                fflush($this->output);
            }
        }
    }
}
