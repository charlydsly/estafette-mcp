<?php

declare(strict_types=1);

namespace Estafette\Setup;

use Estafette\Application;
use Estafette\PrivateFile;
use Estafette\Http\Request;
use Estafette\Http\Response;
use Estafette\Imap\ConnectionException;
use Estafette\Imap\ImapClient;
use Estafette\Imap\ImapException;
use Estafette\OAuth\OwnerPassword;
use Estafette\Ui\Guide;
use Estafette\Ui\Html;
use Estafette\Ui\Lang;

/**
 * Web installation page, for hosts without a terminal.
 *
 * One page split into short steps (code, mailbox, access, Estafette
 * password, sending). With JavaScript the page shows one step at a time
 * and asks the server to check each one (POST with check=<step>, JSON
 * answer); without it, every step is shown and the form is sent once.
 * Nothing is written before the final submit.
 *
 * It only exists while no config.php does: once Estafette is configured,
 * every request goes to the normal application and this page is gone.
 * Nobody can take over the installation without the mailbox password,
 * because the IMAP login is tested before anything is written.
 */
final class Installer
{
    private const MAX_FAILURES_PER_HOUR = 10;

    /** @var \Closure(string, int, string, string, string): void */
    private \Closure $imapTest;

    private MailDiscovery $discovery;

    /** @var \Closure(): array<int, bool> */
    private \Closure $outbound;

    /**
     * @param \Closure(string, int, string, string, string): void|null $imapTest host, port, encryption, user, password; throws ImapException
     * @param \Closure(): array<int, bool>|null $outbound whether the hosting lets connections out on the mail ports (993, 465, 587)
     */
    public function __construct(
        private readonly string $configPath,
        private readonly string $storagePath,
        ?\Closure $imapTest = null,
        ?MailDiscovery $discovery = null,
        ?\Closure $outbound = null,
    ) {
        $this->discovery = $discovery ?? new MailDiscovery();
        $this->outbound = $outbound ?? self::outboundPorts(...);
        $this->imapTest = $imapTest ?? static function (string $host, int $port, string $encryption, string $user, string $password): void {
            $client = ImapClient::connect($host, $port, $encryption, true, 20);
            $client->login($user, $password);
            $client->logout();
        };
    }

    public function handle(Request $request, string $publicUrl): Response
    {
        $lang = Lang::detect($request);
        if (is_file($this->configPath)) {
            return Response::json(['error' => 'not_found'], 404);
        }
        $path = rtrim($request->path, '/');
        if ($path !== '/setup') {
            if ($path === '' || $path === '/') {
                return Response::redirect('setup');
            }

            return Response::json(['error' => 'not_configured', 'error_description' => 'Estafette is not configured yet: open /setup.'], 503);
        }
        $check = $request->method === 'POST' ? (string) $request->input('check') : '';
        if (!is_dir($this->storagePath) && !@mkdir($this->storagePath, 0700, true)) {
            return $this->failure($lang, $check, 'storage');
        }
        $values = [
            'email' => '', 'name' => '', 'host' => '', 'port' => '993', 'encryption' => 'ssl', 'username' => '', 'smtp_host' => '', 'smtp_port' => '465',
            'timezone' => 'Europe/Paris', 'language' => $lang->code === 'fr' ? 'fr' : 'en', 'access' => Application::NEW_ACCESS, 'allow_sort' => '1', 'allow_trash' => '', 'public_url' => $publicUrl, 'signature' => '',
        ];
        // Proof that the visitor controls the hosting: a code written in a file
        // only the owner can open (file manager, FTP or shell).
        $code = self::setupCode($this->storagePath);
        if ($code === '') {
            return $this->failure($lang, $check, 'storage');
        }
        if ($request->method !== 'POST') {
            return $this->page($lang, $values, $request->query);
        }

        foreach (array_keys($values) as $key) {
            $values[$key] = trim((string) $request->input($key));
        }
        // A signature can also come as a file (dropped or chosen).
        $file = $request->file('signature_file');
        if ($values['signature'] === '' && $file !== null) {
            $values['signature'] = trim($file);
        }
        $values['encryption'] = $values['encryption'] === '' ? 'ssl' : $values['encryption'];
        $values['port'] = $values['port'] === '' ? '993' : $values['port'];
        $values['smtp_port'] = $values['smtp_port'] === '' ? '465' : $values['smtp_port'];
        $values['language'] = $values['language'] === '' ? 'en' : $values['language'];
        $values['access'] = $values['access'] === '' ? 'draft' : $values['access'];
        $mailboxPassword = (string) $request->input('mailbox_password');
        $ownerPassword = (string) $request->input('owner_password');

        if ($this->failures() >= self::MAX_FAILURES_PER_HOUR) {
            return $this->failure($lang, $check, 'blocked', $values);
        }
        $given = strtoupper((string) preg_replace('/[^a-z0-9]/i', '', (string) $request->input('setup_code')));
        if (!hash_equals(str_replace('-', '', $code), $given)) {
            $this->recordFailure();

            return $this->refuse($lang, $check, $values, ['setup_code' => 'setup_code']);
        }

        // One step checked by the page's script: only that step and the ones before.
        if ($check !== '') {
            if (!in_array($check, self::STEPS, true)) {
                return Response::json(['ok' => false], 400);
            }
            $upTo = array_slice(self::STEPS, 0, (int) array_search($check, self::STEPS, true) + 1);
            $errors = $this->validate($values, $mailboxPassword, $ownerPassword, $upTo);
            if ($errors !== []) {
                return $this->refuse($lang, $check, $values, $errors);
            }
            $info = [];
            if ($check === 'mailbox') {
                $server = $this->testMailbox($values, $mailboxPassword);
                if (isset($server['error'])) {
                    return $this->refuse($lang, $check, $values, [$server['field'] => $server['error']], $server['detail'] ?? null);
                }
                $info['host'] = $server['host'];
                $info['message'] = $lang->t('setup.mailbox_ok', ['host' => $server['host']]);
            }

            return Response::json(['ok' => true] + $info);
        }

        $errors = $this->validate($values, $mailboxPassword, $ownerPassword, [...self::STEPS, 'recap']);
        if ($errors !== []) {
            return $this->refuse($lang, '', $values, $errors);
        }
        $server = $this->testMailbox($values, $mailboxPassword);
        if (isset($server['error'])) {
            return $this->refuse($lang, '', $values, [$server['field'] => $server['error']], $server['detail'] ?? null);
        }

        $config = [
            'account' => ['email' => $values['email'], 'name' => $values['name']],
            'timezone' => $values['timezone'],
            'language' => $values['language'],
            'access' => $values['access'],
            'allow_sort' => $values['access'] !== 'read' && $values['allow_sort'] === '1',
            'allow_trash' => $values['access'] !== 'read' && $values['allow_trash'] === '1',
            'public_url' => rtrim($values['public_url'], '/'),
            'imap' => [
                'host' => $server['host'],
                'port' => $server['port'],
                'encryption' => $server['encryption'],
                'username' => $server['username'],
                'password' => $mailboxPassword,
                'verify_peer' => true,
            ],
            // The sending server is always written down: left out, it would fall back to the IMAP server.
            'smtp' => $server['smtp'] === null
                ? ['host' => $server['host'], 'port' => 465, 'encryption' => 'ssl']
                : ['host' => $server['smtp']['host'], 'port' => $server['smtp']['port'], 'encryption' => $server['smtp']['encryption']],
        ];
        // Another setup may have finished while the mailbox was being tested.
        $saved = PrivateFile::locked($this->storagePath . '/settings.lock', function () use ($code, $ownerPassword, $values, $config): bool {
            $path = $this->storagePath . '/' . self::CODE_FILE;
            if (file_exists($this->configPath) || !hash_equals($code, strtoupper(trim((string) @file_get_contents($path))))) {
                return false;
            }
            (new OwnerPassword($this->storagePath . '/owner-password'))->set($ownerPassword);
            if ($values['signature'] !== '' && !PrivateFile::replace($this->storagePath . '/signature.html', $values['signature'])) {
                return false;
            }
            if (!ConfigWriter::write($this->configPath, $config)) {
                return false;
            }
            @unlink($path);

            return true;
        });
        if (!$saved) {
            return $this->failure($lang, '', 'write_failed', $values);
        }

        return $this->done($lang, rtrim($values['public_url'], '/') . '/mcp', $server['host'], $values['access']);
    }

