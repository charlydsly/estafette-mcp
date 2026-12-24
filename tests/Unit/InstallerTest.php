<?php

declare(strict_types=1);

namespace Estafette\Tests\Unit;

use Estafette\Config;
use Estafette\Http\Request;
use Estafette\Imap\ImapException;
use Estafette\OAuth\OwnerPassword;
use Estafette\Setup\Installer;
use Estafette\Setup\MailDiscovery;
use PHPUnit\Framework\TestCase;

final class InstallerTest extends TestCase
{
    private string $dir;
    private string $config;
    private string $storage;
    /** @var list<array{string, int, string, string, string}> */
    private array $logins = [];
    private bool $imapAccepts = true;
    /** @var array<string, string> autoconfig documents by URL prefix */
    private array $autoconfig = [];
    /** @var list<string> hosts where an IMAP server answers */
    private array $answering = ['mail.example.com'];
    /** @var list<string> "host:port" where an SMTP server answers */
    private array $smtpAnswering = ['smtp.example.com:465'];

    /** @var array<int, bool> */
    private array $outbound = [993 => true, 465 => true, 587 => true];

    private bool $unreachable = false;

    protected function setUp(): void
    {
        $this->dir = sys_get_temp_dir() . '/estafette-setup-' . bin2hex(random_bytes(4));
        mkdir($this->dir);
        $this->config = $this->dir . '/config.php';
        $this->storage = $this->dir . '/storage';
    }

    protected function tearDown(): void
    {
        foreach (['storage/settings.lock', 'storage/owner-password', 'storage/setup-failures.json', 'storage/signature.html', 'storage/setup-code.txt', 'config.php'] as $file) {
            @unlink($this->dir . '/' . $file);
        }
        @rmdir($this->storage);
        @rmdir($this->dir);
    }

    private function installer(): Installer
    {
        $discovery = new MailDiscovery(
            function (string $url): ?string {
                foreach ($this->autoconfig as $prefix => $xml) {
                    if (str_starts_with($url, $prefix)) {
                        return $xml;
                    }
                }

                return null;
            },
            static fn (): array => [],
            fn (string $host): bool => in_array($host, $this->answering, true),
            fn (string $host, int $port): bool => in_array($host . ':' . $port, $this->smtpAnswering, true),
        );

        return new Installer($this->config, $this->storage, function (string $host, int $port, string $enc, string $user, string $password): void {
            if ($this->unreachable) {
                throw new \Estafette\Imap\ConnectionException('Could not connect.');
            }
            $this->logins[] = [$host, $port, $enc, $user, $password];
            if (!$this->imapAccepts) {
                throw new ImapException('NO [AUTHENTICATIONFAILED] Authentication failed.');
            }
        }, $discovery, fn (): array => $this->outbound);
    }

    /** @param array<string, string> $form */
    private function post(array $form, string $lang = 'en'): \Estafette\Http\Response
    {
        $form += [
            'email' => 'you@example.com', 'name' => 'Camille Exemple', 'host' => '', 'port' => '993', 'encryption' => 'ssl',
            'username' => '', 'mailbox_password' => 'mailbox secret', 'timezone' => 'Europe/Paris', 'language' => 'fr',
            'access' => 'draft', 'public_url' => 'https://estafette.example.com/', 'owner_password' => 'correct horse battery',
        ];
        if (!array_key_exists('setup_code', $form)) {
            @mkdir($this->storage, 0700, true);
            $form['setup_code'] = Installer::setupCode($this->storage);
        }

        return $this->installer()->handle(new Request('POST', '/setup', ['Accept-Language' => $lang], [], $form), 'https://estafette.example.com');
    }

    public function testShowsTheFormAndRedirectsTheRoot(): void
    {
        $page = $this->installer()->handle(new Request('GET', '/setup', ['Accept-Language' => 'fr-FR,fr;q=0.9']), 'https://estafette.example.com');
        self::assertSame(200, $page->status);
        self::assertStringContainsString('Installer Estafette', $page->body);
        self::assertStringContainsString('value="https://estafette.example.com"', $page->body);

        $root = $this->installer()->handle(new Request('GET', '/'), 'https://estafette.example.com');
        self::assertSame(302, $root->status);
        self::assertSame(503, $this->installer()->handle(new Request('POST', '/mcp'), 'https://x.example.com')->status);
    }

