<?php

declare(strict_types=1);

namespace Estafette\Tests\Integration;

use Estafette\Application;
use Estafette\Config;
use Estafette\Imap\ImapClient;
use Estafette\Imap\ImapException;
use Estafette\Imap\Literal;
use Estafette\Tests\Support\FakeWebhooks;
use PHPUnit\Framework\TestCase;

/**
 * The new-email watcher against a disposable IMAP server. Watches its own
 * folder ("Veille"). NEVER point it at a real mailbox.
 */
final class WatcherIntegrationTest extends TestCase
{
    private string $storage;
    private Application $app;
    private string $host;
    private int $port;

    protected function setUp(): void
    {
        $host = getenv('ESTAFETTE_TEST_IMAP_HOST');
        if (!is_string($host) || $host === '') {
            self::markTestSkipped('Set ESTAFETTE_TEST_IMAP_HOST to run the IMAP integration tests (disposable server only).');
        }
        $this->host = $host;
        $this->port = (int) (getenv('ESTAFETTE_TEST_IMAP_PORT') ?: 3143);
        $this->storage = sys_get_temp_dir() . '/estafette-watch-' . bin2hex(random_bytes(4));
        $this->app = new Application(Config::fromArray([
            'account' => ['email' => 'test@example.com'],
            'imap' => [
                'host' => $host,
                'port' => $this->port,
                'encryption' => 'none',
                'verify_peer' => false,
                'username' => (string) (getenv('ESTAFETTE_TEST_IMAP_USER') ?: 'test'),
                'password' => (string) (getenv('ESTAFETTE_TEST_IMAP_PASSWORD') ?: 'secret-test'),
            ],
            'events' => ['folders' => ['Veille']],
            'storage_path' => $this->storage,
        ]));

        $imap = $this->app->connect();
        if (!in_array('Veille', array_column($imap->listFolders(), 'name'), true)) {
            $imap->command('CREATE', [$imap->mailbox('Veille')]);
        }
        $info = $imap->select('Veille', false);
        if ($info['exists'] > 0) {
            $imap->command('STORE', ['1:*', '+FLAGS.SILENT', '(\\Deleted)']);
            $imap->command('EXPUNGE');
        }
        $imap->logout();
    }

    protected function tearDown(): void
    {
        foreach (glob($this->storage . '/*') ?: [] as $file) {
            unlink($file);
        }
        @rmdir($this->storage);
    }

    private function deliver(string $subject): void
    {
        $imap = $this->app->connect();
        $raw = "From: Camille Exemple <camille@example.com>\r\nTo: test@example.com\r\nSubject: $subject\r\nMessage-ID: <" . bin2hex(random_bytes(6)) . "@example.com>\r\n\r\nBonjour\r\n";
        $imap->command('APPEND', [$imap->mailbox('Veille'), '()', new Literal($raw)]);
        $imap->logout();
    }

    public function testRecordsEachNewEmailOnceAndCatchesUpBetweenRuns(): void
    {
        $watcher = $this->app->watcher();
        $this->deliver('Already there');
        self::assertSame(0, $watcher->check(), 'the first run starts from now');

        $this->deliver('Premier');
        $this->deliver('Second');
        self::assertSame(2, $watcher->check());
        self::assertSame(0, $watcher->check());

        $events = $this->app->mailEvents();
        $poll = $events->poll(['name' => 'mail.received', 'arguments' => ['folder' => 'Veille'], 'cursor' => 'c0']);
        self::assertSame(['Premier', 'Second'], array_map(static fn (array $e): string => $e['data']['subject'], $poll['events']));
        self::assertSame('camille@example.com', $poll['events'][0]['data']['from']['email']);

        // A short run with IDLE, then an email that arrives while nothing runs:
        // the next run picks it up.
        self::assertSame(0, $watcher->run(2));
        self::assertSame('idle', $this->app->eventStore()->watcher()['mode']);
        $this->deliver('Pendant la pause');
        self::assertSame(1, $this->app->watcher()->run(1));
    }