    /** The steps of the page, in order. */
    public const STEPS = ['code', 'mailbox', 'owner', 'access'];

    /** Which step each field belongs to. */
    private const FIELD_STEP = [
        'setup_code' => 'code',
        'email' => 'mailbox', 'mailbox_password' => 'mailbox', 'host' => 'mailbox', 'port' => 'mailbox', 'encryption' => 'mailbox', 'username' => 'mailbox', 'smtp_host' => 'mailbox', 'smtp_port' => 'mailbox',
        'access' => 'access',
        'owner_password' => 'owner', 'public_url' => 'owner',
        'name' => 'recap', 'signature' => 'recap', 'timezone' => 'recap', 'language' => 'recap',
    ];

    /**
     * Finds the servers if needed and logs in to the mailbox.
     *
     * @param array<string, string> $values
     * @return array{host: string, port: int, encryption: string, username: string, smtp: ?array{host: string, port: int, encryption: string}}|array{error: string, field: string, detail?: string}
     */
    private function testMailbox(array $values, string $password): array
    {
        $host = $values['host'];
        $port = (int) $values['port'];
        $encryption = $values['encryption'];
        $username = $values['username'] !== '' ? $values['username'] : null;
        $smtp = null;
        $provider = Providers::find($values['email']);
        if ($provider !== null && $provider['imap'] === null) {
            // Outlook.com, Proton, Tuta: no password login is possible, say so before trying.
            return ['error' => 'unsupported_' . $provider['hint'], 'field' => 'email'];
        }
        if ($host === '') {
            // Find the servers the way mail apps do; nothing is sent to them but a greeting.
            $found = $this->discovery->discover($values['email']);
            if ($found === null) {
                return $this->blockedPorts() ?? ['error' => 'not_found', 'field' => 'host'];
            }
            $host = $found['imap']['host'];
            $port = $found['imap']['port'];
            $encryption = $found['imap']['encryption'];
            $smtp = $found['smtp'];
            $username ??= $found['username'];
        }
        $username ??= $values['email'];
        try {
            ($this->imapTest)($host, $port, $encryption, $username, $password);
        } catch (ConnectionException $e) {
            // Not a password problem: the server could not be reached at all.
            return $this->blockedPorts() ?? ['error' => 'connect_failed', 'field' => 'host', 'detail' => $e->getMessage()];
        } catch (ImapException $e) {
            $this->recordFailure();
            $hint = $provider['hint'] ?? null;

            return ['error' => $hint === null ? 'imap_failed' : 'imap_failed_' . $hint, 'field' => 'mailbox_password', 'detail' => $e->getMessage()];
        }
        if ($values['smtp_host'] !== '') {
            $smtpPort = (int) $values['smtp_port'];
            $smtp = ['host' => strtolower($values['smtp_host']), 'port' => $smtpPort, 'encryption' => $smtpPort === 465 ? 'ssl' : 'starttls'];
        } elseif ($smtp === null) {
            // IMAP typed by hand or guessed: look for the sending server next to it.
            $smtp = $this->discovery->findSmtp($values['email'], $host);
        }

        return ['host' => $host, 'port' => $port, 'encryption' => $encryption, 'username' => $username, 'smtp' => $smtp];
    }

