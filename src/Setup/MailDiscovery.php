<?php

declare(strict_types=1);

namespace Estafette\Setup;

use Estafette\Http\PublicHost;

/**
 * Finds the IMAP and SMTP servers of an email address, the way mail apps do:
 *
 * 0. the servers of well-known providers (Providers);
 * 1. the autoconfig document many hosts publish (cPanel, Plesk, Thunderbird
 *    format) at autoconfig.<domain> or <domain>/.well-known/autoconfig;
 * 2. DNS SRV records (RFC 6186, RFC 8314);
 * 3. the usual names: mail.<domain>, imap.<domain>, <domain>.
 *
 * Each candidate is then probed (connection and IMAP greeting only, never a
 * login), so a wrong guess costs nothing and the password is sent once.
 *
 * When only the IMAP server is known (typed by hand, or guessed), findSmtp()
 * looks for the sending server the same way: smtp.<rest of the IMAP name>,
 * smtp.<domain>, then the IMAP server itself, on ports 465 then 587.
 */
final class MailDiscovery
{
    /** @var \Closure(string): ?string */
    private \Closure $fetch;
    /** @var \Closure(string, int): list<array{target: string, port: int, pri: int}> */
    private \Closure $srv;
    /** @var \Closure(string, int, string): bool */
    private \Closure $probe;
    /** @var \Closure(string, int, string): bool */
    private \Closure $smtpProbe;

    /**
     * @param \Closure(string): ?string|null $fetch GET an https URL, body or null
     * @param \Closure(string, int): list<array{target: string, port: int, pri: int}>|null $srv
     * @param \Closure(string, int, string): bool|null $probe host, port, encryption: an IMAP server answers there
     * @param \Closure(string, int, string): bool|null $smtpProbe host, port, encryption: an SMTP server answers there
     */
    public function __construct(?\Closure $fetch = null, ?\Closure $srv = null, ?\Closure $probe = null, ?\Closure $smtpProbe = null)
    {
        $this->fetch = $fetch ?? self::httpsGet(...);
        $this->srv = $srv ?? static function (string $name, int $type): array {
            $records = @dns_get_record($name, $type);

            return is_array($records) ? array_map(static fn (array $r): array => [
                'target' => rtrim((string) ($r['target'] ?? ''), '.'),
                'port' => (int) ($r['port'] ?? 0),
                'pri' => (int) ($r['pri'] ?? 0),
            ], $records) : [];
        };
        $this->probe = $probe ?? self::imapAnswers(...);
        $this->smtpProbe = $smtpProbe ?? self::smtpAnswers(...);
    }

    /**
     * The sending server, when only the IMAP one is known.
     *
     * @return array{host: string, port: int, encryption: string}|null
     */
    public function findSmtp(string $email, string $imapHost): ?array
    {
        $at = strrpos($email, '@');
        $domain = $at === false ? '' : strtolower(substr($email, $at + 1));
        $imapHost = strtolower($imapHost);
        $hosts = [];
        // imap.mail.ovh.net -> smtp.mail.ovh.net, mail.example.com -> smtp.example.com
        if (preg_match('/^(?:imap4?|imaps|mail|mx)\.(.+\..+)$/', $imapHost, $m)) {
            $hosts[] = 'smtp.' . $m[1];
        }
        if ($domain !== '') {
            $hosts[] = 'smtp.' . $domain;
        }
        $hosts[] = $imapHost;
        if ($domain !== '') {
            $hosts[] = 'mail.' . $domain;
        }
        foreach (array_unique($hosts) as $host) {
            foreach ([[465, 'ssl'], [587, 'starttls']] as [$port, $encryption]) {
                if (($this->smtpProbe)($host, $port, $encryption)) {
                    return ['host' => $host, 'port' => $port, 'encryption' => $encryption];
                }
            }
        }

        return null;
    }

