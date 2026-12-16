<?php

declare(strict_types=1);

namespace Estafette\OAuth;

use Estafette\Http\Request;
use Estafette\Http\Response;

/**
 * A small OAuth 2.1 authorization server for one mailbox owner.
 *
 * - Discovery: protected resource metadata (RFC 9728) and authorization
 *   server metadata (RFC 8414).
 * - Clients: Client ID Metadata Documents (preferred by the MCP spec and
 *   ChatGPT) and Dynamic Client Registration (RFC 7591, still used by many
 *   clients).
 * - Authorization code with PKCE S256 only, resource indicators (RFC 8707),
 *   issuer in the response (RFC 9207), refresh tokens rotated at each use.
 * - Opaque tokens, stored hashed; the MCP endpoint checks them locally.
 *
 * The owner approves each new connection on a consent page with a password
 * of their own (never the mailbox password).
 */
final class AuthorizationServer
{
    public const SCOPE = 'mail';
    private const ACCESS_TTL = 3600;
    private const REFRESH_TTL = 30 * 86400;
    private const CODE_TTL = 120;
    private const FORM_TTL = 900;
    private const MAX_DCR_CLIENTS = 500;

    private readonly string $publicUrl;

    public function __construct(
        private readonly Store $store,
        string $publicUrl,
        private readonly OwnerPassword $owner,
        private readonly string $secretKey,
        private readonly ConsentPage $page,
        private readonly MetadataFetcher $fetcher,
    ) {
        $this->publicUrl = self::canonical($publicUrl);
    }

    public function issuer(): string
    {
        return $this->publicUrl;
    }

    /** The MCP endpoint, which is the "resource" tokens are issued for. */
    public function resource(): string
    {
        return $this->publicUrl . '/mcp';
    }

    public function resourceMetadataUrl(): string
    {
        return $this->publicUrl . '/.well-known/oauth-protected-resource/mcp';
    }

    // Discovery -----------------------------------------------------------

    /** @return array<string, mixed> */
    public function protectedResourceMetadata(): array
    {
        return [
            'resource' => $this->resource(),
            'authorization_servers' => [$this->issuer()],
            'scopes_supported' => [self::SCOPE],
            'bearer_methods_supported' => ['header'],
            'resource_name' => 'Estafette',
        ];
    }

    /** @return array<string, mixed> */
    public function authorizationServerMetadata(): array
    {
        return [
            'issuer' => $this->issuer(),
            'authorization_endpoint' => $this->publicUrl . '/authorize',
            'token_endpoint' => $this->publicUrl . '/token',
            'registration_endpoint' => $this->publicUrl . '/register',
            'revocation_endpoint' => $this->publicUrl . '/revoke',
            'scopes_supported' => [self::SCOPE, 'offline_access'],
            'response_types_supported' => ['code'],
            'response_modes_supported' => ['query'],
            'grant_types_supported' => ['authorization_code', 'refresh_token'],
            'code_challenge_methods_supported' => ['S256'],
            'token_endpoint_auth_methods_supported' => ['none', 'client_secret_post', 'client_secret_basic'],
            'revocation_endpoint_auth_methods_supported' => ['none', 'client_secret_post', 'client_secret_basic'],
            'client_id_metadata_document_supported' => true,
            'authorization_response_iss_parameter_supported' => true,
        ];
    }

    // Protecting the MCP endpoint -----------------------------------------

    /**
     * Returns the token record when the request carries a valid access token
     * issued for this server, or null.
     *
     * @return array<string, mixed>|null
     */
    public function authenticate(Request $request): ?array
    {
        $token = $request->bearerToken();
        if ($token === null) {
            return null;
        }
        $row = $this->store->token($token, 'access');
        if ($row === null || $row['revoked'] === 1 || $row['expires_at'] <= time() || $row['resource'] !== $this->resource()) {
            return null;
        }

        return $row;
    }

    public function challenge(Request $request): Response
    {
        $header = sprintf('Bearer resource_metadata="%s", scope="%s"', $this->resourceMetadataUrl(), self::SCOPE);
        if ($request->bearerToken() !== null) {
            $header .= ', error="invalid_token", error_description="The access token is invalid or expired"';
        }

        return Response::json(
            ['jsonrpc' => '2.0', 'error' => ['code' => -32001, 'message' => 'Authorization required']],
            401,
            ['WWW-Authenticate' => $header],
        );
    }