    /**
     * When the hosting itself blocks connections to mail servers, no address
     * or password will ever work: say so instead of blaming them.
     *
     * @return array{error: string, field: string, detail: string}|null
     */
    private function blockedPorts(): ?array
    {
        $ports = ($this->outbound)();
        if (($ports[993] ?? true) === true) {
            return null;
        }
        $detail = implode(', ', array_map(static fn (int $port, bool $open): string => $port . ($open ? ' open' : ' blocked'), array_keys($ports), $ports));

        return ['error' => 'ports_blocked', 'field' => 'host', 'detail' => $detail];
    }

    /**
     * Opens a plain connection to large public mail servers on each mail
     * port and closes it at once: nothing is sent.
     *
     * @return array<int, bool>
     */
    public static function outboundPorts(): array
    {
        $open = [];
        foreach ([993 => ['imap.gmail.com', 'outlook.office365.com'], 465 => ['smtp.gmail.com', 'smtp.mail.yahoo.com'], 587 => ['smtp.gmail.com', 'smtp.office365.com']] as $port => $hosts) {
            $open[$port] = false;
            foreach ($hosts as $host) {
                $socket = @stream_socket_client('tcp://' . $host . ':' . $port, $errno, $errstr, 4);
                if ($socket !== false) {
                    fclose($socket);
                    $open[$port] = true;
                    break;
                }
            }
        }

        return $open;
    }

    /**
     * @param array<string, string> $v
     * @param list<string> $steps the steps to check
     * @return array<string, string> field => error key
     */
    private function validate(array $v, string $mailboxPassword, string $ownerPassword, array $steps): array
    {
        $errors = [];
        if (in_array('mailbox', $steps, true)) {
            if (filter_var($v['email'], FILTER_VALIDATE_EMAIL) === false) {
                $errors['email'] = 'email';
            }
            if ($mailboxPassword === '') {
                $errors['mailbox_password'] = 'required';
            }
            if ($v['host'] !== '' && !preg_match('/^[a-z0-9.-]+$/i', $v['host'])) {
                $errors['host'] = 'host';
            }
            if (!ctype_digit($v['port']) || (int) $v['port'] < 1 || (int) $v['port'] > 65535) {
                $errors['port'] = 'port';
            }
            if (!in_array($v['encryption'], ['ssl', 'starttls'], true)) {
                $errors['encryption'] = 'encryption';
            }
            if ($v['smtp_host'] !== '' && !preg_match('/^[a-z0-9.-]+$/i', $v['smtp_host'])) {
                $errors['smtp_host'] = 'host';
            }
            if (!ctype_digit($v['smtp_port']) || (int) $v['smtp_port'] < 1 || (int) $v['smtp_port'] > 65535) {
                $errors['smtp_port'] = 'port';
            }
        }
        if (in_array('access', $steps, true) && !in_array($v['access'], ['read', 'draft', 'confirm', 'send'], true)) {
            $errors['access'] = 'access';
        }
        if (in_array('owner', $steps, true)) {
            if (mb_strlen($ownerPassword) < OwnerPassword::MIN_LENGTH) {
                $errors['owner_password'] = 'owner_short';
            } elseif ($ownerPassword === $mailboxPassword) {
                $errors['owner_password'] = 'owner_same';
            }
            if (!self::validPublicUrl($v['public_url'])) {
                $errors['public_url'] = 'public_url';
            }
        }
        if (in_array('recap', $steps, true)) {
            if (strlen($v['signature']) > 100_000) {
                $errors['signature'] = 'signature';
            }
            if (!in_array($v['timezone'], \DateTimeZone::listIdentifiers(), true)) {
                $errors['timezone'] = 'timezone';
            }
            if (!in_array($v['language'], ['en', 'fr'], true)) {
                $errors['language'] = 'language';
            }
        }

        return $errors;
    }

    public static function validPublicUrl(string $value): bool
    {
        $url = parse_url($value);
        $local = in_array($url['host'] ?? '', ['localhost', '127.0.0.1'], true);

        return isset($url['scheme'], $url['host']) && ($url['scheme'] === 'https' || ($url['scheme'] === 'http' && $local));
    }

    // Answers ------------------------------------------------------------

    /**
     * @param array<string, string> $values
     * @param array<string, string> $errors field => error key
     */
    private function refuse(Lang $lang, string $check, array $values, array $errors, ?string $detail = null): Response
    {
        if ($check === '') {
            return $this->page($lang, $values, [], $errors, null, $detail);
        }
        $messages = [];
        foreach ($errors as $field => $key) {
            $messages[$field] = $lang->t('setup.err_' . $key);
        }

        return Response::json([
            'ok' => false,
            'errors' => $messages,
            'step' => self::FIELD_STEP[array_key_first($errors)] ?? 'code',
            'servers' => isset($errors['host']) || isset($errors['port']) || isset($errors['encryption']) || isset($errors['smtp_host']) || isset($errors['smtp_port']),
            'detail' => $detail,
        ], 400);
    }

    /** @param array<string, string> $values */
    private function failure(Lang $lang, string $check, string $general, array $values = []): Response
    {
        if ($check !== '') {
            return Response::json(['ok' => false, 'message' => $lang->t('setup.err_' . $general)], 400);
        }

        return $this->page($lang, $values, [], [], $general);
    }

