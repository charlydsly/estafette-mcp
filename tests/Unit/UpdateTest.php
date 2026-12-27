<?php

declare(strict_types=1);

namespace Estafette\Tests\Unit;

use Estafette\Application;
use Estafette\Config;
use Estafette\Tools\CheckUpdates;
use Estafette\Update\ReleaseChecker;
use Estafette\Update\UpdateException;
use Estafette\Update\Updater;
use PHPUnit\Framework\TestCase;

final class UpdateTest extends TestCase
{
    private string $dir;
    private string $root;

    protected function setUp(): void
    {
        $this->dir = sys_get_temp_dir() . '/estafette-update-' . bin2hex(random_bytes(4));
        $this->root = $this->dir . '/estafette';
        self::files($this->root, [
            'src/Application.php' => "<?php const VERSION = '0.6.0-alpha';",
            'vendor/autoload.php' => '<?php // old',
            'public/index.php' => '<?php // old',
            'gone.txt' => 'only in the old version',
            'config.php' => '<?php return ["mine" => true];',
            'storage/estafette.sqlite' => 'data',
            'my-notes.txt' => 'a file of the user',
        ]);
    }

    protected function tearDown(): void
    {
        self::remove($this->dir);
    }

    // Release checker --------------------------------------------------------

    private static function release(string $tag, bool $prerelease = false, bool $draft = false, ?string $digest = null, string $owner = 'charlydsly/estafette-mcp'): array
    {
        $version = ltrim($tag, 'v');

        return ['tag_name' => $tag, 'prerelease' => $prerelease, 'draft' => $draft, 'html_url' => 'https://github.com/' . $owner . '/releases/tag/' . $tag,
            'assets' => [['name' => 'estafette-' . $version . '.zip', 'digest' => $digest ?? 'sha256:' . str_repeat('a', 64),
                'browser_download_url' => 'https://github.com/' . $owner . '/releases/download/' . $tag . '/estafette-' . $version . '.zip']]];
    }

    public function testDoubleDigitCandidateIsOfferedAfterRc9(): void
    {
        $releases = [self::release('v1.0.0-rc.9', true), self::release('v1.0.0-rc.10', true)];
        $old = $this->checker('1.0.0-rc.9', $releases);
        self::assertSame('1.0.0-rc.10', $old->newer($old->status(true))['version']);
        $current = $this->checker('1.0.0-rc.10', array_reverse($releases));
        self::assertNull($current->newer($current->status(true)));
    }

    public function testCandidateIsOfferedOnlyToPreviewInstallations(): void
    {
        $release = self::release('v1.0.0-rc.1', true);
        $preview = $this->checker('0.9.0-alpha', [$release]);
        self::assertSame('1.0.0-rc.1', $preview->newer($preview->status(true))['version']);
        $stable = $this->checker('0.9.0', [$release]);
        self::assertNull($stable->newer($stable->status(true)));
        $candidate = $this->checker('1.0.0-rc.1', [self::release('v1.0.0'), $release]);
        self::assertSame('1.0.0', $candidate->newer($candidate->status(true))['version']);
    }

    private function checker(string $current, array $releases, int &$calls = 0, int $status = 200, int $now = 1_000_000): ReleaseChecker
    {
        return new ReleaseChecker($current, $this->root . '/storage', function () use ($releases, &$calls, $status): array {
            $calls++;

            return ['status' => $status, 'body' => json_encode($releases)];
        }, static fn (): int => $now);
    }

    public function testFindsTheNewestVersionAndPreviewsOnlyFromAPreview(): void
    {
        $releases = [self::release('v0.8.0-alpha', draft: true), self::release('v0.7.0-alpha', true), self::release('v0.6.0-alpha', true),
            self::release('v0.9.0', owner: 'someone/else'), self::release('v0.5.0')];

        $alpha = $this->checker('0.6.0-alpha', $releases);
        $newer = $alpha->newer($alpha->status());
        self::assertSame('0.7.0-alpha', $newer['version'], 'drafts and archives of other repositories are left out');
        self::assertSame(str_repeat('a', 64), $newer['sha256']);

        $stable = $this->checker('0.5.0', $releases);
        self::assertNull($stable->newer($stable->status(true)), 'a stable installation does not get previews');
        $old = $this->checker('0.6.0-alpha', [self::release('v0.6.0-alpha', true)]);
        self::assertNull($old->newer($old->status(true)));
    }

    public function testAsksGitHubAtMostTwiceADay(): void
    {
        $calls = 0;
        $this->checker('0.6.0-alpha', [self::release('v0.7.0-alpha', true)], $calls)->status();
        $this->checker('0.6.0-alpha', [], $calls, 200, 1_000_000 + 3600)->status();
        self::assertSame(1, $calls);
        $later = $this->checker('0.6.0-alpha', [], $calls, 500, 1_000_000 + 50_000)->status();
        self::assertSame(2, $calls);
        self::assertSame('network', $later['error']);
        self::assertSame('0.7.0-alpha', $later['latest']['version'], 'a failure keeps what was known');
    }

