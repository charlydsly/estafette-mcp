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

    public function testOnlyOneConnectionCanUseAnApprovalOnce(): void
    {
        $path = $this->dir . '/store.sqlite';
        $store = new Store($path);
        foreach (['a', 'b'] as $family) {
            $store->saveToken($family, 'access', 'client', 'resource', 'mail', $family, 300);
        }
        $claim = fn ($family) => (new Store($path))->claimApproval($family, 'operation', 'digest', 'preview');
        self::assertSame('pending', $claim('a'));
        self::assertTrue($store->decide($store->pendingApprovals()[0]['id'], true));
        self::assertSame('pending', $claim('b'));
        self::assertSame('granted', $claim('a'));
        self::assertSame('used', $claim('a'));
        $store->revokeFamily('b');
        self::assertSame([], $store->pendingApprovals());
        self::assertSame('denied', $claim('b'));
    }

    public function testDowngradingAndRestoringAccessDoesNotReviveApproval(): void
    {
        $store = new Store($this->dir . '/store.sqlite');
        $store->saveToken('first', 'access', 'client', 'resource', 'mail', 'first', 300);
        $claim = fn (string $digest) => $store->claimApproval('first', 'key', $digest, 'preview');
        self::assertSame('pending', $claim('original'));
        self::assertTrue($store->decide($store->pendingApprovals()[0]['id'], true));
        self::assertSame('changed', $claim('changed'));
        $store->limitConnection('first', 'draft');
        self::assertSame('denied', $claim('original'));
        $store->limitConnection('first', 'send');
        self::assertSame('pending', $claim('original'));
    }

    public function testExpiryBlocksPendingAndApprovedRequestsAndClearsPreviews(): void
    {
        $path = $this->dir . '/store.sqlite';
        $store = new Store($path);
        $claim = fn ($key) => $store->claimApproval(null, $key, 'digest', 'preview');
        $claim('one');
        $claimed = $store->pendingApprovals()[0]['id'];
        self::assertTrue($store->decide($claimed, true));
        $claim('two');
        $pending = $store->pendingApprovals()[0]['id'];
        $db = new \PDO('sqlite:' . $path);
        $db->exec('UPDATE approvals SET expires = ' . (time() - 1));
        self::assertFalse($store->decide($pending, true));
        (new EventStore($path))->prune();
        self::assertSame(0, $db->query('SELECT COUNT(preview) FROM approvals')->fetchColumn());
        self::assertSame('expired', $claim('one'));
        self::assertSame('expired', $claim('two'));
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
