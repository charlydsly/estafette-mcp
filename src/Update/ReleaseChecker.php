<?php

declare(strict_types=1);

namespace Estafette\Update;

/**
 * Finds out whether a newer Estafette is published on GitHub.
 *
 * The answer is kept in storage/update-check.json for 12 hours (one hour
 * after a failure), so the settings page asks GitHub at most twice a day.
 * While the installed version is a preview (0.6.0-alpha), previews count;
 * a stable version only looks at stable releases.
 */
final class ReleaseChecker
{
    public const REPOSITORY = 'charlydsly/estafette-mcp';
    public const CACHE_FILE = 'update-check.json';
    private const TTL = 43200;
    private const TTL_ERROR = 3600;

    /** @var \Closure(string): array{status: int, body: string} */
    private \Closure $fetch;

    /** @param (\Closure(string): array{status: int, body: string})|null $fetch */
    public function __construct(
        private readonly string $currentVersion,
        private readonly string $storagePath,
        ?\Closure $fetch = null,
        private readonly ?\Closure $clock = null,
    ) {
        $this->fetch = $fetch ?? static fn (string $url): array => Http::get($url, 5);
    }

    /**
     * @return array{checked_at: int, error: ?string, latest: ?array{version: string, url: string, zip: string, sha256: ?string, sha256_url: ?string}}
     */
    public function status(bool $force = false): array
    {
        $now = $this->now();
        $cache = $this->cache();
        if (!$force && $cache !== null) {
            $ttl = $cache['error'] === null ? self::TTL : self::TTL_ERROR;
            if ($cache['checked_at'] > $now - $ttl && $cache['checked_at'] <= $now) {
                return $cache;
            }
        }
        try {
            $status = ['checked_at' => $now, 'error' => null, 'latest' => $this->fetchLatest()];
        } catch (UpdateException $e) {
            $status = ['checked_at' => $now, 'error' => $e->reason, 'latest' => $cache['latest'] ?? null];
        }
        if (is_dir($this->storagePath)) {
            @file_put_contents($this->storagePath . '/' . self::CACHE_FILE, json_encode($status, JSON_UNESCAPED_SLASHES), LOCK_EX);
        }

        return $status;
    }

    /** Never contact GitHub on the MCP handshake path. */
    public function cachedUpdateVersion(): ?string
    {
        $cache = $this->cache();
        $now = $this->now();
        if ($cache === null || $cache['error'] !== null || $cache['checked_at'] <= $now - self::TTL
            || $cache['checked_at'] > $now) {
            return null;
        }

        return $this->newer($cache)['version'] ?? null;
    }

    /** The newer release, or null when the installed version is the latest. */
    public function newer(array $status): ?array
    {
        $latest = $status['latest'] ?? null;

        return is_array($latest) && version_compare($latest['version'], $this->currentVersion, '>') ? $latest : null;
    }

    /** @return ?array{version: string, url: string, zip: string, sha256: ?string, sha256_url: ?string} */
    private function fetchLatest(): ?array
    {
        $response = ($this->fetch)('https://api.github.com/repos/' . self::REPOSITORY . '/releases?per_page=20');
        $releases = $response['status'] === 200 ? json_decode($response['body'], true) : null;
        if (!is_array($releases)) {
            throw new UpdateException('network', 'GitHub answered ' . $response['status'] . '.');
        }
        $previews = str_contains($this->currentVersion, '-');
        $best = null;
        foreach ($releases as $release) {
            if (!is_array($release) || ($release['draft'] ?? true) !== false || (!$previews && ($release['prerelease'] ?? false))) {
                continue;
            }
            $version = ltrim((string) ($release['tag_name'] ?? ''), 'v');
            if (!$this->acceptsVersion($version)) {
                continue;
            }
            $zip = null;
            $sha256 = null;
            $sha256Url = null;
            foreach (is_array($release['assets'] ?? null) ? $release['assets'] : [] as $asset) {
                $name = (string) ($asset['name'] ?? '');
                $url = (string) ($asset['browser_download_url'] ?? '');
                if (!str_starts_with($url, 'https://github.com/' . self::REPOSITORY . '/releases/download/')) {
                    continue;
                }
                if ($name === 'estafette-' . $version . '.zip') {
                    $zip = $url;
                    $digest = (string) ($asset['digest'] ?? '');
                    $sha256 = preg_match('/^sha256:([a-f0-9]{64})$/', $digest, $m) ? $m[1] : null;
                } elseif ($name === 'estafette-' . $version . '.zip.sha256') {
                    $sha256Url = $url;
                }
            }
            if ($zip === null || ($best !== null && version_compare($version, $best['version'], '<='))) {
                continue;
            }
            $best = ['version' => $version, 'url' => (string) ($release['html_url'] ?? ''), 'zip' => $zip, 'sha256' => $sha256, 'sha256_url' => $sha256Url];
        }

        return $best;
    }

    private function acceptsVersion(mixed $version): bool
    {
        return is_string($version) && preg_match('/^\d+\.\d+\.\d+(-[0-9A-Za-z.]+)?$/D', $version) === 1
            && (str_contains($this->currentVersion, '-') || !str_contains($version, '-'));
    }

    private function cache(): ?array
    {
        $raw = @file_get_contents($this->storagePath . '/' . self::CACHE_FILE);
        $data = is_string($raw) ? json_decode($raw, true) : null;

        if (isset($data['latest']) && !$this->acceptsVersion($data['latest']['version'] ?? null)) {
            return null;
        }

        return is_array($data) && is_int($data['checked_at'] ?? null) && array_key_exists('latest', $data)
            ? ['checked_at' => $data['checked_at'], 'error' => is_string($data['error'] ?? null) ? $data['error'] : null, 'latest' => is_array($data['latest']) ? $data['latest'] : null]
            : null;
    }

    private function now(): int
    {
        return $this->clock !== null ? ($this->clock)() : time();
    }
}