    public function testInstallsAfterTestingTheMailbox(): void
    {
        $done = $this->post([]);
        self::assertSame(200, $done->status);
        self::assertStringContainsString('https://estafette.example.com/mcp', $done->body);
        self::assertSame([['mail.example.com', 993, 'ssl', 'you@example.com', 'mailbox secret']], $this->logins);

        self::assertSame('0600', substr(sprintf('%o', fileperms($this->config)), -4));
        $config = Config::load($this->config);
        self::assertSame('you@example.com', $config->email());
        self::assertSame('mailbox secret', $config->imapPassword());
        self::assertSame('https://estafette.example.com', $config->get('public_url'));
        self::assertSame('fr', $config->get('language'));
        self::assertTrue((new OwnerPassword($this->storage . '/owner-password'))->verify('correct horse battery'));

        self::assertFileDoesNotExist($this->storage . '/setup-code.txt');

        // Once installed, the page is gone.
        self::assertSame(404, $this->installer()->handle(new Request('GET', '/setup'), 'https://estafette.example.com')->status);
        self::assertSame(404, $this->post([])->status);
    }

    public function testRequiresTheCodeFromTheStorageFolder(): void
    {
        $page = $this->installer()->handle(new Request('GET', '/setup'), 'https://estafette.example.com');
        self::assertStringContainsString('setup-code.txt', $page->body);
        $code = (string) file_get_contents($this->storage . '/setup-code.txt');
        self::assertMatchesRegularExpression('/^[A-Z2-9]{4}-[A-Z2-9]{4}\n$/', $code);
        self::assertSame('0600', substr(sprintf('%o', fileperms($this->storage . '/setup-code.txt')), -4));
        self::assertSame(trim($code), Installer::setupCode($this->storage), 'the code stays the same until installed');

        foreach (['', 'AAAA-AAAA'] as $wrong) {
            $refused = $this->post(['setup_code' => $wrong]);
            self::assertSame(400, $refused->status);
            self::assertStringContainsString('Wrong installation code', $refused->body);
        }
        self::assertSame([], $this->logins, 'the mailbox is never tried without the code');
        self::assertFileDoesNotExist($this->config);

        // Typed in lower case, without the dash: accepted.
        $done = $this->post(['setup_code' => strtolower(str_replace('-', '', trim($code)))]);
        self::assertSame(200, $done->status);
        self::assertFileExists($this->config);
    }

    public function testRefusesAWrongMailboxPasswordAndWritesNothing(): void
    {
        $this->imapAccepts = false;
        $page = $this->post([]);
        self::assertSame(400, $page->status);
        self::assertStringContainsString('refused the connection', $page->body);
        self::assertStringNotContainsString('mailbox secret', $page->body);
        self::assertFileDoesNotExist($this->config);
        self::assertFileDoesNotExist($this->storage . '/owner-password');
    }

    public function testFinalMailboxFailureRequiresFreshSecretsAndKeepsTheAddress(): void
    {
        self::assertSame(200, $this->post(['check' => 'mailbox'])->status);
        $this->imapAccepts = false;
        $page = $this->post([]);
        self::assertSame(400, $page->status);
        self::assertCount(2, $this->logins);
        self::assertStringContainsString('data-start="code"', $page->body);
        self::assertStringContainsString('value="you@example.com"', $page->body);
        foreach (['mailbox secret', 'correct horse battery', Installer::setupCode($this->storage)] as $secret) {
            self::assertStringNotContainsString($secret, $page->body);
        }
        self::assertFileDoesNotExist($this->config);
    }

    public function testInvalidOptionalPreferencesOpenForCorrection(): void
    {
        $page = $this->post(['timezone' => 'Invalid/Zone']);
        self::assertSame(400, $page->status);
        self::assertStringContainsString('es-preferences" open', $page->body);
        self::assertFileDoesNotExist($this->config);
    }

