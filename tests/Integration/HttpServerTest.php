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
    private const PASSWORD = 'a long test password';

    /** @var resource|null */
    private $server = null;
    private string $dir;
    private int $port;

    protected function setUp(): void
    {
        $host = getenv('ESTAFETTE_TEST_IMAP_HOST');
        if (!is_string($host) || $host === '') {
            self::markTestSkipped('Set ESTAFETTE_TEST_IMAP_HOST to run the HTTP integration test (disposable server only).');
        }
        if (!extension_loaded('curl')) {
            self::markTestSkipped('The curl extension is needed for this test.');
        }
        $this->dir = sys_get_temp_dir() . '/estafette-http-' . bin2hex(random_bytes(4));
        mkdir($this->dir, 0700);
        $root = dirname(__DIR__, 2);
        $env = getenv();
        unset($env['PHP_CLI_SERVER_WORKERS'], $env['ESTAFETTE_STORAGE'], $env['ESTAFETTE_DOCKER']);
        $env['ESTAFETTE_CONFIG'] = $this->dir . '/config.php';
        $this->server = proc_open(
            [PHP_BINARY, '-S', '127.0.0.1:0', '-t', $root . '/public', $root . '/public/index.php'],
            [1 => ['file', $this->dir . '/server.log', 'a'], 2 => ['file', $this->dir . '/server.log', 'a']],
            $pipes,
            $root,
            $env,
        ) ?: null;
        if ($this->server === null) {
            self::fail('Could not launch the PHP HTTP fixture.');
        }
        // PHP reports the port chosen by the OS after binding. Never probe an
        // unrelated listener or send a request before our own server is ready.
        $this->port = $this->boundPort();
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
            'public_url' => 'http://localhost:' . $this->port,
            'storage_path' => $this->dir . '/storage',
        ];
        file_put_contents($this->dir . '/config.php', '<?php return ' . var_export($config, true) . ';');
        (new Application(Config::fromArray($config)))->ownerPassword()->set(self::PASSWORD);
    }

    private function boundPort(): int
    {
        for ($i = 0; $i < 100; ++$i) {
            $log = (string) file_get_contents($this->dir . '/server.log');
            if (!proc_get_status($this->server)['running']) {
                self::fail('PHP HTTP fixture stopped during startup.');
            }
            if (preg_match('~http://127\.0\.0\.1:([1-9]\d*)\) started~', $log, $match)) {
                return (int) $match[1];
            }
            usleep(50_000);
        }
        self::fail('PHP HTTP fixture did not report a listening port within five seconds.');
    }

    protected function tearDown(): void
    {
        if ($this->server !== null) {
            proc_terminate($this->server);
            proc_close($this->server);
        }
        if (isset($this->dir) && is_dir($this->dir)) {
            $files = new \RecursiveDirectoryIterator($this->dir, \FilesystemIterator::SKIP_DOTS);
            foreach (new \RecursiveIteratorIterator($files, \RecursiveIteratorIterator::CHILD_FIRST) as $file) {
                if ($file->isDir() && !$file->isLink()) {
                    rmdir($file->getPathname());
                } else {
                    unlink($file->getPathname());
                }
            }
            rmdir($this->dir);
        }
    }

    public function testOversizedRequestIsRejectedAtEntry(): void
    {
        self::assertSame(413, $this->request('POST', '/mcp', str_repeat(' ', 1_000_001), ['Content-Type: application/json'])[0]);
    }

    public function testOwnerCanRunReadOnlyProbeWithCsrf(): void
    {
        [$status, $headers] = $this->request('POST', '/settings', http_build_query(['action' => 'login', 'password' => self::PASSWORD]));
        self::assertSame(302, $status);
        self::assertSame(1, preg_match('/Set-Cookie: (estafette_settings=[^;]+)/i', $headers, $match));
        $cookie = ['Cookie: ' . $match[1]];
        [$status, , $page] = $this->request('GET', '/settings', null, $cookie);
        self::assertSame(200, $status);
        self::assertStringContainsString('Not tested on this page', $page);
        self::assertSame(1, preg_match('/name="token" value="([^"]+)"/', $page, $match));
        [$status, , $invalid] = $this->request('POST', '/settings', 'action=probe', $cookie);
        self::assertSame(400, $status);
        self::assertStringNotContainsString('Inbox opened for reading', $invalid);
        [$status, , $result] = $this->request('POST', '/settings', 'action=probe&token=' . $match[1], $cookie);
        self::assertSame(200, $status);
        self::assertStringContainsString('Inbox opened for reading', $result);
        self::assertStringContainsString('data-initial="diagnostics"', $result);
    }

    public function testRealHttpFlowReachesTheMailbox(): void
    {
        [$status, , $body] = $this->request('POST', '/mcp', '{"jsonrpc":"2.0","id":1,"method":"ping"}', ['Content-Type: application/json']);
        self::assertSame(401, $status);

        [$status, , $body] = $this->request('POST', '/register', (string) json_encode([
            'client_name' => 'HTTP test', 'redirect_uris' => ['http://127.0.0.1/cb'], 'token_endpoint_auth_method' => 'none',
        ]), ['Content-Type: application/json']);
        self::assertSame(201, $status, $body);
        $clientId = json_decode($body, true)['client_id'];

        $verifier = rtrim(strtr(base64_encode(random_bytes(32)), '+/', '-_'), '=');
        $challenge = rtrim(strtr(base64_encode(hash('sha256', $verifier, true)), '+/', '-_'), '=');
        [$status, , $page] = $this->request('GET', '/authorize?' . http_build_query([
            'response_type' => 'code', 'client_id' => $clientId, 'redirect_uri' => 'http://127.0.0.1:9999/cb',
            'code_challenge' => $challenge, 'code_challenge_method' => 'S256', 'state' => 's1',
        ]));
        self::assertSame(200, $status, $page);
        preg_match_all('/<input type="hidden" name="([^"]+)" value="([^"]*)">/', $page, $m, PREG_SET_ORDER);
        $fields = [];
        foreach ($m as $match) {
            $fields[$match[1]] = html_entity_decode($match[2], ENT_QUOTES | ENT_HTML5);
        }

        [$status, $headers] = $this->request('POST', '/authorize', http_build_query($fields + ['decision' => 'allow', 'password' => self::PASSWORD]));
        self::assertSame(302, $status);
        preg_match('/^Location: (\S+)/mi', $headers, $location);
        parse_str((string) parse_url($location[1], PHP_URL_QUERY), $query);

        [$status, , $body] = $this->request('POST', '/token', http_build_query([
            'grant_type' => 'authorization_code', 'code' => $query['code'], 'client_id' => $clientId,
            'code_verifier' => $verifier, 'redirect_uri' => 'http://127.0.0.1:9999/cb',
        ]));
        self::assertSame(200, $status, $body);
        $token = json_decode($body, true)['access_token'];

        [$status, , $body] = $this->request('POST', '/mcp', (string) json_encode([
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
    private function request(string $method, string $path, ?string $body = null, array $headers = []): array
    {
        $curl = curl_init('http://127.0.0.1:' . $this->port . $path);
        curl_setopt_array($curl, [CURLOPT_CUSTOMREQUEST => $method, CURLOPT_RETURNTRANSFER => true, CURLOPT_HEADER => true, CURLOPT_HTTPHEADER => $headers, CURLOPT_TIMEOUT => 20]);
        if ($body !== null) {
            curl_setopt($curl, CURLOPT_POSTFIELDS, $body);
        }
        curl_setopt($curl, CURLOPT_NOPROXY, '*');
        $raw = curl_exec($curl);
        $status = (int) curl_getinfo($curl, CURLINFO_HTTP_CODE);
        if ($raw === false || $status === 0) {
            // No query string, request body, cookie, OAuth code or raw server log in CI.
            $process = proc_get_status($this->server);
            self::fail(sprintf(
                '%s %s failed: cURL %d (%s), HTTP %d, %.3fs, PHP %s, server %s, exit %d, signal %d.',
                $method, parse_url($path, PHP_URL_PATH), curl_errno($curl), curl_strerror(curl_errno($curl)),
                $status, curl_getinfo($curl, CURLINFO_TOTAL_TIME), PHP_VERSION,
                $process['running'] ? 'running' : 'stopped', $process['exitcode'], $process['termsig'],
            ));
        }
        $size = (int) curl_getinfo($curl, CURLINFO_HEADER_SIZE);

        return [$status, substr($raw, 0, $size), substr($raw, $size)];
    }
}