    // Dynamic Client Registration (RFC 7591) ------------------------------

    public function register(Request $request): Response
    {
        if ($request->method !== 'POST') {
            return Response::empty(405, ['Allow' => 'POST']);
        }
        if ($this->store->countEvents('register', 3600, $request->clientIp) >= 10 || $this->store->countEvents('register', 3600) >= 30) {
            return self::jsonError(new OAuthError('invalid_request', 'Too many registrations, try again later.', 429));
        }
        if ($this->store->countClients('dcr') >= self::MAX_DCR_CLIENTS) {
            return self::jsonError(new OAuthError('invalid_request', 'Too many registered clients. The owner can remove old ones with "php bin/estafette clients --prune".', 403));
        }
        $data = json_decode($request->body, true);
        if (!is_array($data)) {
            return self::jsonError(new OAuthError('invalid_client_metadata', 'The body must be a JSON object.'));
        }
        try {
            $redirectUris = self::validRedirectUris($data['redirect_uris'] ?? null, 'invalid_redirect_uri');
            $method = $data['token_endpoint_auth_method'] ?? 'client_secret_basic';
            if (!in_array($method, ['none', 'client_secret_post', 'client_secret_basic'], true)) {
                throw new OAuthError('invalid_client_metadata', 'Supported token_endpoint_auth_method values: none, client_secret_post, client_secret_basic.');
            }
            $grants = $data['grant_types'] ?? ['authorization_code'];
            if (!is_array($grants) || array_diff($grants, ['authorization_code', 'refresh_token']) !== []) {
                throw new OAuthError('invalid_client_metadata', 'Supported grant_types: authorization_code, refresh_token.');
            }
            $responseTypes = $data['response_types'] ?? ['code'];
            if (!is_array($responseTypes) || array_diff($responseTypes, ['code']) !== []) {
                throw new OAuthError('invalid_client_metadata', 'Only the "code" response type is supported.');
            }
        } catch (OAuthError $e) {
            return self::jsonError($e);
        }
        $name = self::cleanName($data['client_name'] ?? null);

        $clientId = 'est_client_' . self::random(16);
        $secret = $method === 'none' ? null : 'est_secret_' . self::random(32);
        $this->store->saveClient($clientId, $secret === null ? null : Store::hash($secret), $name, $redirectUris, $method, 'dcr');
        $this->store->recordEvent('register', $request->clientIp);

        $response = [
            'client_id' => $clientId,
            'client_id_issued_at' => time(),
            'client_name' => $name,
            'redirect_uris' => $redirectUris,
            'token_endpoint_auth_method' => $method,
            'grant_types' => array_values(array_unique([...$grants, 'refresh_token'])),
            'response_types' => ['code'],
        ];
        if ($secret !== null) {
            $response['client_secret'] = $secret;
            $response['client_secret_expires_at'] = 0;
        }

        return Response::json($response, 201);
    }

    // Authorization endpoint ----------------------------------------------