    public function testAgentUsesOnlyFreshCachedNoticesAndHonoursOptOut(): void
    {
        $config = ['storage_path' => $this->root . '/storage', 'access' => 'read'];
        $app = new Application(Config::fromArray($config));
        $calls = 0;
        $checker = $this->checker(Application::VERSION, [self::release('v9.1.0')], $calls, 200, time());
        self::assertNull($checker->cachedUpdateVersion());
        self::assertSame(0, $calls);
        $result = (new CheckUpdates($checker))->call([]);
        self::assertTrue($result['update_available']);
        self::assertSame('9.1.0', $result['latest_version']);
        self::assertStringContainsString('9.1.0', $app->instructions());
        $names = static fn (Application $a) => array_map(static fn ($tool) => $tool->name(), $a->tools());
        self::assertContains('check_updates', $names($app));
        $disabled = new Application(Config::fromArray($config + ['updates' => ['check' => false]]));
        self::assertNotContains('check_updates', $names($disabled));
        self::assertStringNotContainsString('9.1.0', $disabled->instructions());
        $offline = $this->checker(Application::VERSION, [], $calls, 503, time() + 50000);
        self::assertNull($offline->cachedUpdateVersion());
        $failed = (new CheckUpdates($offline))->call([]);
        self::assertNull($failed['update_available']);
        self::assertSame('network', $failed['error']);
        self::assertSame(2, $calls);
    }

    // Updater ----------------------------------------------------------------

    /** @param array<string, string> $files */
    private function zip(array $files): string
    {
        $path = $this->dir . '/release.zip';
        $zip = new \ZipArchive();
        $zip->open($path, \ZipArchive::CREATE | \ZipArchive::OVERWRITE);
        foreach ($files as $name => $content) {
            $zip->addFromString($name, $content);
        }
        $zip->close();

        return $path;
    }

    private function newRelease(?array $files = null): array
    {
        $zip = $this->zip($files ?? [
            'estafette/src/Application.php' => "<?php const VERSION = '0.7.0-alpha';",
            'estafette/vendor/autoload.php' => '<?php // new',
            'estafette/public/index.php' => '<?php // new',
            'estafette/added.txt' => 'new file',
        ]);

        return ['version' => '0.7.0-alpha', 'zip' => 'https://github.com/x.zip', 'sha256' => hash_file('sha256', $zip), 'sha256_url' => null];
    }

    private function updater(?int $health = 200): Updater
    {
        $zip = $this->dir . '/release.zip';

        return new Updater($this->root, $this->root . '/storage', '0.6.0-alpha',
            static function (string $url, string $file) use ($zip): void {
                copy($zip, $file);
            }, null, static fn (): ?int => $health);
    }

    private function assertOldVersion(): void
    {
        self::assertSame('<?php // old', file_get_contents($this->root . '/vendor/autoload.php'));
        self::assertFileExists($this->root . '/gone.txt');
        self::assertFileDoesNotExist($this->root . '/added.txt');
        $this->assertUserFilesKept();
    }

    private function assertUserFilesKept(): void
    {
        self::assertSame('<?php return ["mine" => true];', file_get_contents($this->root . '/config.php'));
        self::assertSame('data', file_get_contents($this->root . '/storage/estafette.sqlite'));
        self::assertSame('a file of the user', file_get_contents($this->root . '/my-notes.txt'));
    }

    public function testInstallsKeepingTheSettingsAndCanGoBack(): void
    {
        $updater = $this->updater();
        self::assertNull($updater->blocker());
        $updater->install($this->newRelease());

        self::assertSame('<?php // new', file_get_contents($this->root . '/vendor/autoload.php'));
        self::assertStringContainsString('0.7.0-alpha', (string) file_get_contents($this->root . '/src/Application.php'));
        self::assertFileExists($this->root . '/added.txt');
        $this->assertUserFilesKept();
        self::assertSame('0.6.0-alpha', $updater->backupVersion());

        $updater->restore();
        $this->assertOldVersion();
        self::assertNull($updater->backupVersion());
    }

    public function testChangesNothingWhenTheFingerprintDiffers(): void
    {
        $release = ['sha256' => str_repeat('0', 64)] + $this->newRelease();
        $this->expectUpdateError('checksum', fn () => $this->updater()->install($release));
        $this->assertOldVersion();
    }

    public function testRefusesAnArchiveWithoutAFingerprint(): void
    {
        $release = ['sha256' => null] + $this->newRelease();
        $this->expectUpdateError('no_checksum', fn () => $this->updater()->install($release));
        $this->assertOldVersion();
    }

    public function testRefusesAnArchiveOfAnotherVersionOrWithStrangePaths(): void
    {
        $wrong = $this->newRelease(['estafette/src/Application.php' => "<?php const VERSION = '0.5.0';", 'estafette/vendor/autoload.php' => '']);
        $this->expectUpdateError('archive', fn () => $this->updater()->install($wrong));
        $evil = $this->newRelease(['estafette/../config.php' => 'pwned', 'estafette/src/Application.php' => "VERSION = '0.7.0-alpha'"]);
        $this->expectUpdateError('archive', fn () => $this->updater()->install($evil));
        $this->assertOldVersion();
    }

