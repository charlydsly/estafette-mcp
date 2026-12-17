<?php

declare(strict_types=1);

namespace Estafette\Ui;

use Estafette\Http\Response;
use Estafette\Mail\DeliveryPolicy;

/**
 * The building blocks shared by every page a person sees: installation,
 * settings and agent approval.
 *
 * Structure only. The whole look lives in resources/ui/estafette.css and
 * the behaviour in resources/ui/estafette.js, both inlined in each page so
 * nothing else has to be served. docs/ui.md describes the classes.
 * Every page works without JavaScript; the script only makes it smoother.
 */
final class Html
{
    public static function e(string $value): string
    {
        return htmlspecialchars($value, ENT_QUOTES | ENT_HTML5, 'UTF-8');
    }

    /** Describe the sending rules without exposing addresses to an OAuth visitor. */
    public static function sendingRules(Lang $lang, ?DeliveryPolicy $policy): string
    {
        $parts = [$lang->t($policy?->needsApproval() ? 'consent.send_approval' : 'consent.ability_send')];
        if ($policy?->limitsRecipients()) {
            $parts[] = $lang->t('consent.send_restricted');
        }
        if ($policy?->blocksDirectForward()) {
            $parts[] = $lang->t('consent.forward_draft');
        }

        return self::e(implode(' ', $parts));
    }

    /**
     * A whole page.
     *
     * @param string $kind setup, settings or consent: becomes the body class es-page--<kind>
     * @param array<string, mixed>|null $query the page's own query, kept by the language menu; null hides the menu
     */
    public static function page(Lang $lang, string $title, string $body, string $kind, int $status = 200, bool $remoteImages = false, ?array $query = []): Response
    {
        $nonce = rtrim(strtr(base64_encode(random_bytes(18)), '+/', '-_'), '=');
        $css = self::resource('estafette.css');
        $js = self::resource('estafette.js');
        $menu = '';
        $languages = Lang::available();
        if ($query !== null && count($languages) > 1) {
            $menu = '<nav class="es-lang" aria-label="' . self::e($lang->t('ui.language')) . '"><ul class="es-lang__list">';
            foreach ($languages as $code => $name) {
                $menu .= '<li><a class="es-lang__link" href="?' . self::e(http_build_query(['lang' => $code] + $query)) . '" hreflang="' . $code . '" lang="' . $code . '"'
                    . ($code === $lang->code ? ' aria-current="true"' : '') . '>' . self::e($name) . '</a></li>';
            }
            $menu .= '</ul></nav>';
        }
        $html = '<!DOCTYPE html>'
            . '<html lang="' . $lang->code . '" class="es-nojs"><head><meta charset="utf-8">'
            . '<meta name="viewport" content="width=device-width, initial-scale=1">'
            . '<meta name="robots" content="noindex"><meta name="color-scheme" content="light">'
            . '<title>' . self::e($title) . ' · Estafette</title>'
            . '<style>' . $css . '</style>'
            . '<script nonce="' . $nonce . '">document.documentElement.classList.replace("es-nojs","es-js")</script>'
            . '</head><body class="es-page es-page--setup es-page--' . self::e($kind) . '" data-hide-password="' . self::e($lang->t('ui.hide')) . '">'
            . '<a class="es-skip" href="#main">' . self::e($lang->t('ui.skip')) . '</a>'
            . '<header class="es-header"><span class="es-brand">' . self::icon('mail') . 'Estafette</span>' . $menu . '</header>'
            . '<main class="es-main" id="main" tabindex="-1">' . $body . '</main>'
            . '<script nonce="' . $nonce . '">' . $js . '</script>'
            . '</body></html>';

        $response = Response::html($html, $status, $nonce, $remoteImages);

        return $lang->picked ? $response->withHeader('Set-Cookie', Lang::cookieHeader($lang->code)) : $response;
    }

