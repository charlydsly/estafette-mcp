<?php

declare(strict_types=1);

namespace Estafette\Tests\Unit;

use Estafette\AuditLog;
use Estafette\Events\EventStore;
use Estafette\OAuth\Store;
use PHPUnit\Framework\TestCase;

final class DeliveryControlsTest extends TestCase
{
    private string $dir;

    protected function setUp(): void
    {
        $this->dir = sys_get_temp_dir() . '/estafette-controls-' . bin2hex(random_bytes(5));
    }

    protected function tearDown(): void
    {
        array_map('unlink', glob($this->dir . '/*') ?: []);
        @rmdir($this->dir);
    }

    public function testPruneRemovesStaleActionsButKeepsLiveRules(): void
    {
        $path = $this->dir . '/store.sqlite';
        $store = new Store($path);
        $store->saveToken('old', 'access', 'client', 'resource', 'mail', 'old', 300);
        $store->limitConnection('old', 'confirm', true, false);
        $store->prune();
        self::assertTrue($store->hasNewConnectionRules());
        (new \PDO('sqlite:' . $path))->exec('UPDATE tokens SET expires_at = 1');
        $store->prune();
        self::assertFalse($store->hasNewConnectionRules());
    }

    public function testReferenceIsBoundToOneConnectionAndMessage(): void
    {
        $path = $this->dir . '/store.sqlite';
        $store = new Store($path);
        foreach (['a', 'b'] as $family) {
            $store->saveToken($family, 'access', 'client', 'resource', 'mail', $family, 300);
        }
        $claim = fn ($family, $ref = null, $digest = 'digest') => (new Store($path))->confirmInChat($family, 'op', $digest, $ref);
        $first = $claim('a');
        self::assertSame('pending', $first['status']);
        self::assertSame($first, $claim('a'));
        $ref = $first['reference'];
        self::assertSame('invalid', $claim('b', $ref)['status']);
        self::assertSame('changed', $claim('a', $ref, 'edited')['status']);
        self::assertSame('granted', $claim('a', $ref)['status']);
        self::assertSame('used', $claim('a', $ref)['status']);
        $store->revokeFamily('b');
        self::assertSame('denied', $claim('b')['status']);
    }

    public function testChangingRightsInvalidatesPendingReferences(): void
    {
        $store = new Store($this->dir . '/store.sqlite');
        $store->saveToken('first', 'access', 'client', 'resource', 'mail', 'first', 300);
        $claim = fn ($ref) => $store->confirmInChat('first', 'key', 'digest', $ref);
        $ref = $claim(null)['reference'];
        $store->limitConnection('first', 'draft', false, true);
        self::assertSame(['sort' => false, 'trash' => true], $store->connectionActions('first'));
        self::assertSame('denied', $claim($ref)['status']);
        $store->limitConnection('first', 'confirm');
        self::assertSame('invalid', $claim($ref)['status']);
    }

    public function testExpiryAndRemovalOfLegacyPreviews(): void
    {
        mkdir($this->dir);
        $path = $this->dir . '/store.sqlite';
        $db = new \PDO('sqlite:' . $path);
        $db->exec("CREATE TABLE approvals (preview TEXT); INSERT INTO approvals VALUES ('example')");
        $store = new Store($path);
        self::assertSame(0, $db->query("SELECT COUNT(*) FROM sqlite_master WHERE name='approvals'")->fetchColumn());
        $ref = $store->confirmInChat(null, 'key', 'digest', null)['reference'];
        $db->exec('UPDATE chat_confirmations SET expires = ' . (time() - 1));
        (new EventStore($path))->prune();
        self::assertSame('expired', $store->confirmInChat(null, 'key', 'digest', $ref)['status']);
    }

    public function testAuditRotationKeepsThreeBackupsAndExcludesAddresses(): void
    {
        $path = $this->dir . '/audit.log';
        $log = new AuditLog($path, maxBytes: 1);
        for ($i = 1; $i <= 6; ++$i) {
            $log->record('send_message', ['recipients' => $i, 'to' => 'reader@example.org']);
        }
        foreach (['', '.1', '.2', '.3'] as $index => $suffix) {
            $line = file_get_contents($path . $suffix);
            self::assertStringNotContainsString('@', $line);
            self::assertSame(6 - $index, json_decode($line, true)['recipients']);
        }
        self::assertFileDoesNotExist($path . '.4');
    }
}
