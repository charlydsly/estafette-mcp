<?php

declare(strict_types=1);

namespace Estafette\Tests\Unit;

use Estafette\Application;
use Estafette\Config;
use Estafette\Http\HttpApp;
use Estafette\Http\Request;
use Estafette\Http\Response;
use Estafette\OAuth\MetadataFetcher;
use Estafette\OAuth\OAuthError;
use Estafette\Tests\Support\FakeWebhooks;
use PHPUnit\Framework\TestCase;

/**
 * The whole remote flow, without a network: discovery, client registration
 * (DCR and metadata documents), consent, tokens, refresh and the protected
 * MCP endpoint.
 */
final class RemoteAccessTest extends TestCase
{
    private const URL = 'https://estafette.example.com';
    private const PASSWORD = 'correct horse battery';
    private const REDIRECT = 'https://chat.example.org/oauth/callback';

    private string $storage;
    private HttpApp $http;
    private Application $app;
    private FakeWebhooks $webhooks;
    /** @var array<string, string> */
    private array $documents = [];

    protected function setUp(): void
    {
        $this->storage = sys_get_temp_dir() . '/estafette-remote-' . bin2hex(random_bytes(4));
        $app = new Application(Config::fromArray([
            'account' => ['email' => 'you@example.com', 'name' => 'Camille Exemple'],
            'imap' => ['host' => 'mail.example.com', 'username' => 'you@example.com', 'password' => 'unused'],
            'access' => 'draft',
            'language' => 'fr',
            'public_url' => self::URL . '/',
            'storage_path' => $this->storage,
        ]));
        $app->ownerPassword()->set(self::PASSWORD);
        $documents = &$this->documents;
        $fetcher = new class ($documents) implements MetadataFetcher {
            /** @param array<string, string> $documents */
            public function __construct(private array &$documents)
            {
            }

            public function fetch(string $url): array
            {
                if (!isset($this->documents[$url])) {
                    throw new OAuthError('invalid_client', 'not found');
                }

                return ['body' => $this->documents[$url], 'max_age' => 600];
            }
        };
        $this->app = $app;
        $this->webhooks = new FakeWebhooks();
        $this->http = $app->httpApp(null, $fetcher, $this->webhooks);
    }

    protected function tearDown(): void
    {
        foreach (glob($this->storage . '/*') ?: [] as $file) {
            unlink($file);
        }
        @rmdir($this->storage);
    }

    public function testUnauthenticatedMcpRequestPointsToDiscovery(): void
    {
        $response = $this->mcp(['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/list']);
        self::assertSame(401, $response->status);
        self::assertSame(
            'Bearer resource_metadata="https://estafette.example.com/.well-known/oauth-protected-resource/mcp", scope="mail"',
            $response->headers['WWW-Authenticate'],
        );

        $prm = $this->json($this->http->handle(new Request('GET', '/.well-known/oauth-protected-resource/mcp')));
        self::assertSame(self::URL . '/mcp', $prm['resource']);
        self::assertSame([self::URL], $prm['authorization_servers']);

        $as = $this->json($this->http->handle(new Request('GET', '/.well-known/oauth-authorization-server')));
        self::assertSame(self::URL, $as['issuer']);
        self::assertSame(['S256'], $as['code_challenge_methods_supported']);
        self::assertTrue($as['client_id_metadata_document_supported']);
        self::assertTrue($as['authorization_response_iss_parameter_supported']);
        self::assertContains('none', $as['token_endpoint_auth_methods_supported']);
        self::assertSame($as, $this->json($this->http->handle(new Request('GET', '/.well-known/openid-configuration'))));
    }