    /**
     * @param array<string, string> $values
     * @param array<string, mixed> $query
     * @param array<string, string> $errors field => error key
     */
    private function page(Lang $lang, array $values, array $query = [], array $errors = [], ?string $general = null, ?string $detail = null): Response
    {
        $e = Html::e(...);
        $err = static fn (string $field): ?string => isset($errors[$field]) ? $lang->t('setup.err_' . $errors[$field]) : null;
        $v = static fn (string $field): string => (string) ($values[$field] ?? '');
        $status = $errors === [] && $general === null ? 200 : 400;

        $body = '<div class="es-setup" data-setup data-start="' . ($errors !== [] ? 'code' : 'welcome') . '">'
            . '<div class="es-intro es-intro--page"><h1 class="es-title">' . $e($lang->t('setup.title')) . '</h1>'
            . '<p class="es-lead">' . $e($lang->t('setup.intro')) . '</p></div>';

        if ($general !== null) {
            $body .= Html::alert('error', '<p>' . $e($lang->t('setup.err_' . $general)) . '</p>', null, true);
        }
        if ($errors !== []) {
            $items = '';
            foreach ($errors as $field => $key) {
                $items .= '<li><a href="#' . $e($field) . '">' . $e($lang->t('setup.err_' . $key)) . '</a></li>';
            }
            $body .= '<div class="es-summary" role="alert" tabindex="-1" data-summary>' . Html::alert('error', '<p>' . $e($lang->t('setup.retry')) . '</p><ul class="es-summary__list">' . $items . '</ul>', $lang->t('setup.summary')) . '</div>';
        }

        // Welcome: is the hosting ready?
        $checks = $this->checks($v('public_url'));
        $blocking = array_filter($checks, static fn (bool $ok, string $key): bool => !$ok && $key !== 'https', ARRAY_FILTER_USE_BOTH);
        $list = '<ul class="es-checks">';
        foreach ($checks as $key => $ok) {
            $list .= '<li class="es-check es-check--' . ($ok ? 'ok' : 'ko') . '">' . Html::icon($ok ? 'check' : 'cross')
                . '<span class="es-check__text"><span class="es-visually-hidden">' . $e($lang->t($ok ? 'ui.ok' : 'ui.missing')) . ' : </span>' . $e($lang->t('setup.check_' . $key))
                . ($ok ? '' : '<span class="es-check__fix">' . $e($lang->t('setup.fix_' . $key)) . '</span>') . '</span></li>';
        }
        $list .= '</ul>';
        // Ready: every check shown at once, as short tags; the full wording stays for screen readers and on hover.
        $tags = '';
        // A check that failed without blocking (https on a test address) shows a cross and how to fix it.
        foreach ($checks as $key => $ok) {
            $full = $lang->t('setup.check_' . $key) . ($ok ? '' : ' — ' . $lang->t('setup.fix_' . $key));
            $tags .= '<li title="' . $e($full) . '" class="es-tag es-check--' . ($ok ? 'ok' : 'ko') . '">' . Html::icon($ok ? 'check' : 'cross')
                . '<span aria-hidden="true">' . $e($lang->t('setup.tag_' . $key)) . '</span><span class="es-visually-hidden">'
                . $e($lang->t($ok ? 'ui.ok' : 'ui.missing')) . ' : ' . $e($full) . '</span></li>';
        }
        if ($blocking !== []) {
            $body .= '<section class="es-step es-step--welcome es-step--blocked" data-step="welcome" aria-labelledby="step-welcome-title">'
                . '<h2 class="es-step__title" id="step-welcome-title" tabindex="-1">' . $e($lang->t('setup.not_ready_title')) . '</h2>'
                . '<p class="es-step__intro">' . $e($lang->t('setup.not_ready_text')) . '</p>' . $list
                . '<p><a class="es-button es-button--primary" href="setup">' . $e($lang->t('setup.check_again')) . '</a></p></section></div>';

            return Html::page($lang, $lang->t('setup.title'), $body, 'setup', $status, true, $query);
        }
        $body .= '<section class="es-step es-step--welcome es-start" data-step="welcome" aria-labelledby="step-welcome-title">'
            . '<div class="es-welcome-art" aria-hidden="true">' . Html::icon('mail') . '<span>' . Html::icon('check') . '</span></div>'
            . '<h2 class="es-step__title" id="step-welcome-title" tabindex="-1">' . $e($lang->t('setup.ready_title')) . '</h2>'
            . '<p class="es-step__intro">' . implode(' ', array_map(static fn (string $sentence): string => '<span class="es-sentence">' . $e($sentence) . '</span>', preg_split('/(?<=\.)\s+/u', $lang->t('setup.ready_text')) ?: [])) . '</p>'
            . '<ul class="es-prep"><li>' . Html::icon('folder') . $e($lang->t('setup.prep_files')) . '</li>'
            . '<li>' . Html::icon('key') . $e($lang->t('setup.prep_password')) . '</li></ul>'
            . '<div class="es-step__nav" data-js-only hidden><button type="button" class="es-button es-button--primary" data-next><span class="es-button__text">' . $e($lang->t('setup.start')) . '</span>' . Html::icon('arrow') . '</button></div>'
            . '<div class="es-verified"><p class="es-visually-hidden">' . $e($lang->t('setup.checked')) . '</p><ul class="es-tags">' . $tags . '</ul></div>'
            . '</section>';

        // The form, one section per step.
        $body .= '<form class="es-form" method="post" action="setup" enctype="multipart/form-data" autocomplete="off" data-setup-form>';
        // Left-hand menu (with the script): every step, the ones already done can be reopened.
        $body .= '<aside class="es-sidebar" data-js-only hidden><p class="es-sidebar__title">' . $e($lang->t('setup.title')) . '</p>'
            . '<p class="es-sidebar__intro">' . $e($lang->t('setup.intro')) . '</p>'
            . '<ol class="es-progress" aria-label="' . $e($lang->t('setup.progress')) . '">';
        foreach (self::STEPS as $i => $step) {
            $body .= '<li class="es-progress__step" data-progress="' . $step . '"><button type="button" class="es-progress__link" data-goto="' . $step . '" aria-label="' . $e($lang->t('setup.short_' . $step)) . '" disabled>'
                . '<span class="es-progress__number"><span class="es-progress__digit">' . ($i + 1) . '</span>' . Html::icon('check') . '</span>'
                . '<span class="es-progress__label">' . $e($lang->t('setup.short_' . $step)) . '</span></button></li>';
        }
        $body .= '</ol><p class="es-rail-note">' . Html::icon('lock') . $e($lang->t('setup.rail_note')) . '</p></aside>';

        // Each step card: a centred head (pictogram, title, intro), the fields, the buttons,
        // then a light grey footer with the progress, as on the welcome card.
        $icons = ['code' => 'key', 'mailbox' => 'mail', 'access' => 'shield', 'owner' => 'lock', 'sending' => 'pen'];
        $foot = static function (int $done, string $text) use ($e): string {
            $dots = '';
            foreach (self::STEPS as $i => $unused) {
                $dots .= '<li class="es-dots__dot' . ($i < $done ? ' is-done' : ($i === $done ? ' is-current' : '')) . '"></li>';
            }

            return '<div class="es-step__foot"><ol class="es-dots" aria-hidden="true">' . $dots . '</ol><p class="es-step__count">' . $e($text) . '</p></div>';
        };
        $open = static fn (string $step, string $intro = '') => '<section class="es-step" id="step-' . $step . '" data-step="' . $step . '" aria-labelledby="step-' . $step . '-title">'
            . '<div class="es-step__head"><div class="es-hero" aria-hidden="true">' . Html::icon($icons[$step]) . '</div>'
            . '<h2 class="es-step__title" id="step-' . $step . '-title" tabindex="-1">' . Html::e($lang->t('setup.title_' . $step)) . '</h2>'
            . ($intro !== '' ? '<p class="es-step__intro">' . $intro . '</p>' : '') . '</div>';
        $close = static fn (string $step) => '<p class="es-step__status" role="status" aria-live="polite" data-status></p>'
            . '<div class="es-step__nav" data-js-only hidden>'
            . '<button type="button" class="es-button es-button--ghost" data-back>' . Html::icon('back') . Html::e($lang->t('ui.back')) . '</button>'
            . '<button type="submit" class="es-button es-button--primary" data-next><span class="es-button__text">' . Html::e($lang->t('ui.continue')) . '</span>' . Html::icon('arrow') . '</button></div>'
            . $foot((int) array_search($step, self::STEPS, true), $lang->t('setup.step_count', ['n' => (int) array_search($step, self::STEPS, true) + 1, 'total' => count(self::STEPS)]))
            . '</section>';

        // 1. Installation code
        $docker = getenv('ESTAFETTE_DOCKER') === '1';
        $codeHelp = $docker
            ? $lang->t('setup.docker_code', ['command' => '<code>docker compose exec --user www-data estafette php bin/estafette setup-code</code>'])
            : $lang->t('setup.code_open', ['file' => '<code>estafette/storage/setup-code.txt</code>']);
        $body .= $open('code', $e($lang->t('setup.intro_code')))
            . '<div class="es-callout"><span class="es-callout__icon" aria-hidden="true">' . Html::icon('folder') . '</span><div class="es-callout__body">'
            . '<p class="es-callout__title">' . $e($lang->t('setup.code_find')) . '</p>'
            . '<p class="es-code-where">' . $codeHelp . '</p>'
            . ($docker ? '' : '<details class="es-code-alt"><summary>' . $e($lang->t('setup.terminal')) . '</summary><code>php bin/estafette setup-code</code></details>')
            . '</div></div>'
            . Html::field(['name' => 'setup_code', 'label' => $lang->t('setup.setup_code'), 'error' => $err('setup_code'),
                'attrs' => 'required autocomplete="off" autocapitalize="characters" spellcheck="false" placeholder="ABCD-EFGH" inputmode="text"'])
            . $close('code');

        // 2. Mailbox
        $serversOpen = isset($errors['host']) || isset($errors['port']) || isset($errors['encryption']) || isset($errors['smtp_host']) || isset($errors['smtp_port']) || $v('host') !== '' || $v('smtp_host') !== '';
        $body .= $open('mailbox', $e($lang->t('setup.intro_mailbox')))
            . Html::field(['name' => 'email', 'label' => $lang->t('setup.email'), 'type' => 'email', 'value' => $v('email'), 'error' => $err('email'), 'attrs' => 'required autocomplete="section-mail email" spellcheck="false" placeholder="' . $e($lang->t('setup.email_placeholder')) . '"'])
            . Html::field(['name' => 'mailbox_password', 'label' => $lang->t('setup.mailbox_password'), 'type' => 'password', 'hint' => $e($lang->t('setup.mailbox_password_hint')),
                'error' => $err('mailbox_password'), 'attrs' => 'required autocomplete="section-mail current-password"', 'toggle' => $lang->t('ui.show')])
            . ($detail !== null ? '<details class="es-details es-details--detail"><summary>' . $e($lang->t('setup.detail')) . '</summary><p><code>' . $e($detail) . '</code></p></details>' : '')
            . '<details class="es-details es-servers" data-servers' . ($serversOpen ? ' open' : '') . '><summary>' . $e($lang->t('setup.servers')) . '</summary>'
            . '<div class="es-servers__panel"><p class="es-field__hint es-servers__hint">' . $e($lang->t('setup.servers_hint')) . '</p><div class="es-servers__grid">'
            . Html::field(['name' => 'host', 'label' => $lang->t('setup.host'), 'value' => $v('host'), 'error' => $err('host'), 'attrs' => 'spellcheck="false" placeholder="mail.example.com"'])
            . Html::field(['name' => 'port', 'label' => $lang->t('setup.port'), 'value' => $v('port'), 'error' => $err('port'), 'attrs' => 'inputmode="numeric"'])
            . Html::field(['name' => 'encryption', 'label' => $lang->t('setup.encryption'), 'type' => 'select', 'value' => $v('encryption'), 'error' => $err('encryption'), 'options' => ['ssl' => 'SSL/TLS (993)', 'starttls' => 'STARTTLS (143)']])
            . Html::field(['name' => 'username', 'label' => $lang->t('setup.username'), 'value' => $v('username'), 'attrs' => 'spellcheck="false" autocomplete="off" placeholder="' . $e($lang->t('setup.username_placeholder')) . '"'])
            . Html::field(['name' => 'smtp_host', 'label' => $lang->t('setup.smtp_host'), 'value' => $v('smtp_host'), 'error' => $err('smtp_host'), 'attrs' => 'spellcheck="false" placeholder="smtp.example.com"'])
            . Html::field(['name' => 'smtp_port', 'label' => $lang->t('setup.smtp_port'), 'value' => $v('smtp_port'), 'error' => $err('smtp_port'), 'type' => 'select', 'options' => ['465' => 'SSL/TLS (465)', '587' => 'STARTTLS (587)']])
            . '</div></div>'
            . '</details>'
            . $close('mailbox');

        // 3. Estafette password
        $urlOpen = isset($errors['public_url']) || !($checks['https'] ?? true);
        $body .= $open('owner', $e($lang->t('setup.intro_owner')))
            . '<p class="es-confirmed" data-imap-ok hidden>' . Html::icon('check') . $e($lang->t('setup.imap_verified')) . '</p>'
            . Html::field(['name' => 'owner_password', 'label' => $lang->t('setup.owner_password'), 'type' => 'password', 'error' => $err('owner_password'),
                'hint' => '<span data-rule="length">' . Html::icon('check') . $e($lang->t('setup.owner_rule')) . '</span>',
                'attrs' => 'required minlength="12" autocomplete="section-owner new-password"', 'toggle' => $lang->t('ui.show')])
            . '<details class="es-details es-public-url"' . ($urlOpen ? ' open' : '') . '><summary>' . $lang->t('setup.public_url_summary', ['url' => '<span data-public-url>' . $e($v('public_url')) . '</span>']) . '</summary>'
            . Html::field(['name' => 'public_url', 'label' => $lang->t('setup.public_url'), 'type' => 'url', 'value' => $v('public_url'),
                'hint' => $e($lang->t('setup.public_url_hint')), 'error' => $err('public_url') ?? (($checks['https'] ?? true) ? null : $lang->t('setup.check_https')), 'attrs' => 'required spellcheck="false"'])
            . '</details>'
            . $close('owner');

        $body .= $open('access', $e($lang->t('setup.intro_access')))
            . self::mailModes($lang, $v('access'), $v('allow_sort') === '1', $v('allow_trash') === '1')
            . $close('access');

        // Preferences remain reachable without a script and are verified before writing.
        $languages = ['fr' => 'Français', 'en' => 'English'];
        $preferences = '<details class="es-details es-preferences"' . (array_intersect_key($errors, array_flip(['signature', 'language', 'timezone'])) ? ' open' : '') . '>'
            . '<summary>' . $e($lang->t('setup.preferences')) . '</summary>'
            . '<p class="es-field__hint">' . $e($lang->t('setup.later')) . '</p>'
            . Html::field(['name' => 'name', 'label' => $lang->t('setup.name'), 'hint' => $e($lang->t('setup.name_hint')), 'value' => $v('name'), 'attrs' => 'autocomplete="name"'])
            . self::signatureField($lang, $v('signature'), $err('signature'))
            // Language and time zone, shown directly, side by side; the language hint goes under both.
            . '<div class="es-locale"><div class="es-locale__row">'
            . Html::field(['name' => 'language', 'label' => $lang->t('setup.language'), 'type' => 'select', 'value' => $v('language'), 'error' => $err('language'), 'options' => $languages])
            . Html::field(['name' => 'timezone', 'label' => $lang->t('setup.timezone'), 'type' => 'select', 'value' => $v('timezone'), 'error' => $err('timezone'), 'options' => Html::timezones(), 'attrs' => 'data-timezone'])
            . '</div><p class="es-field__hint es-locale__hint">' . $e($lang->t('setup.language_hint')) . '</p></div>'
            . '</details>';

        // Summary before installing (with the script), or the button at the bottom (without).
        $body .= '<section class="es-step es-recap" data-step="recap" aria-labelledby="step-recap-title">'
            . '<div class="es-step__head" data-js-only><div class="es-hero" aria-hidden="true">' . Html::icon('list') . '</div>'
            . '<h2 class="es-step__title" id="step-recap-title" tabindex="-1">' . $e($lang->t('setup.title_recap')) . '</h2>'
            . '<p class="es-step__intro">' . $e($lang->t('setup.intro_recap')) . '</p></div><dl class="es-recap__list" data-js-only>';
        foreach (['mailbox', 'owner', 'access'] as $step) {
            $body .= '<div class="es-recap__item"><dt>' . $e($lang->t('setup.short_' . $step)) . '</dt><dd data-recap="' . $step . '"></dd>'
                . '<dd class="es-recap__edit"><button type="button" class="es-button es-button--ghost" data-goto="' . $step . '">' . $e($lang->t('ui.edit')) . '<span class="es-visually-hidden"> : ' . $e($lang->t('setup.short_' . $step)) . '</span></button></dd></div>';
        }
        $body .= '</dl>' . $preferences . '<p class="es-step__status" role="status" aria-live="polite" data-status></p>'
            . '<div class="es-step__nav" data-js-only hidden><button type="button" class="es-button es-button--ghost" data-back>' . Html::icon('back') . $e($lang->t('ui.back')) . '</button>'
            . '<button type="submit" class="es-button es-button--primary" data-install><span class="es-button__text">' . $e($lang->t('setup.install')) . '</span>' . Html::icon('arrow') . '</button></div>'
            . $foot(count(self::STEPS), $lang->t('setup.ready_to_install')) . '</section>'
            . '<div class="es-submit" data-nojs-only><button type="submit" class="es-button es-button--primary">' . $e($lang->t('setup.install')) . '</button></div>'
            . '</form>';

        // Words the script needs.
        $body .= '<template data-words>' . $e((string) json_encode([
            'checking' => $lang->t('setup.checking'),
            'installing' => $lang->t('setup.installing'),
            'network' => $lang->t('setup.err_network'),
            'show' => $lang->t('ui.show'),
            'none' => $lang->t('setup.recap_none'),
            'password_set' => $lang->t('setup.recap_password'),
            'signature' => $lang->t('setup.recap_signature'),
            'no_signature' => $lang->t('setup.recap_no_signature'),
            'preview' => $lang->t('setup.preview'),
        ], JSON_UNESCAPED_UNICODE)) . '</template></div>';

        return Html::page($lang, $lang->t('setup.title'), $body, 'setup', $status, true, $query);
    }

