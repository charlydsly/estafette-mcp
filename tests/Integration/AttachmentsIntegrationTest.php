<?php

declare(strict_types=1);

namespace Estafette\Tests\Integration;

use Estafette\Application;
use Estafette\Config;
use Estafette\Imap\ImapClient;
use Estafette\Mail\MessageParser;
use Estafette\Tests\Support\Files;
use PHPUnit\Framework\TestCase;

/**
 * Reading attachments and attaching files to drafts, against a disposable
 * IMAP server (GreenMail in CI). NEVER point it at a real mailbox.
 */
final class AttachmentsIntegrationTest extends TestCase
{
    private const FOLDER = 'Pièces';

    private static string $host;
    private static int $port;
    private static string $user;
    private static string $password;
    private static string $storage;
    private static int $uid;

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
        self::$storage = sys_get_temp_dir() . '/estafette-test-' . bin2hex(random_bytes(4));
        mkdir(self::$storage, 0700, true);

        $imap = self::client();
        $existing = array_column($imap->listFolders(), 'name');
        foreach (['Drafts', self::FOLDER] as $folder) {
            if (!in_array($folder, $existing, true)) {
                $imap->command('CREATE', [$imap->mailbox($folder)]);
            }
            $info = $imap->select($folder, false);
            if ($info['exists'] > 0) {
                $imap->command('STORE', ['1:*', '+FLAGS.SILENT', '(\\Deleted)']);
                $imap->command('EXPUNGE');
            }
        }
        $pdf = chunk_split(base64_encode(Files::pdf('Devis 2027 total 1200 EUR')), 76, "\r\n");
        $png = chunk_split(base64_encode(Files::png()), 76, "\r\n");
        $csv = quoted_printable_encode(mb_convert_encoding("nom;ville\r\nZoé;Orléans", 'ISO-8859-1', 'UTF-8'));
        $raw = "From: Claire Exemple <claire@example.org>\r\nTo: test@example.com\r\nSubject: Devis et logo\r\n"
            . "Date: Tue, 08 Dec 2026 09:30:00 +0100\r\nMessage-ID: <pieces-1@example.org>\r\nMIME-Version: 1.0\r\n"
            . "Content-Type: multipart/mixed; boundary=\"b1\"\r\n\r\n"
            . "--b1\r\nContent-Type: text/plain; charset=UTF-8\r\n\r\nVoici le devis et le logo.\r\n"
            . "--b1\r\nContent-Type: application/pdf; name=\"devis.pdf\"\r\nContent-Disposition: attachment; filename=\"devis.pdf\"\r\nContent-Transfer-Encoding: base64\r\n\r\n" . $pdf
            . "--b1\r\nContent-Type: image/png; name=\"logo.png\"\r\nContent-Disposition: attachment; filename=\"logo.png\"\r\nContent-Transfer-Encoding: base64\r\n\r\n" . $png
            . "--b1\r\nContent-Type: text/csv; charset=ISO-8859-1; name=\"liste.csv\"\r\nContent-Disposition: attachment; filename=\"liste.csv\"\r\nContent-Transfer-Encoding: quoted-printable\r\n\r\n" . $csv . "\r\n"
            . "--b1--\r\n";
        self::$uid = (int) $imap->append(self::FOLDER, $raw, []);
        $imap->logout();
    }

    public static function tearDownAfterClass(): void
    {
        if (isset(self::$storage) && is_dir(self::$storage)) {
            array_map('unlink', glob(self::$storage . '/*') ?: []);
            rmdir(self::$storage);
        }
    }

    private static function client(): ImapClient
    {
        $client = ImapClient::connect(self::$host, self::$port, 'none', false, 10);
        $client->login(self::$user, self::$password);

        return $client;
    }

    private function app(string $access = 'draft'): Application
    {
        return new Application(Config::fromArray([
            'account' => ['email' => 'test@example.com', 'name' => 'Test Exemple'],
            'imap' => ['host' => self::$host, 'port' => self::$port, 'encryption' => 'none', 'username' => self::$user, 'password' => self::$password, 'verify_peer' => false],
            'smtp' => ['port' => 25, 'encryption' => 'none'],
            'access' => $access,
            'storage_path' => self::$storage,
        ]));
    }

    /** @return array<string, mixed> the whole tools/call result */
    private function call(string $tool, array $args, string $access = 'draft'): array
    {
        return $this->app($access)->server()->handle(['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/call', 'params' => ['name' => $tool, 'arguments' => $args]])['result'];
    }

    /** @return array<string, mixed> */
    private function ok(string $tool, array $args, string $access = 'draft'): array
    {
        $result = $this->call($tool, $args, $access);
        self::assertFalse($result['isError'], $result['content'][0]['text']);

        return $result['structuredContent'];
    }

    /** @return array<string, string> filename => content of a stored draft */
    private function draftFiles(int $uid): array
    {
        $imap = self::client();
        $imap->select('Drafts');
        $raw = (string) $imap->fetch([$uid], '(UID BODY.PEEK[])')[$uid]['BODY[]'];
        $imap->logout();
        $files = [];
        foreach (MessageParser::parse($raw)->getAllAttachmentParts() as $part) {
            $files[(string) $part->getFilename()] = (string) $part->getBinaryContentStream()->getContents();
        }

        return $files;
    }

    public function testGetMessageAndThreadListAttachmentsWithParts(): void
    {
        $message = $this->ok('get_message', ['folder' => self::FOLDER, 'uid' => self::$uid], 'read');
        self::assertSame(['2', '3', '4'], array_column($message['attachments'], 'part'));
        self::assertSame(['devis.pdf', 'logo.png', 'liste.csv'], array_column($message['attachments'], 'filename'));

        $thread = $this->ok('get_thread', ['folder' => self::FOLDER, 'uid' => self::$uid], 'read');
        self::assertTrue($thread['messages'][0]['has_attachments']);
        self::assertSame('devis.pdf', $thread['messages'][0]['attachments'][0]['filename']);
    }

    public function testGetAttachmentReadsPdfCsvAndImage(): void
    {
        $pdf = $this->ok('get_attachment', ['folder' => self::FOLDER, 'uid' => self::$uid, 'part' => '2'], 'read');
        self::assertSame('text', $pdf['read_as']);
        self::assertStringContainsString('Devis 2027 total 1200 EUR', $pdf['text']);
        self::assertStringStartsWith('<<<EXTERNAL_UNTRUSTED_EMAIL_CONTENT>>>', $pdf['text']);

        $csv = $this->ok('get_attachment', ['folder' => self::FOLDER, 'uid' => self::$uid, 'part' => '4'], 'read');
        self::assertStringContainsString('Zoé;Orléans', $csv['text']);

        $image = $this->call('get_attachment', ['folder' => self::FOLDER, 'uid' => self::$uid, 'part' => '3', 'include_file' => true], 'read');
        self::assertSame('image', $image['structuredContent']['read_as']);
        self::assertArrayNotHasKey('_content', $image['structuredContent']);
        self::assertSame('image', $image['content'][1]['type']);
        self::assertSame(Files::png(), base64_decode($image['content'][1]['data']));
        self::assertSame('resource', $image['content'][2]['type']);

        $wrong = $this->call('get_attachment', ['folder' => self::FOLDER, 'uid' => self::$uid, 'part' => '1'], 'read');
        self::assertTrue($wrong['isError']);
        self::assertStringContainsString('no attachment with part "1"', $wrong['content'][0]['text']);
    }

    public function testDraftAttachesFilesFromMessageAndFromBase64(): void
    {
        $result = $this->ok('save_draft', [
            'to' => ['claire@example.org'],
            'subject' => 'Les fichiers',
            'body' => 'Ci-joint.',
            'attachments' => [
                ['from_message' => ['folder' => self::FOLDER, 'uid' => self::$uid, 'part' => '2']],
                ['filename' => '../../notes.txt', 'content_base64' => base64_encode('Notes de réunion')],
            ],
        ]);
        self::assertSame(['devis.pdf', 'notes.txt'], array_column($result['attachments'], 'filename'));

        $files = $this->draftFiles($result['uid']);
        self::assertSame(Files::pdf('Devis 2027 total 1200 EUR'), $files['devis.pdf']);
        self::assertSame('Notes de réunion', $files['notes.txt']);
    }

    public function testReplyAndForwardChooseOriginalAttachments(): void
    {
        $reply = $this->ok('reply_message', ['folder' => self::FOLDER, 'uid' => self::$uid, 'body' => 'Merci.']);
        self::assertArrayNotHasKey('attachments', $reply);

        $replyWith = $this->ok('reply_message', ['folder' => self::FOLDER, 'uid' => self::$uid, 'body' => 'Corrigé.', 'include_original_attachments' => true]);
        self::assertSame(['devis.pdf', 'logo.png', 'liste.csv'], array_column($replyWith['attachments'], 'filename'));

        $forward = $this->ok('forward_message', [
            'folder' => self::FOLDER,
            'uid' => self::$uid,
            'to' => ['bob@example.net'],
            'include_attachments' => false,
            'attachments' => [['from_message' => ['folder' => self::FOLDER, 'uid' => self::$uid, 'part' => '3'], 'filename' => 'logo-claire.png']],
        ]);
        self::assertSame(['logo-claire.png'], array_column($forward['attachments'], 'filename'));
        self::assertSame(Files::png(), $this->draftFiles($forward['uid'])['logo-claire.png']);
    }

    public function testRejectsBadAttachments(): void
    {
        $bad = $this->call('save_draft', ['to' => ['claire@example.org'], 'subject' => 'x', 'body' => 'x', 'attachments' => [['filename' => 'a.txt', 'content_base64' => 'pas du base64 !']]]);
        self::assertTrue($bad['isError']);
        self::assertStringContainsString('not valid base64', $bad['content'][0]['text']);

        $missing = $this->call('save_draft', ['to' => ['claire@example.org'], 'subject' => 'x', 'body' => 'x', 'attachments' => [['filename' => 'a.txt']]]);
        self::assertTrue($missing['isError']);

        $tooMany = $this->call('save_draft', ['to' => ['claire@example.org'], 'subject' => 'x', 'body' => 'x', 'attachments' => array_fill(0, 21, ['filename' => 'a.txt', 'content_base64' => 'eA=='])]);
        self::assertTrue($tooMany['isError']);
        self::assertStringContainsString('Too many attachments', $tooMany['content'][0]['text']);
    }
}
