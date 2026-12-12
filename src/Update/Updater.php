<?php

declare(strict_types=1);

namespace Estafette\Update;

/**
 * Installs a newer release from the settings page, without a terminal.
 *
 * 1. downloads estafette-<version>.zip from GitHub Releases,
 * 2. checks its SHA-256 against the one GitHub publishes for the file,
 * 3. unpacks it next to the installation, checks it holds that version,
 * 4. moves each part of the current code (src, vendor, public...) to a
 *    backup folder and puts the new one in its place: renames only, so the
 *    switch takes a moment, and config.php, storage/ and any file of your
 *    own are never touched,
 * 5. asks the new code for a page; if it fails, puts the backup back.
 *
 * The backup of the previous version is kept, so the settings page can
 * restore it. Docker and git installations are updated their own way.
 */
final class Updater
{
    /** Never replaced, whatever an archive holds. */
    private const KEEP = ['config.php', 'storage', '.git', '.update', 'dist'];
    private const MAX_ZIP = 100_000_000;

    /** @var \Closure(string, string): void downloads a URL to a file */
    private \Closure $download;

    /** @var \Closure(string): string fetches a small text file */
    private \Closure $fetchText;

    /**
     * @param (\Closure(): ?int)|null $healthCheck HTTP status of a page served by the new code, null if it cannot be asked
     */
    public function __construct(
        private readonly string $root,
        private readonly string $storagePath,
        private readonly string $currentVersion,
        ?\Closure $download = null,
        ?\Closure $fetchText = null,
        private readonly ?\Closure $healthCheck = null,
    ) {
        $this->download = $download ?? static function (string $url, string $file): void {
            if (Http::get($url, 120, self::MAX_ZIP, $file)['status'] !== 200) {
                throw new UpdateException('download', 'The archive could not be downloaded.');
            }
        };
        $this->fetchText = $fetchText ?? static function (string $url): string {
            $response = Http::get($url, 10, 10_000);

            return $response['status'] === 200 ? $response['body'] : '';
        };
    }

    /** Why this installation cannot update itself ('docker', 'git', 'zip', 'writable'), or null. */
    public function blocker(): ?string
    {
        return match (true) {
            getenv('ESTAFETTE_DOCKER') === '1' => 'docker',
            is_dir($this->root . '/.git') => 'git',
            !class_exists(\ZipArchive::class) => 'zip',
            !is_writable($this->root) || !is_writable(dirname($this->workDir())) => 'writable',
            default => null,
        };
    }

    /** The version kept in the backup, which restore() can put back. */
    public function backupVersion(): ?string
    {
        $version = @file_get_contents($this->workDir() . '/backup/.version');

        return is_string($version) && is_dir($this->workDir() . '/backup') ? trim($version) : null;
    }

    /**
     * @param array{version: string, zip: string, sha256: ?string, sha256_url: ?string} $release
     * @throws UpdateException
     */
    public function install(array $release): void
    {
        // Loaded now: once the files are swapped, they would come from the new version.
        class_exists(UpdateException::class);
        class_exists(Http::class);
        $blocker = $this->blocker();
        if ($blocker !== null) {
            throw new UpdateException($blocker);
        }
        $version = $release['version'];
        if (!version_compare($version, $this->currentVersion, '>')) {
            throw new UpdateException('up_to_date');
        }
        $this->withLock(function () use ($release, $version): void {
            @set_time_limit(600);
            ignore_user_abort(true);
            $work = $this->workDir();
            self::remove($work . '/new');
            @mkdir($work . '/new', 0700, true);
            @file_put_contents($work . '/.htaccess', "Require all denied\n");

            $expected = $this->expectedSha256($release);
            $zip = $work . '/estafette-' . $version . '.zip';
            ($this->download)($release['zip'], $zip);
            if (!is_file($zip) || !hash_equals($expected, (string) hash_file('sha256', $zip))) {
                @unlink($zip);
                throw new UpdateException('checksum');
            }
            $source = $this->unpack($zip, $work . '/new', $version);
            @unlink($zip);

            self::remove($work . '/backup');
            @mkdir($work . '/backup', 0700, true);
            $entries = self::entries($source);
            $this->swap($source, $entries, $work . '/backup');
            file_put_contents($work . '/backup/.entries', json_encode($entries));
            file_put_contents($work . '/backup/.version', $this->currentVersion);
            self::resetOpcache();

            $status = $this->healthCheck !== null ? ($this->healthCheck)() : null;
            if ($status !== null && $status >= 500) {
                $this->swapBack($work . '/backup', $work . '/new/failed');
                self::resetOpcache();
                throw new UpdateException('health', 'The new version answered ' . $status . ' and was taken back.');
            }
            self::remove($work . '/new');
        });
    }

    /** Puts the previous version back (the one in the backup). */
    public function restore(): void
    {
        if ($this->backupVersion() === null) {
            throw new UpdateException('no_backup');
        }
        $this->withLock(function (): void {
            $work = $this->workDir();
            self::remove($work . '/new');
            @mkdir($work . '/new/current', 0700, true);
            $this->swapBack($work . '/backup', $work . '/new/current');
            self::remove($work . '/backup');
            self::remove($work . '/new');
            self::resetOpcache();
        });
    }

