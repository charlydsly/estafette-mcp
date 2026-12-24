<?php

declare(strict_types=1);

namespace Estafette\Tests\Unit;

use Estafette\Imap\ImapClient;
use Estafette\Imap\SearchQuery;
use Estafette\Mail\Mailbox;
use Estafette\Mail\MailboxSettings;
use Estafette\Tests\Support\FakeTransport;
use PHPUnit\Framework\TestCase;

final class ImapPerformanceTest extends TestCase
{
    public function testLineReadsAreChunkedAndBounded(): void
    {
        $class = new \ReflectionClass(\Estafette\Imap\SocketTransport::class);
        $transport = $class->newInstanceWithoutConstructor();
        $stream = fopen('php://temp', 'w+');
        $class->getProperty('stream')->setValue($transport, $stream);
        $long = str_repeat('x', 32_767) . "\r\n";
        fwrite($stream, "short\r\n" . $long);
        for ($i = 0; $i < 512; ++$i) {
            fwrite($stream, str_repeat('x', 16_384));
        }
        rewind($stream);
        memory_reset_peak_usage();
        $before = memory_get_usage();
        $short = $transport->readLine();
        $peak = memory_get_peak_usage() - $before;
        self::assertSame("short\r\n", $short);
        self::assertLessThan(1_000_000, $peak);
        self::assertSame($long, $transport->readLine());
        $this->expectException(\Estafette\Imap\ConnectionException::class);
        $this->expectExceptionMessage('Oversized');
        $transport->readLine();
    }

    public function testDiscoveryWithoutListStatusNeedsOnlyOneCommand(): void
    {
        $reply = '';
        for ($i = 1; $i <= 100; ++$i) {
            $reply .= "* LIST () \"/\" Folder$i\r\n";
        }
        $fake = (new FakeTransport("* OK [CAPABILITY IMAP4rev1] ready\r\n"))
            ->on('/^LIST /', $reply . "{tag} OK done\r\n");
        $box = new Mailbox(fn () => new ImapClient($fake));
        $result = (new \Estafette\Tools\ListFolders($box))->call(['include_counts' => false]);
        self::assertCount(100, $result['folders']);
        self::assertCount(1, $fake->commands);
    }

    public function testOversizedLiteralIsRejectedBeforeReading(): void
    {
        $this->expectException(\Estafette\Imap\ImapException::class);
        $this->expectExceptionMessage('safe read limit');
        new ImapClient(new FakeTransport("* OK {32000001}\r\n"));
    }

    public function testHundredFoldersInOneCommand(): void
    {
        $reply = '';
        for ($i = 1; $i <= 100; ++$i) {
            $reply .= "* LIST () \"/\" Folder$i\r\n* STATUS Folder$i (UNSEEN 0 MESSAGES $i)\r\n";
        }
        $fake = (new FakeTransport("* OK [CAPABILITY IMAP4rev1 LIST-STATUS] ready\r\n"))
            ->on('/^LIST .*RETURN \(STATUS /', $reply . "{tag} OK done\r\n");
        $box = new Mailbox(fn () => new ImapClient($fake));
        $folders = $box->folders();
        self::assertCount(100, $folders);
        self::assertSame(5050, array_sum(array_column($folders, 'messages')));
        self::assertSame(0, $folders[0]['unread']);
        self::assertCount(1, $fake->commands);
    }

    public function testRejectedOrIncompleteStatusFallsBack(): void
    {
        foreach (["{tag} BAD unsupported\r\n", "* LIST () \"/\" INBOX\r\n{tag} OK done\r\n"] as $reply) {
            $fake = (new FakeTransport("* OK [CAPABILITY IMAP4rev1 LIST-STATUS] ready\r\n"))
                ->on('/^LIST .*RETURN /', $reply)
                ->on('/^LIST /', "* LIST () \"/\" INBOX\r\n{tag} OK done\r\n")
                ->on('/^STATUS /', "* STATUS INBOX (UNSEEN 3 MESSAGES 4)\r\n{tag} OK done\r\n");
            self::assertSame(3, (new Mailbox(fn () => new ImapClient($fake)))->folders()[0]['unread']);
        }
    }

