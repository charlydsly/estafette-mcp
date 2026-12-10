<?php

declare(strict_types=1);

namespace Estafette\Tests\Unit;

use Estafette\Config;
use Estafette\Http\Request;
use Estafette\Imap\ImapException;
use Estafette\OAuth\OwnerPassword;
use Estafette\Setup\Installer;
use PHPUnit\Framework\TestCase;

final class InstallerTest extends TestCase
{
    private string $dir;
    private string $config;
    private string $storage;
    /** @var list<array{string, int, string, string, string}> */
    private array $logins = [];
    private bool $imapAccepts = true;

    protected function setUp(): void
    {
        $this->dir = sys_get_temp_dir() . '/estafette-setup-' . bin2hex(random_bytes(4));
        mkdir($this->dir);
        $this->config = $this->dir . '/config.php';
        $this->storage = $this->dir . '/storage';
    }

    protected function tearDown(): void
    {
        foreach (['storage/owner-password', 'storage/setup-failures.json', 'config.php'] as $file) {
            @unlink($this->dir . '/' . $file);
        }
        @rmdir($this->storage);
        @rmdir($this->dir);
    }

    private function installer(): Installer
    {
        return new Installer($this->config, $this->storage, function (string $host, int $port, string $enc, string $user, string $password): void {
            $this->logins[] = [$host, $port, $enc, $user, $password];
            if (!$this->imapAccepts) {
                throw new ImapException('NO [AUTHENTICATIONFAILED] Authentication failed.');
            }
        });
    }

    /** @param array<string, string> $form */
    private function post(array $form, string $lang = 'en'): \Estafette\Http\Response
    {
        $form += [
            'email' => 'you@example.com', 'name' => 'Camille Exemple', 'host' => '', 'port' => '993', 'encryption' => 'ssl',
            'username' => '', 'mailbox_password' => 'mailbox secret', 'timezone' => 'Europe/Paris', 'language' => 'fr',
            'access' => 'draft', 'public_url' => 'https://estafette.example.com/', 'owner_password' => 'correct horse battery',
            'owner_password_again' => 'correct horse battery',
        ];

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

        // Once installed, the page is gone.
        self::assertSame(404, $this->installer()->handle(new Request('GET', '/setup'), 'https://estafette.example.com')->status);
        self::assertSame(404, $this->post([])->status);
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

    public function testValidatesTheForm(): void
    {
        $page = $this->post(['email' => 'nope', 'public_url' => 'http://estafette.example.com', 'owner_password_again' => 'something else']);
        self::assertSame(400, $page->status);
        self::assertStringContainsString('Enter a valid email address.', $page->body);
        self::assertStringContainsString('must start with https://', $page->body);
        self::assertStringContainsString('The two passwords differ.', $page->body);
        self::assertSame([], $this->logins);

        $same = $this->post(['owner_password' => 'mailbox secret 1', 'owner_password_again' => 'mailbox secret 1', 'mailbox_password' => 'mailbox secret 1']);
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
}
