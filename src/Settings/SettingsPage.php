<?php

declare(strict_types=1);

namespace Estafette\Settings;

use Estafette\Application;
use Estafette\Config;
use Estafette\PrivateFile;
use Estafette\Http\Request;
use Estafette\Http\Response;
use Estafette\Imap\ImapClient;
use Estafette\Imap\ImapException;
use Estafette\OAuth\OwnerPassword;
use Estafette\Setup\ConfigWriter;
use Estafette\Setup\Installer;
use Estafette\Update\Http;
use Estafette\Update\ReleaseChecker;
use Estafette\Update\UpdateException;
use Estafette\Update\Updater;
use Estafette\Ui\Guide;
use Estafette\Ui\Html;
use Estafette\Ui\Lang;

/**
 * The settings page (/settings), for people without a terminal: agents
 * connected, access level, name and signature, mailbox password, Estafette
 * password, alerts, updates.
 *
 * Protected by the Estafette password (same rate limit as the consent
 * page). A forgotten password is reset by creating the file
 * storage/recovery-code.txt with the host's file manager: only the owner
 * of the hosting can do that, and the file only counts for one hour.
 */
final class SettingsPage
{
    public const COOKIE = 'estafette_settings';
    public const RESET_FILE = 'recovery-code.txt';
    private const SESSION_TTL = 3600;
    private const RESET_TTL = 3600;

    /** @var \Closure(string, int, string, string, string): void */
    private \Closure $imapTest;

    /**
     * @param \Closure(string, int, string, string, string): void|null $imapTest host, port, encryption, user, password; throws ImapException
     */
    public function __construct(
        private readonly Application $app,
        private readonly string $configPath,
        ?\Closure $imapTest = null,
        private ?ReleaseChecker $releases = null,
        private ?Updater $updater = null,
        private readonly ?\Closure $sendTest = null,
    ) {
        $this->imapTest = $imapTest ?? static function (string $host, int $port, string $encryption, string $user, string $password): void {
            $client = ImapClient::connect($host, $port, $encryption, true, 20);
            $client->login($user, $password);
            $client->logout();
        };
    }

    public function handle(Request $request): Response
    {
        $lang = Lang::detect($request, $this->app->language());
        $owner = $this->app->ownerPassword();
        $action = $request->method === 'POST' ? (string) $request->input('action') : '';

        // Forgotten password: the owner must read the one-time code on the host.
        $reset = $this->resetState();
        if ($reset === 'valid') {
            if ($action === 'reset') {
                $password = (string) $request->input('new_password');
                if (mb_strlen($password) < OwnerPassword::MIN_LENGTH) {
                    return $this->resetPage($lang, 'owner_short');
                }
                if ($this->resetState(trim((string) $request->input('recovery_code'))) !== 'consumed') {
                    return $this->resetPage($lang, 'recovery_code');
                }
                $owner->set($password);
                $this->app->oauthStore()->clearEvents('login_failed');

                return $this->startSession($lang, 'password_reset');
            }

            return $this->resetPage($lang);
        }

        if (!$owner->isSet()) {
            return $this->loginPage($lang, $request, 'no_password', $reset);
        }
        if (!$this->validSession($request)) {
            if ($action !== 'login') {
                $expired = $action !== '' || $this->sessionCookie($request) !== null;

                return $this->loginPage($lang, $request, $expired ? 'session' : null, $reset);
            }
            if ($this->loginBlocked($request->clientIp)) {
                return $this->loginPage($lang, $request, 'blocked', $reset);
            }
            if (!$owner->verify((string) $request->input('password'))) {
                $this->app->oauthStore()->recordEvent('login_failed', $request->clientIp);

                return $this->loginPage($lang, $request, $this->loginBlocked($request->clientIp) ? 'blocked' : 'wrong_password', $reset);
            }

            return $this->startSession($lang, null);
        }

        if ($action === '') {
            return $this->settingsPage($lang, $request, [], is_string($request->query['saved'] ?? null) ? $request->query['saved'] : null);
        }
        if (!hash_equals($this->csrf($request), (string) $request->input('token'))) {
            return $this->settingsPage($lang, $request, ['_general' => 'expired']);
        }

        return match ($action) {
            'logout' => $this->logout(),
            'access' => $this->saveAccess($lang, $request),
            'probe' => $this->settingsPage($lang, $request),
            'signature_test' => $this->signatureTest($lang, $request),
            'sending' => $this->saveSending($lang, $request),
            'mailbox' => $this->saveMailbox($lang, $request),
            'owner' => $this->saveOwner($lang, $request),
            'limit' => $this->limitConnection($lang, $request),
            'routine' => $this->routine($lang, $request),
            'delivery' => $this->delivery($lang, $request),
            'revoke' => $this->revoke($request),
            'update_check' => $this->checkUpdates(),
            'update' => $this->update($lang, $request),
            'update_restore' => $this->restore($lang, $request),
            default => $this->settingsPage($lang, $request),
        };
    }

    // Saving ---------------------------------------------------------------

    private function saveAccess(Lang $lang, Request $request): Response
    {
        $access = (string) $request->input('access');
        if (!in_array($access, Application::ACCESS_LEVELS, true)) {
            return $this->settingsPage($lang, $request, ['access' => 'access']);
        }

        $this->app->oauthStore()->clearConfirmations();
        return $this->write($lang, $request, 'rules', static function (array $c) use ($access, $request): array {
            unset($c['delivery']['require_approval']);
            $c['access'] = $access;
            $c['allow_sort'] = $access !== 'read' && $request->input('allow_sort') === '1';
            $c['allow_trash'] = $access !== 'read' && ($access === 'delete' || $request->input('allow_trash') === '1');
            return $c;
        });
    }

    private function testProof(Request $request, string $nonce): string
    {
        $signature = $this->app->signature();
        $context = [$nonce, $this->app->config()->email(), $signature->html, $signature->text];

        return hash_hmac('sha256', serialize($context), $this->csrf($request));
    }