    public function testFullFlowWithDynamicRegistration(): void
    {
        $clientId = $this->registerClient('none');
        [$verifier, $challenge] = self::pkce();

        $code = $this->approve($clientId, self::REDIRECT, $challenge, 'xyz');
        $tokens = $this->token(['grant_type' => 'authorization_code', 'code' => $code, 'client_id' => $clientId, 'redirect_uri' => self::REDIRECT, 'code_verifier' => $verifier, 'resource' => self::URL . '/mcp']);
        self::assertSame('Bearer', $tokens['token_type']);
        self::assertSame('mail', $tokens['scope']);

        // Legacy client (2025-11-25): initialize then tools/list, each in its own request.
        $init = $this->mcp(['jsonrpc' => '2.0', 'id' => 1, 'method' => 'initialize', 'params' => ['protocolVersion' => '2025-11-25', 'capabilities' => new \stdClass(), 'clientInfo' => ['name' => 't', 'version' => '1']]], $tokens['access_token'], ['MCP-Protocol-Version' => '2025-11-25']);
        self::assertSame(200, $init->status);
        self::assertSame('2025-11-25', $this->json($init)['result']['protocolVersion']);
        self::assertArrayNotHasKey('mcp-session-id', array_change_key_case($init->headers));
        $list = $this->json($this->mcp(['jsonrpc' => '2.0', 'id' => 2, 'method' => 'tools/list'], $tokens['access_token'], ['MCP-Protocol-Version' => '2025-11-25']));
        $names = array_column($list['result']['tools'], 'name');
        self::assertContains('save_draft', $names);
        self::assertContains('update_draft', $names);
        self::assertNotContains('trash_messages', $names);

        // Notifications are accepted without a body.
        self::assertSame(202, $this->mcp(['jsonrpc' => '2.0', 'method' => 'notifications/initialized'], $tokens['access_token'])->status);

        // Modern client (2026-07-28) with mirrored headers.
        $modern = ['jsonrpc' => '2.0', 'id' => 3, 'method' => 'tools/list', 'params' => ['_meta' => ['io.modelcontextprotocol/protocolVersion' => '2026-07-28']]];
        $ok = $this->mcp($modern, $tokens['access_token'], ['MCP-Protocol-Version' => '2026-07-28', 'Mcp-Method' => 'tools/list']);
        self::assertSame(200, $ok->status);
        self::assertSame('complete', $this->json($ok)['result']['resultType']);
        $bad = $this->mcp($modern, $tokens['access_token'], ['MCP-Protocol-Version' => '2026-07-28', 'Mcp-Method' => 'tools/call']);
        self::assertSame(400, $bad->status);
        self::assertSame(-32020, $this->json($bad)['error']['code']);

        // GET (old SSE stream) is not offered.
        self::assertSame(405, $this->http->handle(new Request('GET', '/mcp', ['Authorization' => 'Bearer ' . $tokens['access_token']]))->status);
    }

    public function testNewEmailEventsOverHttp(): void
    {
        $clientId = $this->registerClient('none');
        [$verifier, $challenge] = self::pkce();
        $code = $this->approve($clientId, self::REDIRECT, $challenge);
        $token = $this->token(['grant_type' => 'authorization_code', 'code' => $code, 'client_id' => $clientId, 'redirect_uri' => self::REDIRECT, 'code_verifier' => $verifier, 'resource' => self::URL . '/mcp'])['access_token'];
        $legacy = ['MCP-Protocol-Version' => '2025-11-25'];

        $init = $this->json($this->mcp(['jsonrpc' => '2.0', 'id' => 1, 'method' => 'initialize', 'params' => ['protocolVersion' => '2025-11-25', 'capabilities' => new \stdClass(), 'clientInfo' => ['name' => 't', 'version' => '1']]], $token, $legacy));
        self::assertArrayHasKey('io.modelcontextprotocol/events', $init['result']['capabilities']['extensions']);
        self::assertArrayHasKey('events', $init['result']['capabilities']);

        $list = $this->json($this->mcp(['jsonrpc' => '2.0', 'id' => 2, 'method' => 'events/list'], $token, $legacy));
        self::assertSame('mail.received', $list['result']['events'][0]['name']);

        $secret = 'whsec_' . base64_encode(random_bytes(32));
        $subscribe = $this->json($this->mcp(['jsonrpc' => '2.0', 'id' => 3, 'method' => 'events/subscribe', 'params' => [
            'name' => 'mail.received', 'arguments' => new \stdClass(), 'cursor' => null,
            'delivery' => ['mode' => 'webhook', 'url' => 'https://hooks.example.org/in', 'secret' => $secret],
        ]], $token, $legacy));
        self::assertStringStartsWith('sub_', $subscribe['result']['id'], json_encode($subscribe));

        // The watcher records an email; the webhook goes to the agent that subscribed.
        $events = $this->app->mailEvents($this->webhooks);
        $events->record('inbox', 1, ['folder' => 'INBOX', 'uid' => 42, 'subject' => 'Bonjour']);
        self::assertSame(1, $events->deliverDue());
        $delivery = end($this->webhooks->requests);
        self::assertSame($subscribe['result']['id'], $delivery['headers']['X-MCP-Subscription-Id']);
        self::assertSame(42, json_decode($delivery['body'], true)['data']['uid']);

        // Modern clients mirror the event name in Mcp-Name.
        $poll = ['jsonrpc' => '2.0', 'id' => 4, 'method' => 'events/poll', 'params' => ['name' => 'mail.received', 'arguments' => new \stdClass(), 'cursor' => 'c0', '_meta' => ['io.modelcontextprotocol/protocolVersion' => '2026-07-28']]];
        $modern = ['MCP-Protocol-Version' => '2026-07-28', 'Mcp-Method' => 'events/poll'];
        self::assertSame(400, $this->mcp($poll, $token, $modern)->status);
        $polled = $this->json($this->mcp($poll, $token, $modern + ['Mcp-Name' => 'mail.received']));
        self::assertSame('complete', $polled['result']['resultType']);
        self::assertSame(42, $polled['result']['events'][0]['data']['uid']);

        $events->record('inbox', 1, ['folder' => 'INBOX', 'uid' => 43]);
        $response = $this->http->handle($this->form('/revoke', ['client_id' => $clientId, 'token' => $token]));
        self::assertSame(200, $response->status);
        self::assertSame([], $this->app->eventStore()->subscriptions());
        self::assertSame([], $this->app->eventStore()->deliveryCounts());
        self::assertFalse($this->app->eventStore()->isVerified($clientId, 'https://hooks.example.org/in'));
        self::assertSame(0, $events->deliverDue());
    }