    /**
     * @return array{imap: array{host: string, port: int, encryption: string}, smtp: ?array{host: string, port: int, encryption: string}, username: ?string, source: string}|null
     */
    public function discover(string $email): ?array
    {
        $at = strrpos($email, '@');
        if ($at === false) {
            return null;
        }
        $domain = strtolower(substr($email, $at + 1));
        if (!preg_match('/^[a-z0-9.-]+\.[a-z]{2,}$/', $domain)) {
            return null;
        }

        foreach ($this->candidates($email, $domain) as $candidate) {
            $imap = $candidate['imap'];
            if (($this->probe)($imap['host'], $imap['port'], $imap['encryption'])) {
                return $candidate;
            }
        }

        return null;
    }

    /**
     * @return list<array{imap: array{host: string, port: int, encryption: string}, smtp: ?array{host: string, port: int, encryption: string}, username: ?string, source: string}>
     */
    public function candidates(string $email, string $domain): array
    {
        $out = [];
        // Well-known providers first: most publish no autoconfig document.
        $known = Providers::find($domain);
        if ($known !== null && $known['imap'] !== null) {
            $out[] = ['imap' => $known['imap'], 'smtp' => $known['smtp'], 'username' => null, 'source' => 'provider'];
        }
        foreach ([
            'https://autoconfig.' . $domain . '/mail/config-v1.1.xml?emailaddress=' . rawurlencode($email),
            'https://' . $domain . '/.well-known/autoconfig/mail/config-v1.1.xml?emailaddress=' . rawurlencode($email),
        ] as $url) {
            $xml = ($this->fetch)($url);
            if ($xml !== null && ($parsed = self::parseAutoconfig($xml, $email)) !== null) {
                $out[] = $parsed + ['source' => 'autoconfig'];
                break;
            }
        }

        $srvImap = $this->bestSrv('_imaps._tcp.' . $domain, 'ssl') ?? $this->bestSrv('_imap._tcp.' . $domain, 'starttls');
        if ($srvImap !== null) {
            $out[] = [
                'imap' => $srvImap,
                'smtp' => $this->bestSrv('_submissions._tcp.' . $domain, 'ssl') ?? $this->bestSrv('_submission._tcp.' . $domain, 'starttls'),
                'username' => null,
                'source' => 'dns',
            ];
        }

        foreach (['mail.' . $domain, 'imap.' . $domain, $domain] as $host) {
            $out[] = ['imap' => ['host' => $host, 'port' => 993, 'encryption' => 'ssl'], 'smtp' => null, 'username' => null, 'source' => 'guess'];
        }

        return $out;
    }

    /**
     * Reads a Thunderbird-format autoconfig document.
     *
     * @return array{imap: array{host: string, port: int, encryption: string}, smtp: ?array{host: string, port: int, encryption: string}, username: ?string}|null
     */
    public static function parseAutoconfig(string $xml, string $email): ?array
    {
        if (strlen($xml) > 65_536 || stripos($xml, '<!DOCTYPE') !== false || stripos($xml, '<!ENTITY') !== false) {
            return null;
        }
        $previous = libxml_use_internal_errors(true);
        $doc = simplexml_load_string($xml, \SimpleXMLElement::class, LIBXML_NONET);
        libxml_use_internal_errors($previous);
        if ($doc === false) {
            return null;
        }
        $pick = static function (iterable $servers, string $type): ?array {
            $best = null;
            foreach ($servers as $server) {
                if (strtolower((string) $server['type']) !== $type) {
                    continue;
                }
                $socket = strtoupper(trim((string) $server->socketType));
                $encryption = match ($socket) {
                    'SSL' => 'ssl',
                    'STARTTLS' => 'starttls',
                    default => null,
                };
                $host = strtolower(trim((string) $server->hostname));
                $port = (int) $server->port;
                if ($encryption === null || !preg_match('/^[a-z0-9.-]+$/', $host) || $port < 1 || $port > 65535) {
                    continue; // Never plain text.
                }
                $candidate = ['host' => $host, 'port' => $port, 'encryption' => $encryption, 'username' => trim((string) $server->username)];
                // Implicit TLS first (RFC 8314).
                if ($best === null || ($best['encryption'] !== 'ssl' && $encryption === 'ssl')) {
                    $best = $candidate;
                }
            }

            return $best;
        };
        $provider = $doc->emailProvider ?? null;
        if ($provider === null) {
            return null;
        }
        $imap = $pick($provider->incomingServer, 'imap');
        if ($imap === null) {
            return null;
        }
        $smtp = $pick($provider->outgoingServer, 'smtp');
        $localPart = substr($email, 0, (int) strrpos($email, '@'));
        $username = strtr($imap['username'], ['%EMAILADDRESS%' => $email, '%EMAILLOCALPART%' => $localPart]);

        return [
            'imap' => ['host' => $imap['host'], 'port' => $imap['port'], 'encryption' => $imap['encryption']],
            'smtp' => $smtp === null ? null : ['host' => $smtp['host'], 'port' => $smtp['port'], 'encryption' => $smtp['encryption']],
            'username' => $username === '' || str_contains($username, '%') ? null : $username,
        ];
    }