    /** Explicit owner action with a fixed recipient and content. Consume the confirmation before SMTP. */
    private function signatureTest(Lang $lang, Request $request): Response
    {
        $nonce = (string) $request->input('nonce');
        if ($request->input('confirm') !== '1' || !preg_match('/^[a-f0-9]{32}$/D', $nonce)
            || !hash_equals($this->testProof($request, $nonce), (string) $request->input('proof'))
            || $this->app->signature()->isEmpty()) {
            return $this->settingsPage($lang, $request, ['_general' => 'confirm_test']);
        }
        $store = $this->app->oauthStore();
        $allowed = $store->transaction(static function () use ($store, $nonce): bool {
            if ($store->countEvents('signature_test', 3600, $nonce) || $store->countEvents('signature_test', 60)) {
                return false;
            }
            $store->recordEvent('signature_test', $nonce);

            return true;
        });
        if (!$allowed) {
            return $this->settingsPage($lang, $request, ['_general' => 'test_wait']);
        }
        try {
            $mail = $this->app->composer()->compose(new \Estafette\Mail\Outgoing(
                [$this->app->config()->email()], $lang->t('signature.subject'), $lang->t('signature.body'),
            ));
            $send = $this->sendTest ?? $this->app->smtpSender()->send(...);
            $send($mail);
        } catch (\Throwable) {
            return $this->settingsPage($lang, $request, ['_general' => 'test_failed']);
        }
        $until = time() + 60;
        $proof = hash_hmac('sha256', 'test|' . $until, $this->csrf($request));

        return Response::redirect("settings?tested=$until&proof=$proof#sending");
    }

    private function saveSending(Lang $lang, Request $request): Response
    {
        $name = trim((string) $request->input('name'));
        $language = (string) $request->input('language');
        $timezone = (string) $request->input('timezone');
        $signature = trim((string) $request->input('signature'));
        $file = $request->file('signature_file');
        if ($file !== null && trim($file) !== '') {
            $signature = trim($file);
        }
        $errors = [];
        if (strlen($signature) > 100_000) {
            $errors['signature'] = 'signature';
        }
        if (!in_array($language, ['en', 'fr'], true)) {
            $errors['language'] = 'language';
        }
        if (!in_array($timezone, \DateTimeZone::listIdentifiers(), true)) {
            $errors['timezone'] = 'timezone';
        }
        if ($errors !== []) {
            return $this->settingsPage($lang, $request, $errors);
        }
        return $this->write($lang, $request, 'sending', static function (array $c) use ($name, $language, $timezone): array {
            $c['account'] = ['name' => $name] + (is_array($c['account'] ?? null) ? $c['account'] : []);
            $c['language'] = $language;
            $c['timezone'] = $timezone;

            return $c;
        }, $signature);
    }

    /** Save both signature formats and the sender details under the same settings lock.
     * @param array<string, mixed> $config
     */
    private function writeSender(array $config, string $signature): bool
    {
        $path = $this->signaturePath();
        if ($path === null) {
            return ConfigWriter::write($this->configPath, $config);
        }
        $old = is_file($path) ? @file_get_contents($path) : null;
        if ($old === false) {
            return false;
        }
        if (str_replace("\r\n", "\n", $signature) === str_replace("\r\n", "\n", trim($old ?? ''))) {
            return ConfigWriter::write($this->configPath, $config);
        }

        // Do not lose a hand-written plain text alternative on a failed save.
        $text = (string) preg_replace('/\.html?$/i', '.txt', $path);
        $removeText = $text !== $path && is_file($text);
        $oldText = $removeText ? @file_get_contents($text) : null;
        if ($oldText === false || ($removeText && is_link($text)) || ($signature === '' && is_link($path))) {
            return false;
        }
        if (!is_dir(dirname($path))) {
            @mkdir(dirname($path), 0700, true);
        }
        if (!($signature === '' ? @unlink($path) : PrivateFile::replace($path, $signature))) {
            return false;
        }

        $saved = false;
        $removed = false;
        try {
            if ($removeText) {
                $removed = @unlink($text);
                if (!$removed) {
                    return false;
                }
            }
            $saved = ConfigWriter::write($this->configPath, $config);

            return $saved;
        } finally {
            if (!$saved) {
                $htmlOk = $old === null ? @unlink($path) : PrivateFile::replace($path, $old);
                $textOk = !$removed || PrivateFile::replace($text, (string) $oldText);
                if (!$htmlOk || !$textOk) {
                    throw new \RuntimeException('Could not restore sender signature after a failed save.');
                }
            }
        }
    }

    private function saveMailbox(Lang $lang, Request $request): Response
    {
        $password = (string) $request->input('mailbox_password');
        if ($password === '') {
            return $this->settingsPage($lang, $request, ['mailbox_password' => 'required']);
        }
        $config = $this->app->config();
        try {
            ($this->imapTest)($config->imapHost(), $config->imapPort(), $config->imapEncryption(), $config->imapUsername(), $password);
        } catch (ImapException) {
            return $this->settingsPage($lang, $request, ['mailbox_password' => 'imap_failed']);
        }

        return $this->write($lang, $request, 'mailbox', static function (array $c) use ($password): array {
            $c['imap'] = ['password' => $password] + (is_array($c['imap'] ?? null) ? $c['imap'] : []);

            return $c;
        });
    }

    private function saveOwner(Lang $lang, Request $request): Response
    {
        $owner = $this->app->ownerPassword();
        if (!$owner->verify((string) $request->input('current_password'))) {
            $this->app->oauthStore()->recordEvent('login_failed', $request->clientIp);

            return $this->settingsPage($lang, $request, ['current_password' => 'wrong_password']);
        }
        $new = (string) $request->input('new_password');
        if (mb_strlen($new) < OwnerPassword::MIN_LENGTH) {
            return $this->settingsPage($lang, $request, ['new_password' => 'owner_short']);
        }
        $owner->set($new);

        // The session was tied to the old password: open a new one.
        return $this->startSession($lang, 'owner');
    }

    private function limitConnection(Lang $lang, Request $request): Response
    {
        $family = (string) $request->input('family');
        $level = $request->input('level');
        $store = $this->app->oauthStore();
        if (!in_array($family, array_column($store->connections(), 'family'), true)
            || !in_array($level, ['inherit', ...Application::ACCESS_LEVELS], true)) {
            return $this->settingsPage($lang, $request, ['_general' => 'expired']);
        }
        $store->limitConnection($family, $level === 'inherit' ? null : $level,
            $request->input('allow_sort') === '1', $request->input('allow_trash') === '1');
        $this->app->auditLog()->record('connection_limit', ['mode' => $level]);

        return Response::redirect('settings?saved=agents');
    }

