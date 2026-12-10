<?php

declare(strict_types=1);

namespace Estafette\Imap;

/**
 * A command argument sent as an IMAP literal ({n}CRLF + bytes), for values
 * that cannot be quoted (non-ASCII text, CR/LF, very long strings).
 */
final class Literal
{
    public function __construct(public readonly string $value)
    {
    }
}
