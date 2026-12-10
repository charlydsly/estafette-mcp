<?php

declare(strict_types=1);

namespace Estafette\Mail;

final class Text
{
    /** Normalizes line endings and blank lines, trims trailing spaces. */
    public static function tidy(string $text): string
    {
        $text = str_replace(["\r\n", "\r"], "\n", $text);
        $text = preg_replace('/[ \t]+\n/', "\n", $text) ?? $text;
        $text = preg_replace('/[ \t]{2,}/', ' ', $text) ?? $text;
        $text = preg_replace("/\n{3,}/", "\n\n", $text) ?? $text;

        return trim($text);
    }

    /**
     * Cuts text to $max characters on a line or word boundary when possible.
     *
     * @return array{0: string, 1: bool} [text, truncated]
     */
    public static function limit(string $text, int $max): array
    {
        if ($max <= 0 || mb_strlen($text) <= $max) {
            return [$text, false];
        }
        $cut = mb_substr($text, 0, $max);
        $boundary = max((int) mb_strrpos($cut, "\n"), (int) mb_strrpos($cut, ' '));
        if ($boundary > $max * 0.8) {
            $cut = mb_substr($cut, 0, $boundary);
        }

        return [rtrim($cut), true];
    }

    /** Valid UTF-8 only, so json_encode never fails. */
    public static function utf8(string $text): string
    {
        if (mb_check_encoding($text, 'UTF-8')) {
            return $text;
        }

        return mb_convert_encoding($text, 'UTF-8', 'UTF-8');
    }
}
