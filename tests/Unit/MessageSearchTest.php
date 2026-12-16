<?php

declare(strict_types=1);

namespace Estafette\Tests\Unit;

use Estafette\Imap\ImapClient;
use Estafette\Mail\Mailbox;
use Estafette\Mcp\ToolError;
use Estafette\Tests\Support\FakeTransport;
use Estafette\Tools\SearchMessages;
use PHPUnit\Framework\TestCase;

final class MessageSearchTest extends TestCase
{
    public function testFirstPageOnlyFetchesTheLastTwoSequences(): void
    {
        $fake = (new FakeTransport())
            ->on('/^EXAMINE/', "* 1000000 EXISTS\r\n{tag} OK done\r\n")
            ->on('/^FETCH 999999:1000000 .*BODY.PEEK/', "* 5 FETCH (UID 8 FLAGS ())\r\n"
                . "* 999999 FETCH (UID 2000001 FLAGS ())\r\n* 1000000 FETCH (UID 2000042 FLAGS ())\r\n{tag} OK done\r\n");
        $box = new Mailbox(static fn () => new ImapClient($fake));
        $page = $box->listMessages(limit: 2);
        self::assertSame(1000000, $page['total']);
        self::assertSame([2000042, 2000001], array_column($page['messages'], 'uid'));
        self::assertSame(2000001, $page['next_before_uid']);
        self::assertCount(2, $fake->commands);
        self::assertSame([], $box->listMessages(beforeUid: 1)['messages']);
        self::assertCount(3, $fake->commands);
    }

    public function testServerSideCountAndFilters(): void
    {
        $fake = (new FakeTransport("* OK [CAPABILITY IMAP4rev1 ESEARCH] ready\r\n"))
            ->on('/^EXAMINE/', "* 400 EXISTS\r\n{tag} OK done\r\n")
            ->on('/^UID SEARCH RETURN \(COUNT\) CC "bob" BODY "hello" LARGER 0 SMALLER 900 UNANSWERED$/',
                "* ESEARCH (TAG \"A002\") UID COUNT 0\r\n{tag} OK done\r\n");
        $tool = new SearchMessages(new Mailbox(static fn () => new ImapClient($fake)));
        self::assertSame(400, $tool->call(['count_only' => true])['total']);
        $result = $tool->call(['count_only' => true, 'cc' => 'bob', 'body' => 'hello',
            'larger_than' => 0, 'smaller_than' => 900, 'answered' => false]);
        self::assertSame(0, $result['total']);
        self::assertArrayNotHasKey('messages', $result);
        self::assertCount(3, $fake->commands);
    }

    public function testInvalidCriteriaFailBeforeConnecting(): void
    {
        $tool = new SearchMessages(new Mailbox(static fn () => self::fail('Unexpected connection')));
        foreach ([
            ['since' => '2025-02-29'], ['before' => '2025-02-01junk'],
            ['since' => '2026-01-02', 'before' => '2026-01-02'],
            ['larger_than' => 5, 'smaller_than' => 6], ['larger_than' => -1],
            ['count_only' => true, 'before_uid' => 12], ['count_only' => true, 'include_attachments' => true],
        ] as $criteria) {
            try {
                $tool->call($criteria);
                self::fail('Expected validation error');
            } catch (ToolError $e) {
                self::assertNotEmpty($e->getMessage());
            }
        }
    }
}