    /**
     * A labelled input with its hint and error, linked for screen readers.
     *
     * @param array{name: string, label: string, type?: string, value?: string, hint?: string, error?: ?string, attrs?: string, id?: string, options?: array<string, string>, toggle?: string} $f
     */
    public static function field(array $f): string
    {
        $name = $f['name'];
        $id = $f['id'] ?? $name;
        $type = $f['type'] ?? 'text';
        $value = $f['value'] ?? '';
        $error = $f['error'] ?? null;
        $attrs = $f['attrs'] ?? '';
        $described = [];
        $hint = '';
        if (($f['hint'] ?? '') !== '') {
            $hint = '<p class="es-field__hint" id="' . self::e($id) . '-hint">' . $f['hint'] . '</p>';
            $described[] = $id . '-hint';
        }
        $errorHtml = '<p class="es-field__error" id="' . self::e($id) . '-error"' . ($error === null ? ' hidden' : '') . '>'
            . self::icon('error') . '<span>' . self::e((string) $error) . '</span></p>';
        $described[] = $id . '-error';
        $common = 'id="' . self::e($id) . '" name="' . self::e($name) . '" aria-describedby="' . self::e(implode(' ', $described)) . '"'
            . ($error !== null ? ' aria-invalid="true"' : '') . ($attrs !== '' ? ' ' . $attrs : '');

        if ($type === 'textarea') {
            $control = '<textarea class="es-input es-input--code" ' . $common . '>' . self::e($value) . '</textarea>';
        } elseif ($type === 'select') {
            $control = '<select class="es-input es-select" ' . $common . '>';
            foreach ($f['options'] ?? [] as $optionValue => $optionLabel) {
                $control .= '<option value="' . self::e((string) $optionValue) . '"' . ((string) $optionValue === $value ? ' selected' : '') . '>' . self::e($optionLabel) . '</option>';
            }
            $control .= '</select>';
        } else {
            $control = '<input class="es-input" type="' . self::e($type) . '" ' . $common
                . ($type === 'password' ? '' : ' value="' . self::e($value) . '"') . '>';
            if ($type === 'password' && isset($f['toggle'])) {
                // Show / hide: the script reveals the button.
                $control = '<div class="es-password">' . $control
                    . '<button type="button" class="es-button es-button--ghost es-password__toggle" data-toggle-password="' . self::e($id) . '" aria-pressed="false" hidden>'
                    . self::icon('eye') . '<span>' . self::e($f['toggle']) . '</span></button></div>';
            }
        }

        return '<div class="es-field' . ($error !== null ? ' es-field--invalid' : '') . '" data-field="' . self::e($name) . '">'
            . '<label class="es-field__label" for="' . self::e($id) . '">' . self::e($f['label']) . '</label>'
            . $hint . $control . $errorHtml . '</div>';
    }

    /**
     * Radio buttons drawn as cards, each with what it allows.
     *
     * @param array<string, array{title: string, text: string, badge?: string, tone?: string, icon?: string}> $options
     */
    public static function choices(string $name, string $legend, array $options, string $selected, ?string $hint = null): string
    {
        $html = '<fieldset class="es-choices" data-field="' . self::e($name) . '"><legend class="es-field__label">' . self::e($legend) . '</legend>';
        if ($hint !== null) {
            $html .= '<p class="es-field__hint">' . self::e($hint) . '</p>';
        }
        foreach ($options as $value => $o) {
            $id = $name . '-' . $value;
            $tone = $o['tone'] ?? '';
            $html .= '<div class="es-choice' . ($tone !== '' ? ' es-choice--' . self::e($tone) : '') . '">'
                . '<input class="es-choice__input" type="radio" id="' . self::e($id) . '" name="' . self::e($name) . '" value="' . self::e($value) . '"' . ($value === $selected ? ' checked' : '') . ' aria-describedby="' . self::e($id) . '-text">'
                . '<label class="es-choice__label' . (isset($o['icon']) ? ' es-choice__label--icon' : '') . '" for="' . self::e($id) . '">'
                . (isset($o['icon']) ? '<span class="es-choice__icon" aria-hidden="true">' . self::icon($o['icon']) . '</span>' : '')
                . '<span class="es-choice__head"><span class="es-choice__title">' . self::e($o['title']) . '</span>'
                . (isset($o['badge']) ? ' <span class="es-badge' . ($tone !== '' ? ' es-badge--' . self::e($tone) : '') . '">' . self::e($o['badge']) . '</span>' : '') . '</span>'
                . '<span class="es-choice__text" id="' . self::e($id) . '-text">' . self::e($o['text']) . '</span></label></div>';
        }

        return $html . '</fieldset>';
    }