    public function testConfirmationAndTrashDoNotRequireSorting(): void
    {
        $page = $this->post(['access' => 'confirm', 'allow_trash' => '1']);
        self::assertSame(200, $page->status);
        $config = Config::load($this->config);
        self::assertSame('confirm', $config->get('access'));
        self::assertTrue($config->get('allow_trash'));
        self::assertFalse($config->get('allow_sort'));
    }

    public function testSecondSetupCannotOverwriteAnInstalledMailbox(): void
    {
        self::assertSame(200, $this->post(['access' => 'read'])->status);
        $original = file_get_contents($this->config);
        $this->post(['access' => 'send', 'owner_password' => 'different password']);
        self::assertSame($original, file_get_contents($this->config));
        self::assertTrue((new OwnerPassword($this->storage . '/owner-password'))->verify('correct horse battery'));
    }

    public function testReadOnlyGuideOmitsDraftVerification(): void
    {
        $page = $this->post(['access' => 'read']);
        self::assertSame(200, $page->status);
        self::assertSame(2, substr_count($page->body, 'type="checkbox"'));
        self::assertStringNotContainsString('The draft is visible', $page->body);
        self::assertSame('read', Config::load($this->config)->get('access'));
    }

    public function testValidatesTheForm(): void
    {
        $page = $this->post(['email' => 'nope', 'public_url' => 'http://estafette.example.com', 'owner_password' => 'short']);
        self::assertSame(400, $page->status);
        self::assertStringContainsString('Enter a valid email address', $page->body);
        self::assertStringContainsString('must start with https://', $page->body);
        self::assertStringContainsString('at least 12 characters', $page->body);
        self::assertStringContainsString('aria-invalid="true"', $page->body);
        self::assertSame([], $this->logins);

        $same = $this->post(['owner_password' => 'mailbox secret 1', 'mailbox_password' => 'mailbox secret 1']);
        self::assertStringContainsString('different from the mailbox one', $same->body);
        self::assertFileDoesNotExist($this->config);
    }

    public function testBlocksAfterTooManyFailures(): void
    {
        $this->imapAccepts = false;
        for ($i = 0; $i < 10; ++$i) {
            $this->post([]);
        }
        $this->imapAccepts = true;
        $page = $this->post([]);
        self::assertStringContainsString('Too many failed attempts', $page->body);
        self::assertCount(10, $this->logins);
        self::assertFileDoesNotExist($this->config);
    }

    public function testUsesTheHostAutoconfigAndSavesTheSignature(): void
    {
        $this->autoconfig['https://autoconfig.example.com/'] = <<<'XML'
            <?xml version="1.0"?>
            <clientConfig version="1.1"><emailProvider id="example.com">
              <incomingServer type="imap"><hostname>imap.example.net</hostname><port>143</port><socketType>STARTTLS</socketType><username>%EMAILADDRESS%</username></incomingServer>
              <incomingServer type="imap"><hostname>imap.example.net</hostname><port>993</port><socketType>SSL</socketType><username>%EMAILADDRESS%</username></incomingServer>
              <incomingServer type="pop3"><hostname>pop.example.net</hostname><port>995</port><socketType>SSL</socketType></incomingServer>
              <outgoingServer type="smtp"><hostname>smtp.example.net</hostname><port>465</port><socketType>SSL</socketType></outgoingServer>
            </emailProvider></clientConfig>
            XML;
        $this->answering = ['imap.example.net'];
        $done = $this->post(['signature' => '<p>Camille <b>Exemple</b></p>']);
        self::assertSame(200, $done->status, $done->body);
        self::assertStringContainsString('imap.example.net', $done->body);
        self::assertStringContainsString('bin/estafette watch --quiet', $done->body);
        self::assertSame([['imap.example.net', 993, 'ssl', 'you@example.com', 'mailbox secret']], $this->logins);
        $config = Config::load($this->config);
        self::assertSame('smtp.example.net', $config->smtpHost());
        self::assertSame(465, $config->smtpPort());
        self::assertStringContainsString('<b>Exemple</b>', (string) file_get_contents($this->storage . '/signature.html'));
        @unlink($this->storage . '/signature.html');
    }

