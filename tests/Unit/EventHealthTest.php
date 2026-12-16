<?php

declare(strict_types=1);

namespace Estafette\Tests\Unit;

use Estafette\Application;
use Estafette\Config;
use Estafette\Events\EventHealth;
use Estafette\Events\EventStore;
use PHPUnit\Framework\TestCase;

final class EventHealthTest extends TestCase
{
    private string $dir;
    private Application $app;
    private EventStore $store;

    protected function setUp(): void
    {
        $this->dir = sys_get_temp_dir() . '/estafette-health-' . bin2hex(random_bytes(5));
        $this->app = new Application(Config::fromArray([
            'storage_path' => $this->dir,
            'account' => ['email' => 'you@example.com'],
            'events' => ['folders' => ['INBOX', 'Private']],
        ]));
        $this->store = $this->app->eventStore();
    }

    protected function tearDown(): void
    {
        foreach (glob($this->dir . '/*') ?: [] as $file) {
            unlink($file);
        }
        rmdir($this->dir);
    }

    public function testHeartbeatAndIndividualFoldersWithoutExposingErrors(): void
    {
        self::assertContains('never_started', EventHealth::report($this->app)['issues']);
        $this->store->watcherSeen('error', true, 'Private sensitive details');
        $this->store->saveState('inbox', 1, 50);
        $report = EventHealth::report($this->app);
        self::assertSame(['imap_error', 'folders_stale'], $report['issues']);
        self::assertSame(1, $report['stale_folders']);
        self::assertStringNotContainsString('Private', json_encode($report));
        $this->store->watcherSeen('polling');
        $this->store->saveState('private', 5, 0);
        self::assertTrue(EventHealth::report($this->app)['ok']);
        self::assertSame(['no_active_webhook'], EventHealth::report($this->app, true)['issues']);
        self::assertSame(['heartbeat_invalid', 'folders_stale'], EventHealth::report($this->app, false, time() + 200)['issues']);
    }

    public function testRetriesAreNotOverdueUntilAfterTheGracePeriod(): void
    {
        $this->app->oauthStore()->saveToken(bin2hex(random_bytes(32)), 'access', 'client', 'https://example.org/mcp', 'mail', 'family', 3600);
        $now = time();
        $this->store->saveSubscription('sub', 'client', 'https://example.org/hook', 'mail.received', '{}', 'inbox', 'placeholder', $now + 600);
        $this->store->enqueue('sub', 1);
        $this->store->deliveryRetry('sub', 1, 1, $now + 60, 'Private');
        $report = EventHealth::report($this->app, true, $now + 240);
        self::assertSame(['active' => 1, 'pending' => 1, 'overdue' => 0, 'failed' => 0], $report['webhooks']);
        self::assertStringNotContainsString('example.org', json_encode($report));
        self::assertContains('webhook_overdue', EventHealth::report($this->app, true, $now + 241)['issues']);
        $this->store->deliveryDone('sub', 1, 'failed', 5);
        self::assertContains('webhook_failed', EventHealth::report($this->app)['issues']);
        self::assertContains('no_active_webhook', EventHealth::report($this->app, true, $now + 601)['issues']);
    }

    public function testDisabledAndInvalidRoutineAreDistinct(): void
    {
        $config = $this->app->config()->all();
        $config['events']['enabled'] = false;
        self::assertSame(['events_disabled'], EventHealth::report(new Application(Config::fromArray($config)))['issues']);
        $config['events']['enabled'] = true;
        $config['events']['claude_routine'] = ['url' => 'invalid'];
        self::assertContains('routine_invalid', EventHealth::report(new Application(Config::fromArray($config)))['issues']);
    }

    public function testMonitoringCommandReturnsMachineReadableStatus(): void
    {
        $path = $this->dir . '/fixture.php';
        file_put_contents($path, '<?php return ' . var_export($this->app->config()->all(), true) . ';');
        foreach ([1, 0] as $expected) {
            $process = proc_open([PHP_BINARY, dirname(__DIR__, 2) . '/bin/estafette', 'events', '--health'],
                [1 => ['pipe', 'w']], $pipes, null, ['ESTAFETTE_CONFIG' => $path] + getenv());
            $result = json_decode(stream_get_contents($pipes[1]), true, flags: JSON_THROW_ON_ERROR);
            fclose($pipes[1]);
            self::assertSame($expected, proc_close($process));
            self::assertSame($expected === 0, $result['ok']);
            $this->store->watcherSeen('idle');
            $this->store->saveState('inbox', 1, 0);
            $this->store->saveState('private', 1, 0);
        }
    }
}