    public function testUnavailableFolderDoesNotBlockOtherFoldersOrHideError(): void
    {
        $config = $this->app->config()->all();
        $config['events']['folders'] = ['MissingFolder', 'Veille'];
        $app = new Application(Config::fromArray($config));
        $this->app->watcher()->check();
        $this->deliver('Healthy folder');
        self::assertSame(1, $app->watcher()->run(1));
        $state = $app->eventStore()->watcher();
        self::assertSame('error', $state['mode']);
        self::assertStringContainsString('MissingFolder', $state['last_error']);
        self::assertSame(0, $this->app->watcher()->run(1));
        self::assertNull($app->eventStore()->watcher()['last_error']);
    }

    public function testNewRoutineReceivesFirstBatchAfterActivation(): void
    {
        $this->app->watcher()->check();
        $config = $this->app->config()->all();
        $config['events']['claude_routine'] = [
            'url' => 'https://api.anthropic.com/v1/claude_code/routines/trig_example/fire',
            'token' => 'sk-ant-oat01-example-token',
        ];
        $app = new Application(Config::fromArray($config));
        $receiver = new FakeWebhooks();
        $this->deliver('First batch');
        self::assertSame(1, $app->watcher(null, $receiver)->run(1));
        self::assertCount(1, $receiver->requests);
        self::assertStringContainsString('First batch', $receiver->requests[0]['body']);
    }

    public function testGenerationChangeIsVisibleAndDoesNotTriggerHistoricalMail(): void
    {
        $watcher = $this->app->watcher();
        $store = $this->app->eventStore();
        $this->deliver('Restored history');
        $store->saveState('veille', 0, 900);
        self::assertSame(0, $watcher->check());
        self::assertSame(['veille'], array_column($store->recentResets(), 'watch'));
        $this->deliver('After restore');
        self::assertSame(1, $watcher->check());
        self::assertSame(0, $watcher->check());
        self::assertCount(1, $store->recentResets());
    }

    public function testTheLockKeepsASingleWatcher(): void
    {
        if (!is_dir($this->storage)) {
            mkdir($this->storage, 0700, true);
        }
        $lock = fopen($this->storage . '/watch.lock', 'c');
        self::assertNotFalse($lock);
        flock($lock, LOCK_EX);
        try {
            // flock locks are per open file description: a second handle in this process is refused too.
            self::assertNull($this->app->watcher()->run(1));
        } finally {
            flock($lock, LOCK_UN);
            fclose($lock);
        }
    }

    public function testWebhooksAreSentByTheWatcher(): void
    {
        $this->app->oauthStore()->saveToken(bin2hex(random_bytes(32)), 'access', 'client-a', 'https://example.org/mcp', 'mail', 'family', 3600);
        $webhooks = new FakeWebhooks();
        $events = $this->app->mailEvents($webhooks);
        $watcher = $this->app->watcher(null, $webhooks);
        $watcher->check();
        $events->subscribe('client-a', [
            'name' => 'mail.received',
            'arguments' => ['folder' => 'Veille'],
            'delivery' => ['mode' => 'webhook', 'url' => 'https://hooks.example.org/in', 'secret' => 'whsec_' . base64_encode(random_bytes(32))],
        ]);
        $this->deliver('Pour le webhook');
        self::assertSame(1, $watcher->run(1));
        self::assertSame(['Pour le webhook'], array_map(static fn (array $e): string => $e['data']['subject'], $webhooks->events()));
    }

    public function testIdleSeesANewEmail(): void
    {
        $imap = ImapClient::connect($this->host, $this->port, 'none', false, 10);
        $imap->login((string) (getenv('ESTAFETTE_TEST_IMAP_USER') ?: 'test'), (string) (getenv('ESTAFETTE_TEST_IMAP_PASSWORD') ?: 'secret-test'));
        if (!$imap->hasCapability('IDLE')) {
            self::markTestSkipped('This server has no IDLE.');
        }
        $imap->select('Veille');
        self::assertFalse($imap->idle(1));
        $this->deliver('Réveil');
        try {
            self::assertTrue($imap->idle(5));
        } catch (ImapException $e) {
            self::fail($e->getMessage());
        }
        $imap->logout();
    }
}
