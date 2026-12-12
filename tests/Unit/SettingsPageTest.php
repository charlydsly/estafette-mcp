<?php

declare(strict_types=1);

namespace Estafette\Tests\Unit;

use Estafette\Application;
use Estafette\Config;
use Estafette\Http\Request;
use Estafette\Http\Response;
use Estafette\Imap\ImapException;
use Estafette\Settings\SettingsPage;
use Estafette\Setup\ConfigWriter;
use Estafette\Update\ReleaseChecker;
use Estafette\Update\Updater;
use PHPUnit\Framework\TestCase;

final class SettingsPageTest extends TestCase
{
    private const PASSWORD = 'correct horse battery';
    private string $dir;
    private string $configPath;
    private bool $imapAccepts = true;
    /** @var list<array<string, mixed>> releases GitHub answers with */
    private array $releases = [];

    protected function setUp(): void
    {
        $this->dir = sys_get_temp_dir() . '/estafette-settings-' . bin2hex(random_bytes(4));
        mkdir($this->dir . '/storage', 0700, true);
        $this->configPath = $this->dir . '/config.php';
        ConfigWriter::write($this->configPath, [
            'account' => ['email' => 'you@example.com', 'name' => 'Camille'],
            'imap' => ['host' => 'mail.example.com', 'username' => 'you@example.com', 'password' => 'old secret'],
            'access' => 'draft', 'language' => 'en', 'timezone' => 'Europe/Paris',
            'public_url' => 'https://estafette.example.com', 'storage_path' => $this->dir . '/storage',
        ]);
        $this->app()->ownerPassword()->set(self::PASSWORD);
    }

    protected function tearDown(): void
    {
        foreach (array_merge(glob($this->dir . '/storage/update/*') ?: [], glob($this->dir . '/storage/update/.htaccess') ?: []) as $file) {
            is_dir($file) ? @rmdir($file) : unlink($file);
        }
        @rmdir($this->dir . '/storage/update');
        foreach (glob($this->dir . '/storage/*') ?: [] as $file) {
            is_dir($file) ? @rmdir($file) : unlink($file);
        }
        @rmdir($this->dir . '/storage');
        @unlink($this->configPath);
        @rmdir($this->dir);
    }

    private function app(): Application
    {
        return new Application(Config::load($this->configPath));
    }

    /** @param array<string, string> $form */
    private function request(string $method, array $form = [], ?string $cookie = null, array $query = []): Response
    {
        $page = new SettingsPage($this->app(), $this->configPath, function (): void {
            if (!$this->imapAccepts) {
                throw new ImapException('NO');
            }
        }, new ReleaseChecker(Application::VERSION, $this->dir . '/storage', fn (): array => ['status' => 200, 'body' => (string) json_encode($this->releases)]),
            new Updater($this->dir . '/code', $this->dir . '/storage', Application::VERSION, static function (): void {
                throw new \Estafette\Update\UpdateException('download');
            }));

        return $page->handle(new Request($method, '/settings', $cookie !== null ? ['Cookie' => $cookie] : [], $query, $form, '', '198.51.100.4'));
    }

    private function login(): string
    {
        $response = $this->request('POST', ['action' => 'login', 'password' => self::PASSWORD]);
        self::assertSame(302, $response->status);
        preg_match('/^(estafette_settings=[^;]+)/', $response->headers['Set-Cookie'], $m);

        return $m[1];
    }

    private function token(string $cookie): string
    {
        preg_match('/name="token" value="([a-f0-9]+)"/', $this->request('GET', [], $cookie)->body, $m);

        return $m[1];
    }

    public function testAsksForThePasswordFirst(): void
    {
        $page = $this->request('GET');
        self::assertStringContainsString('Open the settings', $page->body);
        self::assertStringNotContainsString('Connected agents', $page->body);
        self::assertSame(401, $this->request('POST', ['action' => 'login', 'password' => 'wrong'])->status);
        self::assertStringContainsString('Open the settings', $this->request('GET', [], 'estafette_settings=9999999999.' . str_repeat('a', 64))->body, 'a forged cookie opens nothing');

        $cookie = $this->login();
        $settings = $this->request('GET', [], $cookie);
        self::assertStringContainsString('Connected agents', $settings->body);
        self::assertStringContainsString('https://estafette.example.com/mcp', $settings->body);
    }

