<?php

declare(strict_types=1);

namespace Estafette\Ui;

use Estafette\Http\Response;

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
            . '<meta name="robots" content="noindex"><meta name="color-scheme" content="light dark">'
            . '<title>' . self::e($title) . ' · Estafette</title>'
            . '<style>' . $css . '</style>'
            . '<script nonce="' . $nonce . '">document.documentElement.classList.replace("es-nojs","es-js")</script>'
            . '</head><body class="es-page es-page--' . self::e($kind) . '">'
            . '<a class="es-skip" href="#main">' . self::e($lang->t('ui.skip')) . '</a>'
            . '<header class="es-header"><span class="es-brand">Estafette</span>' . $menu . '</header>'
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
     * @param array<string, array{title: string, text: string, badge?: string, tone?: string}> $options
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
                . '<label class="es-choice__label" for="' . self::e($id) . '"><span class="es-choice__title">' . self::e($o['title']) . '</span>'
                . (isset($o['badge']) ? ' <span class="es-badge' . ($tone !== '' ? ' es-badge--' . self::e($tone) : '') . '">' . self::e($o['badge']) . '</span>' : '')
                . '<span class="es-choice__text" id="' . self::e($id) . '-text">' . self::e($o['text']) . '</span></label></div>';
        }

        return $html . '</fieldset>';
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
