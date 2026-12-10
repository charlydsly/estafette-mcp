<?php

declare(strict_types=1);

namespace Estafette\Imap;

/**
 * Any IMAP failure: connection, TLS, authentication or a NO/BAD answer.
 *
 * Messages never contain credentials. They are safe to show to the user.
 */
class ImapException extends \RuntimeException
{
}