    public static function mailModes(Lang $lang, string $access, bool $sort, bool $trash): string
    {
        $choices = [];
        foreach (['draft' => 'pen', 'confirm' => 'shield', 'send' => 'send', 'read' => 'eye'] as $mode => $icon) {
            $choices[$mode] = ['title' => $lang->t('access.' . $mode), 'text' => $lang->t('access.' . $mode . '_text'), 'icon' => $icon];
        }
        $choices['confirm'] += ['badge' => $lang->t('access.recommended'), 'tone' => 'recommended'];
        return '<div class="es-mail-modes">'
            . Html::choices('access', $lang->t('setup.access'), $choices, $access === 'delete' ? 'send' : $access)
            . self::mailActions($lang, $sort, $trash) . '</div>';
    }

    public static function mailActions(Lang $lang, bool $sort, bool $trash, bool $sortAllowed = true, bool $trashAllowed = true): string
    {
        $html = '<fieldset class="es-mail-actions"><legend>' . Html::e($lang->t('access.actions')) . '</legend>';
        foreach (['sort' => $sort, 'trash' => $trash] as $name => $checked) {
            $allowed = $name === 'sort' ? $sortAllowed : $trashAllowed;
            $html .= '<label><input type="checkbox" name="allow_' . $name . '" value="1"' . ($checked ? ' checked' : '')
                . '> <span>' . Html::e($lang->t('access.' . $name))
                . ($allowed ? '' : '<small>' . Html::e($lang->t('access.blocked')) . '</small>') . '</span></label>';
        }
        return $html . '</fieldset>';
    }

