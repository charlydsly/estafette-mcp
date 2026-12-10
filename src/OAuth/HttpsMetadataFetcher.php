<?php

declare(strict_types=1);

namespace Estafette\OAuth;

/**
 * Fetches a client metadata document over HTTPS with the protections the
 * CIMD draft asks for: HTTPS only, public addresses only (no access to the
 * server's local network), no redirects, short timeout, small size.
 *
 * The host is resolved once and the connection goes to that address, so a
 * DNS answer cannot change between the check and the request.
 */
final class HttpsMetadataFetcher implements MetadataFetcher
{
    private const MAX_BYTES = 65_536;
    private const TIMEOUT = 5;

    public function fetch(string $url): array
    {
        $parts = parse_url($url);
        $host = $parts['host'] ?? '';
        if (($parts['scheme'] ?? '') !== 'https' || $host === '' || isset($parts['user']) || isset($parts['pass'])) {
            throw new OAuthError('invalid_client', 'The client id must be an https URL.');
        }
        $port = (int) ($parts['port'] ?? 443);
        $ip = self::publicAddress($host);
        $path = ($parts['path'] ?? '/') . (isset($parts['query']) ? '?' . $parts['query'] : '');

        $context = stream_context_create(['ssl' => [
            'peer_name' => $host,
            'SNI_enabled' => true,
            'verify_peer' => true,
            'verify_peer_name' => true,
        ]]);
        $target = 'ssl://' . (str_contains($ip, ':') ? '[' . $ip . ']' : $ip) . ':' . $port;
        $socket = @stream_socket_client($target, $errno, $errstr, self::TIMEOUT, STREAM_CLIENT_CONNECT, $context);
        if ($socket === false) {
            throw new OAuthError('invalid_client', 'The client metadata document could not be reached.');
        }
        stream_set_timeout($socket, self::TIMEOUT);
        fwrite($socket, "GET $path HTTP/1.0\r\nHost: $host\r\nAccept: application/json\r\nUser-Agent: Estafette\r\nConnection: close\r\n\r\n");
        $raw = '';
        $deadline = microtime(true) + self::TIMEOUT;
        while (!feof($socket) && strlen($raw) <= self::MAX_BYTES + 8192 && microtime(true) < $deadline) {
            $chunk = fread($socket, 8192);
            if ($chunk === false || ($chunk === '' && stream_get_meta_data($socket)['timed_out'])) {
                break;
            }
            $raw .= $chunk;
        }
        fclose($socket);

        $split = strpos($raw, "\r\n\r\n");
        if ($split === false) {
            throw new OAuthError('invalid_client', 'The client metadata document could not be read.');
        }
        $head = substr($raw, 0, $split);
        $body = substr($raw, $split + 4);
        if (!preg_match('#^HTTP/1\.[01] 200\b#', $head)) {
            throw new OAuthError('invalid_client', 'The client metadata document was not found (no redirects are followed).');
        }
        if (strlen($body) > self::MAX_BYTES) {
            throw new OAuthError('invalid_client', 'The client metadata document is too large.');
        }
        $maxAge = preg_match('/^cache-control:.*\bmax-age=(\d+)/im', $head, $m) ? (int) $m[1] : null;

        return ['body' => $body, 'max_age' => $maxAge];
    }

    private static function publicAddress(string $host): string
    {
        $host = trim($host, '[]');
        $candidates = filter_var($host, FILTER_VALIDATE_IP) !== false ? [$host] : (gethostbynamel($host) ?: []);
        foreach ($candidates as $ip) {
            if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) !== false) {
                return $ip;
            }
        }
        throw new OAuthError('invalid_client', 'The client metadata host must resolve to a public address.');
    }
}
