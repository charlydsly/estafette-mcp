<?php

declare(strict_types=1);

namespace Estafette\Tests\Unit;

use Estafette\Imap\ImapClient;
use Estafette\Imap\ImapException;
use Estafette\Imap\SearchQuery;
use Estafette\Mail\Mailbox;
use Estafette\Mail\MailboxSettings;
use Estafette\Tests\Support\FakeTransport;
use PHPUnit\Framework\TestCase;

final class MailboxReliabilityTest extends TestCase
{
    public function testRestrictedMovesCheckResolvedRolesEvenWhenDuplicated(): void
    {
        $fake = (new FakeTransport())->on('/^LIST /', "* LIST () \".\" INBOX.Corbeille\r\n"
            . "* LIST (\\Trash) \".\" INBOX.Basket\r\n{tag} OK done\r\n");
        $box = new Mailbox(fn () => new ImapClient($fake), new MailboxSettings(allowTrash: false));
        foreach (['Corbeille', 'trash', 'INBOX.Basket', 'basket'] as $name) {
            try {
                $box->move('INBOX', [1], $name);
                self::fail('Trash requires explicit permission');
            } catch (ImapException $e) {
                self::assertStringContainsString('requires delete access', $e->getMessage());
            }
        }
        $this->expectExceptionMessage('requires delete access');
        $box->trash('INBOX', [1]);
    }

    public function testStaleUidCannotBeReadOrChanged(): void
    {
        $fake = (new FakeTransport())->on('/^(SELECT|EXAMINE) /', "* OK [UIDVALIDITY 9] ok\r\n{tag} OK done\r\n");
        $box = new Mailbox(fn () => new ImapClient($fake));
        foreach ([fn () => $box->mark('INBOX', [7], 'read', 8), fn () => $box->getMessage('INBOX', 7, null, 8)] as $call) {
            try {
                $call();
                self::fail('Stale reference accepted');
            } catch (ImapException $e) {
                self::assertStringContainsString('UIDVALIDITY changed', $e->getMessage());
            }
        }
        self::assertSame(['SELECT "INBOX"', 'EXAMINE "INBOX"'], $fake->commands);
    }

    public function testInterruptedHistoryMoveReportsSavedDraftWithoutReplaying(): void
    {
        $fake = (new FakeTransport("* OK [CAPABILITY IMAP4rev1 MOVE LITERAL+] ready\r\n"))
            ->on('/^LIST /', "* LIST (\\Drafts) \"/\" Drafts\r\n* LIST () \"/\" \"Estafette Versions\"\r\n{tag} OK done\r\n")
            ->on('/^SELECT /', "* OK [UIDVALIDITY 7] stable\r\n{tag} OK done\r\n")
            ->on('/^UID FETCH 5 /', "* 1 FETCH (UID 5 FLAGS (\\Draft))\r\n{tag} OK done\r\n")
            ->on('/^APPEND /', "{tag} OK [APPENDUID 7 6] done\r\n")
            ->on('/^UID MOVE /', null);
        $box = new Mailbox(fn () => new ImapClient($fake));
        $result = $box->replaceDraft('Drafts', 5, 7, static fn () => 'new draft');
        self::assertSame(6, $result['uid']);
        self::assertArrayHasKey('warning', $result);
        self::assertCount(1, preg_grep('/^APPEND /', $fake->commands));
    }

    public function testLostAppendAcknowledgementIsNeverReplayed(): void
    {
        $connections = 0;
        $box = new Mailbox(function () use (&$connections) {
            ++$connections;
            return new ImapClient((new FakeTransport())->on('/^APPEND /', null));
        });
        try {
            $box->append('INBOX', 'test', []);
            self::fail();
        } catch (ImapException $e) {
            self::assertStringContainsString('before retrying', $e->getMessage());
        }
        self::assertSame(1, $connections);
    }

    public function testSafeReadReconnectsAndOnlyQueriesNewestTwentyOf250000(): void
    {
        $fresh = (new FakeTransport())
            ->on('/^EXAMINE /', "* 250000 EXISTS\r\n{tag} OK done\r\n")
            ->on('/^FETCH 249981:250000 /', "* 249981 FETCH (UID 249981 FLAGS ())\r\n{tag} OK done\r\n");
        $transports = [(new FakeTransport())->on('/^EXAMINE /', null), $fresh];
        $box = new Mailbox(function () use (&$transports) {
            return new ImapClient(array_shift($transports));
        });
        $result = $box->listMessages();
        self::assertSame(250000, $result['total']);
        self::assertSame(249981, $result['next_before_uid']);
        self::assertCount(2, $fresh->commands);
    }

    public function testIncompleteWatchFetchCannotAdvanceTheCursor(): void
    {
        $fake = (new FakeTransport())
            ->on('/^EXAMINE /', "* 3 EXISTS\r\n* OK [UIDVALIDITY 9] ok\r\n{tag} OK done\r\n")
            ->on('/^UID SEARCH /', "* SEARCH 2 3\r\n{tag} OK done\r\n")
            ->on('/^UID FETCH /', "{tag} OK done\r\n");
        $this->expectExceptionMessage('Incomplete FETCH');
        (new Mailbox(fn () => new ImapClient($fake)))->newMessages('INBOX', 9, 1);
    }

    public function testMissingGenerationDoesNotResetWatcher(): void
    {
        $fake = (new FakeTransport())->on('/^EXAMINE /', "* 10 EXISTS\r\n{tag} OK done\r\n");
        $this->expectExceptionMessage('without UIDVALIDITY');
        (new Mailbox(fn () => new ImapClient($fake)))->newMessages('INBOX', 9, 1);
    }

    public function testFilteredSearchCountsAcrossSparseWindowsWithoutDuplicateBoundary(): void
    {
        $fake = (new FakeTransport())
            ->on('/^EXAMINE /', "* 10003 EXISTS\r\n{tag} OK done\r\n")
            ->on('/^UID SEARCH 4:10003 UNSEEN$/', "* SEARCH 100000 400000\r\n{tag} OK done\r\n")
            ->on('/^UID SEARCH 1:3 UNSEEN$/', "* SEARCH 5 100000\r\n{tag} OK done\r\n")
            ->on('/^UID FETCH 100000,400000 /', "{tag} OK done\r\n");
        $result = (new Mailbox(fn () => new ImapClient($fake)))->search('INBOX', (new SearchQuery())->unseen(), 2);
        self::assertSame(3, $result['total']);
        self::assertSame(100000, $result['next_before_uid']);
    }
}