    public function authorize(Request $request): Response
    {
        if ($request->method !== 'GET' && $request->method !== 'POST') {
            return Response::empty(405, ['Allow' => 'GET, POST']);
        }
        $this->store->prune();

        $page = $this->page->forRequest($request);
        $params = $request->method === 'POST' ? $this->signedParams($request) : self::authorizeParams($request->query);
        if ($params === null) {
            return $page->error('expired');
        }

        // Errors that must not be sent to the redirect URI: show them here.
        try {
            $client = $this->client((string) ($params['client_id'] ?? ''));
        } catch (OAuthError) {
            return $page->error('unknown_client');
        }
        $redirectUri = $this->redirectUriFor($client, $params['redirect_uri'] ?? null);
        if ($redirectUri === null) {
            return $page->error('bad_redirect');
        }
        $state = $params['state'] ?? null;

        // Errors that go back to the client.
        if (($params['response_type'] ?? null) !== 'code') {
            return $this->redirectError($redirectUri, $state, 'unsupported_response_type', 'Only response_type=code is supported.');
        }
        $challenge = (string) ($params['code_challenge'] ?? '');
        if (!preg_match('/^[A-Za-z0-9\-._~]{43,128}$/', $challenge) || ($params['code_challenge_method'] ?? null) !== 'S256') {
            return $this->redirectError($redirectUri, $state, 'invalid_request', 'PKCE with code_challenge_method=S256 is required.');
        }
        if (!$this->isOurResource($params['resource'] ?? null)) {
            return $this->redirectError($redirectUri, $state, 'invalid_target', 'The resource parameter does not name this server.');
        }
        if (!$this->owner->isSet()) {
            return $page->error('no_password');
        }

        $form = $this->sign($params + ['redirect_uri' => $redirectUri]);
        if ($request->method === 'GET') {
            return $page->consent($client, $redirectUri, $form);
        }

        if ($request->input('decision') !== 'allow') {
            return $this->redirectError($redirectUri, $state, 'access_denied', 'The owner refused the connection.');
        }
        if ($this->loginBlocked($request->clientIp)) {
            return $page->consent($client, $redirectUri, $form, 'blocked');
        }
        if (!$this->owner->verify((string) $request->input('password'))) {
            $this->store->recordEvent('login_failed', $request->clientIp);

            return $page->consent($client, $redirectUri, $form, 'wrong_password', 5 - $this->store->countEvents('login_failed', 900, $request->clientIp));
        }

        $code = 'est_code_' . self::random(32);
        $this->store->saveCode($code, $client['client_id'], $redirectUri, $challenge, $this->resource(), self::SCOPE, self::CODE_TTL);

        return Response::redirect(self::withQuery($redirectUri, array_filter([
            'code' => $code,
            'state' => is_string($state) ? $state : null,
            'iss' => $this->issuer(),
        ], static fn ($v) => $v !== null)));
    }

    // Token endpoint ------------------------------------------------------

    public function token(Request $request): Response
    {
        if ($request->method !== 'POST') {
            return Response::empty(405, ['Allow' => 'POST']);
        }
        try {
            $client = $this->authenticateClient($request);
        } catch (OAuthError $e) {
            return self::jsonError($e);
        }

        // Client metadata may require HTTPS. Only lock after authentication.
        return $this->store->transaction(function () use ($request, $client): Response {
            try {
                return match ($request->input('grant_type')) {
                    'authorization_code' => $this->exchangeCode($request, $client),
                    'refresh_token' => $this->refresh($request, $client),
                    default => throw new OAuthError('unsupported_grant_type', 'Supported grant types: authorization_code, refresh_token.'),
                };
            } catch (OAuthError $e) {
                // Commit deliberate invalidations, including replay revocations.
                return self::jsonError($e);
            }
        });
    }

    /** @param array<string, mixed> $client */
    private function exchangeCode(Request $request, array $client): Response
    {
        $code = (string) $request->input('code');
        $row = $code === '' ? null : $this->store->consumeCode($code);
        if ($row === null) {
            throw new OAuthError('invalid_grant', 'Unknown authorization code.');
        }
        if ($row['used'] === 1) {
            // Used twice: someone else may hold it. Cancel what the first use gave.
            $this->store->revokeFamily($row['code_hash']);
            throw new OAuthError('invalid_grant', 'This authorization code was already used.');
        }
        if ($row['expires_at'] <= time()) {
            throw new OAuthError('invalid_grant', 'The authorization code has expired.');
        }
        if (!hash_equals($row['client_id'], $client['client_id'])) {
            throw new OAuthError('invalid_grant', 'The authorization code was issued to another client.');
        }
        $redirectUri = $request->input('redirect_uri');
        if ($redirectUri !== null && $redirectUri !== $row['redirect_uri']) {
            throw new OAuthError('invalid_grant', 'redirect_uri does not match the authorization request.');
        }
        $verifier = (string) $request->input('code_verifier');
        if (!preg_match('/^[A-Za-z0-9\-._~]{43,128}$/', $verifier) || !hash_equals($row['challenge'], self::base64url(hash('sha256', $verifier, true)))) {
            throw new OAuthError('invalid_grant', 'PKCE verification failed.');
        }
        if (!$this->isOurResource($request->input('resource'))) {
            throw new OAuthError('invalid_target', 'The resource parameter does not name this server.');
        }

        return $this->issueTokens($client['client_id'], $row['code_hash']);
    }