    /** Signature: drop or choose an .html file, or paste the code; a preview follows. */
    public static function signatureField(Lang $lang, string $value, ?string $error): string
    {
        $e = Html::e(...);

        return '<div class="es-field es-signature' . ($error !== null ? ' es-field--invalid' : '') . '" data-field="signature" data-signature>'
            . '<label class="es-field__label" for="signature">' . $e($lang->t('setup.signature')) . '</label>'
            . '<p class="es-field__hint" id="signature-hint">' . $e($lang->t('setup.signature_hint')) . '</p>'
            . '<div data-simple hidden><label class="es-field__label" for="signature-simple">' . $e($lang->t('signature.simple')) . '</label>'
            . '<textarea class="es-input" id="signature-simple" rows="3" data-replace="' . $e($lang->t('signature.replace')) . '"></textarea></div>'
            . '<details class="es-more es-advanced"' . ($error !== null ? ' open' : '') . '><summary>' . $e($lang->t('signature.advanced')) . '</summary>'
            . '<div class="es-sig-row">'
            . '<div class="es-drop" data-drop>' . Html::icon('file')
            . '<p class="es-drop__text">' . $e($lang->t('setup.drop')) . '</p>'
            . '<label class="es-button es-button--secondary es-drop__pick" for="signature_file">' . $e($lang->t('setup.pick_file')) . '</label>'
            . '<input class="es-drop__input" type="file" id="signature_file" name="signature_file" accept=".html,.htm,text/html" aria-describedby="signature-hint"></div>'
            . '<div class="es-sig-paste"><label class="es-visually-hidden" for="signature">' . $e($lang->t('setup.paste')) . '</label>'
            . '<textarea class="es-input es-input--code" id="signature" name="signature" rows="5" spellcheck="false" placeholder="' . $e($lang->t('setup.paste')) . '" aria-describedby="signature-hint signature-error"' . ($error !== null ? ' aria-invalid="true"' : '') . '>' . $e($value) . '</textarea></div>'
            . '</div></details>'
            . '<p class="es-field__error" data-size="' . $e($lang->t('setup.err_signature')) . '" data-type="' . $e($lang->t('setup.err_signature_file')) . '" id="signature-error"' . ($error === null ? ' hidden' : '') . '>' . Html::icon('error') . '<span>' . $e((string) $error) . '</span></p>'
            . '<div class="es-preview" data-preview hidden><p class="es-preview__label">' . $e($lang->t('setup.preview')) . '</p>'
            . '<div class="es-modes"><button type="button" aria-pressed="true" data-mode="light">' . $e($lang->t('signature.light')) . '</button>'
            . '<button type="button" aria-pressed="false" data-mode="dark">' . $e($lang->t('signature.dark')) . '</button></div>'
            . '<div class="es-preview__frame" data-preview-frame></div><p class="es-field__hint">' . $e($lang->t('signature.note')) . '</p>'
            . '<button type="button" class="es-button es-button--ghost" data-clear-signature>' . $e($lang->t('setup.remove_signature')) . '</button></div>'
            . '</div>';
    }

