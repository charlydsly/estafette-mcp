<?php

declare(strict_types=1);

namespace Estafette\OAuth;

use Estafette\Http\Response;

/**
 * The page the owner sees when an agent asks to connect: who asks, where
 * the answer goes, what the agent will be allowed to do, and a password.
 * Plain HTML, no JavaScript. The look comes later with the visual identity.
 */
final class ConsentPage
{
    private const TEXT = [
        'en' => [
            'title' => 'Connect an agent to your mailbox',
            'asks' => '%s wants to access the mailbox %s.',
            'returns' => 'After your answer, you will be sent back to: %s',
            'loopback' => 'This app runs on a computer (local address). Only allow it if you just started the connection yourself.',
            'access_read' => 'It will be able to read and search your email.',
            'access_draft' => 'It will be able to read, sort and prepare drafts. Nothing is sent without you.',
            'access_send' => 'It will be able to read, sort, prepare drafts and send email.',
            'access_delete' => 'It will be able to read, sort, prepare drafts, send email and move messages to the Trash.',
            'password' => 'Estafette password',
            'allow' => 'Allow',
            'deny' => 'Refuse',
            'wrong_password' => 'Wrong password.',
            'blocked' => 'Too many wrong passwords. Wait 15 minutes, or run "php bin/estafette unlock" on the server.',
            'error_title' => 'Connection impossible',
            'expired' => 'This page has expired. Start the connection again from your agent.',
            'unknown_client' => 'This app is not known to Estafette. Start the connection again from your agent.',
            'bad_redirect' => 'The return address of this app is not one it registered. The connection was stopped for your safety.',
            'no_password' => 'No Estafette password is set yet. Run "php bin/estafette password" on the server, then try again.',
        ],
        'fr' => [
            'title' => 'Connecter un agent à votre boîte mail',
            'asks' => '%s demande l’accès à la boîte %s.',
            'returns' => 'Après votre réponse, vous serez renvoyé vers : %s',
            'loopback' => 'Cette application tourne sur un ordinateur (adresse locale). Autorisez-la seulement si vous venez de lancer la connexion vous-même.',
            'access_read' => 'Il pourra lire et rechercher vos mails.',
            'access_draft' => 'Il pourra lire, trier et préparer des brouillons. Rien ne part sans vous.',
            'access_send' => 'Il pourra lire, trier, préparer des brouillons et envoyer des mails.',
            'access_delete' => 'Il pourra lire, trier, préparer des brouillons, envoyer des mails et mettre des messages à la corbeille.',
            'password' => 'Mot de passe Estafette',
            'allow' => 'Autoriser',
            'deny' => 'Refuser',
            'wrong_password' => 'Mot de passe incorrect.',
            'blocked' => 'Trop de mots de passe incorrects. Attendez 15 minutes, ou lancez « php bin/estafette unlock » sur le serveur.',
            'error_title' => 'Connexion impossible',
            'expired' => 'Cette page a expiré. Relancez la connexion depuis votre agent.',
            'unknown_client' => 'Cette application est inconnue d’Estafette. Relancez la connexion depuis votre agent.',
            'bad_redirect' => 'L’adresse de retour de cette application n’est pas celle qu’elle a déclarée. La connexion est arrêtée par sécurité.',
            'no_password' => 'Aucun mot de passe Estafette n’est encore défini. Lancez « php bin/estafette password » sur le serveur, puis réessayez.',
        ],
    ];

    public function __construct(
        private readonly string $mailbox,
        private readonly string $access,
        private readonly string $language = 'en',
    ) {
    }

    /**
     * @param array<string, mixed> $client
     * @param array<string, string> $form signed hidden fields
     */
    public function consent(array $client, string $redirectUri, array $form, ?string $error = null): Response
    {
        $host = (string) parse_url($redirectUri, PHP_URL_HOST);
        $loopback = in_array($host, ['localhost', '127.0.0.1', '[::1]'], true);
        $hidden = '';
        foreach ($form as $name => $value) {
            $hidden .= sprintf('<input type="hidden" name="%s" value="%s">', self::e($name), self::e($value));
        }
        $body = '<h1>' . self::e($this->t('title')) . '</h1>'
            . '<p class="lead">' . sprintf(self::e($this->t('asks')), '<strong>' . self::e($client['name']) . '</strong>', '<strong>' . self::e($this->mailbox) . '</strong>') . '</p>'
            . '<p>' . self::e($this->t('access_' . $this->access)) . '</p>'
            . '<p class="muted">' . sprintf(self::e($this->t('returns')), '<strong>' . self::e($host) . '</strong>') . '</p>'
            . ($loopback ? '<p class="warn">' . self::e($this->t('loopback')) . '</p>' : '')
            . ($error !== null ? '<p class="error" role="alert">' . self::e($this->t($error)) . '</p>' : '')
            . '<form method="post" action="authorize">' . $hidden
            . '<label for="password">' . self::e($this->t('password')) . '</label>'
            . '<input type="password" id="password" name="password" autocomplete="current-password" autofocus>'
            . '<div class="actions"><button type="submit" name="decision" value="allow">' . self::e($this->t('allow')) . '</button>'
            . '<button type="submit" name="decision" value="deny" class="secondary" formnovalidate>' . self::e($this->t('deny')) . '</button></div>'
            . '</form>';

        return Response::html($this->layout($body));
    }

    public function error(string $reason): Response
    {
        $body = '<h1>' . self::e($this->t('error_title')) . '</h1><p>' . self::e($this->t($reason)) . '</p>';

        return Response::html($this->layout($body), 400);
    }

    private function layout(string $body): string
    {
        $lang = $this->language === 'fr' ? 'fr' : 'en';

        return <<<HTML
            <!DOCTYPE html>
            <html lang="$lang"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
            <meta name="robots" content="noindex"><title>Estafette</title>
            <style>
            body{margin:0;font:16px/1.5 system-ui,-apple-system,"Segoe UI",sans-serif;background:#f4f4f2;color:#1d1d1b}
            main{max-width:30rem;margin:8vh auto;padding:2rem;background:#fff;border-radius:12px;box-shadow:0 1px 3px rgba(0,0,0,.08)}
            h1{font-size:1.35rem;margin:0 0 1rem}.lead{font-size:1.05rem}.muted{color:#5c5c58;font-size:.9rem}
            .warn{background:#fff6e0;padding:.75rem;border-radius:8px}.error{background:#fdeaea;color:#8a1c1c;padding:.75rem;border-radius:8px}
            label{display:block;margin-top:1.5rem;font-weight:600}input[type=password]{width:100%;box-sizing:border-box;padding:.65rem;margin-top:.35rem;font:inherit;border:1px solid #c9c9c4;border-radius:8px}
            .actions{display:flex;gap:.75rem;margin-top:1.25rem}button{flex:1;padding:.7rem;font:inherit;font-weight:600;border:0;border-radius:8px;background:#1d1d1b;color:#fff;cursor:pointer}
            button.secondary{background:#e8e8e4;color:#1d1d1b}.brand{font-size:.8rem;letter-spacing:.08em;text-transform:uppercase;color:#8a8a85;margin-bottom:1.5rem}
            </style></head>
            <body><main><div class="brand">Estafette</div>$body</main></body></html>
            HTML;
    }

    private function t(string $key): string
    {
        $lang = $this->language === 'fr' ? 'fr' : 'en';

        return self::TEXT[$lang][$key] ?? self::TEXT['en'][$key] ?? $key;
    }

    private static function e(string $value): string
    {
        return htmlspecialchars($value, ENT_QUOTES | ENT_HTML5, 'UTF-8');
    }
}