    public function testPutsTheOldVersionBackWhenTheNewOneFails(): void
    {
        $this->expectUpdateError('health', fn () => $this->updater(500)->install($this->newRelease()));
        $this->assertOldVersion();
    }

    public function testInterruptedDownloadDoesNotReplaceCodeOrLeavePartialZip(): void
    {
        $updater = new Updater($this->root, $this->root . '/storage', '0.6.0-alpha',
            static function ($url, $file): void {
                file_put_contents($file, 'partial download');
                throw new UpdateException('download');
            });
        $this->expectUpdateError('download', fn () => $updater->install($this->newRelease()));
        self::assertSame([], glob($updater->workDir() . '/*.zip'));
        $this->assertOldVersion();
    }

    public function testFailedHealthProbeRestoresCodeAndKeepsEarlierBackup(): void
    {
        $updater = $this->updater();
        $updater->install($this->newRelease());
        $release = ['version' => '0.8.0-alpha'] + $this->newRelease([
            'estafette/src/Application.php' => "<?php const VERSION = '0.8.0-alpha';",
            'estafette/vendor/autoload.php' => '<?php // candidate',
            'estafette/public/index.php' => '<?php // candidate',
        ]);
        $second = new Updater($this->root, $this->root . '/storage', '0.7.0-alpha',
            fn ($url, $file) => copy($this->dir . '/release.zip', $file),
            null, static fn () => throw new \RuntimeException('Probe failed'));
        $this->expectUpdateError('health', fn () => $second->install($release));
        self::assertSame('<?php // new', file_get_contents($this->root . '/vendor/autoload.php'));
        self::assertSame('0.6.0-alpha', $second->backupVersion());
        $second->restore();
        $this->assertOldVersion();
    }

    public function testHealthFailureCannotRestoreTheSameBackupTwice(): void
    {
        $updater = $this->updater(503);
        $this->expectUpdateError('health', fn () => $updater->install($this->newRelease()));
        self::assertNull($updater->backupVersion());
        $this->expectUpdateError('no_backup', fn () => $updater->restore());
        $this->assertOldVersion();
    }

    public function testIncompleteBackupLeavesRunningVersionAndBackupAlone(): void
    {
        $updater = $this->updater();
        $updater->install($this->newRelease());
        $backup = $updater->workDir() . '/backup';
        rename($backup . '/vendor', $this->dir . '/saved');
        $this->expectUpdateError('no_backup', fn () => $updater->restore());
        self::assertFileExists($backup . '/src/Application.php');
        self::assertSame('<?php // new', file_get_contents($this->root . '/vendor/autoload.php'));
        rename($this->dir . '/saved', $backup . '/vendor');
        $updater->restore();
        $this->assertOldVersion();
    }

    public function testInvalidManifestStopsRestoreBeforeMovingAnything(): void
    {
        $updater = $this->updater();
        $updater->install($this->newRelease());
        $backup = $updater->workDir() . '/backup';
        file_put_contents($backup . '/.entries', '["config.php"]');
        $this->expectUpdateError('no_backup', fn () => $updater->restore());
        self::assertFileExists($backup . '/vendor/autoload.php');
        self::assertFileExists($this->root . '/added.txt');
        $this->assertUserFilesKept();
    }

    public function testLegacyBackupCanStillBeRestored(): void
    {
        $updater = $this->updater();
        $updater->install($this->newRelease());
        unlink($updater->workDir() . '/backup/.original');
        $updater->restore();
        $this->assertOldVersion();
    }

    public function testIncompleteReleaseIsCleanedUpBeforeAnySwap(): void
    {
        $updater = $this->updater();
        $release = $this->newRelease([
            'estafette/src/Application.php' => "<?php const VERSION = '0.7.0-alpha';",
            'estafette/vendor/autoload.php' => '<?php',
        ]);
        $this->expectUpdateError('archive', fn () => $updater->install($release));
        self::assertDirectoryDoesNotExist($updater->workDir() . '/new');
        self::assertSame([], glob($updater->workDir() . '/*.zip'));
        $this->assertOldVersion();
    }

    private function expectUpdateError(string $reason, \Closure $run): void
    {
        try {
            $run();
            self::fail('Expected the update to fail with ' . $reason);
        } catch (UpdateException $e) {
            self::assertSame($reason, $e->reason);
        }
    }

    // Helpers ----------------------------------------------------------------

    /** @param array<string, string> $files */
    private static function files(string $root, array $files): void
    {
        foreach ($files as $name => $content) {
            @mkdir(dirname($root . '/' . $name), 0700, true);
            file_put_contents($root . '/' . $name, $content);
        }
    }

    private static function remove(string $path): void
    {
        if (is_file($path) || is_link($path)) {
            unlink($path);

            return;
        }
        foreach (is_dir($path) ? array_diff(scandir($path) ?: [], ['.', '..']) : [] as $name) {
            self::remove($path . '/' . $name);
        }
        @rmdir($path);
    }
}