    /** @param array<string, mixed> $client */
    private function refresh(Request $request, array $client): Response
    {
        $token = (string) $request->input('refresh_token');
        $row = $token === '' ? null : $this->store->token($token, 'refresh');
        if ($row === null || !hash_equals($row['client_id'], $client['client_id'])) {
            throw new OAuthError('invalid_grant', 'Unknown refresh token.');
        }
        if ($row['revoked'] === 1 || !$this->store->revokeToken($row['token_hash'])) {
            // A rotated token came back: it was copied. Cut the whole connection.
            $this->store->revokeFamily($row['family']);
            throw new OAuthError('invalid_grant', 'This refresh token is no longer valid.');
        }
        if ($row['expires_at'] <= time()) {
            throw new OAuthError('invalid_grant', 'The refresh token has expired.');
        }
        if (!$this->isOurResource($request->input('resource'))) {
            throw new OAuthError('invalid_target', 'The resource parameter does not name this server.');
        }

        return $this->issueTokens($client['client_id'], $row['family']);
    }

    private function issueTokens(string $clientId, string $family): Response
    {
        $access = 'est_at_' . self::random(32);
        $refresh = 'est_rt_' . self::random(32);
        $this->store->saveToken($access, 'access', $clientId, $this->resource(), self::SCOPE, $family, self::ACCESS_TTL);
        $this->store->saveToken($refresh, 'refresh', $clientId, $this->resource(), self::SCOPE, $family, self::REFRESH_TTL);

        return Response::json([
            'access_token' => $access,
            'token_type' => 'Bearer',
            'expires_in' => self::ACCESS_TTL,
            'refresh_token' => $refresh,
            'scope' => self::SCOPE,
        ], 200, ['Pragma' => 'no-cache']);
    }

    // Revocation (RFC 7009) -----------------------------------------------

    public function revoke(Request $request): Response
    {
        if ($request->method !== 'POST') {
            return Response::empty(405, ['Allow' => 'POST']);
        }
        try {
            $client = $this->authenticateClient($request);
        } catch (OAuthError $e) {
            return self::jsonError($e);
        }
        $token = (string) $request->input('token');
        foreach (['refresh', 'access'] as $kind) {
            $row = $token === '' ? null : $this->store->token($token, $kind);
            if ($row !== null && hash_equals($row['client_id'], $client['client_id'])) {
                $this->store->revokeFamily($row['family']);
            }
        }

        return Response::empty(200, ['Cache-Control' => 'no-store']);
    }

    // Clients -------------------------------------------------------------

    /**
     * A registered client, or a client identified by its metadata document URL.
     *
     * @return array<string, mixed>
     */
    private function client(string $clientId): array
    {
        if ($clientId === '' || strlen($clientId) > 2000) {
            throw new OAuthError('invalid_client', 'Unknown client.', 401);
        }
        $client = $this->store->client($clientId);
        if ($client !== null && ($client['source'] !== 'cimd' || ($client['expires_at'] ?? 0) > time())) {
            return $client;
        }
        if (!str_starts_with($clientId, 'https://')) {
            throw new OAuthError('invalid_client', 'Unknown client.', 401);
        }

        return $this->fetchClientMetadata($clientId);
    }