    private function routine(Lang $lang, Request $request): Response
    {
        $hours = trim((string) $request->input('hours'));
        $detail = $request->input('detail');
        $interval = filter_var($request->input('min_interval'), FILTER_VALIDATE_INT);
        $folders = preg_split('/\s*,\s*/', trim((string) $request->input('folders')), -1, PREG_SPLIT_NO_EMPTY);
        if ($interval < 60 || $interval > 86400 || array_diff($folders, $this->app->watchedFolders())
            || !\Estafette\Events\ClaudeRoutine::validSchedule($hours, $detail ?? '', $folders)) {
            return $this->settingsPage($lang, $request, ['_general' => 'routine']);
        }

        return $this->write($lang, $request, 'alerts', static function (array $c) use ($detail, $interval, $hours, $folders): array {
            $c['events']['claude_routine'] = ['folders' => $folders, 'hours' => $hours, 'detail' => $detail, 'min_interval' => $interval]
                + ($c['events']['claude_routine'] ?? []);

            return $c;
        });
    }

    private function delivery(Lang $lang, Request $request): Response
    {
        $rules = preg_split('/[\s,;]+/', strtolower((string) $request->input('recipients')), -1, PREG_SPLIT_NO_EMPTY);
        // Older forms may submit a list. Only an explicit choice can remove it.
        $scope = $request->input('scope') ?? 'list';
        if ($scope === 'all') {
            $rules = [];
        } elseif ($scope !== 'list' || !$rules) {
            return $this->settingsPage($lang, $request, ['_general' => 'recipient']);
        }
        foreach ($rules as $rule) {
            if (!filter_var(str_starts_with($rule, '@') ? 'user' . $rule : $rule, FILTER_VALIDATE_EMAIL)) {
                return $this->settingsPage($lang, $request, ['_general' => 'recipient']);
            }
        }
        $policy = [
            'allowed_recipients' => array_values(array_unique($rules)),
            'allow_forward' => $request->input('block_forward') !== '1',
        ];

        $this->app->oauthStore()->clearConfirmations();
        return $this->write($lang, $request, 'rules', static function (array $c) use ($policy): array {
            $c['delivery'] = $policy + ($c['delivery'] ?? []);
            return $c;
        });
    }

    private function revoke(Request $request): Response
    {
        $family = (string) $request->input('family');
        $store = $this->app->oauthStore();
        foreach ($store->connections() as $connection) {
            if (hash_equals($connection['family'], $family)) {
                $store->revokeFamily($family);
                break;
            }
        }

        return Response::redirect('settings?saved=agents');
    }

    // Updates ------------------------------------------------------------------

    private function checkUpdates(): Response
    {
        if ($this->updatesChecked()) {
            $this->releases()->status(true);
        }

        return Response::redirect('settings#update');
    }

    private function update(Lang $lang, Request $request): Response
    {
        $status = $this->updatesChecked() ? $this->releases()->status() : null;
        if ($status !== null && $status['error'] !== null) {
            return $this->settingsPage($lang, $request, ['_general' => 'offline']);
        }
        $newer = $status !== null && $status['error'] === null ? $this->releases()->newer($status) : null;
        try {
            if ($newer === null) {
                throw new UpdateException('up_to_date');
            }
            $this->updater()->install($newer);
        } catch (UpdateException $e) {
            return $this->settingsPage($lang, $request, ['_update' => $e->reason]);
        }

        // The next page is served by the new code.
        return Response::redirect('settings?saved=updated#update');
    }

    private function restore(Lang $lang, Request $request): Response
    {
        try {
            // Code-only rollback keeps config.php and SQLite. RC7 cannot enforce split permissions.
            $backup = $this->updater()->backupVersion();
            $config = $this->app->config();
            if ($backup !== null && version_compare($backup, '1.0.0-rc.7.1', '<')
                && ($this->app->access() === 'confirm' || $config->get('allow_sort') === false
                    || $config->get('allow_trash') !== null || $this->app->oauthStore()->hasNewConnectionRules())) {
                return $this->settingsPage($lang, $request, ['_update' => 'permissions']);
            }
            $this->updater()->restore();
        } catch (UpdateException $e) {
            return $this->settingsPage($lang, $request, ['_update' => $e->reason]);
        }

        return Response::redirect('settings?saved=restored#update');
    }

    private function updatesChecked(): bool
    {
        return $this->app->config()->get('updates.check', true) !== false;
    }

    private function releases(): ReleaseChecker
    {
        return $this->releases ??= new ReleaseChecker(Application::VERSION, $this->app->storagePath());
    }

    private function updater(): Updater
    {
        $health = $this->app->publicUrl() . '/.well-known/oauth-protected-resource';

        return $this->updater ??= new Updater(dirname(__DIR__, 2), $this->app->storagePath(), Application::VERSION, null, null,
            static function () use ($health): ?int {
                try {
                    return Http::get($health, 15, 100_000)['status'] ?: null;
                } catch (UpdateException) {
                    return null;
                }
            });
    }

