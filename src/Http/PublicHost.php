<?php

declare(strict_types=1);

namespace Estafette\Http;

/**
 * Outgoing HTTPS requests to addresses chosen by a client (metadata
 * documents, webhooks) must never reach the server's own network.
 */
final class PublicHost
{
    /**
     * Resolves the host to one public IP address, or returns null.
     * The caller connects to that address, so DNS cannot change in between.
     */
    public static function resolve(string $host): ?string
    {
        $host = trim($host, '[]');
        $candidates = filter_var($host, FILTER_VALIDATE_IP) !== false ? [$host] : (gethostbynamel($host) ?: []);
        foreach ($candidates as $ip) {
            if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) !== false) {
                return $ip;
            }
        }

        return null;
    }
}
