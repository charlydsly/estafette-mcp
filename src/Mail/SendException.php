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
    /** A 4xx or 5xx SMTP reply explicitly rejects the submission. */
    public static function refused(\Throwable $error): bool
    {
        return $error instanceof \Symfony\Component\Mailer\Exception\UnexpectedResponseException
            && $error->getCode() >= 400 && $error->getCode() < 600;
    }
}