    /**
     * Levels that add up (each one allows everything the previous one does, and more):
     * one track with a stop per level, the chosen level's description, and the list of
     * permissions, ticked up to the chosen level. Plain radio buttons underneath, so it
     * works without the script; the page's style shows the state.
     *
     * @param array<string, array{title: string, text: string, badge?: string, tone?: string, permission: string}> $levels in rising order
     */
    public static function levels(string $name, string $legend, array $levels, string $selected, ?string $hint = null): string
    {
        $track = $details = $perms = '';
        $i = 0;
        foreach ($levels as $value => $l) {
            $i++;
            $id = $name . '-' . $value;
            $track .= '<input class="es-levels__input" type="radio" id="' . self::e($id) . '" name="' . self::e($name) . '" value="' . self::e($value) . '"'
                . ($value === $selected ? ' checked' : '') . ' aria-describedby="' . self::e($id) . '-text ' . self::e($name) . '-perms">'
                . '<label class="es-levels__stop" for="' . self::e($id) . '" data-level="' . $i . '"><span class="es-levels__dot" aria-hidden="true"></span>'
                . '<span class="es-levels__name">' . self::e($l['title']) . '</span>'
                . (isset($l['badge']) ? '<span class="es-levels__badge">' . self::e($l['badge']) . '</span>' : '') . '</label>';
            $details .= '<p class="es-levels__desc" id="' . self::e($id) . '-text" data-level="' . $i . '">'
                . self::e($l['text']) . '</p>';
            // Each permission is also a way to choose: clicking it picks the lowest level that allows it.
            $perms .= '<li class="es-perm" data-level="' . $i . '"><label class="es-perm__label" for="' . self::e($id) . '">'
                . self::icon('check') . self::icon('cross') . '<span>' . self::e($l['permission']) . '</span></label></li>';
        }

        return '<fieldset class="es-levels" data-field="' . self::e($name) . '"><legend class="es-field__label">' . self::e($legend) . '</legend>'
            . ($hint !== null ? '<p class="es-field__hint">' . self::e($hint) . '</p>' : '')
            . '<div class="es-levels__track">' . $track . '</div>'
            . '<div class="es-levels__panel"><div class="es-levels__details">' . $details . '</div>'
            . '<ul class="es-perms" id="' . self::e($name) . '-perms">' . $perms . '</ul></div></fieldset>';
    }

    /** A message with an icon, so its meaning never rests on colour alone. */
    public static function alert(string $tone, string $html, ?string $title = null, bool $live = false): string
    {
        $icon = match ($tone) {
            'error' => 'error',
            'warning' => 'warning',
            'success' => 'check',
            default => 'info',
        };

        return '<div class="es-alert es-alert--' . self::e($tone) . '"' . ($live ? ' role="alert"' : '') . '>' . self::icon($icon)
            . '<div class="es-alert__body">' . ($title !== null ? '<p class="es-alert__title">' . self::e($title) . '</p>' : '') . $html . '</div></div>';
    }

    /** A value to copy (address, command), with a copy button the script reveals. */
    public static function copyable(string $value, string $copyLabel, string $copiedLabel): string
    {
        return '<div class="es-copy"><code class="es-copy__value">' . self::e($value) . '</code>'
            . '<button type="button" class="es-button es-button--secondary es-copy__button" data-copy="' . self::e($value) . '" data-copied="' . self::e($copiedLabel) . '" hidden>'
            . self::icon('copy') . '<span>' . self::e($copyLabel) . '</span></button></div>';
    }

