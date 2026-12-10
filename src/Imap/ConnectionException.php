<?php

declare(strict_types=1);

namespace Estafette\Imap;

/**
 * The network connection failed or was lost. The operation can be retried
 * on a fresh connection.
 */
final class ConnectionException extends ImapException
{
}