    /** Where downloads and the backup go: in storage/ when it is on the same disk (renames stay instant). */
    public function workDir(): string
    {
        $root = @stat($this->root);
        $storage = @stat($this->storagePath);
        if ($root !== false && $storage !== false && $root['dev'] === $storage['dev']) {
            return $this->storagePath . '/update';
        }

        return $this->root . '/.update';
    }

    private function expectedSha256(array $release): string
    {
        $sha = $release['sha256'] ?? null;
        if (!is_string($sha) && is_string($release['sha256_url'] ?? null)) {
            $sha = preg_match('/^\s*([a-f0-9]{64})\b/i', ($this->fetchText)($release['sha256_url']), $m) ? strtolower($m[1]) : null;
        }
        if (!is_string($sha) || !preg_match('/^[a-f0-9]{64}$/', $sha)) {
            throw new UpdateException('no_checksum');
        }

        return $sha;
    }

    /** Unpacks the archive and returns its estafette/ folder, once sure it is that version. */
    private function unpack(string $zip, string $target, string $version): string
    {
        $archive = new \ZipArchive();
        if ($archive->open($zip) !== true) {
            throw new UpdateException('archive');
        }
        for ($i = 0; $i < $archive->numFiles; $i++) {
            $name = (string) $archive->getNameIndex($i);
            if (!str_starts_with($name, 'estafette/') || str_contains($name, '..') || str_contains($name, '\\') || str_contains($name, ':')) {
                $archive->close();
                throw new UpdateException('archive', 'Unexpected path in the archive: ' . $name);
            }
        }
        if (!$archive->extractTo($target)) {
            $archive->close();
            throw new UpdateException('writable');
        }
        $archive->close();
        $source = $target . '/estafette';
        $application = (string) @file_get_contents($source . '/src/Application.php');
        if (!is_file($source . '/vendor/autoload.php') || !str_contains($application, "VERSION = '" . $version . "'")) {
            throw new UpdateException('archive', 'The archive does not hold version ' . $version . '.');
        }

        return $source;
    }

    /** Moves each current part to $backup and the new one in its place; undoes it all on the first failure. */
    /** @param list<string> $entries */
    private function swap(string $source, array $entries, string $backup): void
    {
        $done = [];
        try {
            foreach ($entries as $entry) {
                $current = $this->root . '/' . $entry;
                $saved = false;
                if (file_exists($current) || is_link($current)) {
                    if (!@rename($current, $backup . '/' . $entry)) {
                        throw new UpdateException('writable', 'Could not move ' . $entry . '.');
                    }
                    $saved = true;
                }
                if (!@rename($source . '/' . $entry, $current)) {
                    if ($saved) {
                        @rename($backup . '/' . $entry, $current);
                    }
                    throw new UpdateException('writable', 'Could not install ' . $entry . '.');
                }
                $done[] = [$entry, $saved];
            }
        } catch (UpdateException $e) {
            foreach (array_reverse($done) as [$entry, $saved]) {
                @rename($this->root . '/' . $entry, $source . '/' . $entry);
                if ($saved) {
                    @rename($backup . '/' . $entry, $this->root . '/' . $entry);
                }
            }
            throw $e;
        }
    }

    /** Puts the backup back: the parts the update installed go to $aside. */
    private function swapBack(string $backup, string $aside): void
    {
        @mkdir($aside, 0700, true);
        $installed = json_decode((string) @file_get_contents($backup . '/.entries'), true);
        $installed = is_array($installed) ? array_filter($installed, static fn ($n): bool => is_string($n) && !str_contains($n, '/') && !in_array($n, ['.', '..', ...self::KEEP], true)) : [];
        foreach (array_unique(array_merge(self::entries($backup), $installed)) as $entry) {
            $current = $this->root . '/' . $entry;
            if (file_exists($current) || is_link($current)) {
                @rename($current, $aside . '/' . $entry);
            }
            if (file_exists($backup . '/' . $entry)) {
                @rename($backup . '/' . $entry, $current);
            }
        }
    }

    /** @return list<string> */
    private static function entries(string $dir): array
    {
        $names = is_dir($dir) ? (scandir($dir) ?: []) : [];

        return array_values(array_filter($names, static fn (string $n): bool => !in_array($n, ['.', '..', '.version', '.entries', ...self::KEEP], true)));
    }

    private function withLock(\Closure $work): void
    {
        $dir = $this->workDir();
        if (!is_dir($dir) && !@mkdir($dir, 0700, true)) {
            throw new UpdateException('writable');
        }
        $lock = @fopen($dir . '/update.lock', 'c');
        if ($lock === false) {
            throw new UpdateException('writable');
        }
        if (!flock($lock, LOCK_EX | LOCK_NB)) {
            fclose($lock);
            throw new UpdateException('busy');
        }
        try {
            $work();
        } finally {
            flock($lock, LOCK_UN);
            fclose($lock);
        }
    }

    private static function resetOpcache(): void
    {
        if (function_exists('opcache_reset')) {
            @opcache_reset();
        }
        clearstatcache(true);
    }

    private static function remove(string $path): void
    {
        if (is_link($path) || is_file($path)) {
            @unlink($path);

            return;
        }
        if (!is_dir($path)) {
            return;
        }
        foreach (scandir($path) ?: [] as $name) {
            if ($name !== '.' && $name !== '..') {
                self::remove($path . '/' . $name);
            }
        }
        @rmdir($path);
    }
}
