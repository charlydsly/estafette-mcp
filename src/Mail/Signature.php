<?php

declare(strict_types=1);

namespace Estafette\Mail;

/**
 * The user's signature: an HTML file (and optionally a text version) chosen
 * at installation. The agent can neither change it nor forget it.
 */
final class Signature
{
    public function __construct(
        public readonly ?string $html,
        public readonly ?string $text,
    ) {
    }

    public static function none(): self
    {
        return new self(null, null);
    }

    /**
     * Loads signature.html (and signature.txt if present) from a folder.
     * Without a text file, the text version is derived from the HTML.
     */
    public static function fromFiles(?string $htmlPath, ?string $textPath = null): self
    {
        $html = $htmlPath !== null && is_file($htmlPath) ? (string) file_get_contents($htmlPath) : null;
        $html = $html !== null && trim($html) !== '' ? self::fragment($html) : null;
        $text = $textPath !== null && is_file($textPath) ? trim((string) file_get_contents($textPath)) : null;
        if (($text === null || $text === '') && $html !== null) {
            $text = HtmlToText::convert($html);
        }

        return new self($html, $text !== '' ? $text : null);
    }

    public function isEmpty(): bool
    {
        return $this->html === null && $this->text === null;
    }

    /** Keeps only what is inside <body> when a full document was pasted. */
    private static function fragment(string $html): string
    {
        if (preg_match('#<body\b[^>]*>(.*)</body>#is', $html, $m)) {
            $html = $m[1];
        }
        $html = preg_replace('#<(script|iframe|object|embed|form)\b[^>]*>.*?</\1\s*>#is', '', $html) ?? $html;
        // Comments are notes for the author, never for recipients (they show in the source).
        $html = preg_replace('#<!--.*?-->#s', '', $html) ?? $html;

        return trim($html);
    }
}
