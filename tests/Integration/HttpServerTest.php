<?php

declare(strict_types=1);

namespace Estafette\Tests\Integration;

use Estafette\Application;
use Estafette\Config;
use PHPUnit\Framework\TestCase;

/**
 * Runs public/index.php behind PHP's built-in web server and goes through
 * the real HTTP flow: registration, consent, token, then a tool call that
 * reaches the disposable IMAP server.
 */
final class HttpServerTest extends TestCase
{
    private const PORT = 8766;
    private const PASSWORD = 'a long test password';

    /** @var resource|null */
    private static $server = null;
    private static string $dir;

    public static function setUpBeforeClass(): void
    {
        $host = getenv('ESTAFETTE_TEST_IMAP_HOST');
        if (!is_string($host) || $host === '') {
            self::markTestSkipped('Set ESTAFETTE_TEST_IMAP_HOST to run the HTTP integration test (disposable server only).');
        }
        if (!extension_loaded('curl')) {
            self::markTestSkipped('The curl extension is needed for this test.');
        }
        self::$dir = sys_get_temp_dir() . '/estafette-http-' . bin2hex(random_bytes(4));
        mkdir(self::$dir);
        $config = [
            'account' => ['email' => 'test@example.com'],
            'imap' => [
                'host' => $host,
                'port' => (int) (getenv('ESTAFETTE_TEST_IMAP_PORT') ?: 3143),
                'encryption' => 'none',
                'username' => (string) (getenv('ESTAFETTE_TEST_IMAP_USER') ?: 'test'),
                'password' => (string) (getenv('ESTAFETTE_TEST_IMAP_PASSWORD') ?: 'secret-test'),
                'verify_peer' => false,
            ],
            'access' => 'draft',
            'updates' => ['check' => false],
            'language' => 'en',
            'public_url' => 'http://localhost:' . self::PORT,
            'storage_path' => self::$dir . '/storage',
        ];
        file_put_contents(self::$dir . '/config.php', '<?php return ' . var_export($config, true) . ';');
        (new Application(Config::fromArray($config)))->ownerPassword()->set(self::PASSWORD);

        $root = dirname(__DIR__, 2);
        $env = getenv() + ['ESTAFETTE_CONFIG' => self::$dir . '/config.php'];
        $env['ESTAFETTE_CONFIG'] = self::$dir . '/config.php';
        self::$server = proc_open(
            [PHP_BINARY, '-S', '127.0.0.1:' . self::PORT, '-t', $root . '/public', $root . '/public/index.php'],
            [1 => ['file', self::$dir . '/server.log', 'a'], 2 => ['file', self::$dir . '/server.log', 'a']],
            $pipes,
            $root,
            $env,
        ) ?: null;
        for ($i = 0; $i < 50; $i++) {
            $socket = @fsockopen('127.0.0.1', self::PORT);
            if ($socket !== false) {
                fclose($socket);
                break;
            }
            usleep(100_000);
        }
    }

    public static function tearDownAfterClass(): void
    {
        if (self::$server !== null) {
            proc_terminate(self::$server);
            proc_close(self::$server);
        }
    }

    public function testOversizedRequestIsRejectedAtEntry(): void
    {
        self::assertSame(413, self::request('POST', '/mcp', str_repeat(' ', 1_000_001), ['Content-Type: application/json'])[0]);
    }

    public function testOwnerCanRunReadOnlyProbeWithCsrf(): void
    {
        [$status, $headers] = self::request('POST', '/settings', http_build_query(['action' => 'login', 'password' => self::PASSWORD]));
        self::assertSame(302, $status);
        self::assertSame(1, preg_match('/Set-Cookie: (estafette_settings=[^;]+)/i', $headers, $match));
        $cookie = ['Cookie: ' . $match[1]];
        [, , $page] = self::request('GET', '/settings', null, $cookie);
        self::assertStringContainsString('Not tested on this page', $page);
        self::assertSame(1, preg_match('/name="token" value="([^"]+)"/', $page, $match));
        [$status, , $invalid] = self::request('POST', '/settings', 'action=probe', $cookie);
        self::assertSame(400, $status);
        self::assertStringNotContainsString('Inbox opened for reading', $invalid);
        [$status, , $result] = self::request('POST', '/settings', 'action=probe&token=' . $match[1], $cookie);
        self::assertSame(200, $status);
        self::assertStringContainsString('Inbox opened for reading', $result);
        self::assertStringContainsString('data-initial="diagnostics"', $result);
    }

