<?php

declare(strict_types=1);

namespace Estafette\Tests\Unit;

use Estafette\Mail\Outgoing;
use Estafette\Mail\SendException;
use Estafette\Mail\SendLimiter;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Mailer\Exception\UnexpectedResponseException;

final class SendLimiterTest extends TestCase
{
    private string $path;
    private Outgoing $message;

    protected function setUp(): void
    {
        $this->path = sys_get_temp_dir() . '/estafette-sends-' . bin2hex(random_bytes(6)) . '/sends.sqlite';
        mkdir(dirname($this->path), 0700);
        $this->message = new Outgoing(['test@example.com'], 'private subject', 'private body');
    }

    protected function tearDown(): void
    {
        foreach (glob(dirname($this->path) . '/*') as $file) {
            unlink($file);
        }
        rmdir(dirname($this->path));
    }

    public function testSecondClientCannotSpendLastSlotDuringDelivery(): void
    {
        $first = new SendLimiter($this->path, 1, 'a');
        $second = new SendLimiter($this->path, 1, 'b');
        $result = $first->run(true, $this->message, null, function () use ($second) {
            try {
                $second->run(true, $this->message, null, fn () => self::fail('Double spend'));
                self::fail('Expected quota error');
            } catch (SendException $e) {
                self::assertStringContainsString('Sending limit reached', $e->getMessage());
            }

            return ['mode' => 'sent'];
        });
        self::assertSame('sent', $result['mode']);
    }

    public function testCorruptRecentQuotaFailsClosed(): void
    {
        file_put_contents(dirname($this->path) . '/sends.json', '[123,');
        $this->expectExceptionMessage('Cannot read the previous hourly quota');
        (new SendLimiter($this->path, 1))->run(true, $this->message, null, fn () => self::fail());
    }

    public function testExpiredKeyCanBeReusedAndExpiredQuotaDoesNotBlock(): void
    {
        $limiter = new SendLimiter($this->path, 1);
        $limiter->run(true, $this->message, 'x', fn () => ['mode' => 'sent']);
        $db = new \PDO('sqlite:' . $this->path);
        $db->exec('UPDATE operations SET created = 0');
        $result = $limiter->run(true, $this->message, 'x', fn () => ['mode' => 'sent']);
        self::assertArrayNotHasKey('replayed', $result);
        self::assertSame(1, (int) $db->query('SELECT COUNT(*) FROM operations')->fetchColumn());
    }

    public function testUpgradeImportsRecentSendsOnlyOnce(): void
    {
        file_put_contents(dirname($this->path) . '/sends.json', json_encode([time() - 3700, time()]));
        $limiter = new SendLimiter($this->path, 3);
        for ($i = 0; $i < 2; ++$i) {
            self::assertSame([], $limiter->run(true, $this->message, null, fn () => []));
        }
        $this->expectExceptionMessage('Sending limit reached');
        $limiter->run(true, $this->message, null, fn () => self::fail());
    }

    public function testDefiniteRefusalReleasesSlotButUncertainDeliveryRemainsReserved(): void
    {
        $limiter = new SendLimiter($this->path, 1);
        try {
            $limiter->run(true, $this->message, 'x', fn () => throw new SendException('refused', 0, new UnexpectedResponseException('no', 550)));
        } catch (SendException $e) {
            self::assertSame('refused', $e->getMessage());
        }
        try {
            $limiter->run(true, $this->message, 'x', fn () => throw new SendException('timeout'));
        } catch (SendException $e) {
            self::assertSame('timeout', $e->getMessage());
        }
        foreach (['x' => 'outcome unknown', 'y' => 'Sending limit reached'] as $key => $reason) {
            try {
                $limiter->run(true, $this->message, $key, fn () => self::fail('Repeated delivery'));
                self::fail('Expected refusal');
            } catch (SendException $e) {
                self::assertStringContainsString($reason, $e->getMessage());
            }
        }
    }

    public function testRetryIsBoundToClientAndMessageAndStoresNoBody(): void
    {
        $a = new SendLimiter($this->path, 1, 'a');
        $b = new SendLimiter($this->path, 1, 'b');
        $a->run(false, $this->message, 'draft-1', fn () => ['mode' => 'draft', 'uid' => 42]);
        $result = $a->run(false, $this->message, 'draft-1', fn () => self::fail());
        self::assertSame(42, $result['uid']);
        self::assertTrue($result['replayed']);
        self::assertSame([], $b->run(false, $this->message, 'draft-1', fn () => []));
        self::assertStringNotContainsString('private', file_get_contents($this->path));
        $this->expectExceptionMessage('different operation');
        $a->run(false, new Outgoing(['test@example.com'], 'changed', 'body'), 'draft-1', fn () => self::fail());
    }
}
