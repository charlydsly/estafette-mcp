<?php

declare(strict_types=1);

namespace Estafette\Events;

use Estafette\Http\PublicHost;

/**
 * Posts webhooks over HTTPS, to public addresses only, without following
 * redirects, with a short timeout. Works with plain PHP streams.
 */
final class HttpsWebhookClient implements WebhookClient
{
    private const TIMEOUT = 5;
    private const MAX_RESPONSE = 16_384;

    public function post(string $url, array $headers, string $body): array
    {
        $parts = parse_url($url);
        $host = $parts['host'] ?? '';
        if (($parts['scheme'] ?? '') !== 'https' || $host === '' || isset($parts['user']) || isset($parts['pass'])) {
            throw new WebhookException('invalid_url', 'The callback must be an https URL.');
        }
        $ip = PublicHost::resolve($host) ?? throw new WebhookException('invalid_url', 'The callback host must resolve to a public address.');
        $port = (int) ($parts['port'] ?? 443);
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
            $text = strtolower((string) $errstr);
            $reason = match (true) {
                str_contains($text, 'timed out') => 'timeout',
                str_contains($text, 'ssl') || str_contains($text, 'certificate') || str_contains($text, 'crypto') => 'tls_error',
                default => 'connection_refused',
            };
            throw new WebhookException($reason, 'The callback endpoint could not be reached.');
        }
        stream_set_timeout($socket, self::TIMEOUT);
        $lines = ['POST ' . $path . ' HTTP/1.0', 'Host: ' . $host, 'User-Agent: Estafette', 'Connection: close', 'Content-Length: ' . strlen($body)];
        foreach ($headers as $name => $value) {
            $lines[] = $name . ': ' . str_replace(["\r", "\n"], '', $value);
        }
        @fwrite($socket, implode("\r\n", $lines) . "\r\n\r\n" . $body);

        $raw = '';
        $deadline = microtime(true) + self::TIMEOUT;
        while (!feof($socket) && strlen($raw) < self::MAX_RESPONSE && microtime(true) < $deadline) {
            $chunk = fread($socket, 4096);
            if ($chunk === false || ($chunk === '' && stream_get_meta_data($socket)['timed_out'])) {
                break;
            }
            $raw .= $chunk;
        }
        fclose($socket);
        if (!preg_match('#^HTTP/\d(?:\.\d)? (\d{3})#', $raw, $m)) {
            throw new WebhookException('timeout', 'The callback endpoint did not answer.');
        }
        $split = strpos($raw, "\r\n\r\n");

        return ['status' => (int) $m[1], 'body' => $split === false ? '' : substr($raw, $split + 4)];
    }
}