    /** @return array<string, mixed> */
    private function fetchClientMetadata(string $url): array
    {
        $parts = parse_url($url);
        $path = $parts['path'] ?? '';
        if ($parts === false || $path === '' || $path === '/' || isset($parts['fragment']) || isset($parts['user']) || preg_match('#/\.\.?(/|$)#', $path)) {
            throw new OAuthError('invalid_client', 'The client id is not a valid metadata document URL.', 401);
        }
        if ($this->store->countEvents('cimd_fetch', 3600) >= 60) {
            throw new OAuthError('invalid_client', 'Too many unknown clients, try again later.', 401);
        }
        $this->store->recordEvent('cimd_fetch', '-');
        $fetched = $this->fetcher->fetch($url);
        $data = json_decode($fetched['body'], true);
        if (!is_array($data) || ($data['client_id'] ?? null) !== $url) {
            throw new OAuthError('invalid_client', 'The client metadata document does not match its URL.', 401);
        }
        $redirectUris = self::validRedirectUris($data['redirect_uris'] ?? null, 'invalid_client');
        $name = self::cleanName($data['client_name'] ?? null);
        $ttl = max(300, min(86400, $fetched['max_age'] ?? 3600));
        // Metadata clients are public clients: PKCE protects the code exchange.
        $this->store->saveClient($url, null, $name, $redirectUris, 'none', 'cimd', time() + $ttl);

        return $this->store->client($url) ?? throw new OAuthError('server_error', 'Could not store the client.', 500);
    }

    /** @return array<string, mixed> */
    private function authenticateClient(Request $request): array
    {
        $clientId = $request->input('client_id');
        $secret = $request->input('client_secret');
        $basic = $request->header('authorization');
        if ($basic !== null && preg_match('/^Basic\s+(.+)$/i', $basic, $m)) {
            $decoded = base64_decode($m[1], true);
            if ($decoded === false || !str_contains($decoded, ':')) {
                throw new OAuthError('invalid_client', 'Malformed client credentials.', 401);
            }
            [$basicId, $basicSecret] = explode(':', $decoded, 2);
            $clientId = urldecode($basicId);
            $secret = urldecode($basicSecret);
        }
        $client = $this->client((string) $clientId);
        if ($client['secret_hash'] !== null) {
            if (!is_string($secret) || !hash_equals($client['secret_hash'], Store::hash($secret))) {
                throw new OAuthError('invalid_client', 'Client authentication failed.', 401);
            }
        }

        return $client;
    }

    /**
     * The redirect URI to use: exact match with a registered one, or any port
     * for loopback addresses (RFC 8252), as native apps such as Claude Code need.
     *
     * @param array<string, mixed> $client
     */
    private function redirectUriFor(array $client, mixed $requested): ?string
    {
        $registered = $client['redirect_uris'];
        if ($requested === null || $requested === '') {
            return count($registered) === 1 ? $registered[0] : null;
        }
        if (!is_string($requested)) {
            return null;
        }
        foreach ($registered as $uri) {
            if ($uri === $requested || self::sameLoopback($uri, $requested)) {
                return $requested;
            }
        }

        return null;
    }

    private static function sameLoopback(string $registered, string $requested): bool
    {
        $a = parse_url($registered);
        $b = parse_url($requested);
        if ($a === false || $b === false || ($a['scheme'] ?? '') !== 'http' || ($b['scheme'] ?? '') !== 'http') {
            return false;
        }
        $loopback = ['localhost', '127.0.0.1', '[::1]'];
        if (!in_array($a['host'] ?? '', $loopback, true) || ($a['host'] ?? '') !== ($b['host'] ?? '')) {
            return false;
        }

        return ($a['path'] ?? '/') === ($b['path'] ?? '/') && ($a['query'] ?? '') === ($b['query'] ?? '') && !isset($b['fragment']);
    }

    /** @return list<string> */
    private static function validRedirectUris(mixed $uris, string $error): array
    {
        if (!is_array($uris) || $uris === [] || count($uris) > 10 || !array_is_list($uris)) {
            throw new OAuthError($error, 'redirect_uris must list between 1 and 10 URIs.');
        }
        foreach ($uris as $uri) {
            $parts = is_string($uri) && strlen($uri) <= 2000 ? parse_url($uri) : false;
            if ($parts === false || !isset($parts['scheme'], $parts['host']) || isset($parts['fragment'])) {
                throw new OAuthError($error, 'Each redirect URI must be an absolute URL without fragment.');
            }
            $loopback = in_array($parts['host'], ['localhost', '127.0.0.1', '[::1]'], true);
            if ($parts['scheme'] !== 'https' && !($parts['scheme'] === 'http' && $loopback)) {
                throw new OAuthError($error, 'Redirect URIs must use https (http is allowed for localhost only).');
            }
        }

        return array_values(array_unique($uris));
    }