    /**
     * What the hosting must offer.
     *
     * @return array<string, bool>
     */
    private function checks(string $publicUrl): array
    {
        $local = in_array(parse_url($publicUrl, PHP_URL_HOST), ['localhost', '127.0.0.1'], true);

        return [
            'php' => PHP_VERSION_ID >= 80200,
            'pdo_sqlite' => extension_loaded('pdo_sqlite'),
            'openssl' => extension_loaded('openssl'),
            'mbstring' => extension_loaded('mbstring'),
            'iconv' => extension_loaded('iconv'),
            'storage' => is_dir($this->storagePath) && is_writable($this->storagePath),
            'https' => str_starts_with($publicUrl, 'https://') || $local,
        ];
    }

    /** The cron command for the watcher, with the command-line PHP next to the one serving this page. */
    public static function cronCommand(): string
    {
        $cli = PHP_BINDIR . '/php';
        if (!is_file($cli)) {
            $cli = 'php';
        }

        return $cli . ' ' . dirname(__DIR__, 2) . '/bin/estafette watch --quiet';
    }

    private function done(Lang $lang, string $mcpUrl, string $host, string $access): Response
    {
        $e = Html::e(...);
        $menu = '<aside class="es-sidebar es-next"><p class="es-sidebar__title">' . $e($lang->t('setup.done_title')) . '</p>'
            . '<p class="es-confirmed">' . Html::icon('check') . $e($lang->t('setup.imap_verified')) . '</p>'
            . '<p class="es-sidebar__intro">' . $e($lang->t('setup.smtp_unchecked')) . '</p>'
            . '<p class="es-effective">' . $e($lang->t('setup.access')) . '<br><strong>' . $e($lang->t('access.' . $access)) . '</strong></p>'
            . '<a class="es-check-agent" href="settings#agents" target="_blank" rel="noopener noreferrer">' . $e($lang->t('setup.check_agent')) . Html::icon('arrow') . '</a></aside>';
        $body = '<div class="es-form es-done-panel">' . $menu
            . '<section class="es-step es-done is-current" aria-labelledby="es-done-title">'
            . '<div class="es-step__head"><div class="es-hero es-hero--ok" aria-hidden="true">' . Html::icon('check') . '</div>'
            . '<h1 class="es-step__title" id="es-done-title">' . $e($lang->t('setup.done_connect')) . '</h1>'
            . '<p class="es-step__intro">' . $e($lang->t('setup.done_text')) . '</p></div>'
            . '<div class="es-done__block">'
            . Guide::agents($lang, $mcpUrl) . '</div>'
            . Guide::firstUse($lang, $access)
            . Guide::cron($lang, self::cronCommand())
            . '<div class="es-done__foot">'
            . '<div class="es-callout es-callout--slim"><span class="es-callout__icon" aria-hidden="true">' . Html::icon('info') . '</span><p class="es-callout__text">' . $lang->t('setup.done_keep', ['link' => '<a href="settings">' . $e($lang->t('setup.done_keep_link')) . '</a>']) . '</p></div>'
            . '<p class="es-done__later">' . $e($lang->t('setup.done_found', ['host' => $host])) . '</p>'
            . '</div>'
            . '</section></div>';

        return Html::page($lang, $lang->t('setup.done_title'), $body, 'setup', 200, false, null);
    }