    /** The updates section: installed version, newer one, how to install it. */
    private function updateSection(Lang $lang, string $token, ?string $error, ?string $saved, ?array $newer, ?array $status): string
    {
        $e = Html::e(...);
        $button = static fn (string $action, string $label, string $kind): string => '<form method="post" action="settings"><input type="hidden" name="action" value="' . $action . '">' . $token
            . '<button type="submit" class="es-button es-button--' . $kind . '">' . Html::e($label) . '</button></form>';
        $html = '<dl class="es-facts"><div><dt>' . $e($lang->t('settings.update_installed')) . '</dt><dd>' . $e(Application::VERSION) . '</dd></div>';
        if ($status !== null) {
            $html .= '<div><dt>' . $e($lang->t('settings.update_checked')) . '</dt><dd>' . $e(gmdate('Y-m-d H:i', $status['checked_at']) . ' UTC') . '</dd></div>';
        }
        if ($status !== null) {
            $latest = $status['error'] !== null ? $lang->t('health.unverified') : ($status['latest']['version'] ?? $lang->t('health.no_release'));
            $html .= '<div><dt>' . $e($lang->t('health.latest')) . '</dt><dd>' . $e($latest) . '</dd></div>';
        }
        $html .= '</dl>';
        if ($saved === 'updated' || $saved === 'restored') {
            $html .= Html::alert('success', '<p>' . $e($lang->t('settings.update_' . $saved, ['version' => Application::VERSION])) . '</p>', null, true);
        }
        if ($error !== null) {
            $html .= Html::alert('error', '<p>' . $e($lang->t('settings.update_err_' . $error)) . '</p>', null, true);
        }
        if ($status === null) {
            return $html . '<p class="es-field__hint">' . $e($lang->t('settings.update_off')) . '</p>';
        }
        if ($status['error'] !== null) {
            $html .= Html::alert('warning', '<p>' . $e($lang->t('settings.update_unreachable')) . '</p>');
        } elseif ($status['latest'] === null) {
            $html .= Html::alert('info', '<p>' . $e($lang->t('health.no_release')) . '</p>');
        } elseif ($newer === null) {
            $html .= Html::alert('success', '<p>' . $e($lang->t('settings.update_none')) . '</p>');
        } else {
            $notes = $newer['url'] !== '' ? ' <a href="' . $e($newer['url']) . '" target="_blank" rel="noopener">' . $e($lang->t('settings.update_notes')) . '</a>' : '';
            $html .= Html::alert('info', '<p>' . $e($lang->t('settings.update_available', ['version' => $newer['version']])) . $notes . '</p>');
            $blocker = $this->updater()->blocker();
            if ($blocker === null) {
                $html .= '<details class="es-more"><summary>' . $e($lang->t('health.prepare')) . '</summary><p>'
                    . $e($lang->t('settings.update_keeps')) . ' ' . $e($lang->t('health.backup')) . '</p>'
                    . '<div class="es-actions">' . $button('update', $lang->t('settings.update_button', ['version' => $newer['version']]), 'primary') . '</div></details>';
            } else {
                $commands = ['docker' => 'git pull && cd docker && docker compose build && docker compose up -d', 'git' => 'git pull && composer install --no-dev'];
                $html .= '<p class="es-field__hint">' . $e($lang->t('settings.update_how_' . (isset($commands[$blocker]) ? $blocker : 'manual'))) . '</p>'
                    . (isset($commands[$blocker]) ? Html::copyable($commands[$blocker], $lang->t('ui.copy'), $lang->t('ui.copied')) : '');
            }
        }
        $html .= '<div class="es-actions">' . $button('update_check', $lang->t('settings.update_check'), 'ghost') . '</div>';
        $backup = $this->updater()->backupVersion();
        if ($backup !== null && $saved !== 'restored') {
            $html .= '<details class="es-more"><summary>' . $e($lang->t('health.rollback')) . '</summary><p>'
                . $e($lang->t('health.backup')) . '</p>' . $button('update_restore', $lang->t('settings.update_restore', ['version' => $backup]), 'secondary') . '</details>';
        }

        return $html;
    }

    /** @param \Closure(array<string, mixed>): array<string, mixed> $change */
    private function write(Lang $lang, Request $request, string $section, \Closure $change, ?string $signature = null): Response
    {
        $saved = PrivateFile::locked($this->app->storagePath() . '/settings.lock', function () use ($change, $signature): bool {
            $config = Config::load($this->configPath)->all();

            return $signature === null
                ? ConfigWriter::write($this->configPath, $change($config))
                : $this->writeSender($change($config), $signature);
        });
        if (!$saved) {
            return $this->settingsPage($lang, $request, ['_general' => 'write_failed']);
        }

        return Response::redirect('settings?saved=' . $section);
    }

    // Session ------------------------------------------------------------------

    private function startSession(Lang $lang, ?string $saved): Response
    {
        $expires = time() + self::SESSION_TTL;
        $value = $expires . '.' . $this->sign((string) $expires);

        return Response::redirect('settings' . ($saved !== null ? '?saved=' . $saved : ''))
            ->withHeader('Set-Cookie', self::COOKIE . '=' . $value . '; Path=' . $this->cookiePath() . '; Max-Age=' . self::SESSION_TTL . '; HttpOnly; Secure; SameSite=Strict');
    }

    private function logout(): Response
    {
        return Response::redirect('settings')
            ->withHeader('Set-Cookie', self::COOKIE . '=; Path=' . $this->cookiePath() . '; Max-Age=0; HttpOnly; Secure; SameSite=Strict');
    }

    private function validSession(Request $request): bool
    {
        $value = $this->sessionCookie($request);
        if ($value === null || !preg_match('/^(\d+)\.([a-f0-9]{64})$/', $value, $m)) {
            return false;
        }

        return (int) $m[1] > time() && hash_equals($this->sign($m[1]), $m[2]);
    }

    private function sessionCookie(Request $request): ?string
    {
        foreach (explode(';', (string) $request->header('cookie')) as $pair) {
            [$name, $value] = array_pad(explode('=', trim($pair), 2), 2, '');
            if ($name === self::COOKIE) {
                return $value;
            }
        }

        return null;
    }

    /** Signed with the server key and the password hash: changing the password ends every session. */
    private function sign(string $expires): string
    {
        $hash = (string) @file_get_contents($this->app->storagePath() . '/owner-password');

        return hash_hmac('sha256', 'settings|' . $expires . '|' . trim($hash), $this->app->secretKey());
    }

    private function csrf(Request $request): string
    {
        return hash_hmac('sha256', 'csrf|' . (string) $this->sessionCookie($request), $this->app->secretKey());
    }

    private function cookiePath(): string
    {
        $path = (string) parse_url($this->app->publicUrl(), PHP_URL_PATH);

        return rtrim($path, '/') . '/settings';
    }

    private function loginBlocked(string $ip): bool
    {
        $store = $this->app->oauthStore();

        return $store->countEvents('login_failed', 900, $ip) >= 5 || $store->countEvents('login_failed', 3600) >= 20;
    }