    public function testAnnouncesANewerVersionAndReportsAFailedUpdate(): void
    {
        $cookie = $this->login();
        $settings = $this->request('GET', [], $cookie)->body;
        self::assertStringContainsString('Estafette is up to date.', $settings);
        self::assertStringContainsString(Application::VERSION, $settings);

        $this->releases = [['tag_name' => 'v99.0.0-alpha', 'prerelease' => true, 'draft' => false, 'html_url' => 'https://github.com/charlydsly/estafette-mcp/releases/tag/v99.0.0-alpha',
            'assets' => [['name' => 'estafette-99.0.0-alpha.zip', 'digest' => 'sha256:' . str_repeat('b', 64),
                'browser_download_url' => 'https://github.com/charlydsly/estafette-mcp/releases/download/v99.0.0-alpha/estafette-99.0.0-alpha.zip']]]];
        @mkdir($this->dir . '/code', 0700);
        $token = $this->token($cookie);
        self::assertSame(302, $this->request('POST', ['action' => 'update_check', 'token' => $token], $cookie)->status);
        $settings = $this->request('GET', [], $cookie)->body;
        self::assertStringContainsString('Version 99.0.0-alpha is available.', $settings);
        self::assertStringContainsString('Install version 99.0.0-alpha', $settings);

        $failed = $this->request('POST', ['action' => 'update', 'token' => $token], $cookie);
        self::assertSame(400, $failed->status);
        self::assertStringContainsString('could not be downloaded. Nothing was changed.', $failed->body);
        @rmdir($this->dir . '/code');
    }

    public function testSavesTheAccessLevelAndTheMailboxPassword(): void
    {
        $cookie = $this->login();
        $token = $this->token($cookie);
        self::assertSame(400, $this->request('POST', ['action' => 'access', 'access' => 'send', 'token' => 'forged'], $cookie)->status);
        self::assertSame('draft', Config::load($this->configPath)->get('access'));

        $saved = $this->request('POST', ['action' => 'access', 'access' => 'send', 'token' => $token], $cookie);
        self::assertSame(302, $saved->status);
        self::assertSame('send', Config::load($this->configPath)->get('access'));
        self::assertSame('old secret', Config::load($this->configPath)->imapPassword(), 'other settings are kept');

        $this->imapAccepts = false;
        $refused = $this->request('POST', ['action' => 'mailbox', 'mailbox_password' => 'new secret', 'token' => $token], $cookie);
        self::assertSame(400, $refused->status);
        self::assertSame('old secret', Config::load($this->configPath)->imapPassword());
        $this->imapAccepts = true;
        $this->request('POST', ['action' => 'mailbox', 'mailbox_password' => 'new secret', 'token' => $token], $cookie);
        self::assertSame('new secret', Config::load($this->configPath)->imapPassword());

        $this->request('POST', ['action' => 'sending', 'name' => 'Camille E.', 'language' => 'fr', 'timezone' => 'Europe/Paris', 'signature' => '<p>Sig</p>', 'token' => $token], $cookie);
        self::assertSame('Camille E.', Config::load($this->configPath)->name());
        self::assertSame('<p>Sig</p>', file_get_contents($this->dir . '/storage/signature.html'));
    }

    public function testResetsAForgottenPasswordWithAFileOnTheHosting(): void
    {
        touch($this->dir . '/storage/' . SettingsPage::RESET_FILE, time() - 7200);
        self::assertStringContainsString('more than an hour old', $this->request('GET')->body);

        touch($this->dir . '/storage/' . SettingsPage::RESET_FILE);
        self::assertStringContainsString('Choose a new Estafette password', $this->request('GET')->body);
        $done = $this->request('POST', ['action' => 'reset', 'new_password' => 'another long password']);
        self::assertSame(302, $done->status);
        self::assertFileDoesNotExist($this->dir . '/storage/' . SettingsPage::RESET_FILE);
        self::assertTrue($this->app()->ownerPassword()->verify('another long password'));
    }
}
