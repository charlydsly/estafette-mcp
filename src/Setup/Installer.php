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
    public function __construct(
        private readonly string $configPath,
        private readonly string $storagePath,
        ?\Closure $imapTest = null,
    ) {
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
            'timezone' => 'Europe/Paris', 'language' => $lang, 'access' => 'draft', 'public_url' => $publicUrl,
        ];
        if ($request->method !== 'POST') {
            return $this->page($lang, $values);
        }

        foreach (array_keys($values) as $key) {
            $values[$key] = trim((string) $request->input($key));
        }
        if ($this->failures() >= self::MAX_FAILURES_PER_HOUR) {
            return $this->page($lang, $values, [], 'blocked');
        }
        $errors = $this->validate($values, (string) $request->input('mailbox_password'), (string) $request->input('owner_password'), (string) $request->input('owner_password_again'));
        if ($errors !== []) {
            return $this->page($lang, $values, $errors);
        }
        $username = $values['username'] !== '' ? $values['username'] : $values['email'];
        $host = $values['host'] !== '' ? $values['host'] : 'mail.' . substr((string) strrchr($values['email'], '@'), 1);
        try {
            ($this->imapTest)($host, (int) $values['port'], $values['encryption'], $username, (string) $request->input('mailbox_password'));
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
                'port' => (int) $values['port'],
                'encryption' => $values['encryption'],
                'username' => $username,
                'password' => (string) $request->input('mailbox_password'),
                'verify_peer' => true,
            ],
            'smtp' => ['port' => 465, 'encryption' => 'ssl'],
        ];
        // The Estafette password first: if this fails, no configuration is left half done.
        (new OwnerPassword($this->storagePath . '/owner-password'))->set((string) $request->input('owner_password'));
        if (!ConfigWriter::write($this->configPath, $config)) {
            return $this->page($lang, $values, [], 'write_failed');
        }

        return $this->done($lang, rtrim($values['public_url'], '/') . '/mcp');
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
            'intro' => 'Connect your mailbox. The connection is tested before anything is saved. This page disappears once Estafette is installed.',
            'mailbox' => 'Mailbox', 'email' => 'Email address', 'name' => 'Your name, as recipients see it', 'host' => 'IMAP server (empty: mail.your-domain)',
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
        ],
        'fr' => [
            'title' => 'Installer Estafette',
            'intro' => 'Connectez votre boîte mail. La connexion est testée avant tout enregistrement. Cette page disparaît une fois Estafette installé.',
            'mailbox' => 'Boîte mail', 'email' => 'Adresse mail', 'name' => 'Votre nom, tel que les destinataires le voient', 'host' => 'Serveur IMAP (vide : mail.votre-domaine)',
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
        if ($general !== null) {
            $body .= '<p class="alert">' . $e($t['err_' . $general]) . '</p>';
        }
        if ($detail !== null) {
            $body .= '<p class="alert">' . $e($t['err_imap_failed']) . '<br><small>' . $e($detail) . '</small></p>';
        }
        $body .= '<form method="post" action="setup" autocomplete="off">'
            . '<h2>' . $e($t['mailbox']) . '</h2>'
            . $field('email', 'email', 'required autocomplete="email"')
            . $field('name')
            . $field('host')
            . '<div class="row"><div>' . $field('port', 'text', 'inputmode="numeric"') . '</div><div>' . $select('encryption', ['ssl' => 'SSL (993)', 'starttls' => 'STARTTLS (143)']) . '</div></div>'
            . $field('username')
            . $field('mailbox_password', 'password', 'required autocomplete="new-password"')
            . '<h2>' . $e($t['settings']) . '</h2>'
            . $field('timezone')
            . $select('language', ['fr' => 'Français', 'en' => 'English'])
            . $select('access', ['read' => $t['access_read'], 'draft' => $t['access_draft'], 'send' => $t['access_send'], 'delete' => $t['access_delete']])
            . '<h2>' . $e($t['remote']) . '</h2>'
            . $field('public_url', 'url', 'required')
            . $field('owner_password', 'password', 'required minlength="12" autocomplete="new-password"')
            . $field('owner_password_again', 'password', 'required minlength="12" autocomplete="new-password"')
            . '<button type="submit">' . $e($t['install']) . '</button></form>';

        return Response::html(self::layout($lang, $body), $errors === [] && $general === null && $detail === null ? 200 : 400);
    }

    private function done(string $lang, string $mcpUrl): Response
    {
        $t = self::TEXT[$lang];
        $e = static fn (string $s): string => htmlspecialchars($s, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $body = '<h1>' . $e($t['done_title']) . '</h1><p>' . $e($t['done_text']) . '</p><p class="url">' . $e($mcpUrl) . '</p><p>' . $e($t['done_next']) . '</p>';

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
            .alert{background:#fdeaea;color:#8a1c1c;padding:.75rem;border-radius:8px}.url{font:600 1rem ui-monospace,monospace;background:#f4f4f2;padding:.75rem;border-radius:8px;word-break:break-all}
            button{margin-top:1.5rem;width:100%;padding:.8rem;font:inherit;font-weight:600;border:0;border-radius:8px;background:#1d1d1b;color:#fff;cursor:pointer}
            .brand{font-size:.8rem;letter-spacing:.08em;text-transform:uppercase;color:#8a8a85;margin-bottom:1.25rem}
            </style></head>
            <body><main><div class="brand">Estafette</div>$body</main></body></html>
            HTML;
    }
}
