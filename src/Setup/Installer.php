<?php

declare(strict_types=1);

namespace Estafette\Setup;

use Estafette\Http\Request;
use Estafette\Http\Response;
use Estafette\Imap\ImapClient;
use Estafette\Imap\ImapException;
use Estafette\OAuth\OwnerPassword;

/**
 * Web installation page, for hosts without a terminal.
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

    /**
     * @param \Closure(string, int, string, string, string): void|null $imapTest host, port, encryption, user, password; throws ImapException
     */
    private MailDiscovery $discovery;

    public function __construct(
        private readonly string $configPath,
        private readonly string $storagePath,
        ?\Closure $imapTest = null,
        ?MailDiscovery $discovery = null,
    ) {
        $this->discovery = $discovery ?? new MailDiscovery();
        $this->imapTest = $imapTest ?? static function (string $host, int $port, string $encryption, string $user, string $password): void {
            $client = ImapClient::connect($host, $port, $encryption, true, 20);
            $client->login($user, $password);
            $client->logout();
        };
    }

    public function handle(Request $request, string $publicUrl): Response
    {
        $lang = str_starts_with(strtolower((string) $request->header('accept-language')), 'fr') ? 'fr' : 'en';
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
        if (!is_dir($this->storagePath) && !@mkdir($this->storagePath, 0700, true)) {
            return $this->page($lang, [], [], 'storage');
        }
        $values = [
            'email' => '', 'name' => '', 'host' => '', 'port' => '993', 'encryption' => 'ssl', 'username' => '',
            'timezone' => 'Europe/Paris', 'language' => $lang, 'access' => 'draft', 'public_url' => $publicUrl, 'signature' => '',
        ];
        // Proof that the visitor controls the hosting: a code written in a file
        // only the owner can open (file manager, FTP or shell).
        $code = self::setupCode($this->storagePath);
        if ($code === '') {
            return $this->page($lang, $values, [], 'storage');
        }
        if ($request->method !== 'POST') {
            return $this->page($lang, $values);
        }

        foreach (array_keys($values) as $key) {
            $values[$key] = trim((string) $request->input($key));
        }
        $values['encryption'] = $values['encryption'] === '' ? 'ssl' : $values['encryption'];
        $values['port'] = $values['port'] === '' ? '993' : $values['port'];
        if ($this->failures() >= self::MAX_FAILURES_PER_HOUR) {
            return $this->page($lang, $values, [], 'blocked');
        }
        $given = strtoupper((string) preg_replace('/[^a-z0-9]/i', '', (string) $request->input('setup_code')));
        if ($code === '' || !hash_equals(str_replace('-', '', $code), $given)) {
            $this->recordFailure();

            return $this->page($lang, $values, ['setup_code' => 'setup_code']);
        }
        $errors = $this->validate($values, (string) $request->input('mailbox_password'), (string) $request->input('owner_password'), (string) $request->input('owner_password_again'));
        if ($errors !== []) {
            return $this->page($lang, $values, $errors);
        }
        $host = $values['host'];
        $port = (int) $values['port'];
        $encryption = $values['encryption'];
        $username = $values['username'] !== '' ? $values['username'] : null;
        $smtp = null;
        if ($host === '') {
            // Find the servers the way mail apps do; nothing is sent to them but a greeting.
            $found = $this->discovery->discover($values['email']);
            if ($found === null) {
                return $this->page($lang, $values, ['host' => 'not_found']);
            }
            $host = $found['imap']['host'];
            $port = $found['imap']['port'];
            $encryption = $found['imap']['encryption'];
            $smtp = $found['smtp'];
            $username ??= $found['username'];
        }
        $username ??= $values['email'];
        try {
            ($this->imapTest)($host, $port, $encryption, $username, (string) $request->input('mailbox_password'));
        } catch (ImapException $e) {
            $this->recordFailure();

            return $this->page($lang, $values, ['mailbox_password' => 'imap_failed'], null, $e->getMessage());
        }

        $config = [
            'account' => ['email' => $values['email'], 'name' => $values['name']],
            'timezone' => $values['timezone'],
            'language' => $values['language'],
            'access' => $values['access'],
            'public_url' => rtrim($values['public_url'], '/'),
            'imap' => [
                'host' => $host,
                'port' => $port,
                'encryption' => $encryption,
                'username' => $username,
                'password' => (string) $request->input('mailbox_password'),
                'verify_peer' => true,
            ],
            'smtp' => $smtp === null
                ? ['port' => 465, 'encryption' => 'ssl']
                : ($smtp['host'] === $host ? [] : ['host' => $smtp['host']]) + ['port' => $smtp['port'], 'encryption' => $smtp['encryption']],
        ];
        // The Estafette password first: if this fails, no configuration is left half done.
        (new OwnerPassword($this->storagePath . '/owner-password'))->set((string) $request->input('owner_password'));
        if ($values['signature'] !== '') {
            $old = umask(0077);
            file_put_contents($this->storagePath . '/signature.html', $values['signature'], LOCK_EX);
            umask($old);
        }
        if (!ConfigWriter::write($this->configPath, $config)) {
            return $this->page($lang, $values, [], 'write_failed');
        }
        @unlink($this->storagePath . '/' . self::CODE_FILE);

        return $this->done($lang, rtrim($values['public_url'], '/') . '/mcp', $host);
    }

    /**
     * @param array<string, string> $v
     * @return array<string, string>
     */
    private function validate(array $v, string $mailboxPassword, string $ownerPassword, string $ownerAgain): array
    {
        $errors = [];
        if (filter_var($v['email'], FILTER_VALIDATE_EMAIL) === false) {
            $errors['email'] = 'email';
        }
        if ($v['host'] !== '' && !preg_match('/^[a-z0-9.-]+$/i', $v['host'])) {
            $errors['host'] = 'host';
        }
        if (strlen($v['signature']) > 100_000) {
            $errors['signature'] = 'signature';
        }
        if (!ctype_digit($v['port']) || (int) $v['port'] < 1 || (int) $v['port'] > 65535) {
            $errors['port'] = 'port';
        }
        if (!in_array($v['encryption'], ['ssl', 'starttls'], true)) {
            $errors['encryption'] = 'encryption';
        }
        if (!in_array($v['timezone'], \DateTimeZone::listIdentifiers(), true)) {
            $errors['timezone'] = 'timezone';
        }
        if (!in_array($v['language'], ['en', 'fr'], true)) {
            $errors['language'] = 'language';
        }
        if (!in_array($v['access'], ['read', 'draft', 'send', 'delete'], true)) {
            $errors['access'] = 'access';
        }
        $url = parse_url($v['public_url']);
        $local = in_array($url['host'] ?? '', ['localhost', '127.0.0.1'], true);
        if (!isset($url['scheme'], $url['host']) || ($url['scheme'] !== 'https' && !($url['scheme'] === 'http' && $local))) {
            $errors['public_url'] = 'public_url';
        }
        if ($mailboxPassword === '') {
            $errors['mailbox_password'] = 'required';
        }
        if (mb_strlen($ownerPassword) < OwnerPassword::MIN_LENGTH) {
            $errors['owner_password'] = 'owner_short';
        } elseif ($ownerPassword !== $ownerAgain) {
            $errors['owner_password'] = 'owner_differs';
        } elseif ($ownerPassword === $mailboxPassword) {
            $errors['owner_password'] = 'owner_same';
        }

        return $errors;
    }

    public const CODE_FILE = 'setup-code.txt';

    /**
     * The installation code, created on first use in storage/setup-code.txt
     * (mode 0600). Empty when it cannot be written.
     */
    public static function setupCode(string $storagePath): string
    {
        $file = $storagePath . '/' . self::CODE_FILE;
        if (is_file($file)) {
            $code = strtoupper(trim((string) file_get_contents($file)));
            if (preg_match('/^[A-Z2-9]{4}-[A-Z2-9]{4}$/', $code) === 1) {
                return $code;
            }
        }
        $alphabet = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';
        $code = '';
        for ($i = 0; $i < 8; $i++) {
            $code .= ($i === 4 ? '-' : '') . $alphabet[random_int(0, strlen($alphabet) - 1)];
        }
        $old = umask(0077);
        $ok = @file_put_contents($file, $code . "\n", LOCK_EX);
        umask($old);

        return $ok === false ? '' : $code;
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

    // Pages ---------------------------------------------------------------

    private const TEXT = [
        'en' => [
            'title' => 'Install Estafette',
            'proof' => 'Installation code', 'setup_code' => 'Code from the storage/setup-code.txt file',
            'proof_hint' => 'To prove the hosting is yours, open the file estafette/storage/setup-code.txt in your host\'s file manager (or run "php bin/estafette setup-code") and copy the code here.',
            'err_setup_code' => 'Wrong installation code. Copy it again from storage/setup-code.txt.',
            'intro' => 'Connect your mailbox. The connection is tested before anything is saved. This page disappears once Estafette is installed.',
            'mailbox' => 'Mailbox', 'email' => 'Email address', 'name' => 'Your name, as recipients see it', 'host' => 'IMAP server (empty: found automatically)',
            'port' => 'Port', 'encryption' => 'Encryption', 'username' => 'IMAP username (empty: the email address)', 'mailbox_password' => 'Mailbox password',
            'settings' => 'Settings', 'timezone' => 'Time zone', 'language' => 'Language of reply and forward headers', 'access' => 'What agents may do',
            'access_read' => 'Read only', 'access_draft' => 'Read, sort and write drafts (nothing is sent)', 'access_send' => 'Also send email', 'access_delete' => 'Also move to Trash',
            'remote' => 'Agent access', 'public_url' => 'Public address of this installation', 'owner_password' => 'Estafette password (asked when you approve an agent, at least 12 characters, not the mailbox password)',
            'owner_password_again' => 'Estafette password again', 'install' => 'Install',
            'err_email' => 'Enter a valid email address.', 'err_host' => 'Invalid server name.', 'err_port' => 'Invalid port.', 'err_encryption' => 'Choose ssl or starttls.',
            'err_timezone' => 'Unknown time zone.', 'err_language' => 'Choose en or fr.', 'err_access' => 'Choose an access level.', 'err_public_url' => 'The address must start with https://.',
            'err_required' => 'Required.', 'err_owner_short' => 'At least 12 characters.', 'err_owner_differs' => 'The two passwords differ.', 'err_owner_same' => 'Choose a password different from the mailbox one.',
            'err_imap_failed' => 'The mailbox refused the connection. Check the server, the username and the password.',
            'err_blocked' => 'Too many failed attempts. Try again in an hour.', 'err_storage' => 'The storage folder cannot be created. Check the permissions of the Estafette folder.',
            'err_write_failed' => 'config.php could not be written. Check the permissions of the Estafette folder.',
            'done_title' => 'Estafette is installed', 'done_text' => 'Give this address to your agent (ChatGPT, Claude…), with OAuth authentication:',
            'done_next' => 'The first time, the agent opens a page where you approve it with your Estafette password.',
            'advanced' => 'Server settings (optional: found automatically from the address)',
            'signature' => 'Email signature (optional): paste its HTML code',
            'err_not_found' => 'The mail server could not be found automatically. Enter it in the server settings below (your host shows it as "IMAP server" or "incoming server").',
            'err_signature' => 'The signature is too large (100 KB at most).',
            'checks' => 'Hosting check', 'check_php' => 'PHP 8.2 or newer', 'check_pdo_sqlite' => 'SQLite (pdo_sqlite), for agent access and alerts',
            'check_openssl' => 'OpenSSL, for encrypted connections', 'check_mbstring' => 'mbstring', 'check_iconv' => 'iconv',
            'check_https' => 'https address (required by ChatGPT and Claude)', 'check_storage' => 'storage folder writable',
            'checks_failed' => 'Fix the items marked ✗ with your host (PHP settings in cPanel), then reload this page.',
            'done_found' => 'Mail server used:',
            'done_cron_title' => 'Optional: new email alerts',
            'done_cron_text' => 'To let your agent know when an email arrives, add a cron job that runs every minute (cPanel: Cron Jobs, "Once Per Minute") with this command:',
            'done_cron_note' => 'If it does not run, use the command-line PHP path your host gives (for example /usr/local/bin/php).',
        ],
        'fr' => [
            'title' => 'Installer Estafette',
            'proof' => 'Code d’installation', 'setup_code' => 'Code du fichier storage/setup-code.txt',
            'proof_hint' => 'Pour prouver que l’hébergement est à vous, ouvrez le fichier estafette/storage/setup-code.txt dans le gestionnaire de fichiers de votre hébergeur (ou lancez « php bin/estafette setup-code ») et copiez le code ici.',
            'err_setup_code' => 'Code d’installation incorrect. Recopiez-le depuis storage/setup-code.txt.',
            'intro' => 'Connectez votre boîte mail. La connexion est testée avant tout enregistrement. Cette page disparaît une fois Estafette installé.',
            'mailbox' => 'Boîte mail', 'email' => 'Adresse mail', 'name' => 'Votre nom, tel que les destinataires le voient', 'host' => 'Serveur IMAP (vide : trouvé automatiquement)',
            'port' => 'Port', 'encryption' => 'Chiffrement', 'username' => 'Identifiant IMAP (vide : l’adresse mail)', 'mailbox_password' => 'Mot de passe de la boîte',
            'settings' => 'Réglages', 'timezone' => 'Fuseau horaire', 'language' => 'Langue des en-têtes de réponse et de transfert', 'access' => 'Ce que les agents peuvent faire',
            'access_read' => 'Lecture seule', 'access_draft' => 'Lire, trier et préparer des brouillons (rien ne part)', 'access_send' => 'Aussi envoyer des mails', 'access_delete' => 'Aussi mettre à la corbeille',
            'remote' => 'Accès des agents', 'public_url' => 'Adresse publique de cette installation', 'owner_password' => 'Mot de passe Estafette (demandé quand vous autorisez un agent, 12 caractères minimum, différent de celui de la boîte)',
            'owner_password_again' => 'Mot de passe Estafette, encore', 'install' => 'Installer',
            'err_email' => 'Saisissez une adresse mail valide.', 'err_host' => 'Nom de serveur invalide.', 'err_port' => 'Port invalide.', 'err_encryption' => 'Choisissez ssl ou starttls.',
            'err_timezone' => 'Fuseau horaire inconnu.', 'err_language' => 'Choisissez en ou fr.', 'err_access' => 'Choisissez un niveau d’accès.', 'err_public_url' => 'L’adresse doit commencer par https://.',
            'err_required' => 'Obligatoire.', 'err_owner_short' => '12 caractères minimum.', 'err_owner_differs' => 'Les deux mots de passe diffèrent.', 'err_owner_same' => 'Choisissez un mot de passe différent de celui de la boîte.',
            'err_imap_failed' => 'La boîte a refusé la connexion. Vérifiez le serveur, l’identifiant et le mot de passe.',
            'err_blocked' => 'Trop de tentatives échouées. Réessayez dans une heure.', 'err_storage' => 'Le dossier storage ne peut pas être créé. Vérifiez les droits du dossier d’Estafette.',
            'err_write_failed' => 'config.php n’a pas pu être écrit. Vérifiez les droits du dossier d’Estafette.',
            'done_title' => 'Estafette est installé', 'done_text' => 'Donnez cette adresse à votre agent (ChatGPT, Claude…), avec l’authentification OAuth :',
            'done_next' => 'La première fois, l’agent ouvre une page où vous l’autorisez avec votre mot de passe Estafette.',
            'advanced' => 'Réglages des serveurs (facultatif : trouvés automatiquement à partir de l’adresse)',
            'signature' => 'Signature des mails (facultatif) : collez son code HTML',
            'err_not_found' => 'Le serveur mail n’a pas été trouvé automatiquement. Indiquez-le dans les réglages des serveurs ci-dessous (votre hébergeur l’appelle « serveur IMAP » ou « serveur entrant »).',
            'err_signature' => 'La signature est trop lourde (100 Ko maximum).',
            'checks' => 'Vérification de l’hébergement', 'check_php' => 'PHP 8.2 ou plus', 'check_pdo_sqlite' => 'SQLite (pdo_sqlite), pour l’accès des agents et les alertes',
            'check_openssl' => 'OpenSSL, pour les connexions chiffrées', 'check_mbstring' => 'mbstring', 'check_iconv' => 'iconv',
            'check_https' => 'adresse en https (exigée par ChatGPT et Claude)', 'check_storage' => 'dossier storage accessible en écriture',
            'checks_failed' => 'Corrigez les points marqués ✗ avec votre hébergeur (réglages PHP dans cPanel), puis rechargez cette page.',
            'done_found' => 'Serveur mail utilisé :',
            'done_cron_title' => 'Facultatif : alertes « nouveau mail »',
            'done_cron_text' => 'Pour que votre agent soit prévenu quand un mail arrive, ajoutez une tâche cron qui tourne chaque minute (cPanel : Tâches Cron, « Une fois par minute ») avec cette commande :',
            'done_cron_note' => 'Si elle ne se lance pas, utilisez le chemin du PHP en ligne de commande indiqué par votre hébergeur (par exemple /usr/local/bin/php).',
        ],
    ];

    /**
     * @param array<string, string> $values
     * @param array<string, string> $errors field => error key
     */
    private function page(string $lang, array $values, array $errors = [], ?string $general = null, ?string $detail = null): Response
    {
        $t = self::TEXT[$lang];
        $e = static fn (string $s): string => htmlspecialchars($s, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $field = static function (string $name, string $type = 'text', string $extra = '') use ($t, $e, $values, $errors): string {
            $error = isset($errors[$name]) ? '<span class="error">' . $e($t['err_' . $errors[$name]]) . '</span>' : '';

            return sprintf(
                '<label for="%1$s">%2$s</label><input id="%1$s" name="%1$s" type="%3$s" value="%4$s" %5$s>%6$s',
                $name,
                $e($t[$name]),
                $type,
                $type === 'password' ? '' : $e($values[$name] ?? ''),
                $extra,
                $error,
            );
        };
        $select = static function (string $name, array $options) use ($t, $e, $values): string {
            $html = sprintf('<label for="%1$s">%2$s</label><select id="%1$s" name="%1$s">', $name, $e($t[$name]));
            foreach ($options as $value => $label) {
                $html .= sprintf('<option value="%s"%s>%s</option>', $e((string) $value), ($values[$name] ?? '') === (string) $value ? ' selected' : '', $e($label));
            }

            return $html . '</select>';
        };

        $body = '<h1>' . $e($t['title']) . '</h1><p>' . $e($t['intro']) . '</p>';
        $checks = $this->checks((string) ($values['public_url'] ?? ''));
        $body .= '<h2>' . $e($t['checks']) . '</h2><ul class="checks">';
        foreach ($checks as $key => $ok) {
            $body .= '<li class="' . ($ok ? 'ok' : 'ko') . '">' . ($ok ? '✓ ' : '✗ ') . $e($t['check_' . $key]) . '</li>';
        }
        $body .= '</ul>';
        if (in_array(false, $checks, true)) {
            $body .= '<p class="alert">' . $e($t['checks_failed']) . '</p>';
        }
        if ($general !== null) {
            $body .= '<p class="alert">' . $e($t['err_' . $general]) . '</p>';
        }
        if ($detail !== null) {
            $body .= '<p class="alert">' . $e($t['err_imap_failed']) . '<br><small>' . $e($detail) . '</small></p>';
        }
        $body .= '<form method="post" action="setup" autocomplete="off">'
            . '<h2>' . $e($t['proof']) . '</h2><p class="hint">' . $e($t['proof_hint']) . '</p>'
            . $field('setup_code', 'text', 'required autocomplete="off" autocapitalize="characters" spellcheck="false" placeholder="ABCD-EFGH"')
            . '<h2>' . $e($t['mailbox']) . '</h2>'
            . $field('email', 'email', 'required autocomplete="email"')
            . $field('name')
            . $field('mailbox_password', 'password', 'required autocomplete="new-password"')
            . '<details' . (isset($errors['host']) || isset($errors['port']) || isset($errors['encryption']) || ($values['host'] ?? '') !== '' ? ' open' : '') . '><summary>' . $e($t['advanced']) . '</summary>'
            . $field('host')
            . '<div class="row"><div>' . $field('port', 'text', 'inputmode="numeric"') . '</div><div>' . $select('encryption', ['ssl' => 'SSL (993)', 'starttls' => 'STARTTLS (143)']) . '</div></div>'
            . $field('username')
            . '</details>'
            . '<h2>' . $e($t['settings']) . '</h2>'
            . $field('timezone')
            . $select('language', ['fr' => 'Français', 'en' => 'English'])
            . $select('access', ['read' => $t['access_read'], 'draft' => $t['access_draft'], 'send' => $t['access_send'], 'delete' => $t['access_delete']])
            . '<h2>' . $e($t['remote']) . '</h2>'
            . $field('public_url', 'url', 'required')
            . $field('owner_password', 'password', 'required minlength="12" autocomplete="new-password"')
            . $field('owner_password_again', 'password', 'required minlength="12" autocomplete="new-password"')
            . '<label for="signature">' . $e($t['signature']) . '</label><textarea id="signature" name="signature" rows="4" spellcheck="false">' . $e($values['signature'] ?? '') . '</textarea>'
            . (isset($errors['signature']) ? '<span class="error">' . $e($t['err_signature']) . '</span>' : '')
            . '<button type="submit">' . $e($t['install']) . '</button></form>';

        return Response::html(self::layout($lang, $body), $errors === [] && $general === null && $detail === null ? 200 : 400);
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
            'https' => str_starts_with($publicUrl, 'https://') || $local,
            'storage' => is_dir($this->storagePath) && is_writable($this->storagePath),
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

    private function done(string $lang, string $mcpUrl, string $host = ''): Response
    {
        $t = self::TEXT[$lang];
        $e = static fn (string $s): string => htmlspecialchars($s, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $body = '<h1>' . $e($t['done_title']) . '</h1><p>' . $e($t['done_text']) . '</p><p class="url">' . $e($mcpUrl) . '</p><p>' . $e($t['done_next']) . '</p>';
        if ($host !== '') {
            $body .= '<p><small>' . $e($t['done_found']) . ' ' . $e($host) . '</small></p>';
        }
        $body .= '<h2>' . $e($t['done_cron_title']) . '</h2><p>' . $e($t['done_cron_text']) . '</p><p class="url">' . $e(self::cronCommand()) . '</p><p><small>' . $e($t['done_cron_note']) . '</small></p>';

        return Response::html(self::layout($lang, $body));
    }

    private static function layout(string $lang, string $body): string
    {
        return <<<HTML
            <!DOCTYPE html>
            <html lang="$lang"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
            <meta name="robots" content="noindex"><title>Estafette</title>
            <style>
            body{margin:0;font:16px/1.5 system-ui,-apple-system,"Segoe UI",sans-serif;background:#f4f4f2;color:#1d1d1b}
            main{max-width:34rem;margin:5vh auto;padding:2rem;background:#fff;border-radius:12px;box-shadow:0 1px 3px rgba(0,0,0,.08)}
            h1{font-size:1.4rem;margin:0 0 .5rem}h2{font-size:1rem;margin:1.75rem 0 .25rem;text-transform:uppercase;letter-spacing:.06em;color:#5c5c58}
            label{display:block;margin-top:.9rem;font-weight:600;font-size:.92rem}input,select{width:100%;box-sizing:border-box;padding:.6rem;margin-top:.3rem;font:inherit;border:1px solid #c9c9c4;border-radius:8px;background:#fff}
            .row{display:flex;gap:.75rem}.row>div{flex:1}.error{display:block;color:#8a1c1c;font-size:.85rem;margin-top:.25rem}
            .hint{color:#55554f;font-size:.9rem}.alert{background:#fdeaea;color:#8a1c1c;padding:.75rem;border-radius:8px}.url{font:600 1rem ui-monospace,monospace;background:#f4f4f2;padding:.75rem;border-radius:8px;word-break:break-all}
            button{margin-top:1.5rem;width:100%;padding:.8rem;font:inherit;font-weight:600;border:0;border-radius:8px;background:#1d1d1b;color:#fff;cursor:pointer}
            .checks{list-style:none;padding:0;margin:.5rem 0;font-size:.92rem}.checks .ko{color:#8a1c1c;font-weight:600}
            textarea{width:100%;box-sizing:border-box;padding:.6rem;margin-top:.3rem;font:13px ui-monospace,monospace;border:1px solid #c9c9c4;border-radius:8px}
            summary{margin-top:1rem;cursor:pointer;font-weight:600;font-size:.92rem}
            .brand{font-size:.8rem;letter-spacing:.08em;text-transform:uppercase;color:#8a8a85;margin-bottom:1.25rem}
            </style></head>
            <body><main><div class="brand">Estafette</div>$body</main></body></html>
            HTML;
    }
}