    public function testPartialSearchBoundedOnDenseAndSparseFolders(): void
    {
        foreach (['249998:250000' => 250000, '7,100001,250000' => 4] as $set => $count) {
            $fake = (new FakeTransport("* OK [CAPABILITY IMAP4rev1 PARTIAL] ready\r\n"))
                ->on('/^EXAMINE /', "* 250000 EXISTS\r\n{tag} OK done\r\n")
                ->on('/^UID SEARCH RETURN \(PARTIAL -3:-1 COUNT\) UNSEEN$/', "* ESEARCH (TAG \"{tag}\") UID COUNT $count PARTIAL (-3:-1 $set)\r\n{tag} OK done\r\n")
                ->on('/^UID FETCH /', "{tag} OK done\r\n");
            $page = (new Mailbox(fn () => new ImapClient($fake)))->search('INBOX', (new SearchQuery())->unseen(), 3);
            self::assertSame($count, $page['total']);
            self::assertSame((int) $set, $page['next_before_uid']);
            self::assertCount(3, $fake->commands);
        }
    }

    public function testMalformedOrRejectedPartialFallsBackWithoutExpandingUnboundedRanges(): void
    {
        foreach (["{tag} BAD unknown\r\n", "* ESEARCH UID COUNT 9 PARTIAL (-2:-1 1:4294967295)\r\n{tag} OK done\r\n"] as $reply) {
            $fake = (new FakeTransport("* OK [CAPABILITY IMAP4rev1 PARTIAL] ready\r\n"))
                ->on('/^EXAMINE /', "* 9 EXISTS\r\n{tag} OK done\r\n")
                ->on('/^UID SEARCH RETURN /', $reply)
                ->on('/^UID SEARCH UNSEEN/', "* SEARCH 1 4 9\r\n{tag} OK done\r\n")
                ->on('/^UID FETCH 4,9 /', "{tag} OK done\r\n");
            $page = (new Mailbox(fn () => new ImapClient($fake)))->search('INBOX', (new SearchQuery())->unseen(), 2);
            self::assertSame(4, $page['next_before_uid']);
        }
    }

    public function testTextBehindLargeAttachmentIsFetchedBySection(): void
    {
        $prefix = str_pad("Subject: Example\r\n\r\n", 128);
        $mime = "Content-Type: text/plain; charset=utf-8\r\nContent-Transfer-Encoding: base64\r\n\r\n";
        $encoded = base64_encode('Bonjour');
        $structure = '(("APPLICATION" "PDF" NIL NIL NIL "BASE64" 5000000)("TEXT" "PLAIN" NIL NIL NIL "BASE64" 12 1) "MIXED")';
        $fake = (new FakeTransport())
            ->on('/^EXAMINE /', "* 1 EXISTS\r\n{tag} OK done\r\n")
            ->on('/^UID FETCH 5 .*BODYSTRUCTURE/', "* 1 FETCH (UID 5 RFC822.SIZE 5001000 BODYSTRUCTURE $structure BODY[]<0> {128}\r\n$prefix)\r\n{tag} OK done\r\n")
            ->on('/^UID FETCH 5 .*BODY\.PEEK\[2\.MIME\].*BODY\.PEEK\[2\]<0\.128>/', "* 1 FETCH (UID 5 BODY[2.MIME]<0> {" . strlen($mime) . "}\r\n$mime BODY[2]<0> {12}\r\n$encoded)\r\n{tag} OK done\r\n");
        $message = (new Mailbox(fn () => new ImapClient($fake), new MailboxSettings(128)))->getMessage('INBOX', 5);
        self::assertSame('Bonjour', $message['body']['text']);
        self::assertTrue($message['partial']);
        self::assertTrue($message['unread']);
        self::assertCount(3, $fake->commands);
    }

    public function testHundredBodiesUseTenBatchesAndKeepInlineReplies(): void
    {
        $fake = (new FakeTransport())->on('/^EXAMINE /', "* 100 EXISTS\r\n* OK [UIDVALIDITY 1] stable\r\n{tag} OK done\r\n");
        $messages = [];
        $raw = "Content-Type: text/plain\r\n\r\n> first\r\nAnswer\r\n> old";
        $size = strlen($raw);
        for ($i = 1; $i <= 100; $i += 10) {
            $reply = '';
            for ($uid = $i; $uid < $i + 10; ++$uid) {
                $messages[] = ['folder' => 'INBOX', 'uidvalidity' => 1, 'uid' => $uid];
                $reply .= "* $uid FETCH (UID $uid RFC822.SIZE $size BODY[]<0> {{$size}}\r\n$raw)\r\n";
            }
            $fake->on("/^UID FETCH {$i}[:,]/", $reply . "{tag} OK done\r\n");
        }
        $result = (new Mailbox(fn () => new ImapClient($fake)))->threadBodies($messages, 2000, true);
        self::assertCount(11, $fake->commands);
        self::assertSame(array_fill(0, 100, "> first\nAnswer"), array_column(array_column($result, 'body'), 'text'));
    }
}