    public function testRefreshTokensRotateAndAReplayCutsTheConnection(): void
    {
        $clientId = $this->registerClient('client_secret_post', $secret);
        [$verifier, $challenge] = self::pkce();
        $code = $this->approve($clientId, self::REDIRECT, $challenge);
        $first = $this->token(['grant_type' => 'authorization_code', 'code' => $code, 'client_id' => $clientId, 'client_secret' => $secret, 'code_verifier' => $verifier]);

        $second = $this->token(['grant_type' => 'refresh_token', 'refresh_token' => $first['refresh_token'], 'client_id' => $clientId, 'client_secret' => $secret]);
        self::assertNotSame($first['refresh_token'], $second['refresh_token']);
        self::assertSame(200, $this->mcp(['jsonrpc' => '2.0', 'id' => 1, 'method' => 'ping'], $second['access_token'])->status);

        $events = $this->app->mailEvents($this->webhooks);
        $events->subscribe($clientId, ['name' => 'mail.received', 'delivery' => [
            'mode' => 'webhook', 'url' => 'https://hooks.example.org/in', 'secret' => 'whsec_' . base64_encode(random_bytes(32)),
        ]]);
        self::assertCount(1, $this->app->eventStore()->subscriptions());

        // The old refresh token comes back: everything of this connection is revoked.
        $replay = $this->http->handle($this->form('/token', ['grant_type' => 'refresh_token', 'refresh_token' => $first['refresh_token'], 'client_id' => $clientId, 'client_secret' => $secret]));
        self::assertSame(400, $replay->status);
        self::assertSame('invalid_grant', $this->json($replay)['error']);
        self::assertSame(401, $this->mcp(['jsonrpc' => '2.0', 'id' => 1, 'method' => 'ping'], $second['access_token'])->status);

        self::assertSame([], $this->app->eventStore()->subscriptions());

        // A wrong secret is refused.
        $wrong = $this->http->handle($this->form('/token', ['grant_type' => 'refresh_token', 'refresh_token' => $second['refresh_token'], 'client_id' => $clientId, 'client_secret' => 'nope']));
        self::assertSame(401, $wrong->status);
    }

    public function testLimitsFollowTheConnectionEvenForTheSameClient(): void
    {
        $store = $this->app->oauthStore();
        $client = $this->registerClient('none');
        foreach (['first', 'second'] as $family) {
            $store->saveToken($family, 'access', $client, self::URL . '/mcp', 'mail', $family, 300);
        }
        $store->limitConnection('first', 'read');
        $store->limitConnection('second', 'delete');
        $list = ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/list'];
        $names = fn ($token) => array_column($this->json($this->mcp($list, $token))['result']['tools'], 'name');
        self::assertNotContains('save_draft', $names('first'));
        self::assertContains('save_draft', $names('second'));
        self::assertNotContains('trash_messages', $names('second'));
        $store->saveToken('renewed', 'access', $client, self::URL . '/mcp', 'mail', 'first', 300);
        self::assertNotContains('save_draft', $names('renewed'));
        $store->revokeFamily('first');
        self::assertSame(401, $this->mcp($list, 'renewed')->status);
        self::assertContains('save_draft', $names('second'));
    }

