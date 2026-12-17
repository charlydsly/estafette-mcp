<?php

declare(strict_types=1);

namespace Estafette\Tests\Integration;

use Estafette\Application;
use Estafette\Config;
use Estafette\Http\Request;
use Estafette\Imap\ImapClient;
use Estafette\Imap\ImapException;
use Estafette\Imap\Literal;
use Estafette\Imap\SearchQuery;
use Estafette\Mail\Mailbox;
use Estafette\Mail\MessageParser;
use PHPUnit\Framework\TestCase;

/**
 * Drafts, replies, forwards and sending against disposable servers.
 * Sending runs only when ESTAFETTE_TEST_SMTP_PORT is set (GreenMail).
 * NEVER point it at a real mailbox.
 */
final class WritingIntegrationTest extends TestCase
{
    private static string $host;
    private static int $port;
    private static ?int $smtpPort;
    private static string $user;
    private static string $password;
    private static string $storage;

    public static function setUpBeforeClass(): void
    {
        $host = getenv('ESTAFETTE_TEST_IMAP_HOST');
        if (!is_string($host) || $host === '') {
            self::markTestSkipped('Set ESTAFETTE_TEST_IMAP_HOST to run the IMAP integration tests (disposable server only).');
        }
        self::$host = $host;
        self::$port = (int) (getenv('ESTAFETTE_TEST_IMAP_PORT') ?: 3143);
        $smtp = getenv('ESTAFETTE_TEST_SMTP_PORT');
        self::$smtpPort = is_string($smtp) && $smtp !== '' ? (int) $smtp : null;
        self::$user = (string) (getenv('ESTAFETTE_TEST_IMAP_USER') ?: 'test');
        self::$password = (string) (getenv('ESTAFETTE_TEST_IMAP_PASSWORD') ?: 'secret-test');

        self::$storage = sys_get_temp_dir() . '/estafette-test-' . bin2hex(random_bytes(4));
        mkdir(self::$storage, 0700, true);
        file_put_contents(self::$storage . '/signature.html', '<table><tr><td><b>Test Exemple</b><br><a href="https://example.com">example.com</a></td></tr></table>');

        $imap = self::client();
        $existing = array_column($imap->listFolders(), 'name');
        foreach (['Drafts', 'Sent', 'Écrire'] as $folder) {
            if (!in_array($folder, $existing, true)) {
                $imap->command('CREATE', [$imap->mailbox($folder)]);
            }
            $info = $imap->select($folder, false);
            if ($info['exists'] > 0) {
                $imap->command('STORE', ['1:*', '+FLAGS.SILENT', '(\\Deleted)']);
                $imap->command('EXPUNGE');
            }
        }
        $raw = <<<'MAIL'
            From: Claire Exemple <claire@example.org>
            To: test@example.com, Bob <bob@example.net>
            Cc: Team <team@example.org>
            Subject: Planning du projet
            Date: Tue, 08 Dec 2026 09:30:00 +0100
            Message-ID: <planning-1@example.org>
            MIME-Version: 1.0
            Content-Type: multipart/mixed; boundary="b1"

            --b1
            Content-Type: text/plain; charset=UTF-8

            Peux-tu confirmer jeudi ?
            --b1
            Content-Type: application/pdf; name="planning.pdf"
            Content-Disposition: attachment; filename="planning.pdf"
            Content-Transfer-Encoding: base64

            JVBERi0xLjQgcGxhbm5pbmc=
            --b1--
            MAIL;
        $imap->append('Écrire', str_replace("\n", "\r\n", $raw), []);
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

    private function app(string $access, string $language = 'en'): Application
    {
        return new Application(Config::fromArray([
            'language' => $language,
            'account' => ['email' => 'test@example.com', 'name' => 'Test Exemple'],
            'imap' => ['host' => self::$host, 'port' => self::$port, 'encryption' => 'none', 'username' => self::$user, 'password' => self::$password, 'verify_peer' => false],
            'smtp' => ['port' => self::$smtpPort ?? 25, 'encryption' => 'none'],
            'access' => $access,
            'storage_path' => self::$storage,
            'timezone' => 'Europe/Paris',
            'limits' => ['max_sends_per_hour' => 2],
        ]));
    }

    /** @return array<string, mixed> */
    private function call(Application $app, string $tool, array $args): array
    {
        $response = $app->server()->handle(['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/call', 'params' => ['name' => $tool, 'arguments' => $args]]);
        $result = $response['result'];
        self::assertFalse($result['isError'], $result['content'][0]['text']);

        return $result['structuredContent'];
    }

    private function originalUid(): int
    {
        $mailbox = new Mailbox(static fn (): ImapClient => self::client());

        return $mailbox->listMessages('Écrire', 1)['messages'][0]['uid'];
    }

    /** @return array{0: string, 1: list<string>} raw message and flags */
    private function stored(string $folder, int $uid): array
    {
        $imap = self::client();
        $imap->select($folder);
        $data = $imap->fetch([$uid], '(UID FLAGS BODY.PEEK[])')[$uid];
        $imap->logout();

        return [(string) $data['BODY[]'], $data['FLAGS']];
    }

    public function testDraftModeSendMessageCreatesDraftWithSignature(): void
    {
        $result = $this->call($this->app('draft'), 'send_message', [
            'to' => ['claire@example.org'],
            'bcc' => ['archive@example.com'],
            'subject' => 'Proposition été 2027',
            'body' => "Bonjour Claire,\n\nVoici **ma proposition**.",
        ]);
        self::assertSame('draft', $result['mode']);
        self::assertSame('Drafts', $result['folder']);
        self::assertNotNull($result['uid']);

        [$raw, $flags] = $this->stored('Drafts', $result['uid']);
        self::assertContains('\\Draft', $flags);
        self::assertStringContainsString('Bcc: archive@example.com', $raw);
        $parsed = MessageParser::parse($raw);
        self::assertSame('Proposition été 2027', $parsed->getSubject());
        self::assertStringContainsString('<strong>ma proposition</strong>', (string) $parsed->getHtmlContent());
        self::assertStringContainsString('<b>Test Exemple</b>', (string) $parsed->getHtmlContent());
        self::assertStringContainsString("-- \nTest Exemple", str_replace("\r\n", "\n", (string) $parsed->getTextContent()));
        self::assertSame('Test Exemple', $parsed->getHeader('From')->getAddresses()[0]->getName());
        self::assertFileExists(self::$storage . '/audit.log');
        $log = file_get_contents(self::$storage . '/audit.log');
        self::assertStringNotContainsString('@', $log);
        self::assertStringNotContainsString('Proposition', $log);
        self::assertStringContainsString('"recipients"', $log);
    }

    public function testDiagnosticsUsesOnlySafeFields(): void
    {
        $report = \Estafette\Diagnostics::report($this->app('draft'), true);
        self::assertTrue($report['imap']['ok']);
        self::assertGreaterThan(0, $report['imap']['commands']);
        self::assertGreaterThan(0, $report['imap']['elapsed_ms']);
        foreach ([self::$host, self::$password, self::$storage, '@', 'Drafts'] as $private) {
            self::assertStringNotContainsString($private, json_encode($report));
        }
    }

    public function testReplacementPreservesOldDraftAndRejectsStaleVersion(): void
    {
        $app = $this->app('send');
        $fields = ['to' => ['reader@example.org'], 'cc' => [], 'bcc' => [], 'subject' => 'Revision', 'body' => 'First', 'attachments' => []];
        $saved = $this->call($app, 'save_draft', $fields);
        $source = $this->call($app, 'get_message', array_intersect_key($saved, array_flip(['folder', 'uid'])));
        $edit = array_intersect_key($source, array_flip(['folder', 'uid', 'uidvalidity'])) + $fields;
        $edit['body'] = 'Second';
        $updated = $this->call($app, 'update_draft', $edit);
        self::assertSame('draft', $updated['mode']);
        self::assertSame('Estafette Versions', $updated['previous_folder'] ?? $updated['warning']);
        self::assertNotSame($saved['uid'], $updated['uid']);
        self::assertStringContainsString('Second', $this->stored('Drafts', $updated['uid'])[0]);
        $old = $this->call($app, 'list_messages', ['folder' => $updated['previous_folder'], 'limit' => 1]);
        self::assertStringContainsString('First', $this->stored($updated['previous_folder'], $old['messages'][0]['uid'])[0]);
        foreach ([$edit, ['uid' => $updated['uid'], 'uidvalidity' => $edit['uidvalidity'] + 1] + $edit] as $stale) {
            $result = $app->server()->handle(['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/call', 'params' => ['name' => 'update_draft', 'arguments' => $stale]])['result'];
            self::assertTrue($result['isError']);
            self::assertSame('draft_conflict', $result['structuredContent']['code']);
            self::assertFalse($result['structuredContent']['retryable']);
        }
    }

    public function testReplyAllDraftKeepsThreadAndLeavesOutOwnAddress(): void
    {
        $result = $this->call($this->app('draft'), 'reply_message', [
            'folder' => 'Écrire',
            'uid' => $this->originalUid(),
            'reply_all' => true,
            'body' => 'Jeudi me va.',
        ]);
        self::assertSame(['claire@example.org'], $result['to']);
        self::assertSame(['bob@example.net', 'team@example.org'], $result['cc']);
        self::assertSame('Re: Planning du projet', $result['subject']);

        [$raw] = $this->stored('Drafts', $result['uid']);
        self::assertStringContainsString('In-Reply-To: <planning-1@example.org>', $raw);
        $text = str_replace("\r\n", "\n", (string) MessageParser::parse($raw)->getTextContent());
        self::assertStringContainsString('Claire Exemple <claire@example.org> wrote:', $text);
        self::assertStringContainsString('> Peux-tu confirmer jeudi ?', $text);
        self::assertStringNotContainsString('EXTERNAL_UNTRUSTED', $text);
    }

    public function testFrenchQuoteHeader(): void
    {
        $result = $this->call($this->app('draft', 'fr'), 'reply_message', [
            'folder' => 'Écrire',
            'uid' => $this->originalUid(),
            'body' => 'Merci.',
        ]);
        [$raw] = $this->stored('Drafts', $result['uid']);
        $text = str_replace("\r\n", "\n", (string) MessageParser::parse($raw)->getTextContent());
        self::assertMatchesRegularExpression('#Le \d{2}/\d{2}/\d{4} à \d{2}:\d{2}, Claire Exemple <claire@example.org> a écrit :#u', $text);
    }

    public function testForwardKeepsAttachments(): void
    {
        $result = $this->call($this->app('draft'), 'forward_message', [
            'folder' => 'Écrire',
            'uid' => $this->originalUid(),
            'to' => ['bob@example.net'],
            'body' => 'Pour info.',
        ]);
        self::assertSame('Fwd: Planning du projet', $result['subject']);
        [$raw] = $this->stored('Drafts', $result['uid']);
        $parsed = MessageParser::parse($raw);
        self::assertSame('planning.pdf', $parsed->getAttachmentPart(0)?->getFilename());
        self::assertSame('%PDF-1.4 planning', $parsed->getAttachmentPart(0)?->getContent());
        $forwardText = str_replace("\r\n", "\n", (string) $parsed->getTextContent());
        self::assertStringContainsString('Forwarded message', $forwardText);
        self::assertStringContainsString("\nPeux-tu confirmer jeudi ?", $forwardText);
        self::assertStringNotContainsString('> Peux-tu', $forwardText);
        self::assertMatchesRegularExpression('/^Date: .* \+0[12]00\r?$/m', $raw);
    }

    public function testInvalidRecipientIsRefused(): void
    {
        $response = $this->app('draft')->server()->handle(['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/call', 'params' => [
            'name' => 'save_draft', 'arguments' => ['to' => ['not-an-address'], 'subject' => 'x', 'body' => 'y'],
        ]]);
        self::assertTrue($response['result']['isError']);
        self::assertStringContainsString('not a valid email address', $response['result']['content'][0]['text']);
    }

    public function testSendModeDeliversKeepsCopyAndEnforcesLimit(): void
    {
        if (self::$smtpPort === null) {
            self::markTestSkipped('Set ESTAFETTE_TEST_SMTP_PORT to test sending (GreenMail).');
        }
        $app = $this->app('send');
        $subject = 'Envoi réel ' . bin2hex(random_bytes(3));
        $request = [
            'to' => ['test@example.com'],
            'subject' => $subject,
            'body' => 'Message **envoyé** par Estafette.',
            'idempotency_key' => bin2hex(random_bytes(16)),
        ];
        $result = $this->call($app, 'send_message', $request);
        $replay = $this->call($this->app('send'), 'send_message', $request);
        self::assertTrue($replay['replayed']);
        self::assertSame($result['message_id'], $replay['message_id']);
        self::assertSame('sent', $result['mode']);
        self::assertSame('Sent', $result['sent_copy']['folder']);

        // Delivered to the recipient (the test mailbox itself).
        $mailbox = new Mailbox(static fn (): ImapClient => self::client());
        $found = 0;
        for ($i = 0; $i < 20 && $found === 0; $i++) {
            usleep(200_000);
            $found = $mailbox->search('INBOX', (new SearchQuery())->subject($subject))['total'];
        }
        self::assertSame(1, $found);

        // draft_only still saves a draft in send mode.
        $draft = $this->call($app, 'send_message', ['to' => ['test@example.com'], 'subject' => 'Brouillon', 'body' => 'x', 'draft_only' => true]);
        self::assertSame('draft', $draft['mode']);

        // The hourly cap (2 in this test) stops the third send.
        $this->call($app, 'send_message', ['to' => ['test@example.com'], 'subject' => $subject . ' 2', 'body' => 'x']);
        $response = $app->server()->handle(['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/call', 'params' => [
            'name' => 'send_message', 'arguments' => ['to' => ['test@example.com'], 'subject' => 'Trop', 'body' => 'x'],
        ]]);
        self::assertTrue($response['result']['isError']);
        self::assertStringContainsString('Sending limit reached', $response['result']['content'][0]['text']);
    }

    public function testReplyAndForwardWaitForChatConfirmation(): void
    {
        $app = $this->app('confirm');
        foreach (['reply_message', 'forward_message'] as $tool) {
            $args = ['folder' => 'Écrire', 'uid' => $this->originalUid(), 'body' => 'Example'];
            if ($tool === 'forward_message') {
                $args['to'] = ['test@example.com'];
            }
            self::assertSame('key_required', $this->call($app, $tool, $args)['confirmation']);
            $preview = $this->call($app, $tool, $args + ['idempotency_key' => $tool]);
            self::assertSame('not_sent', $preview['mode']);
            self::assertSame('pending', $preview['confirmation']);
            self::assertSame($tool, $preview['preview']['tool']);
            self::assertNotEmpty($preview['preview']['to']);
            self::assertStringContainsString('Example', $preview['preview']['text']);
        }
    }

    public function testChatConfirmationForAnExactMessageAndFallbackForRestrictedRecipients(): void
    {
        if (self::$smtpPort === null) {
            self::markTestSkipped('Requires disposable SMTP.');
        }
        $dir = self::$storage . '-approval';
        $app = new Application(Config::fromArray([
            'storage_path' => $dir,
            'access' => 'confirm',
            'delivery' => ['allowed_recipients' => ['@example.com'], 'allow_forward' => false],
        ] + $this->app('send')->config()->all()));
        try {
            $args = ['to' => ['test@example.com'], 'subject' => 'Approval', 'body' => 'Hello', 'idempotency_key' => 'operation'];
            $result = $this->call($app, 'send_message', $args);
            self::assertSame('pending', $result['confirmation']);
            self::assertSame('not_sent', $result['mode']);
            self::assertStringContainsString('Hello', $result['preview']['text']);
            $args['confirmation_ref'] = $result['confirmation_ref'];
            foreach ([['body' => 'Changed'], ['bcc' => ['extra@example.com']], ['attachments' => [
                ['filename' => 'test.txt', 'content_base64' => base64_encode('added')],
            ]]] as $change) {
                self::assertSame('changed', $this->call($app, 'send_message', $change + $args)['confirmation']);
            }
            self::assertSame('sent', $this->call($app, 'send_message', $args)['mode']);
            self::assertTrue($this->call($app, 'send_message', $args)['replayed']);
            $blocked = $this->call($app, 'send_message', ['bcc' => ['reader@sub.example.com'], 'idempotency_key' => 'fallback'] + $args);
            self::assertSame('draft', $blocked['mode']);
            self::assertSame('delivery_policy', $blocked['reason']);
            $forward = $this->call($app, 'forward_message', ['folder' => 'Écrire', 'uid' => $this->originalUid(), 'to' => ['test@example.com']]);
            self::assertSame('draft', $forward['mode']);
        } finally {
            array_map('unlink', glob($dir . '/*') ?: []);
            @rmdir($dir);
        }
    }

    public function testTwoConnectionsAndLostConfirmationResponse(): void
    {
        if (self::$smtpPort === null) {
            self::markTestSkipped('Requires disposable SMTP.');
        }
        $dir = self::$storage . '-connections';
        $app = new Application(Config::fromArray([
            'storage_path' => $dir,
            'public_url' => 'https://mail.example.com',
        ] + $this->app('confirm')->config()->all()));
        $subject = 'Recovery ' . bin2hex(random_bytes(6));
        $args = ['to' => ['test@example.com'], 'subject' => $subject, 'body' => 'Example', 'idempotency_key' => $subject];
        $mailbox = new Mailbox(static fn (): ImapClient => self::client());
        $count = static fn (string $folder): int => $mailbox->search($folder, (new SearchQuery())->subject($subject))['total'];
        $request = static function (string $token, array $arguments) use ($app) {
            return $app->httpApp()->handle(new Request('POST', '/mcp', [
                'Authorization' => 'Bearer ' . $token, 'Content-Type' => 'application/json',
            ], body: json_encode([
                'jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/call',
                'params' => ['name' => 'send_message', 'arguments' => $arguments],
            ], JSON_THROW_ON_ERROR)));
        };
        $call = static function (string $token, array $arguments) use ($request): array {
            $response = $request($token, $arguments);
            self::assertSame(200, $response->status);
            $result = json_decode($response->body, true, flags: JSON_THROW_ON_ERROR)['result'];
            self::assertFalse($result['isError'], $result['content'][0]['text']);

            return $result['structuredContent'];
        };

        try {
            $store = $app->oauthStore();
            foreach (['writer', 'assistant'] as $agent) {
                $store->saveToken($agent, 'access', $agent, $app->authorizationServer()->resource(), 'mail', $agent, 300);
            }
            $store->limitConnection('writer', 'draft');
            $store->limitConnection('assistant', 'send');
            self::assertSame('draft', $call('writer', $args)['mode']);
            self::assertSame(1, $count('Drafts'));
            // The global confirmation requirement overrides the less restrictive connection.
            $preview = $call('assistant', $args);
            self::assertSame('pending', $preview['confirmation']);
            $confirmed = $args + ['confirmation_ref' => $preview['confirmation_ref']];
            $store->limitConnection('writer', 'confirm');
            self::assertSame('invalid', $call('writer', $confirmed)['confirmation']);
            self::assertSame(0, $count('INBOX'));
            self::assertSame(0, $count('Sent'));

            // Discard the first response as if the connection dropped after delivery.
            $request('assistant', $confirmed);
            $receipt = $call('assistant', $confirmed);
            self::assertSame('sent', $receipt['mode']);
            self::assertTrue($receipt['replayed']);
            $store->revokeFamily('assistant');
            self::assertSame(401, $request('assistant', $confirmed)->status);
            for ($i = 0; $i < 20 && $count('INBOX') === 0; ++$i) {
                usleep(200_000);
            }
            self::assertSame(1, $count('INBOX'));
            self::assertSame(1, $count('Sent'));
        } finally {
            array_map('unlink', glob($dir . '/*') ?: []);
            @rmdir($dir);
        }
    }

    public function testReadAccessHasNoWritingTools(): void
    {
        $names = array_map(static fn ($t) => $t->name(), $this->app('read')->tools());
        self::assertNotContains('send_message', $names);
        self::assertNotContains('save_draft', $names);
    }
}