    /** @return 'none'|'valid'|'old'|'consumed' */
    private function resetState(?string $submitted = null): string
    {
        $path = $this->resetPath();
        clearstatcache(true, $path);
        if (is_link($path) || !is_file($path) || !($file = @fopen($path, 'r+'))) {
            return 'none';
        }
        try {
            if (!flock($file, LOCK_EX)) {
                return 'none';
            }
            clearstatcache(true, $path);
            $stat = fstat($file);
            if (!$stat || $stat['ino'] !== @fileinode($path) || $stat['nlink'] !== 1) {
                return 'none';
            }
            if ($stat['mtime'] <= time() - self::RESET_TTL || $stat['mtime'] > time()) {
                return 'old';
            }
            if ($stat['size'] === 0) {
                $value = bin2hex(random_bytes(16)) . "\n";
                if (!@chmod($path, 0600) || fwrite($file, $value) !== strlen($value) || !fflush($file)) {
                    return 'none';
                }

                return 'valid';
            }
            $code = trim((string) fread($file, 64));
            if ($stat['size'] > 64 || !preg_match('/^[a-f0-9]{32}$/D', $code)) {
                return 'old';
            }
            if ($submitted !== null && hash_equals($code, $submitted) && @unlink($path)) {
                return 'consumed';
            }

            return 'valid';
        } finally {
            fclose($file);
        }
    }

    private function resetPath(): string
    {
        return $this->app->storagePath() . '/' . self::RESET_FILE;
    }

    private function signaturePath(): ?string
    {
        $path = $this->app->config()->get('signature', $this->app->storagePath() . '/signature.html');

        return is_string($path) && $path !== '' ? $path : null;
    }

    // Pages ----------------------------------------------------------------------

    private function loginPage(Lang $lang, Request $request, ?string $error, string $reset): Response
    {
        $e = Html::e(...);
        $body = '<section class="es-step es-solo es-login"><div class="es-step__head"><div class="es-hero" aria-hidden="true">' . Html::icon('lock') . '</div>'
            . '<h1 class="es-step__title">' . $e($lang->t('settings.login_title')) . '</h1>'
            . '<p class="es-step__intro">' . $e($lang->t('settings.login_text', ['email' => $this->app->config()->email()])) . '</p></div>';
        if ($error === 'no_password') {
            $body .= Html::alert('warning', '<p>' . $e($lang->t('settings.no_password')) . '</p>') . self::forgotten($lang, true) . '</section>';

            return Html::page($lang, $lang->t('settings.login_title'), $body, 'settings', 200, false, []);
        }
        if ($error === 'session') {
            $body .= Html::alert('warning', '<p>' . $e($lang->t('settings.err_session')) . '</p>', null, true);
        }
        if ($reset === 'old') {
            $body .= Html::alert('warning', '<p>' . $e($lang->t('settings.reset_old')) . '</p>');
        }
        $body .= '<form class="es-form es-solo__form" method="post" action="settings"><input type="hidden" name="action" value="login">'
            . Html::field(['name' => 'password', 'label' => $lang->t('settings.password'), 'type' => 'password',
                'error' => $error !== null && $error !== 'session' ? $lang->t('settings.err_' . $error) : null,
                'attrs' => 'required autocomplete="current-password" autofocus', 'toggle' => $lang->t('ui.show')])
            . '<div class="es-actions"><button type="submit" class="es-button es-button--primary">' . $e($lang->t('settings.login')) . '</button></div></form>'
            . self::forgotten($lang, false) . '</section>';

        return Html::page($lang, $lang->t('settings.login_title'), $body, 'settings', $error !== null ? 401 : 200, false, []);
    }

    /** How to choose a new Estafette password without a terminal. */
    public static function forgotten(Lang $lang, bool $open): string
    {
        $e = Html::e(...);

        return '<details class="es-details es-forgotten"' . ($open ? ' open' : '') . '><summary>' . $e($lang->t('settings.forgotten')) . '</summary><ol class="es-howto">'
            . '<li>' . $e($lang->t('settings.reset_step1')) . '</li>'
            . '<li>' . $lang->t('settings.reset_step2', ['file' => '<code>' . self::RESET_FILE . '</code>', 'folder' => '<code>estafette/storage</code>']) . '</li>'
            . '<li>' . $e($lang->t('settings.reset_step3')) . '</li></ol>'
            . '<p class="es-field__hint">' . $e($lang->t('settings.reset_note')) . '</p></details>';
    }

    private function resetPage(Lang $lang, ?string $error = null): Response
    {
        $e = Html::e(...);
        $body = '<section class="es-step es-solo es-reset"><div class="es-step__head"><div class="es-hero" aria-hidden="true">' . Html::icon('key') . '</div>'
            . '<h1 class="es-step__title">' . $e($lang->t('settings.reset_title')) . '</h1>'
            . '<p class="es-step__intro">' . $e($lang->t('settings.reset_text')) . '</p></div>'
            . '<form class="es-form es-solo__form" method="post" action="settings"><input type="hidden" name="action" value="reset">'
            . Html::field(['name' => 'recovery_code', 'label' => $lang->t('settings.recovery_code'), 'type' => 'password',
                'error' => $error === 'recovery_code' ? $lang->t('settings.bad_recovery') : null,
                'attrs' => 'required maxlength="32" autocomplete="one-time-code" autofocus'])
            . Html::field(['name' => 'new_password', 'label' => $lang->t('settings.new_password'), 'type' => 'password',
                'hint' => '<span data-rule="length">' . Html::icon('check') . $e($lang->t('setup.owner_rule')) . '</span>',
                'error' => $error === 'owner_short' ? $lang->t('setup.err_' . $error) : null,
                'attrs' => 'required minlength="12" autocomplete="new-password"', 'toggle' => $lang->t('ui.show')])
            . '<div class="es-actions"><button type="submit" class="es-button es-button--primary">' . $e($lang->t('settings.reset_save')) . '</button></div></form></section>';

        return Html::page($lang, $lang->t('settings.reset_title'), $body, 'settings', $error !== null ? 400 : 200, false, []);
    }