    // Code and failures --------------------------------------------------

    public const CODE_FILE = 'setup-code.txt';

    /**
     * The installation code, created on first use in storage/setup-code.txt
     * (mode 0600). Empty when it cannot be written.
     */
    public static function setupCode(string $storagePath): string
    {
        $code = '';
        $ok = PrivateFile::locked($storagePath . '/settings.lock', static function () use ($storagePath, &$code): bool {
            $file = $storagePath . '/' . self::CODE_FILE;
            if (is_file($file)) {
                $code = strtoupper(trim((string) file_get_contents($file)));
                if (preg_match('/^[A-Z2-9]{4}-[A-Z2-9]{4}$/', $code) === 1) {
                    return true;
                }
            }
            $alphabet = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';
            $code = '';
            for ($i = 0; $i < 8; $i++) {
                $code .= ($i === 4 ? '-' : '') . $alphabet[random_int(0, strlen($alphabet) - 1)];
            }

            return PrivateFile::replace($file, $code . "\n");
        });

        return $ok ? $code : '';
    }

    private function failures(): int
    {
        $file = $this->storagePath . '/setup-failures.json';
        $times = is_file($file) ? (json_decode((string) file_get_contents($file), true) ?: []) : [];

        return count(array_filter($times, static fn ($t): bool => is_int($t) && $t > time() - 3600));
    }

    private function recordFailure(): void
    {
        $file = $this->storagePath . '/setup-failures.json';
        $times = is_file($file) ? (json_decode((string) file_get_contents($file), true) ?: []) : [];
        $times = array_values(array_filter($times, static fn ($t): bool => is_int($t) && $t > time() - 3600));
        $times[] = time();
        file_put_contents($file, json_encode($times), LOCK_EX);
    }
}