    // Helpers -------------------------------------------------------------

    private function isOurResource(mixed $resource): bool
    {
        if ($resource === null || $resource === '') {
            return true;
        }
        if (!is_string($resource)) {
            return false;
        }
        $canonical = self::canonical($resource);

        return $canonical === $this->resource() || $canonical === $this->issuer();
    }

    private function loginBlocked(string $ip): bool
    {
        return $this->store->countEvents('login_failed', 900, $ip) >= 5 || $this->store->countEvents('login_failed', 3600) >= 20;
    }

    /**
     * @param array<string, mixed> $source
     * @return array<string, string>
     */
    private static function authorizeParams(array $source): array
    {
        $params = [];
        foreach (['response_type', 'client_id', 'redirect_uri', 'state', 'code_challenge', 'code_challenge_method', 'resource', 'scope'] as $key) {
            if (is_string($source[$key] ?? null) && strlen($source[$key]) <= 4000) {
                $params[$key] = $source[$key];
            }
        }

        return $params;
    }

    /**
     * The consent form carries the request back, signed so it cannot be
     * altered between the page and the answer.
     *
     * @param array<string, string> $params
     * @return array<string, string>
     */
    private function sign(array $params): array
    {
        $params = self::authorizeParams($params);
        $params['issued_at'] = (string) time();
        ksort($params);
        $params['signature'] = hash_hmac('sha256', http_build_query($params), $this->secretKey);

        return $params;
    }

    /** @return array<string, string>|null */
    private function signedParams(Request $request): ?array
    {
        $params = self::authorizeParams($request->form);
        $issuedAt = $request->input('issued_at');
        $signature = $request->input('signature');
        if (!is_string($issuedAt) || !ctype_digit($issuedAt) || !is_string($signature)) {
            return null;
        }
        $params['issued_at'] = $issuedAt;
        ksort($params);
        $expected = hash_hmac('sha256', http_build_query($params), $this->secretKey);
        if (!hash_equals($expected, $signature) || (int) $issuedAt < time() - self::FORM_TTL) {
            return null;
        }
        unset($params['issued_at']);

        return $params;
    }

    private function redirectError(string $redirectUri, mixed $state, string $error, string $description): Response
    {
        return Response::redirect(self::withQuery($redirectUri, array_filter([
            'error' => $error,
            'error_description' => $description,
            'state' => is_string($state) ? $state : null,
            'iss' => $this->issuer(),
        ], static fn ($v) => $v !== null)));
    }

    /** @param array<string, string> $query */
    private static function withQuery(string $uri, array $query): string
    {
        return $uri . (str_contains($uri, '?') ? '&' : '?') . http_build_query($query, '', '&', PHP_QUERY_RFC3986);
    }

    private static function jsonError(OAuthError $e): Response
    {
        $headers = $e->status === 401 ? ['WWW-Authenticate' => 'Basic realm="estafette"'] : [];

        return Response::json(['error' => $e->error, 'error_description' => $e->getMessage()], $e->status, $headers);
    }

    private static function cleanName(mixed $name): string
    {
        $name = is_string($name) ? trim(preg_replace('/[\x00-\x1F\x7F]/u', '', $name) ?? '') : '';

        return $name === '' ? 'Unnamed client' : mb_substr($name, 0, 100);
    }

    public static function canonical(string $url): string
    {
        $parts = parse_url(trim($url));
        if ($parts === false || !isset($parts['scheme'], $parts['host'])) {
            return rtrim(trim($url), '/');
        }
        $canonical = strtolower($parts['scheme']) . '://' . strtolower($parts['host']);
        if (isset($parts['port'])) {
            $canonical .= ':' . $parts['port'];
        }

        return $canonical . rtrim($parts['path'] ?? '', '/');
    }

    private static function random(int $bytes): string
    {
        return self::base64url(random_bytes($bytes));
    }

    private static function base64url(string $bytes): string
    {
        return rtrim(strtr(base64_encode($bytes), '+/', '-_'), '=');
    }
}
