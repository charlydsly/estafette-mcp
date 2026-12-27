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
    private array $testsSent = [];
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
            }), function (\Symfony\Component\Mime\Email $mail): void {
                $this->testsSent[] = $mail;
            });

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
        self::assertStringContainsString('No compatible archive found.', $settings);
        self::assertStringNotContainsString('Estafette is up to date.', $settings);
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

    public function testOldCodeCannotSilentlyIgnoreNewAgentRestrictions(): void
    {
        $cookie = $this->login();
        $store = $this->app()->oauthStore();
        $store->saveToken('demo', 'access', 'agent', 'resource', 'mail', 'session', 300);
        $store->limitConnection('session', 'draft', false, false);
        mkdir($this->dir . '/code');
        $backup = $this->dir . '/storage/update/backup';
        mkdir($backup, 0700, true);
        file_put_contents($backup . '/.version', '1.0.0-rc.7');
        try {
            $response = $this->request('POST', ['action' => 'update_restore', 'token' => $this->token($cookie)], $cookie);
            self::assertStringContainsString('cannot enforce your new permissions', $response->body);
            self::assertFileExists($backup . '/.version');
        } finally {
            unlink($backup . '/.version');
            rmdir($backup);
            rmdir($this->dir . '/code');
        }
    }

    public function testLegacyWebApprovalCannotSilentlyEnableSending(): void
    {
        $config = $this->app()->config()->all();
        $config['access'] = 'delete';
        $config['delivery'] = ['require_approval' => true, 'allow_forward' => false];
        ConfigWriter::write($this->configPath, $config);
        self::assertSame('draft', $this->app()->access());
        self::assertTrue($this->app()->canTrash());
        $cookie = $this->login();
        $body = $this->request('GET', [], $cookie)->body;
        self::assertStringContainsString('Web approvals have been retired', $body);
        self::assertStringNotContainsString('value="decision"', $body);
        $form = ['action' => 'access', 'access' => 'confirm', 'token' => $this->token($cookie), 'allow_trash' => '1'];
        self::assertSame(302, $this->request('POST', $form, $cookie)->status);
        self::assertSame('confirm', $this->app()->access());
        self::assertTrue($this->app()->canTrash());
        self::assertFalse($this->app()->canSort());
        self::assertFalse($this->app()->config()->get('delivery.allow_forward'));
    }

    public function testConsentExplainsDeliveryLimitsWithoutListingAddresses(): void
    {
        foreach (Application::ACCESS_LEVELS as $level) {
            $config = $this->app()->config()->all();
            $config['access'] = $level;
            $config['delivery'] = ['allow_forward' => false, 'allowed_recipients' => ['private@example.org']];
            $app = new Application(Config::fromArray($config));
            $consent = new \Estafette\OAuth\ConsentPage('you@example.com', $level, 'en', $app->deliveryPolicy());
            $body = $consent->consent(['name' => 'Test'], 'https://example.org/callback', [])->body;
            self::assertStringNotContainsString('private@example.org', $body);
            self::assertSame($level === 'confirm', str_contains($body, 'cannot verify your reply'));
            foreach (['including Bcc', 'Forwards stay in drafts'] as $rule) {
                self::assertSame(in_array($level, ['confirm', 'send', 'delete'], true), str_contains($body, $rule));
            }
        }
        self::assertSame('draft', Application::cappedAccess('draft', 'send'));
        self::assertSame('read', Application::cappedAccess('delete', 'read'));
        self::assertSame('send', Application::cappedAccess('send', null));
        self::assertSame('read', Application::cappedAccess('send', 'unknown'));
    }

    public function testRoutineOptionsPreserveConnectionAndValidateHours(): void
    {
        $config = $this->app()->config()->all();
        $config['events']['claude_routine'] = ['url' => 'https://example.org/demo', 'token' => 'placeholder'];
        ConfigWriter::write($this->configPath, $config);
        $cookie = $this->login();
        $form = ['token' => $this->token($cookie), 'action' => 'routine', 'folders' => 'INBOX', 'hours' => '07:30-19:00',
            'detail' => 'count', 'min_interval' => '600'];
        foreach ([['hours' => '24:00-03:00'], ['min_interval' => '30'], ['detail' => 'body'], ['folders' => 'unknown']] as $invalid) {
            self::assertSame(400, $this->request('POST', $invalid + $form, $cookie)->status);
        }
        self::assertSame(302, $this->request('POST', $form, $cookie)->status);
        $saved = $this->app()->config()->get('events.claude_routine');
        self::assertSame('placeholder', $saved['token']);
        self::assertSame(['INBOX'], $saved['folders']);
        self::assertSame('count', $saved['detail']);
        self::assertSame(600, $saved['min_interval']);
    }

    public function testSettingsSaveConnectionAndRules(): void
    {
        $store = $this->app()->oauthStore();
        $store->saveToken('demo', 'access', 'agent', 'resource', 'mail', 'session', 300);
        $cookie = $this->login();
        $token = $this->token($cookie);
        $this->request('POST', ['action' => 'limit', 'family' => 'session', 'level' => 'read', 'token' => $token], $cookie);
        self::assertSame('read', $store->connectionAccess('session'));
        $form = ['action' => 'delivery', 'recipients' => '@example.org, a@example.com', 'block_forward' => '1', 'token' => $token];
        self::assertSame(400, $this->request('POST', ['recipients' => 'invalid'] + $form, $cookie)->status);
        $this->request('POST', $form, $cookie);
        $config = $this->app()->config();
        self::assertSame(['@example.org', 'a@example.com'], $config->get('delivery.allowed_recipients'));
        self::assertNull($config->get('delivery.require_approval'));
        self::assertFalse($config->get('delivery.allow_forward'));
    }

    public function testOnlyExplicitAllCanRemoveTheRecipientList(): void
    {
        $cookie = $this->login();
        $form = ['action' => 'delivery', 'token' => $this->token($cookie)];
        $this->request('POST', $form + ['scope' => 'list', 'recipients' => '@example.org'], $cookie);
        foreach (['list', 'unknown', ''] as $scope) {
            $failed = $this->request('POST', $form + ['scope' => $scope, 'recipients' => ' , ; '], $cookie);
            self::assertSame(400, $failed->status);
            self::assertStringContainsString('data-initial="rules"', $failed->body);
            self::assertSame(['@example.org'], $this->app()->config()->get('delivery.allowed_recipients'));
        }
        self::assertSame(400, $this->request('POST', $form, $cookie)->status);
        self::assertSame(302, $this->request('POST', $form + ['scope' => 'all'], $cookie)->status);
        self::assertSame([], $this->app()->config()->get('delivery.allowed_recipients'));
    }

    public function testFailedSettingsLockPreservesTheWholeSenderIdentity(): void
    {
        $cookie = $this->login();
        $storage = $this->dir . '/storage/';
        file_put_contents($storage . 'signature.html', '<p>Original</p>');
        file_put_contents($storage . 'signature.txt', 'Original');
        $form = ['token' => $this->token($cookie), 'action' => 'sending', 'name' => 'New name',
            'language' => 'fr', 'timezone' => 'UTC', 'signature' => '<p>Replacement</p>'];
        mkdir($storage . 'settings.lock');
        self::assertSame(400, $this->request('POST', $form, $cookie)->status);
        self::assertSame('Camille', $this->app()->config()->name());
        self::assertSame('<p>Original</p>', file_get_contents($storage . 'signature.html'));
        self::assertSame('Original', file_get_contents($storage . 'signature.txt'));
        rmdir($storage . 'settings.lock');
        self::assertSame(302, $this->request('POST', $form, $cookie)->status);
        self::assertSame('New name', $this->app()->config()->name());
        self::assertSame('<p>Replacement</p>', file_get_contents($storage . 'signature.html'));
        self::assertFileDoesNotExist($storage . 'signature.txt');
    }

    public function testUnwritableConfigRollsBackSignatureCreationReplacementAndRemoval(): void
    {
        $cookie = $this->login();
        $storage = $this->dir . '/storage/';
        $form = ['token' => $this->token($cookie), 'action' => 'sending', 'name' => 'Changed',
            'language' => 'fr', 'timezone' => 'UTC'];
        chmod($this->configPath, 0400);
        clearstatcache();
        if (is_writable($this->configPath)) {
            self::markTestSkipped('Requires a user subject to file permissions.');
        }
        self::assertSame(400, $this->request('POST', $form + ['signature' => 'New'], $cookie)->status);
        self::assertFileDoesNotExist($storage . 'signature.html');
        file_put_contents($storage . 'signature.html', '<p>Before</p>');
        file_put_contents($storage . 'signature.txt', 'Plain');
        foreach (['<p>New</p>', ''] as $value) {
            self::assertSame(400, $this->request('POST', $form + ['signature' => $value], $cookie)->status);
            self::assertSame('Camille', $this->app()->config()->name());
            self::assertSame('<p>Before</p>', file_get_contents($storage . 'signature.html'));
            self::assertSame('Plain', file_get_contents($storage . 'signature.txt'));
        }
    }

    public function testSignatureTestRequiresConfirmationAndCannotBeReplayedOrRedirected(): void
    {
        $cookie = $this->login();
        $path = $this->dir . '/storage/signature.html';
        file_put_contents($path, '<strong>Camille</strong>');
        $page = $this->request('GET', [], $cookie)->body;
        $form = ['token' => $this->token($cookie), 'action' => 'signature_test', 'to' => 'other@example.org'];
        foreach (['nonce', 'proof'] as $name) {
            self::assertSame(1, preg_match('/name="' . $name . '" value="([^"]+)"/', $page, $match));
            $form[$name] = $match[1];
        }
        self::assertSame(400, $this->request('POST', $form, $cookie)->status);
        $form['confirm'] = '1';
        file_put_contents($path, 'Changed');
        self::assertSame(400, $this->request('POST', $form, $cookie)->status);
        self::assertCount(0, $this->testsSent);
        file_put_contents($path, '<strong>Camille</strong>');
        $result = $this->request('POST', $form, $cookie);
        self::assertSame(302, $result->status);
        self::assertSame(400, $this->request('POST', $form, $cookie)->status);
        self::assertCount(1, $this->testsSent);
        self::assertSame('you@example.com', $this->testsSent[0]->getTo()[0]->getAddress());
        self::assertStringContainsString('<strong>Camille</strong>', $this->testsSent[0]->getHtmlBody());
        parse_str(parse_url($result->headers['Location'], PHP_URL_QUERY), $query);
        self::assertStringContainsString('SMTP server accepted', $this->request('GET', [], $cookie, $query)->body);
        $query['proof'] = 'invalid';
        self::assertStringNotContainsString('SMTP server accepted', $this->request('GET', [], $cookie, $query)->body);
    }

    public function testHealthSeparatesWatcherFromSubscriptionAndHidesPrivateDetails(): void
    {
        $cookie = $this->login();
        $events = $this->app()->eventStore();
        $events->watcherSeen('error', true, 'private detail');
        $page = $this->request('GET', [], $cookie)->body;
        self::assertStringContainsString('IMAP failed', $page);
        self::assertStringNotContainsString('private detail', $page);
        $events->watcherSeen('poll');
        $events->saveState(\Estafette\Events\MailEvents::watchKey('INBOX'), 1, 1);
        $page = $this->request('GET', [], $cookie)->body;
        self::assertStringContainsString('Watcher active', $page);
        self::assertStringContainsString('No active webhook', $page);
        self::assertStringContainsString('Confirm in your agent', $page);
        $store = $this->app()->oauthStore();
        $store->saveClient('client', null, 'Desk agent', ['https://example.org/callback'], 'none', 'test');
        $store->saveToken('demo', 'access', 'client', 'resource', 'mail', 'session', 300);
        $events->saveSubscription('demo', 'client', 'https://example.org/private-hook', 'mail', '{}', 'INBOX', 'private-key', time() + 300);
        $page = $this->request('GET', [], $cookie)->body;
        self::assertStringContainsString('Active clients · Desk agent', $page);
        self::assertStringNotContainsString('private-hook', $page);
        self::assertStringNotContainsString('private-key', $page);
        self::assertStringContainsString('Not tested on this page', $page);
        self::assertStringContainsString('session expired', $this->request('POST', ['action' => 'probe'])->body);
    }

    public function testPrivateWritesPreserveDataAndRejectUnsafeRecoveryFiles(): void
    {
        $storage = $this->dir . '/storage/';
        $target = $storage . 'sample';
        self::assertTrue(\Estafette\PrivateFile::replace($target, ''));
        self::assertSame(0600, fileperms($target) & 0777);
        self::assertFalse(\Estafette\PrivateFile::replace($target . '/missing', 'replacement'));
        self::assertSame('', file_get_contents($target));
        $path = $storage . SettingsPage::RESET_FILE;
        touch($storage . 'reset-password.txt');
        self::assertStringNotContainsString('Choose a new Estafette password', $this->request('GET')->body);
        if (DIRECTORY_SEPARATOR === '/') {
            self::assertTrue(symlink($target, $path));
            self::assertStringNotContainsString('Choose a new Estafette password', $this->request('GET')->body);
            unlink($path);
            self::assertTrue(link($target, $path));
            self::assertStringNotContainsString('Choose a new Estafette password', $this->request('GET')->body);
            self::assertSame('', file_get_contents($target));
        }
    }

    public function testResetsAForgottenPasswordWithAFileOnTheHosting(): void
    {
        touch($this->dir . '/storage/' . SettingsPage::RESET_FILE, time() - 7200);
        self::assertStringContainsString('more than an hour old', $this->request('GET')->body);

        touch($this->dir . '/storage/' . SettingsPage::RESET_FILE);
        self::assertStringContainsString('Choose a new Estafette password', $this->request('GET')->body);
        $path = $this->dir . '/storage/' . SettingsPage::RESET_FILE;
        $code = trim(file_get_contents($path));
        self::assertMatchesRegularExpression('/^[a-f0-9]{32}$/', $code);
        self::assertStringNotContainsString($code, $this->request('GET')->body);
        $form = ['action' => 'reset', 'new_password' => 'another long password'];
        foreach (['', 'incorrect', str_repeat('0', 32)] as $bad) {
            self::assertSame(400, $this->request('POST', $form + ['recovery_code' => $bad])->status);
            self::assertTrue($this->app()->ownerPassword()->verify(self::PASSWORD));
        }
        touch($path, time() - 7200);
        self::assertNotSame(302, $this->request('POST', $form + ['recovery_code' => $code])->status);
        self::assertTrue($this->app()->ownerPassword()->verify(self::PASSWORD));
        touch($path);
        $done = $this->request('POST', $form + ['recovery_code' => $code]);
        self::assertSame(302, $done->status);
        self::assertFileDoesNotExist($this->dir . '/storage/' . SettingsPage::RESET_FILE);
        touch($path);
        $replay = ['new_password' => 'a different password', 'recovery_code' => $code] + $form;
        self::assertSame(400, $this->request('POST', $replay)->status);
        self::assertTrue($this->app()->ownerPassword()->verify('another long password'));
    }
}
