<?php

declare(strict_types=1);

namespace Estafette\Imap;

/**
 * Folder names travel in "modified UTF-7" (RFC 3501 §5.1.3), e.g. "Envoy&AOk-s".
 * Tools speak UTF-8 ("Envoyés"); this class converts both ways.
 */
final class MailboxName
{
    public static function decode(string $wire): string
    {
        if (!str_contains($wire, '&')) {
            return $wire;
        }
        $decoded = @mb_convert_encoding($wire, 'UTF-8', 'UTF7-IMAP');

        return is_string($decoded) && $decoded !== '' ? $decoded : $wire;
    }

    public static function encode(string $utf8): string
    {
        if (preg_match('/^[\x20-\x25\x27-\x7e]*$/', $utf8) === 1) {
            return $utf8;
        }
        $encoded = @mb_convert_encoding($utf8, 'UTF7-IMAP', 'UTF-8');

        return is_string($encoded) ? $encoded : $utf8;
    }
}