    public function testDisconnectKeepsOtherConnectionsAndCancelsPendingCodesOnRevokeAll(): void
    {
        $auth = $this->app->oauthStore();
        $store = $this->app->eventStore();
        $client = $this->registerClient('none');
        foreach (['first', 'second'] as $family) {
            $auth->saveToken(bin2hex(random_bytes(32)), 'refresh', $client, self::URL . '/mcp', 'mail', $family, 300);
        }
        $url = 'https://hooks.example.org/in';
        $store->markVerified($client, $url);
        $auth->revokeFamily('first');
        self::assertTrue($store->isVerified($client, $url));
        [, $challenge] = self::pkce();
        $code = $this->approve($client, self::REDIRECT, $challenge);
        $auth->revokeAll();
        self::assertFalse($store->isVerified($client, $url));
        self::assertNull($auth->consumeCode($code));
        self::assertSame([], $auth->connections());
        $this->expectException(\Estafette\Mcp\JsonRpcError::class);
        $store->markVerified($client, $url);
    }

    public function testExpiredClientReceivesNoPendingWebhook(): void
    {
        $client = $this->registerClient('none');
        $this->app->oauthStore()->saveToken(bin2hex(random_bytes(32)), 'access', $client, self::URL . '/mcp', 'mail', 'first', 300);
        $events = $this->app->mailEvents($this->webhooks);
        $events->subscribe($client, ['name' => 'mail.received', 'delivery' => [
            'mode' => 'webhook', 'url' => 'https://hooks.example.org/in', 'secret' => 'whsec_' . base64_encode(random_bytes(32)),
        ]]);
        $events->record('inbox', 1, ['folder' => 'INBOX', 'uid' => 44]);
        $db = new \PDO('sqlite:' . $this->storage . '/estafette.sqlite');
        $db->exec('UPDATE tokens SET expires_at = 0');
        self::assertSame(0, $events->deliverDue());
        self::assertSame([], $this->webhooks->events());
        $this->app->eventStore()->prune();
        self::assertSame([], $this->app->eventStore()->subscriptions());
    }

    public function testInterruptedTokenPairIsRolledBackWithTheGrant(): void
    {
        $auth = $this->app->oauthStore();
        $client = $this->registerClient('none');
        $resource = self::URL . '/mcp';
        $code = bin2hex(random_bytes(32));
        $auth->saveCode($code, $client, self::REDIRECT, 'challenge', $resource, 'mail', 300);
        $access = bin2hex(random_bytes(32));
        try {
            $auth->transaction(function () use ($auth, $code, $client, $resource, $access): void {
                $grant = $auth->consumeCode($code);
                $auth->saveToken($access, 'access', $client, $resource, 'mail', $grant['code_hash'], 300);
                throw new \RuntimeException('Interrupted');
            });
            self::fail('Expected interruption');
        } catch (\RuntimeException $e) {
            self::assertSame('Interrupted', $e->getMessage());
        }
        self::assertNull($auth->token($access, 'access'));
        self::assertSame(0, $auth->consumeCode($code)['used']);
    }

    public function testSigningKeyIsStableAndRejectsPartialWrites(): void
    {
        $key = $this->app->secretKey();
        self::assertSame(64, strlen($key));
        self::assertSame($key, $this->app->secretKey());
        $path = $this->storage . '/secret.key';
        self::assertSame(0600, fileperms($path) & 0777);
        file_put_contents($path, 'incomplete');
        $this->expectException(\RuntimeException::class);
        $this->app->secretKey();
    }

    public function testCodeIsSingleUseAndBoundToPkce(): void
    {
        $clientId = $this->registerClient('none');
        [$verifier, $challenge] = self::pkce();
        $code = $this->approve($clientId, self::REDIRECT, $challenge);

        $badPkce = $this->http->handle($this->form('/token', ['grant_type' => 'authorization_code', 'code' => $code, 'client_id' => $clientId, 'code_verifier' => str_repeat('a', 43)]));
        self::assertSame('invalid_grant', $this->json($badPkce)['error']);
        // The failed attempt consumed the code: it cannot be used any more.
        $again = $this->http->handle($this->form('/token', ['grant_type' => 'authorization_code', 'code' => $code, 'client_id' => $clientId, 'code_verifier' => $verifier]));
        self::assertSame('invalid_grant', $this->json($again)['error']);
    }

