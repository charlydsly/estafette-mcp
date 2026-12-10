<?php

declare(strict_types=1);

namespace Estafette\Tests\Integration;

use Estafette\Application;
use Estafette\Config;
use Estafette\Imap\ImapClient;
use Estafette\Imap\ImapException;
use Estafette\Imap\Literal;
use Estafette\Imap\SearchQuery;
use Estafette\Mail\Mailbox;
use PHPUnit\Framework\TestCase;

/**
 * Sorting tools against a disposable IMAP server. Uses its own folders
 * ("Tri", "Tri-dest", "Trash"). NEVER point it at a real mailbox.
 */
final class SortingIntegrationTest extends TestCase
{
    private static string $host;
    private static int $port;
    private static string $user;
    private static string $password;
    /** @var list<int> */
    private static array $uids = [];

    public static function setUpBeforeClass(): void
    {
        $host = getenv('ESTAFETTE_TEST_IMAP_HOST');
        if (!is_string($host) || $host === '') {
            self::markTestSkipped('Set ESTAFETTE_TEST_IMAP_HOST to run the IMAP integration tests (disposable server only).');
        }
        self::$host = $host;
        self::$port = (int) (getenv('ESTAFETTE_TEST_IMAP_PORT') ?: 3143);
        self::$user = (string) (getenv('ESTAFETTE_TEST_IMAP_USER') ?: 'test');
        self::$password = (string) (getenv('ESTAFETTE_TEST_IMAP_PASSWORD') ?: 'secret-test');

        $imap = self::client();
        $existing = array_column($imap->listFolders(), 'name');
        foreach (['Tri', 'Tri-dest', 'Trash'] as $folder) {
            if (!in_array($folder, $existing, true)) {
                $imap->command('CREATE', [$imap->mailbox($folder)]);
            }
            $info = $imap->select($folder, false);
            if ($info['exists'] > 0) {
                $imap->command('STORE', ['1:*', '+FLAGS.SILENT', '(\\Deleted)']);
                $imap->command('EXPUNGE');
            }
        }
        foreach (['un', 'deux', 'trois', 'quatre'] as $i => $word) {
            $raw = "From: sender@example.com\r\nTo: test@example.com\r\nSubject: Tri $word\r\nMessage-ID: <tri-$i@example.com>\r\n\r\nCorps $word\r\n";
            $imap->command('APPEND', [$imap->mailbox('Tri'), '()', new Literal($raw)]);
        }
        foreach (['Prospects', 'Tri.Sous', 'Tri/Sous'] as $leftover) {
            try {
                $imap->command('DELETE', [$imap->mailbox($leftover)]);
            } catch (ImapException) {
            }
        }
        $imap->select('Tri');
        self::$uids = $imap->search(['ALL']);
        $imap->logout();
    }

    private static function client(): ImapClient
    {
        $client = ImapClient::connect(self::$host, self::$port, 'none', false, 10);
        $client->login(self::$user, self::$password);

        return $client;
    }

    private function mailbox(): Mailbox
    {
        return new Mailbox(static fn (): ImapClient => self::client());
    }

    public function testMarkReadAndFlagged(): void
    {
        $mailbox = $this->mailbox();
        $result = $mailbox->mark('Tri', [self::$uids[0], 999999], 'read');
        self::assertSame([self::$uids[0]], $result['updated']);
        self::assertSame([999999], $result['not_found']);
        self::assertSame(3, $mailbox->listMessages('Tri', 10, true)['total']);

        $mailbox->mark('Tri', [self::$uids[1]], 'flagged');
        self::assertSame(1, $mailbox->search('Tri', (new SearchQuery())->flagged())['total']);

        $mailbox->mark('Tri', [self::$uids[0]], 'unread');
        self::assertSame(4, $mailbox->listMessages('Tri', 10, true)['total']);
    }

    public function testMoveKeepsOtherDeletedMessages(): void
    {
        $mailbox = $this->mailbox();
        // A message flagged \Deleted by another client must survive our move.
        $imap = self::client();
        $imap->select('Tri', false);
        $imap->store([self::$uids[3]], true, ['\\Deleted']);
        $imap->logout();

        $result = $mailbox->move('Tri', [self::$uids[2]], 'Tri-dest');
        self::assertSame('Tri-dest', $result['to']);
        self::assertCount(1, $result['moved']);
        self::assertSame(1, $mailbox->listMessages('Tri-dest')['total']);
        self::assertSame(3, $mailbox->listMessages('Tri')['total']);
    }

    public function testTrashNeverDeletesPermanently(): void
    {
        $mailbox = $this->mailbox();
        $result = $mailbox->trash('Tri', [self::$uids[0]]);
        self::assertSame('Trash', $result['to']);
        self::assertSame(1, $mailbox->listMessages('trash')['total']);

        $this->expectException(ImapException::class);
        $this->expectExceptionMessage('already in the Trash');
        $mailbox->trash('Trash', [$result['moved'][0]['new_uid'] ?? 1]);
    }

    public function testCreateFolder(): void
    {
        $mailbox = $this->mailbox();
        $created = $mailbox->createFolder('Prospects')['created'];
        self::assertSame('Prospects', $created);
        self::assertContains('Prospects', array_column($mailbox->folders(false), 'name'));

        $child = $mailbox->createFolder('Sous', 'Tri')['created'];
        self::assertMatchesRegularExpression('#^Tri[./]Sous$#', $child);

        $this->expectException(ImapException::class);
        $this->expectExceptionMessage('already exists');
        $mailbox->createFolder('prospects');
    }

    public function testAccessLevelsExposeTools(): void
    {
        $names = static fn (string $access): array => array_map(
            static fn ($tool) => $tool->name(),
            (new Application(Config::fromArray(['access' => $access, 'account' => ['email' => 'test@example.com'], 'imap' => ['host' => 'mail.example.com']])))->tools(),
        );
        self::assertNotContains('mark_messages', $names('read'));
        self::assertContains('move_messages', $names('draft'));
        self::assertNotContains('trash_messages', $names('send'));
        self::assertContains('trash_messages', $names('delete'));
    }
}
