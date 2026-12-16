<?php

declare(strict_types=1);

namespace Estafette\Tests\Unit;

use Estafette\Events\EventStore;
use Estafette\Events\MailEvents;
use Estafette\Events\Validation;
use PHPUnit\Framework\TestCase;

final class ValidationTest extends TestCase
{
    private function report(array $rows, int $end = 604900): array
    {
        $fp = fopen('php://temp', 'w+');
        array_unshift($rows, ['type' => 'start', 'at' => 100, 'consumers' => ['poll', 'hook']]);
        $rows[] = ['type' => 'end', 'at' => $end];
        foreach ($rows as $row) {
            fwrite($fp, json_encode($row) . "\n");
        }
        rewind($fp);

        return Validation::report($fp, 605000);
    }

    private function sample(): array
    {
        $rows = [];
        for ($i = 1; $i <= 7; ++$i) {
            $id = MailEvents::eventId('inbox', $i, 1);
            $at = 100 + 86400 * ($i - 1);
            $rows[] = ['type' => 'deposit', 'id' => $id, 'at' => $at];
            $rows[] = ['type' => 'event', 'id' => $id, 'at' => $at + $i, 'seq' => $i];
            $rows[] = ['type' => 'ack', 'id' => $id, 'at' => $at + $i + 1, 'consumer' => 'poll'];
            $rows[] = ['type' => 'ack', 'id' => $id, 'at' => $at + $i + 3, 'consumer' => 'hook'];
        }

        return $rows;
    }

    public function testSyntheticWeekAndOverlappingExports(): void
    {
        $rows = $this->sample();
        $rows[] = $rows[1];
        $rows[] = ['type' => 'resume', 'at' => 86501];
        $report = $this->report(array_reverse($rows));
        self::assertTrue($report['ok']);
        self::assertSame(7, $report['events']['unique']);
        self::assertEquals(4, $report['events']['median_seconds']);
        self::assertSame(10, $report['consumers']['hook']['p95_seconds']);
        self::assertSame(4, $report['consumers']['hook']['max_catch_up_seconds']);
        self::assertStringNotContainsString('mail_', json_encode($report));
        self::assertFalse($this->report($rows, 604899)['ok']);
        self::assertFalse($this->report(array_slice($rows, 4))['ok']);
    }

    public function testLossDuplicatesAndRemovalReportedSeparately(): void
    {
        $rows = $this->sample();
        unset($rows[3]);
        $rows[] = $rows[2];
        $rows[] = ['seq' => 9] + $rows[1];
        $rows[] = ['type' => 'deposit', 'id' => MailEvents::eventId('inbox', 7, 2), 'at' => 120];
        $id = MailEvents::eventId('inbox', 7, 3);
        $rows[] = ['type' => 'deposit', 'id' => $id, 'at' => 121];
        $rows[] = ['type' => 'removed', 'id' => $id, 'at' => 122];
        $report = $this->report($rows);
        self::assertFalse($report['ok']);
        self::assertSame(1, $report['removed_before_observation']);
        self::assertSame(1, $report['events']['duplicates']);
        self::assertSame(1, $report['events']['missing']);
        self::assertSame(2, $report['consumers']['hook']['missing']);
        self::assertSame(1, $report['consumers']['poll']['duplicates']);
    }

    public function testCannotAcceptImpossibleOrAmbiguousRecords(): void
    {
        $rows = $this->sample();
        foreach ([$rows[0], ['at' => 100] + $rows[2], ['type' => 'unknown', 'at' => 101],
            ['at' => 605001] + $rows[3], ['consumer' => 'unknown'] + $rows[3]] as $extra) {
            try {
                $this->report([...$rows, $extra]);
                self::fail('Inconsistent log accepted.');
            } catch (\RuntimeException $error) {
                self::assertStringNotContainsString('mail_', $error->getMessage());
            }
        }
    }

    public function testSnapshotHasNoMailDataAndMatchesDepositId(): void
    {
        $dir = sys_get_temp_dir() . '/validation-' . bin2hex(random_bytes(5));
        try {
            $store = new EventStore($dir . '/events.sqlite');
            $events = new MailEvents($store, ['INBOX']);
            for ($i = 1; $i <= 51; ++$i) {
                $events->record('inbox', 1, ['uid' => $i, 'folder' => 'INBOX', 'subject' => 'private']);
            }
            $rows = iterator_to_array($store->validationEvents());
            self::assertCount(51, $rows);
            self::assertSame(['type', 'id', 'seq', 'at'], array_keys($rows[0]));
            self::assertSame('mail_dd8ea28b832043bbc33839592c14c4f9', $rows[0]['id']);
            self::assertStringNotContainsString('private', json_encode($rows));
        } finally {
            unset($events, $store);
            array_map('unlink', glob($dir . '/*') ?: []);
            @rmdir($dir);
        }
    }
}