    /** Small line icons, hidden from screen readers (the text next to them says it all). */
    public static function icon(string $name): string
    {
        $paths = [
            'check' => '<path d="M20 6 9 17l-5-5"/>',
            'cross' => '<path d="M18 6 6 18M6 6l12 12"/>',
            'error' => '<circle cx="12" cy="12" r="9"/><path d="M12 7.5v5.5M12 16.5h.01"/>',
            'warning' => '<path d="M12 3 2 20h20L12 3z"/><path d="M12 10v4M12 17h.01"/>',
            'info' => '<circle cx="12" cy="12" r="9"/><path d="M12 11v5M12 7.5h.01"/>',
            'copy' => '<rect x="9" y="9" width="11" height="11" rx="2"/><path d="M5 15V5a2 2 0 0 1 2-2h8"/>',
            'eye' => '<path d="M2 12s3.5-7 10-7 10 7 10 7-3.5 7-10 7S2 12 2 12z"/><circle cx="12" cy="12" r="3"/>',
            'arrow' => '<path d="M5 12h14M13 6l6 6-6 6"/>',
            'back' => '<path d="M19 12H5M11 6l-6 6 6 6"/>',
            'server' => '<rect x="3.5" y="4" width="17" height="6.5" rx="2"/><rect x="3.5" y="13.5" width="17" height="6.5" rx="2"/><path d="M7.5 7.25h.01M7.5 16.75h.01M11 7.25h5M11 16.75h5"/>',
            'send' => '<rect x="8" y="6" width="13.5" height="11" rx="2"/><path d="m8.6 7.2 6.15 4.8 6.15-4.8M2.5 9h3M1.5 12h4M2.5 15h3"/>',
            'folder' => '<path d="M3.5 7.5a2 2 0 0 1 2-2h4l2 2.5h7a2 2 0 0 1 2 2V17a2 2 0 0 1-2 2h-13a2 2 0 0 1-2-2z"/>',
            'terminal' => '<rect x="3" y="4.5" width="18" height="15" rx="2.5"/><path d="m7 10 3 2.5L7 15M12.5 15H17"/>',
            'trash' => '<path d="M4 7h16M10 11v6M14 11v6M6 7l1 12a2 2 0 0 0 2 2h6a2 2 0 0 0 2-2l1-12M9 7V4.5h6V7"/>',
            'bell' => '<path d="M6 16V11a6 6 0 0 1 12 0v5l1.5 2h-15z"/><path d="M10 20.5a2 2 0 0 0 4 0"/>',
            'link' => '<path d="M10 14a4.5 4.5 0 0 0 6.4 0l3-3a4.5 4.5 0 0 0-6.4-6.4l-1 1"/><path d="M14 10a4.5 4.5 0 0 0-6.4 0l-3 3a4.5 4.5 0 0 0 6.4 6.4l1-1"/>',
            'mail' => '<rect x="3" y="5" width="18" height="14" rx="2.5"/><path d="m3.8 6.6 8.2 6.2 8.2-6.2"/>',
            'shield' => '<path d="M12 3 4.5 6v5.5c0 4.6 3.2 8.2 7.5 9.5 4.3-1.3 7.5-4.9 7.5-9.5V6z"/><path d="m9 12 2.2 2.2L15.5 10"/>',
            'lock' => '<rect x="4.5" y="10.5" width="15" height="10" rx="2.5"/><path d="M8 10.5V7.5a4 4 0 0 1 8 0v3M12 14.5v2"/>',
            'pen' => '<path d="M4 20h4L19 9a2.8 2.8 0 0 0-4-4L4 16z"/><path d="m13.5 6.5 4 4"/>',
            'home' => '<path d="M3 10 12 3l9 7v11h-7v-7h-4v7H3z"/>',
            'list' => '<path d="M9 6h11M9 12h11M9 18h11"/><path d="m3.5 6 1 1 2-2M3.5 12l1 1 2-2M3.5 18l1 1 2-2"/>',
            'clock' => '<circle cx="12" cy="12" r="9"/><path class="es-icon__hand" d="M12 7v5l3 2"/>',
            'key' => '<circle cx="8" cy="15" r="4"/><path d="m10.8 12.2 8.7-8.7M16 7l2.5 2.5M18.5 4.5 21 7"/>',
            'chevron' => '<path d="m6 9 6 6 6-6"/>',
            'file' => '<path d="M14 3H7a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h10a2 2 0 0 0 2-2V8z"/><path d="M14 3v5h5"/>',
        ];

        return '<svg class="es-icon es-icon--' . $name . '" viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false">'
            . ($paths[$name] ?? '') . '</svg>';
    }

    /** All time zones, for a select. @return array<string, string> */
    public static function timezones(): array
    {
        $zones = \DateTimeZone::listIdentifiers();

        return array_combine($zones, array_map(static fn (string $z): string => str_replace('_', ' ', $z), $zones));
    }

    private static function resource(string $file): string
    {
        $path = dirname(__DIR__, 2) . '/resources/ui/' . $file;
        $content = is_file($path) ? (string) file_get_contents($path) : '';

        // Never let the inlined file close its own tag.
        return str_ireplace(['</style', '</script'], ['<\/style', '<\/script'], $content);
    }
}