    public function testAsksForTheServerWhenNothingIsFound(): void
    {
        $this->answering = [];
        $page = $this->post([]);
        self::assertSame(400, $page->status);
        self::assertStringContainsString('could not be found automatically', $page->body);
        self::assertStringContainsString('data-servers open', $page->body);
        self::assertSame([], $this->logins);
        self::assertFileDoesNotExist($this->config);
    }

    public function testShowsTheHostingCheck(): void
    {
        $page = $this->installer()->handle(new Request('GET', '/setup'), 'http://estafette.example.com');
        self::assertMatchesRegularExpression('/es-check--ok">.*?PHP 8.2 or newer/', $page->body);
        self::assertMatchesRegularExpression('/es-check--ko">(?:(?!<li).)*https address/', $page->body);
    }

    public function testChecksOneStepAtATime(): void
    {
        $code = $this->post(['check' => 'code', 'setup_code' => 'AAAA-AAAA']);
        self::assertSame(400, $code->status);
        $answer = json_decode($code->body, true);
        self::assertSame('code', $answer['step']);
        self::assertArrayHasKey('setup_code', $answer['errors']);

        // Later steps are not checked yet: a bad Estafette password does not matter here.
        $mailbox = $this->post(['check' => 'mailbox', 'owner_password' => '']);
        self::assertSame(200, $mailbox->status, $mailbox->body);
        self::assertStringContainsString('mail.example.com', (string) json_decode($mailbox->body, true)['message']);
        self::assertCount(1, $this->logins);
        self::assertFileDoesNotExist($this->config, 'a check never writes anything');

        $owner = $this->post(['check' => 'owner', 'owner_password' => 'short']);
        self::assertSame('owner', json_decode($owner->body, true)['step']);
        self::assertCount(1, $this->logins, 'the mailbox is only tested on its own step');

        $this->answering = [];
        $notFound = json_decode($this->post(['check' => 'mailbox'])->body, true);
        self::assertTrue($notFound['servers']);
    }

    public function testSpeaksTheBrowserLanguageAndOffersTheOthers(): void
    {
        $fr = $this->installer()->handle(new Request('GET', '/setup', ['Accept-Language' => 'de-DE,fr;q=0.8,en;q=0.5']), 'https://estafette.example.com');
        self::assertStringContainsString('<html lang="fr"', $fr->body);
        self::assertStringContainsString('hreflang="en"', $fr->body);
        $picked = $this->installer()->handle(new Request('GET', '/setup', ['Accept-Language' => 'fr'], ['lang' => 'en']), 'https://estafette.example.com');
        self::assertStringContainsString('<html lang="en"', $picked->body);
        self::assertStringContainsString('estafette_lang=en', $picked->headers['Set-Cookie'] ?? '');
    }

    public function testTakesTheSignatureFromAFile(): void
    {
        @mkdir($this->storage, 0700, true);
        $form = [
            'email' => 'you@example.com', 'mailbox_password' => 'mailbox secret', 'timezone' => 'Europe/Paris', 'language' => 'fr',
            'access' => 'draft', 'public_url' => 'https://estafette.example.com', 'owner_password' => 'correct horse battery',
            'setup_code' => Installer::setupCode($this->storage), 'port' => '993', 'encryption' => 'ssl',
        ];
        $request = new Request('POST', '/setup', [], [], $form, '', '0.0.0.0', ['signature_file' => '<p>Signé</p>']);
        self::assertSame(200, $this->installer()->handle($request, 'https://estafette.example.com')->status);
        self::assertSame('<p>Signé</p>', file_get_contents($this->storage . '/signature.html'));
        @unlink($this->storage . '/signature.html');
    }

