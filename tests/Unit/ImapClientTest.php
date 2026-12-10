<?php

declare(strict_types=1);

namespace Estafette\Tests\Unit;

use Estafette\Imap\ImapClient;
use Estafette\Imap\ImapException;
use Estafette\Imap\SearchQuery;
use Estafette\Tests\Support\FakeTransport;
use PHPUnit\Framework\TestCase;

final class ImapClientTest extends TestCase
{
    public function testLogsInWithSaslPlainAndNeverLeaksPasswordInErrors(): void
    {
        $fake = (new FakeTransport())
            ->on('/^AUTHENTICATE PLAIN /', "{tag} NO [AUTHENTICATIONFAILED] Authentication failed.\r\n");
        $client = new ImapClient($fake);

        try {
            $client->login('you@example.com', 's3cret-pass');
            self::fail('Login should fail');
        } catch (ImapException $e) {
            self::assertStringNotContainsString('s3cret-pass', $e->getMessage());
            self::assertStringNotContainsString(base64_encode("\0you@example.com\0s3cret-pass"), $e->getMessage());
        }
    }

    public function testFallsBackToLoginWithQuotedArguments(): void
    {
        $fake = (new FakeTransport("* OK [CAPABILITY IMAP4rev1] ready\r\n"))
            ->on('/^LOGIN /', "{tag} OK [CAPABILITY IMAP4rev1 IDLE] Logged in\r\n");
        $client = new ImapClient($fake);
        $client->login('you@example.com', 'pa"ss\\word');

        self::assertSame('LOGIN "you@example.com" "pa\\"ss\\\\word"', $fake->commands[0]);
        self::assertTrue($client->hasCapability('IDLE'));
    }

    public function testListsFoldersAndDecodesModifiedUtf7(): void
    {
        $fake = (new FakeTransport())
            ->on('/^LIST /', "* LIST (\\HasNoChildren) \".\" INBOX\r\n"
                . "* LIST (\\HasNoChildren \\Sent) \".\" \"INBOX.Envoy&AOk-s\"\r\n"
                . "* LIST (\\Noselect) \".\" {7}\r\nArchive\r\n"
                . "{tag} OK List completed\r\n");
        $folders = (new ImapClient($fake))->listFolders();

        self::assertCount(3, $folders);
        self::assertSame('INBOX.Envoyés', $folders[1]['name']);
        self::assertSame('INBOX.Envoy&AOk-s', $folders[1]['wire_name']);
        self::assertSame(['\\HasNoChildren', '\\Sent'], $folders[1]['attributes']);
        self::assertSame('Archive', $folders[2]['name']);
    }

    public function testSelectsReadOnlyAndSearchesWithUtf8Literal(): void
    {
        $fake = (new FakeTransport())
            ->on('/^EXAMINE "INBOX"$/', "* 3 EXISTS\r\n* OK [UIDVALIDITY 42] ok\r\n* OK [UIDNEXT 10] ok\r\n{tag} OK [READ-ONLY] done\r\n")
            ->on('/^UID SEARCH /', "* SEARCH 9 4 7\r\n{tag} OK done\r\n");
        $client = new ImapClient($fake);
        $info = $client->select('INBOX');
        self::assertSame(['exists' => 3, 'uidvalidity' => 42, 'uidnext' => 10], $info);

        $query = (new SearchQuery())->subject('Réunion')->unseen();
        $uids = $client->search($query->keys(), $query->needsUtf8());

        self::assertSame([4, 7, 9], $uids);
        self::assertSame("UID SEARCH CHARSET UTF-8 SUBJECT {8+}\r\nRéunion UNSEEN", $fake->commands[1]);
    }

    public function testWaitsForContinuationWithoutLiteralPlus(): void
    {
        $fake = (new FakeTransport("* OK [CAPABILITY IMAP4rev1] ready\r\n"))
            ->on('/^EXAMINE/', "* 1 EXISTS\r\n{tag} OK done\r\n")
            ->on('/^UID SEARCH /', "* SEARCH 1\r\n{tag} OK done\r\n");
        $client = new ImapClient($fake);
        $client->select('INBOX');
        $query = (new SearchQuery())->from('Zoé');
        self::assertSame([1], $client->search($query->keys(), true));
        self::assertSame("UID SEARCH CHARSET UTF-8 FROM {4}\r\nZoé", $fake->commands[1]);
    }

