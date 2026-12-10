<?php

declare(strict_types=1);

namespace Estafette\Tests\Unit;

use Estafette\Mcp\Server;
use Estafette\Mcp\Tool;
use Estafette\Mcp\ToolError;
use PHPUnit\Framework\TestCase;

final class ServerTest extends TestCase
{
    private function server(): Server
    {
        $tool = new class implements Tool {
            public function name(): string { return 'echo'; }
            public function title(): string { return 'Echo'; }
            public function description(): string { return 'Echoes'; }
            public function inputSchema(): array { return ['type' => 'object']; }
            public function annotations(): array { return ['readOnlyHint' => true]; }
            public function call(array $arguments): array
            {
                if (isset($arguments['fail'])) {
                    throw new ToolError('Folder "X" does not exist.');
                }

                return ['echo' => $arguments];
            }
        };

        return new Server('estafette', '0.1.0-test', 'Instructions', [$tool]);
    }

    public function testLegacyInitializeNegotiatesVersion(): void
    {
        $server = $this->server();
        $response = $server->handle(['jsonrpc' => '2.0', 'id' => 1, 'method' => 'initialize', 'params' => ['protocolVersion' => '2025-06-18']]);
        self::assertSame('2025-06-18', $response['result']['protocolVersion']);
        self::assertSame('estafette', $response['result']['serverInfo']['name']);
        self::assertArrayNotHasKey('resultType', $response['result']);

        $unknown = $this->server()->handle(['jsonrpc' => '2.0', 'id' => 1, 'method' => 'initialize', 'params' => ['protocolVersion' => '2024-01-01']]);
        self::assertSame('2025-11-25', $unknown['result']['protocolVersion']);

        self::assertNull($server->handle(['jsonrpc' => '2.0', 'method' => 'notifications/initialized']));
    }

    public function testServerDiscover(): void
    {
        $response = $this->server()->handle(['jsonrpc' => '2.0', 'id' => 'd', 'method' => 'server/discover', 'params' => []]);
        self::assertSame('complete', $response['result']['resultType']);
        self::assertContains('2026-07-28', $response['result']['supportedVersions']);
        self::assertSame('estafette', $response['result']['_meta']['io.modelcontextprotocol/serverInfo']['name']);
    }

    public function testModernToolsListHasCacheHints(): void
    {
        $response = $this->server()->handle([
            'jsonrpc' => '2.0', 'id' => 2, 'method' => 'tools/list',
            'params' => ['_meta' => ['io.modelcontextprotocol/protocolVersion' => '2026-07-28']],
        ]);
        self::assertSame('complete', $response['result']['resultType']);
        self::assertSame('echo', $response['result']['tools'][0]['name']);
        self::assertSame('private', $response['result']['cacheScope']);
        self::assertIsInt($response['result']['ttlMs']);
    }

    public function testUnsupportedVersion(): void
    {
        $response = $this->server()->handle([
            'jsonrpc' => '2.0', 'id' => 3, 'method' => 'tools/list',
            'params' => ['_meta' => ['io.modelcontextprotocol/protocolVersion' => '1999-01-01']],
        ]);
        self::assertSame(-32022, $response['error']['code']);
        self::assertSame('1999-01-01', $response['error']['data']['requested']);
    }

    public function testToolCallSuccessAndToolError(): void
    {
        $ok = $this->server()->handle(['jsonrpc' => '2.0', 'id' => 4, 'method' => 'tools/call', 'params' => ['name' => 'echo', 'arguments' => ['a' => 1]]]);
        self::assertFalse($ok['result']['isError']);
        self::assertSame(['echo' => ['a' => 1]], $ok['result']['structuredContent']);
        self::assertJson($ok['result']['content'][0]['text']);

        $ko = $this->server()->handle(['jsonrpc' => '2.0', 'id' => 5, 'method' => 'tools/call', 'params' => ['name' => 'echo', 'arguments' => ['fail' => true]]]);
        self::assertTrue($ko['result']['isError']);
        self::assertStringContainsString('does not exist', $ko['result']['content'][0]['text']);
    }

    public function testErrors(): void
    {
        $server = $this->server();
        self::assertSame(-32601, $server->handle(['jsonrpc' => '2.0', 'id' => 6, 'method' => 'nope'])['error']['code']);
        self::assertSame(-32602, $server->handle(['jsonrpc' => '2.0', 'id' => 7, 'method' => 'tools/call', 'params' => ['name' => 'missing']])['error']['code']);
        self::assertStringContainsString('-32700', (string) $server->handleJson('{oops'));
    }
}