    public function testMetadataDocumentClientWithLoopbackRedirect(): void
    {
        $clientId = 'https://agent.example.net/oauth/client.json';
        $this->documents[$clientId] = json_encode([
            'client_id' => $clientId,
            'client_name' => 'Agent Exemple',
            'redirect_uris' => ['http://127.0.0.1/callback'],
            'token_endpoint_auth_method' => 'none',
        ]);
        [$verifier, $challenge] = self::pkce();
        $code = $this->approve($clientId, 'http://127.0.0.1:53682/callback', $challenge, null, 'Agent Exemple');
        $tokens = $this->token(['grant_type' => 'authorization_code', 'code' => $code, 'client_id' => $clientId, 'code_verifier' => $verifier, 'redirect_uri' => 'http://127.0.0.1:53682/callback']);
        self::assertNotEmpty($tokens['access_token']);

        // A document whose client_id differs from its URL is refused.
        $other = 'https://agent.example.net/oauth/other.json';
        $this->documents[$other] = json_encode(['client_id' => $clientId, 'client_name' => 'x', 'redirect_uris' => [self::REDIRECT]]);
        $page = $this->http->handle(new Request('GET', '/authorize', [], $this->authorizeQuery($other, self::REDIRECT, $challenge)));
        self::assertSame(400, $page->status);
    }

    public function testUnregisteredRedirectIsNeverFollowed(): void
    {
        $clientId = $this->registerClient('none');
        [, $challenge] = self::pkce();
        $response = $this->http->handle(new Request('GET', '/authorize', [], $this->authorizeQuery($clientId, 'https://evil.example.net/cb', $challenge)));
        self::assertSame(400, $response->status);
        self::assertArrayNotHasKey('Location', $response->headers);
    }

    public function testMissingPkceAndForeignResourceGoBackAsErrors(): void
    {
        $clientId = $this->registerClient('none');
        $query = $this->authorizeQuery($clientId, self::REDIRECT, 'x');
        unset($query['code_challenge']);
        $response = $this->http->handle(new Request('GET', '/authorize', [], $query));
        self::assertSame(302, $response->status);
        self::assertStringContainsString('error=invalid_request', $response->headers['Location']);
        self::assertStringContainsString('iss=' . rawurlencode(self::URL), $response->headers['Location']);

        [, $challenge] = self::pkce();
        $query = $this->authorizeQuery($clientId, self::REDIRECT, $challenge) + ['resource' => 'https://other.example.net/mcp'];
        $response = $this->http->handle(new Request('GET', '/authorize', [], $query));
        self::assertStringContainsString('error=invalid_target', $response->headers['Location']);
    }

    public function testWrongPasswordsLockTheConsentPage(): void
    {
        $clientId = $this->registerClient('none');
        [, $challenge] = self::pkce();
        $fields = $this->consentFields($clientId, self::REDIRECT, $challenge);
        for ($i = 0; $i < 5; $i++) {
            $page = $this->http->handle($this->form('/authorize', $fields + ['decision' => 'allow', 'password' => 'wrong'], '203.0.113.7'));
            self::assertStringContainsString('Mot de passe incorrect', $page->body);
        }
        $page = $this->http->handle($this->form('/authorize', $fields + ['decision' => 'allow', 'password' => self::PASSWORD], '203.0.113.7'));
        self::assertSame(200, $page->status);
        self::assertStringContainsString('Trop de mots de passe', $page->body);
    }

    public function testTamperedConsentFormAndRefusal(): void
    {
        $clientId = $this->registerClient('none');
        [, $challenge] = self::pkce();
        $fields = $this->consentFields($clientId, self::REDIRECT, $challenge);

        $tampered = $this->http->handle($this->form('/authorize', ['redirect_uri' => 'https://evil.example.net/cb'] + $fields + ['decision' => 'allow', 'password' => self::PASSWORD]));
        self::assertSame(400, $tampered->status);

        $refused = $this->http->handle($this->form('/authorize', $fields + ['decision' => 'deny']));
        self::assertSame(302, $refused->status);
        self::assertStringStartsWith(self::REDIRECT . '?error=access_denied', $refused->headers['Location']);
    }

