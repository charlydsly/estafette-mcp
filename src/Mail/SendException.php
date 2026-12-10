<?php

declare(strict_types=1);

namespace Estafette\Mail;

use Estafette\Imap\ImapException;

/**
 * Sending failed. Extends ImapException so tools report it to the agent the
 * same way (message safe to show, no credentials).
 */
final class SendException extends ImapException
{
}