    public function testAutoconfigNeverChoosesPlainText(): void
    {
        $xml = '<clientConfig><emailProvider><incomingServer type="imap"><hostname>imap.example.net</hostname><port>143</port><socketType>plain</socketType></incomingServer></emailProvider></clientConfig>';
        self::assertNull(MailDiscovery::parseAutoconfig($xml, 'you@example.com'));
        self::assertNull(MailDiscovery::parseAutoconfig('<!DOCTYPE x [<!ENTITY e SYSTEM "file:///etc/passwd">]><clientConfig/>', 'you@example.com'));
    }

    public function testFindsTheSendingServerNextToATypedImapServer(): void
    {
        // The case of OVH: imap.mail.ovh.net receives, smtp.mail.ovh.net sends.
        $this->smtpAnswering = ['smtp.mail.example.net:465'];
        $done = $this->post(['host' => 'imap.mail.example.net']);
        self::assertSame(200, $done->status);
        $config = Config::load($this->config);
        self::assertSame('imap.mail.example.net', $config->imapHost());
        self::assertSame('smtp.mail.example.net', $config->smtpHost());
        self::assertSame(465, $config->smtpPort());
        self::assertSame('ssl', $config->smtpEncryption());
    }

    public function testUsesTheSendingServerTypedByHand(): void
    {
        $this->smtpAnswering = [];
        $done = $this->post(['host' => 'imap.example.org', 'smtp_host' => 'out.example.org', 'smtp_port' => '587']);
        self::assertSame(200, $done->status);
        $config = Config::load($this->config);
        self::assertSame('out.example.org', $config->smtpHost());
        self::assertSame(587, $config->smtpPort());
        self::assertSame('starttls', $config->smtpEncryption());
    }

    public function testWritesTheSendingServerEvenWhenNoneAnswers(): void
    {
        $this->smtpAnswering = [];
        $done = $this->post([]);
        self::assertSame(200, $done->status);
        $config = Config::load($this->config);
        self::assertSame('mail.example.com', $config->get('smtp.host'));
        self::assertSame(465, $config->smtpPort());
    }

    public function testRefusesAWrongSendingServer(): void
    {
        $refused = $this->post(['smtp_host' => 'not a host', 'check' => 'mailbox']);
        self::assertSame(400, $refused->status);
        self::assertStringContainsString('"servers":true', $refused->body);
        self::assertFileDoesNotExist($this->config);
    }

    public function testUsesTheServersOfAKnownProvider(): void
    {
        $this->answering = ['imap.orange.fr'];
        $done = $this->post(['email' => 'camille@orange.fr']);
        self::assertSame(200, $done->status);
        self::assertSame([['imap.orange.fr', 993, 'ssl', 'camille@orange.fr', 'mailbox secret']], $this->logins);
        $config = Config::load($this->config);
        self::assertSame('smtp.orange.fr', $config->smtpHost());
        self::assertSame(465, $config->smtpPort());
    }

    public function testExplainsTheAppPasswordOfAKnownProvider(): void
    {
        $this->answering = ['imap.mail.me.com'];
        $this->imapAccepts = false;
        $page = $this->post(['email' => 'camille@icloud.com']);
        self::assertSame(400, $page->status);
        self::assertStringContainsString('app password', $page->body);
    }

    public function testSaysWhenAMailboxCannotBeOpened(): void
    {
        $page = $this->post(['email' => 'camille@hotmail.fr']);
        self::assertSame(400, $page->status);
        self::assertStringContainsString('official Claude and ChatGPT connectors', $page->body);
        self::assertSame([], $this->logins);
    }

    public function testBlamesTheHostingWhenMailPortsAreBlocked(): void
    {
        $this->answering = [];
        $this->outbound = [993 => false, 465 => false, 587 => true];
        $page = $this->post([]);
        self::assertSame(400, $page->status);
        self::assertStringContainsString('Your hosting blocks connections', $page->body);
        self::assertStringContainsString('993 blocked, 465 blocked, 587 open', $page->body);
    }

    public function testTellsAnUnreachableServerFromAWrongPassword(): void
    {
        $this->unreachable = true;
        $page = $this->post(['host' => 'mail.example.com']);
        self::assertSame(400, $page->status);
        self::assertStringContainsString('does not answer', $page->body);
        self::assertStringNotContainsString('refused', $page->body);
    }
}
