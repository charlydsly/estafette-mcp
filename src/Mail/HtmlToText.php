<?php

declare(strict_types=1);

namespace Estafette\Mail;

/**
 * Readable plain text from email HTML, without any extension beyond PCRE.
 * Good enough for an agent to read a message; not a full renderer.
 */
final class HtmlToText
{
    public static function convert(string $html): string
    {
        $text = preg_replace('#<(head|style|script|title)\b[^>]*>.*?</\1\s*>#is', '', $html) ?? $html;
        $text = preg_replace('#<!--.*?-->#s', '', $text) ?? $text;

        // Links: keep the address when it differs from the visible text.
        $text = preg_replace_callback(
            '#<a\b[^>]*\bhref\s*=\s*(["\'])(.*?)\1[^>]*>(.*?)</a\s*>#is',
            static function (array $m): string {
                $href = html_entity_decode(trim($m[2]), ENT_QUOTES | ENT_HTML5, 'UTF-8');
                $label = trim(strip_tags($m[3]));
                if ($href === '' || str_starts_with(strtolower($href), 'javascript:')) {
                    return $label;
                }
                $plainHref = preg_replace('#^(mailto|tel):#i', '', $href) ?? $href;
                $plainHref = preg_replace('#\?.*$#', '', $plainHref) ?? $plainHref;
                if (!preg_match('#^(mailto|tel):#i', $href)) {
                    $plainHref = $href;
                }
                $bare = static fn (string $v): string => strtolower(rtrim(preg_replace('#^(https?://(www\.)?|tel:|mailto:)#i', '', str_replace(' ', '', $v)) ?? $v, '/'));
                if ($label === '') {
                    // Icon links (common in signatures): use the image's alt text, one per line.
                    $alt = preg_match('#<img\b[^>]*\balt\s*=\s*(["\'])(.*?)\1#is', $m[3], $a) ? trim($a[2]) : '';

                    return "\x01" . ($alt !== '' ? $alt . ': ' : '') . $plainHref . "\x01";
                }

                $decoded = html_entity_decode($label, ENT_QUOTES | ENT_HTML5, 'UTF-8');
                if (preg_match('#^tel:#i', $href)) {
                    // 06 12 34 56 78 and +33612345678 are the same number.
                    $digits = static fn (string $v): string => substr(preg_replace('/\D/', '', $v) ?? '', -9);

                    return $digits($decoded) === $digits($href) ? $label : $label . ' (' . $plainHref . ')';
                }

                return $decoded === $plainHref || $bare($decoded) === $bare($href) || ltrim($bare($decoded), '+0') === ltrim($bare($href), '+0')
                    ? $label
                    : $label . ' (' . $plainHref . ')';
            },
            $text,
        ) ?? $text;

        $text = preg_replace('/\x01+/', "\n", $text) ?? $text;
        $text = preg_replace('#<br\s*/?>#i', "\n", $text) ?? $text;
        $text = preg_replace('#<li\b[^>]*>#i', "\n- ", $text) ?? $text;
        $text = preg_replace('#</?(p|div|tr|table|ul|ol|h[1-6]|blockquote|section|article|header|footer|hr)\b[^>]*>#i', "\n", $text) ?? $text;
        $text = preg_replace('#</t[dh]\s*>#i', ' ', $text) ?? $text;
        $text = strip_tags($text);
        $text = html_entity_decode($text, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $text = str_replace("\u{00A0}", ' ', $text);
        $text = preg_replace('/^[ \t]+/m', '', $text) ?? $text;

        return Text::tidy($text);
    }
}