    public function testRealHttpFlowReachesTheMailbox(): void
    {
        [$status, , $body] = self::request('POST', '/mcp', '{"jsonrpc":"2.0","id":1,"method":"ping"}', ['Content-Type: application/json']);
        self::assertSame(401, $status);

        [$status, , $body] = self::request('POST', '/register', (string) json_encode([
            'client_name' => 'HTTP test', 'redirect_uris' => ['http://127.0.0.1/cb'], 'token_endpoint_auth_method' => 'none',
        ]), ['Content-Type: application/json']);
        self::assertSame(201, $status, $body);
        $clientId = json_decode($body, true)['client_id'];

        $verifier = rtrim(strtr(base64_encode(random_bytes(32)), '+/', '-_'), '=');
        $challenge = rtrim(strtr(base64_encode(hash('sha256', $verifier, true)), '+/', '-_'), '=');
        [$status, , $page] = self::request('GET', '/authorize?' . http_build_query([
            'response_type' => 'code', 'client_id' => $clientId, 'redirect_uri' => 'http://127.0.0.1:9999/cb',
            'code_challenge' => $challenge, 'code_challenge_method' => 'S256', 'state' => 's1',
        ]));
        self::assertSame(200, $status, $page);
        preg_match_all('/<input type="hidden" name="([^"]+)" value="([^"]*)">/', $page, $m, PREG_SET_ORDER);
        $fields = [];
        foreach ($m as $match) {
            $fields[$match[1]] = html_entity_decode($match[2], ENT_QUOTES | ENT_HTML5);
        }

        [$status, $headers] = self::request('POST', '/authorize', http_build_query($fields + ['decision' => 'allow', 'password' => self::PASSWORD]));
        self::assertSame(302, $status);
        preg_match('/^Location: (\S+)/mi', $headers, $location);
        parse_str((string) parse_url($location[1], PHP_URL_QUERY), $query);

        [$status, , $body] = self::request('POST', '/token', http_build_query([
            'grant_type' => 'authorization_code', 'code' => $query['code'], 'client_id' => $clientId,
            'code_verifier' => $verifier, 'redirect_uri' => 'http://127.0.0.1:9999/cb',
        ]));
        self::assertSame(200, $status, $body);
        $token = json_decode($body, true)['access_token'];

        [$status, , $body] = self::request('POST', '/mcp', (string) json_encode([
            'jsonrpc' => '2.0', 'id' => 2, 'method' => 'tools/call',
            'params' => ['name' => 'list_folders', 'arguments' => new \stdClass(), '_meta' => ['io.modelcontextprotocol/protocolVersion' => '2026-07-28']],
        ]), [
            'Content-Type: application/json', 'Accept: application/json, text/event-stream', 'Authorization: Bearer ' . $token,
            'MCP-Protocol-Version: 2026-07-28', 'Mcp-Method: tools/call', 'Mcp-Name: list_folders',
        ]);
        self::assertSame(200, $status, $body);
        $result = json_decode($body, true)['result'];
        self::assertFalse($result['isError']);
        self::assertStringContainsString('INBOX', $result['content'][0]['text']);
    }

    /**
     * @param list<string> $headers
     * @return array{int, string, string}
     */
    private static function request(string $method, string $path, ?string $body = null, array $headers = []): array
    {
        $curl = curl_init('http://127.0.0.1:' . self::PORT . $path);
        curl_setopt_array($curl, [CURLOPT_CUSTOMREQUEST => $method, CURLOPT_RETURNTRANSFER => true, CURLOPT_HEADER => true, CURLOPT_HTTPHEADER => $headers, CURLOPT_TIMEOUT => 20]);
        if ($body !== null) {
            curl_setopt($curl, CURLOPT_POSTFIELDS, $body);
        }
        $raw = (string) curl_exec($curl);
        $status = (int) curl_getinfo($curl, CURLINFO_HTTP_CODE);
        $size = (int) curl_getinfo($curl, CURLINFO_HEADER_SIZE);

        return [$status, substr($raw, 0, $size), substr($raw, $size)];
    }
}