    /** @param array<string, string> $errors field => error key ('_general' for the page) */
    private function settingsPage(Lang $lang, Request $request, array $errors = [], ?string $saved = null): Response
    {
        $e = Html::e(...);
        $config = $this->app->config();
        $err = static function (string $field) use ($errors, $lang): ?string {
            if (!isset($errors[$field])) {
                return null;
            }
            $key = $errors[$field];

            return $lang->t(in_array($key, ['wrong_password'], true) ? 'settings.err_' . $key : 'setup.err_' . $key);
        };
        $token = '<input type="hidden" name="token" value="' . $e($this->csrf($request)) . '">';
        $form = static fn (string $action, string $inner, string $button, bool $files = false): string => '<form class="es-form es-settings__form" method="post" action="settings"' . ($files ? ' enctype="multipart/form-data"' : '') . '>'
            . '<input type="hidden" name="action" value="' . $action . '">' . $token . $inner
            . '<div class="es-actions"><button type="submit" class="es-button es-button--primary">' . Html::e($button) . '</button></div></form>';
        $icons = ['overview' => 'home', 'agents' => 'link', 'rules' => 'shield', 'sending' => 'pen', 'alerts' => 'bell', 'mailbox' => 'mail', 'owner' => 'lock', 'diagnostics' => 'server', 'update' => 'server'];
        $action = $request->method === 'POST' ? $request->input('action') : null;
        $target = match ($action) {
            'signature_test' => 'sending',
            'probe' => 'diagnostics',
            'delivery' => 'rules',
            'access' => 'rules',
            'routine' => 'alerts',
            'limit', 'revoke' => 'agents',
            'update', 'update_restore' => 'update',
            default => $action ?: $saved,
        };
        $initial = isset($icons[$target]) ? $target : 'overview';
        $section = static function (string $id, string $title, string $intro, string $inner) use ($e, $saved, $lang, $icons): string {
            return '<section class="es-step es-settings__section" id="' . $id . '" aria-labelledby="' . $id . '-title">'
                . '<div class="es-step__head"><div class="es-hero" aria-hidden="true">' . Html::icon($icons[$id]) . '</div>'
                . '<h2 class="es-step__title" id="' . $id . '-title" tabindex="-1">' . $e($title) . '</h2>'
                . ($intro !== '' ? '<p class="es-step__intro">' . $e($intro) . '</p>' : '') . '</div>'
                . ($saved === $id ? Html::alert('success', '<p>' . $e($lang->t('settings.saved')) . '</p>', null, true) : '')
                . $inner . '</section>';
        };

        $menu = '<aside class="es-sidebar"><p class="es-sidebar__title">' . $e($lang->t('settings.title')) . '</p>'
            . '<p class="es-sidebar__intro">' . $e($lang->t('settings.intro', ['email' => $config->email()])) . '</p>'
            . '<nav aria-label="' . $e($lang->t('settings.toc')) . '"><ul class="es-nav">';
        $options = '';
        $groups = ['overview' => 'today', 'agents' => 'messaging', 'mailbox' => 'admin'];
        foreach ($icons as $id => $icon) {
            if (isset($groups[$id])) {
                $group = $e($lang->t('settings.' . $groups[$id]));
                $menu .= '<li class="es-nav__group">' . $group . '</li>';
                $options .= ($options === '' ? '' : '</optgroup>') . '<optgroup label="' . $group . '">';
            }
            $label = $e($lang->t('settings.short_' . $id));
            $options .= '<option value="' . $id . '">' . $label . '</option>';
            $menu .= '<li><a class="es-nav__link" href="#' . $id . '" data-section="' . $id . '">' . Html::icon($icon)
                . '<span>' . $label . '</span>' . '</a></li>';
        }
        $options .= '</optgroup>';
        $menu .= '</ul></nav><select class="es-section-picker" aria-label="' . $e($lang->t('settings.section')) . '">' . $options . '</select>'
            . '<form class="es-logout" method="post" action="settings"><input type="hidden" name="action" value="logout">' . $token
            . '<button type="submit" class="es-button es-button--ghost">' . Html::icon('back') . $e($lang->t('settings.logout')) . '</button></form></aside>';

        $body = '<div class="es-form es-settings-panel" data-settings data-initial="' . $initial . '" data-discard="' . $e($lang->t('settings.save_other')) . '">' . $menu . '<h1 class="es-visually-hidden">' . $e($lang->t('settings.title')) . '</h1>';
        if (isset($errors['_general'])) {
            $body .= '<div class="es-settings__notice">' . Html::alert('error', '<p>' . $e($lang->t('settings.err_' . $errors['_general'])) . '</p>', null, true) . '</div>';
        }
        $status = $this->updatesChecked() ? $this->releases()->status() : null;
        $newer = $status !== null && $status['error'] === null ? $this->releases()->newer($status) : null;
        if ($newer !== null && $saved === null && $errors === []) {
            $body .= '<div class="es-settings__notice">' . Html::alert('info', '<p>' . $e($lang->t('settings.update_available', ['version' => $newer['version']]))
                . ' <a href="#update">' . $e($lang->t('settings.update_see')) . '</a></p>') . '</div>';
        }
        if ($saved === 'password_reset') {
            $body .= '<div class="es-settings__notice">' . Html::alert('success', '<p>' . $e($lang->t('settings.saved_' . $saved)) . '</p>', null, true) . '</div>';
        }

        // Agents connected
        $store = $this->app->oauthStore();
        $connections = $store->connections();
        $level = $e($lang->t('access.' . $this->app->access()));
        $overview = $this->app->legacyApproval() ? Html::alert('warning', '<p>' . $e($lang->t('settings.migrate')) . '</p>') : '';
        $report = \Estafette\Diagnostics::report($this->app, $action === 'probe' && !$errors);
        $health = new HealthView($lang, $report);
        // Optional alerts may never have been configured. Only flag evidence of an incident.
        $issues = array_diff($report['event_issues'], ['events_disabled', 'never_started', 'no_active_webhook']);
        if (in_array('never_started', $report['event_issues'], true)) {
            $issues = array_diff($issues, ['folders_stale']);
        }
        if (!$report['storage_writable'] || $issues) {
            $overview .= Html::alert('warning', '<p>' . $e($lang->t($report['storage_writable'] ? 'settings.alert_issue' : 'settings.storage_issue'))
                . ' <a href="#diagnostics">' . $e($lang->t('settings.short_diagnostics')) . '</a></p>');
        }
        if (!$connections) {
            $overview .= '<a class="es-button es-button--primary" href="#agents">' . $e($lang->t('settings.first')) . Html::icon('arrow') . '</a>';
        }
        $overview .= '<div class="es-overview">';
        foreach (['agents' => $e($lang->t('settings.connected')) . ' (' . count($connections) . ') · ' . $e($lang->t('settings.ceiling')) . ' · ' . $level,
            'rules' => in_array($this->app->access(), ['confirm', 'send', 'delete'], true)
                ? Html::sendingRules($lang, $this->app->deliveryPolicy()) : $e($lang->t('settings.no_send'))] as $id => $detail) {
            $overview .= '<a href="#' . $id . '">' . Html::icon($icons[$id]) . '<span><strong>' . $e($lang->t('settings.short_' . $id))
                . '</strong><small>' . $detail . '</small></span>' . Html::icon('chevron') . '</a>';
        }
        $body .= $section('overview', $lang->t('settings.short_overview'), $config->email(), $overview . '</div>');
        $list = '';
        if ($connections === []) {
            $list = '<p class="es-empty">' . $e($lang->t('settings.no_agents')) . '</p>';
        } else {
            $list = '<ul class="es-agents-list">';
            foreach ($connections as $c) {
                $current = $store->connectionAccess($c['family']) ?? 'inherit';
                $actions = $store->connectionActions($c['family']);
                $effective = Application::cappedAccess($this->app->access(), $current === 'inherit' ? null : $current);
                $rights = $e($lang->t('settings.effective')) . ' · ' . $e($lang->t('access.' . $effective));
                if (in_array($effective, ['confirm', 'send', 'delete'], true)) {
                    $rights .= ' — ' . Html::sendingRules($lang, $this->app->deliveryPolicy(), $effective);
                }
                $rights = $e($lang->t('settings.ceiling')) . ' · ' . $level . '<br>' . $rights;
                if ($current !== 'inherit' && $current !== $effective) {
                    $rights .= '<br>' . $e($lang->t('settings.capped'));
                }
                $options = '';
                if ($current === 'delete') {
                    $current = 'send';
                }
                foreach (['inherit', 'read', 'draft', 'confirm', 'send'] as $choice) {
                    $label = $lang->t($choice === 'inherit' ? 'settings.inherit' : 'access.' . $choice);
                    $options .= '<option value="' . $choice . '"' . ($choice === $current ? ' selected' : '') . '>' . $e($label) . '</option>';
                }
                $list .= '<li class="es-agents-list__item"><div><p class="es-agents-list__name">' . $e($c['name']) . '</p>'
                    . '<p class="es-field__hint">' . $e($lang->t('settings.agent_since', ['date' => date('Y-m-d', $c['created_at']), 'last' => date('Y-m-d H:i', $c['last_used'])])) . '</p></div>'
                    . '<p class="es-effective">' . $rights . '</p>'
                    . $form('limit', '<input type="hidden" name="family" value="' . $e($c['family']) . '">'
                        . '<label>' . $e($lang->t('settings.limit')) . ' <select name="level">' . $options . '</select></label>'
                        . Installer::mailActions($lang, $actions['sort'], $actions['trash'], $this->app->canSort(), $this->app->canTrash()), $lang->t('settings.save_limit'))
                    . '<details class="es-revoke"><summary>' . $e($lang->t('settings.disconnect')) . '</summary><p>'
                    . $e($lang->t('settings.revoke_hint', ['agent' => $c['name']])) . '</p>'
                    . '<form method="post" action="settings"><input type="hidden" name="action" value="revoke">' . $token
                    . '<input type="hidden" name="family" value="' . $e($c['family']) . '">'
                    . '<button type="submit" class="es-button es-button--danger">' . $e($lang->t('settings.disconnect')) . '<span class="es-visually-hidden"> ' . $e($c['name']) . '</span></button></form></details></li>';
            }
            $list .= '</ul>';
        }
        $connect = '<details class="es-connect"' . (!$connections ? ' open' : '') . '><summary>'
            . $e($lang->t('settings.connect_new')) . '</summary>' . Guide::agents($lang, $this->app->publicUrl() . '/mcp') . '</details>';
        $body .= $section('agents', $lang->t('settings.title_agents'), $lang->t('settings.intro_access'), $list . $connect
            . '<a class="es-link" href="#rules">' . $e($lang->t('settings.short_rules')) . '</a>');

        $modes = $this->app->legacyApproval() ? Html::alert('warning', '<p>' . $e($lang->t('settings.migrate')) . '</p>') : '';
        $modes .= $form('access', Installer::mailModes($lang, $this->app->access(), $this->app->canSort(), $this->app->canTrash())
            . '<p class="es-field__hint">' . $e($lang->t('settings.raise')) . '</p>', $lang->t('settings.save_level'));
        $retry = $action === 'delivery' && ($errors['_general'] ?? '') === 'recipient';
        $recipients = $retry ? (string) $request->input('recipients') : implode(', ', (array) $config->get('delivery.allowed_recipients', []));
        $limited = $retry || $recipients !== '';
        $policy = $form('delivery',
            '<fieldset class="es-scope"><legend>' . $e($lang->t('settings.recipients')) . '</legend>'
            . '<label><input type="radio" name="scope" value="all"' . (!$limited ? ' checked' : '') . '> ' . $e($lang->t('settings.all')) . '</label>'
            . '<label><input type="radio" name="scope" value="list"' . ($limited ? ' checked' : '') . '> ' . $e($lang->t('settings.list')) . '</label></fieldset>'
            . Html::field(['name' => 'recipients', 'label' => $lang->t('settings.addresses'), 'hint' => $e($lang->t('settings.example')),
                'value' => $recipients, 'error' => $retry ? $lang->t('settings.err_recipient') : null])
            . '<label><input type="checkbox" name="block_forward" value="1"' . (($retry ? $request->input('block_forward') !== '1' : $config->get('delivery.allow_forward', true)) ? '' : ' checked') . '> ' . $e($lang->t('settings.block_forward')) . '</label>',
            $lang->t('settings.save_rules'));

        $body .= $section('rules', $lang->t('settings.short_rules'), $lang->t('settings.rules_intro'), $modes . '<details class="es-more es-delivery"' . ($limited || $retry || !$config->get('delivery.allow_forward', true) ? ' open' : '') . '><summary>' . $e($lang->t('settings.advanced_delivery')) . '</summary>' . $policy . '</details>');

        // Sending
        $signaturePath = $this->signaturePath();
        $signature = $signaturePath !== null && is_file($signaturePath) ? (string) file_get_contents($signaturePath) : '';
        $test = '';
        $tested = (int) ($request->query['tested'] ?? 0);
        if ($tested >= time() && is_string($request->query['proof'] ?? null)
            && hash_equals(hash_hmac('sha256', 'test|' . $tested, $this->csrf($request)), $request->query['proof'])) {
            $test = Html::alert('success', '<p>' . $e($lang->t('signature.accepted')) . '</p>', null, true);
        }
        $testForm = '';
        if (!$this->app->signature()->isEmpty()) {
            $nonce = bin2hex(random_bytes(16));
            $testForm = '<details class="es-more"><summary>' . $e($lang->t('signature.test')) . '</summary>'
                . $form('signature_test', '<input type="hidden" name="nonce" value="' . $nonce . '">'
                    . '<input type="hidden" name="proof" value="' . $this->testProof($request, $nonce) . '">'
                    . '<label><input type="checkbox" name="confirm" value="1" autocomplete="off" required> '
                    . $e($lang->t('signature.confirm', ['email' => $config->email()])) . '</label>', $lang->t('signature.send')) . '</details>';
        }
        $body .= $section('sending', $lang->t('settings.title_sending'), '', $test . $form('sending',
            Html::field(['name' => 'name', 'label' => $lang->t('setup.name'), 'hint' => $e($lang->t('setup.name_hint')), 'value' => (string) $config->name(), 'attrs' => 'autocomplete="name"'])
            . Installer::signatureField($lang, $signature, $err('signature'))
            . '<div class="es-locale"><div class="es-locale__row">'
            . Html::field(['name' => 'language', 'label' => $lang->t('setup.language'), 'type' => 'select', 'value' => $this->app->language(), 'error' => $err('language'), 'options' => ['fr' => 'Français', 'en' => 'English']])
            . Html::field(['name' => 'timezone', 'label' => $lang->t('setup.timezone'), 'type' => 'select', 'value' => (string) $config->get('timezone', 'UTC'), 'error' => $err('timezone'), 'options' => Html::timezones()])
            . '</div><p class="es-field__hint es-locale__hint">' . $e($lang->t('setup.language_hint')) . '</p></div>', $lang->t('ui.save'), true) . $testForm);

        // Mailbox
        $fromEnv = is_string(getenv('ESTAFETTE_IMAP_PASSWORD')) && getenv('ESTAFETTE_IMAP_PASSWORD') !== '';
        $mailbox = '<dl class="es-facts"><div><dt>' . $e($lang->t('setup.email')) . '</dt><dd>' . $e($config->email()) . '</dd></div>'
            . '<div><dt>' . $e($lang->t('setup.host')) . '</dt><dd>' . $e((string) $config->get('imap.host', '')) . '</dd></div></dl>';
        $mailbox .= $fromEnv
            ? '<p class="es-field__hint">' . $e($lang->t('settings.password_env')) . '</p>'
            : $form('mailbox', Html::field(['name' => 'mailbox_password', 'label' => $lang->t('settings.new_mailbox_password'), 'type' => 'password',
                'hint' => $e($lang->t('settings.new_mailbox_password_hint')), 'error' => $err('mailbox_password'), 'attrs' => 'required autocomplete="off"', 'toggle' => $lang->t('ui.show')]), $lang->t('settings.test_save'));
        $body .= $section('mailbox', $lang->t('settings.title_mailbox'), $lang->t('settings.intro_mailbox'), $mailbox);

        // Estafette password
        $body .= $section('owner', $lang->t('settings.title_owner'), $lang->t('settings.intro_owner'), $form('owner',
            Html::field(['name' => 'current_password', 'label' => $lang->t('settings.current_password'), 'type' => 'password', 'error' => $err('current_password'), 'attrs' => 'required autocomplete="current-password"', 'toggle' => $lang->t('ui.show')])
            . Html::field(['name' => 'new_password', 'label' => $lang->t('settings.new_password'), 'type' => 'password', 'error' => $err('new_password'),
                'hint' => '<span data-rule="length">' . Html::icon('check') . $e($lang->t('setup.owner_rule')) . '</span>', 'attrs' => 'required minlength="12" autocomplete="new-password"', 'toggle' => $lang->t('ui.show')]),
            $lang->t('settings.change_password')));

        // Alerts
        $alerts = $health->alerts($this->app, $connections)
            . '<details class="es-more"><summary>' . $e($lang->t('health.methods')) . '</summary><p>'
            . $e($lang->t('health.options')) . '</p></details>' . Guide::cron($lang, Installer::cronCommand(), 3);
        $routine = $config->get('events.claude_routine', []);
        if (!empty($routine['url'])) {
            $alerts .= $form('routine',
                Html::field(['name' => 'folders', 'label' => $lang->t('settings.routine_folders'), 'hint' => $e(implode(', ', $this->app->watchedFolders())), 'value' => implode(', ', (array) ($routine['folders'] ?? []))])
                . Html::field(['name' => 'hours', 'label' => $lang->t('settings.hours'), 'value' => (string) ($routine['hours'] ?? '')])
                . Html::field(['name' => 'min_interval', 'label' => $lang->t('settings.interval'), 'type' => 'number', 'attrs' => 'min="60" max="86400" required', 'value' => (string) ($routine['min_interval'] ?? 120)])
                . '<label>' . $e($lang->t('settings.detail')) . '<select name="detail"><option value="headers">' . $e($lang->t('settings.headers')) . '</option>'
                . '<option value="count"' . (($routine['detail'] ?? '') === 'count' ? ' selected' : '') . '>' . $e($lang->t('settings.count')) . '</option></select></label>',
                $lang->t('ui.save'));
        }
        $body .= $section('alerts', $lang->t('settings.title_alerts'), '', $alerts);

        // Local diagnostics
        $body .= $section('diagnostics', $lang->t('settings.short_diagnostics'), $lang->t('settings.diagnostics_hint'),
            $health->diagnostics() . $health->watcher() . $form('probe', '', $lang->t('health.probe'))
            . '<a class="es-refresh" href="#alerts">' . $e($lang->t('health.watch')) . '</a>'
            . '<details class="es-more"><summary>' . $e($lang->t('health.report')) . '</summary>'
            . '<textarea rows="14" readonly spellcheck="false" aria-labelledby="diagnostics-title">'
            . $e(json_encode($report, JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR)) . '</textarea></details>');

        $body .= $section('update', $lang->t('settings.title_update'), $lang->t('settings.intro_update'),
            $this->updateSection($lang, $token, $errors['_update'] ?? null, $saved, $newer, $status));
        $body .= '</div>';

        return Html::page($lang, $lang->t('settings.title'), $body, 'settings', $errors === [] ? 200 : 400, true, []);
    }
}
