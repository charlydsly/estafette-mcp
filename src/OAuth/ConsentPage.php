<?php

declare(strict_types=1);

namespace Estafette\OAuth;

use Estafette\Http\Request;
use Estafette\Http\Response;
use Estafette\Settings\SettingsPage;
use Estafette\Ui\Html;
use Estafette\Ui\Lang;

/**
 * The page the owner sees when an agent asks to connect: who asks, what it
 * will be allowed to do and not do, where the answer goes, and the
 * Estafette password. Works without JavaScript.
 */
final class ConsentPage
{
    /** What an agent may do at each access level, in order. */
    private const ABILITIES = ['read', 'sort', 'drafts', 'send', 'trash'];
    private const LEVEL = ['read' => 1, 'draft' => 3, 'confirm' => 4, 'send' => 4, 'delete' => 5];

    private ?Lang $lang = null;
    /** @var array<string, mixed>|null */
    private ?array $query = [];

    public function __construct(
        private readonly string $mailbox,
        private readonly string $access,
        private readonly string $language = 'en',
        private readonly ?\Estafette\Mail\DeliveryPolicy $policy = null,
        private readonly bool $sort = true,
        private readonly ?bool $trash = null,
    ) {
    }

    /** The same page in the language of this request. */
    public function forRequest(Request $request): self
    {
        $page = clone $this;
        $page->lang = Lang::detect($request, $this->language);
        // The language menu keeps the authorization request; a posted form has none to keep.
        $page->query = $request->method === 'GET' ? $request->query : null;

        return $page;
    }

    /**
     * @param array<string, mixed> $client
     * @param array<string, string> $form signed hidden fields
     * @param int|null $attemptsLeft shown after a wrong password
     */
    public function consent(array $client, string $redirectUri, array $form, ?string $error = null, ?int $attemptsLeft = null): Response
    {
        $lang = $this->lang();
        $e = Html::e(...);
        $host = (string) parse_url($redirectUri, PHP_URL_HOST);
        $loopback = in_array($host, ['localhost', '127.0.0.1', '[::1]'], true);
        $name = (string) $client['name'];
        $hidden = '';
        foreach ($form as $field => $value) {
            $hidden .= sprintf('<input type="hidden" name="%s" value="%s">', $e($field), $e($value));
        }

        $level = self::LEVEL[$this->access] ?? 1;
        $abilities = '<ul class="es-perms es-abilities">';
        foreach (self::ABILITIES as $i => $ability) {
            $can = match ($ability) {
                'sort' => $level > 1 && $this->sort,
                'trash' => $level > 1 && ($this->trash ?? $level === 5),
                default => $i < $level,
            };
            $description = $can && $ability === 'send'
                ? Html::sendingRules($lang, $this->policy, $this->access)
                : $e($lang->t('consent.ability_' . $ability));
            $abilities .= '<li class="es-perm es-ability es-ability--' . ($can ? 'yes' : 'no') . '">' . Html::icon($can ? 'check' : 'cross')
                . '<span><span class="es-visually-hidden">' . $e($lang->t($can ? 'consent.can' : 'consent.cannot')) . ' : </span>' . $description . '</span></li>';
        }
        $abilities .= '</ul>';

        $errorText = null;
        if ($error === 'wrong_password') {
            $errorText = $attemptsLeft !== null && $attemptsLeft > 0
                ? $lang->t('consent.wrong_password_left', ['n' => $attemptsLeft])
                : $lang->t('consent.wrong_password');
        } elseif ($error !== null) {
            $errorText = $lang->t('consent.' . $error);
        }

        $body = '<section class="es-step es-solo es-consent"><div class="es-step__head"><div class="es-hero" aria-hidden="true">' . Html::icon('shield') . '</div>'
            . '<h1 class="es-step__title">' . $e($lang->t('consent.title', ['agent' => $name])) . '</h1>'
            . '<p class="es-step__intro">' . sprintf($e($lang->t('consent.mailbox')), '<strong>' . $e($this->mailbox) . '</strong>') . '</p></div>'
            . '<div class="es-consent__abilities" aria-labelledby="es-abilities-title"><p class="es-consent__label" id="es-abilities-title">' . $e($lang->t('consent.abilities_title', ['agent' => $name])) . '</p>' . $abilities . '<p class="es-consent-note">' . $e($lang->t('setup.consent_note')) . '</p></div>'
            . '<p class="es-return">' . sprintf($e($lang->t('consent.returns')), '<strong>' . $e($host) . '</strong>') . '</p>'
            . ($loopback ? Html::alert('warning', '<p>' . $e($lang->t('consent.loopback')) . '</p>') : '')
            . ($error === 'blocked' ? Html::alert('error', '<p>' . $e((string) $errorText) . '</p>', null, true) : '')
            . '<form class="es-form es-solo__form" method="post" action="authorize">' . $hidden
            . Html::field(['name' => 'password', 'label' => $lang->t('consent.password'), 'type' => 'password', 'hint' => $e($lang->t('consent.password_hint')),
                'error' => $error !== null && $error !== 'blocked' ? $errorText : null, 'attrs' => 'autocomplete="current-password" autofocus', 'toggle' => $lang->t('ui.show')])
            . '<div class="es-actions"><button type="submit" name="decision" value="allow" class="es-button es-button--primary">' . $e($lang->t('consent.allow')) . '</button>'
            . '<button type="submit" name="decision" value="deny" class="es-button es-button--secondary" formnovalidate>' . $e($lang->t('consent.deny')) . '</button></div>'
            . '</form>'
            . SettingsPage::forgotten($lang, false)
            . '</section>';

        return Html::page($lang, $lang->t('consent.page_title'), $body, 'consent', 200, false, $this->query);
    }

    public function error(string $reason): Response
    {
        $lang = $this->lang();
        $e = Html::e(...);
        $body = '<section class="es-step es-solo es-consent es-consent--error"><div class="es-step__head"><div class="es-hero" aria-hidden="true">' . Html::icon('error') . '</div>'
            . '<h1 class="es-step__title">' . $e($lang->t('consent.error_' . $reason . '_title')) . '</h1>'
            . '<p class="es-step__intro">' . $e($lang->t('consent.' . $reason)) . '</p></div></section>';

        return Html::page($lang, $lang->t('consent.error_' . $reason . '_title'), $body, 'consent', 400, false, null);
    }

    private function lang(): Lang
    {
        return $this->lang ?? new Lang(in_array($this->language, array_keys(Lang::available()), true) ? $this->language : Lang::FALLBACK);
    }
}