    /** @return array{host: string, port: int, encryption: string}|null */
    private function bestSrv(string $name, string $encryption): ?array
    {
        $records = array_filter(($this->srv)($name, DNS_SRV), static fn (array $r): bool => $r['target'] !== '' && $r['port'] > 0);
        if ($records === []) {
            return null;
        }
        usort($records, static fn (array $a, array $b): int => $a['pri'] <=> $b['pri']);

        return ['host' => strtolower($records[0]['target']), 'port' => $records[0]['port'], 'encryption' => $encryption];
    }

    private static function httpsGet(string $url): ?string
    {
        $parts = parse_url($url);
        $host = $parts['host'] ?? '';
        $ip = PublicHost::resolve($host);
        if ($ip === null) {
            return null;
        }
        $context = stream_context_create(['ssl' => ['peer_name' => $host, 'SNI_enabled' => true, 'verify_peer' => true, 'verify_peer_name' => true]]);
        $socket = @stream_socket_client('ssl://' . (str_contains($ip, ':') ? '[' . $ip . ']' : $ip) . ':443', $errno, $errstr, 4, STREAM_CLIENT_CONNECT, $context);
        if ($socket === false) {
            return null;
        }
        stream_set_timeout($socket, 4);
        $path = ($parts['path'] ?? '/') . (isset($parts['query']) ? '?' . $parts['query'] : '');
        fwrite($socket, "GET $path HTTP/1.0\r\nHost: $host\r\nUser-Agent: Estafette\r\nAccept: application/xml, text/xml\r\nConnection: close\r\n\r\n");
        $raw = '';
        $deadline = microtime(true) + 4;
        while (!feof($socket) && strlen($raw) < 80_000 && microtime(true) < $deadline) {
            $chunk = fread($socket, 8192);
            if ($chunk === false || ($chunk === '' && stream_get_meta_data($socket)['timed_out'])) {
                break;
            }
            $raw .= $chunk;
        }
        fclose($socket);
        if (!preg_match('#^HTTP/1\.[01] 200\b#', $raw) || ($split = strpos($raw, "\r\n\r\n")) === false) {
            return null;
        }

        return substr($raw, $split + 4);
    }

    private static function imapAnswers(string $host, int $port, string $encryption): bool
    {
        if (PublicHost::resolve($host) === null && !in_array($host, ['localhost', '127.0.0.1'], true)) {
            return false;
        }
        try {
            $client = \Estafette\Imap\ImapClient::connect($host, $port, $encryption, true, 6);
            $client->logout();

            return true;
        } catch (\Estafette\Imap\ImapException) {
            return false;
        }
    }

    /** Connection and SMTP greeting (220) only: nothing is sent. */
    private static function smtpAnswers(string $host, int $port, string $encryption): bool
    {
        if (PublicHost::resolve($host) === null) {
            return false;
        }
        $context = stream_context_create(['ssl' => ['peer_name' => $host, 'SNI_enabled' => true, 'verify_peer' => true, 'verify_peer_name' => true]]);
        $socket = @stream_socket_client(($encryption === 'ssl' ? 'ssl://' : 'tcp://') . $host . ':' . $port, $errno, $errstr, 4, STREAM_CLIENT_CONNECT, $context);
        if ($socket === false) {
            return false;
        }
        stream_set_timeout($socket, 4);
        $greeting = (string) fgets($socket, 512);
        @fwrite($socket, "QUIT\r\n");
        fclose($socket);

        return str_starts_with($greeting, '220');
    }
}