    public function testForeignOriginIsRejected(): void
    {
        $response = $this->http->handle(new Request('POST', '/mcp', ['Origin' => 'https://evil.example.net', 'Content-Type' => 'application/json'], [], [], '{}'));
        self::assertSame(403, $response->status);
    }

    // Helpers -------------------------------------------------------------

    private function registerClient(string $method, ?string &$secret = null): string
    {
        $response = $this->http->handle(new Request('POST', '/register', ['Content-Type' => 'application/json'], [], [], (string) json_encode([
            'client_name' => 'Agent de test',
            'redirect_uris' => [self::REDIRECT],
            'token_endpoint_auth_method' => $method,
            'grant_types' => ['authorization_code', 'refresh_token'],
        ])));
        self::assertSame(201, $response->status, $response->body);
        $data = $this->json($response);
        $secret = $data['client_secret'] ?? null;

        return $data['client_id'];
    }

    /** @return array<string, string> */
    private function authorizeQuery(string $clientId, string $redirect, string $challenge, ?string $state = null): array
    {
        return array_filter([
            'response_type' => 'code',
            'client_id' => $clientId,
            'redirect_uri' => $redirect,
            'code_challenge' => $challenge,
            'code_challenge_method' => 'S256',
            'scope' => 'mail',
            'state' => $state,
        ], static fn ($v) => $v !== null);
    }

    /** @return array<string, string> */
    private function consentFields(string $clientId, string $redirect, string $challenge, ?string $state = null, string $expectedName = 'Agent de test'): array
    {
        $page = $this->http->handle(new Request('GET', '/authorize', [], $this->authorizeQuery($clientId, $redirect, $challenge, $state)));
        self::assertSame(200, $page->status, $page->body);
        self::assertStringContainsString($expectedName, $page->body);
        self::assertStringContainsString('you@example.com', $page->body);
        self::assertStringContainsString("frame-ancestors 'none'", $page->headers['Content-Security-Policy']);
        preg_match_all('/<input type="hidden" name="([^"]+)" value="([^"]*)">/', $page->body, $m, PREG_SET_ORDER);
        $fields = [];
        foreach ($m as $match) {
            $fields[$match[1]] = html_entity_decode($match[2], ENT_QUOTES | ENT_HTML5);
        }

        return $fields;
    }

    private function approve(string $clientId, string $redirect, string $challenge, ?string $state = null, string $expectedName = 'Agent de test'): string
    {
        $fields = $this->consentFields($clientId, $redirect, $challenge, $state, $expectedName);
        $response = $this->http->handle($this->form('/authorize', $fields + ['decision' => 'allow', 'password' => self::PASSWORD]));
        self::assertSame(302, $response->status, $response->body);
        $location = $response->headers['Location'];
        self::assertStringStartsWith($redirect . '?', $location);
        parse_str((string) parse_url($location, PHP_URL_QUERY), $query);
        self::assertSame(self::URL, $query['iss']);
        if ($state !== null) {
            self::assertSame($state, $query['state']);
        }

        return (string) $query['code'];
    }

    /** @return array<string, mixed> */
    private function token(array $form): array
    {
        $response = $this->http->handle($this->form('/token', $form));
        self::assertSame(200, $response->status, $response->body);
        self::assertSame('no-store', $response->headers['Cache-Control']);

        return $this->json($response);
    }

    /** @param array<string, string> $headers */
    private function mcp(array $message, ?string $token = null, array $headers = []): Response
    {
        if ($token !== null) {
            $headers['Authorization'] = 'Bearer ' . $token;
        }

        return $this->http->handle(new Request('POST', '/mcp', $headers + ['Content-Type' => 'application/json'], [], [], (string) json_encode($message)));
    }

    /** @param array<string, string|null> $fields */
    private function form(string $path, array $fields, string $ip = '198.51.100.1'): Request
    {
        return new Request('POST', $path, ['Content-Type' => 'application/x-www-form-urlencoded'], [], array_filter($fields, static fn ($v) => $v !== null), '', $ip);
    }

    /** @return array<string, mixed> */
    private function json(Response $response): array
    {
        return json_decode($response->body, true, 512, JSON_THROW_ON_ERROR);
    }

    /** @return array{string, string} */
    private static function pkce(): array
    {
        $verifier = rtrim(strtr(base64_encode(random_bytes(32)), '+/', '-_'), '=');

        return [$verifier, rtrim(strtr(base64_encode(hash('sha256', $verifier, true)), '+/', '-_'), '=')];
    }
}
