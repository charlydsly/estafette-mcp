<?php

declare(strict_types=1);

namespace Estafette\Update;

/**
 * Small HTTPS client for the updates, with PHP streams only (no curl
 * needed): reads the GitHub API and downloads a release archive,
 * following GitHub's redirect to its file server.
 */
final class Http
{
    /**
     * @return array{status: int, body: string}
     * @throws UpdateException when the server cannot be reached
     */
    public static function get(string $url, int $timeout = 10, int $maxBytes = 2_000_000, ?string $saveTo = null): array
    {
        if (!str_starts_with($url, 'https://')) {
            throw new UpdateException('network', 'Only https addresses are allowed.');
        }
        $context = stream_context_create([
            'http' => [
                'method' => 'GET',
                'header' => "User-Agent: Estafette\r\nAccept: application/vnd.github+json, application/octet-stream\r\n",
                'timeout' => $timeout,
                'follow_location' => 1,
                'max_redirects' => 5,
                'ignore_errors' => true,
            ],
            'ssl' => ['verify_peer' => true, 'verify_peer_name' => true],
        ]);
        $in = @fopen($url, 'rb', false, $context);
        if ($in === false) {
            throw new UpdateException('network', 'GitHub could not be reached.');
        }
        $status = 0;
        $expected = null;
        foreach (stream_get_meta_data($in)['wrapper_data'] ?? [] as $line) {
            if (is_string($line) && preg_match('#^HTTP/\S+ (\d{3})#', $line, $m)) {
                $status = (int) $m[1]; // the last one wins, after redirects
                $expected = null;
            } elseif (is_string($line) && preg_match('/^Content-Length:\s*(\d+)\s*$/i', $line, $m)) {
                $expected = (int) $m[1];
            }
        }
        $out = $saveTo !== null ? @fopen($saveTo, 'wb') : null;
        if ($out === false) {
            fclose($in);
            throw new UpdateException('writable', 'The download could not be saved.');
        }
        $body = '';
        $size = 0;
        try {
            while (!feof($in)) {
                $chunk = fread($in, 65536);
                if ($chunk === false || ($chunk === '' && (!feof($in) || stream_get_meta_data($in)['timed_out']))) {
                    throw new UpdateException('network', 'The download stopped before completion.');
                }
                $size += strlen($chunk);
                if ($size > $maxBytes) {
                    throw new UpdateException('download', 'The file is larger than expected.');
                }
                if ($out === null) {
                    $body .= $chunk;
                } elseif (fwrite($out, $chunk) !== strlen($chunk)) {
                    throw new UpdateException('writable', 'The download could not be saved.');
                }
            }
            if ($expected !== null && $size !== $expected) {
                throw new UpdateException('network', 'Unexpected download length.');
            }
            if ($out !== null && !fflush($out)) {
                throw new UpdateException('writable', 'The download could not be saved.');
            }
        } finally {
            fclose($in);
            if ($out !== null) {
                fclose($out);
            }
        }

        return ['status' => $status, 'body' => $body];
    }
}