    public function testFetchesByUid(): void
    {
        $header = "Subject: =?UTF-8?Q?Caf=C3=A9?=\r\n\r\n";
        $fake = (new FakeTransport())
            ->on('/^EXAMINE/', "* 2 EXISTS\r\n{tag} OK done\r\n")
            ->on('/^UID FETCH 5,8 /', '* 1 FETCH (UID 5 FLAGS () BODY[HEADER.FIELDS (SUBJECT)] {' . strlen($header) . "}\r\n$header)\r\n"
                . "* 2 FETCH (UID 8 FLAGS (\\Seen))\r\n{tag} OK done\r\n");
        $client = new ImapClient($fake);
        $client->select('INBOX');
        $data = $client->fetch([8, 5], '(UID FLAGS BODY.PEEK[HEADER.FIELDS (SUBJECT)])');

        self::assertSame([5, 8], array_keys($data));
        self::assertSame($header, $data[5]['BODY[HEADER.FIELDS (SUBJECT)]']);
        self::assertSame(['\\Seen'], $data[8]['FLAGS']);
    }

    public function testUidSetCompression(): void
    {
        self::assertSame('1:3,7,9:10', ImapClient::uidSet([10, 1, 2, 3, 7, 9, 2]));
    }

    public function testNoAnswerBecomesException(): void
    {
        $fake = (new FakeTransport())->on('/^EXAMINE/', "{tag} NO Mailbox doesn't exist: Nope\r\n");
        $this->expectException(ImapException::class);
        $this->expectExceptionMessage("Mailbox doesn't exist");
        (new ImapClient($fake))->select('Nope');
    }

    public function testCopyUidParsing(): void
    {
        self::assertSame([3 => 10, 4 => 11, 9 => 12], ImapClient::copyUid('OK [COPYUID 1700 3:4,9 10:12] Done'));
        self::assertSame([], ImapClient::copyUid('OK Done'));
    }

    public function testMoveFallbackExpungesOnlyTheseUids(): void
    {
        $fake = (new FakeTransport("* OK [CAPABILITY IMAP4rev1 UIDPLUS] ready\r\n"))
            ->on('/^SELECT/', "* 3 EXISTS\r\n{tag} OK [READ-WRITE] done\r\n")
            ->on('/^UID COPY /', "{tag} OK [COPYUID 5 7 20] Copied\r\n")
            ->on('/^UID STORE /', "{tag} OK done\r\n")
            ->on('/^UID EXPUNGE /', "* 2 EXPUNGE\r\n{tag} OK done\r\n");
        $client = new ImapClient($fake);
        $client->select('INBOX', false);

        self::assertSame([7 => 20], $client->move([7], 'Archive'));
        self::assertSame(['SELECT "INBOX"', 'UID COPY 7 "Archive"', 'UID STORE 7 +FLAGS.SILENT (\\Deleted)', 'UID EXPUNGE 7'], $fake->commands);
        self::assertNotContains('EXPUNGE', $fake->commands);
    }

    public function testWritesRefusedOnReadOnlyFolder(): void
    {
        $fake = (new FakeTransport())->on('/^EXAMINE/', "* 1 EXISTS\r\n{tag} OK done\r\n");
        $client = new ImapClient($fake);
        $client->select('INBOX');
        $this->expectException(\Estafette\Imap\ImapException::class);
        $client->store([1], true, ['\\Seen']);
    }

    public function testIdleReturnsWhenANewMessageArrives(): void
    {
        $fake = (new FakeTransport())
            ->on('/^EXAMINE /', "* 4 EXISTS\r\n* OK [UIDVALIDITY 7] ok\r\n{tag} OK [READ-ONLY] done\r\n")
            ->on('/^IDLE$/', "+ idling\r\n* 5 EXISTS\r\n")
            ->on('/^$/', "E0002 OK IDLE terminated\r\n");
        $client = new ImapClient($fake);
        $client->select('INBOX');

        self::assertTrue($client->idle(5));
        self::assertSame(['EXAMINE "INBOX"', 'IDLE', ''], $fake->commands);
    }

    public function testIdleTimesOutQuietly(): void
    {
        $fake = (new FakeTransport())
            ->on('/^EXAMINE /', "* 4 EXISTS\r\n{tag} OK [READ-ONLY] done\r\n")
            ->on('/^IDLE$/', "+ idling\r\n")
            ->on('/^$/', "E0002 OK IDLE terminated\r\n");
        $client = new ImapClient($fake);
        $client->select('INBOX');

        self::assertFalse($client->idle(0.2));
    }
}
