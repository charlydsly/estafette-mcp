<?php

declare(strict_types=1);

namespace Estafette\Imap;

/**
 * The network connection failed or was lost. Only safe reads may be replayed.
 */
final class ConnectionException extends ImapException
{
}
