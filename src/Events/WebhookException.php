<?php

declare(strict_types=1);

namespace Estafette\Events;

/**
 * The callback endpoint could not be reached. $reason is one of the values
 * the Events extension defines: connection_refused, timeout, tls_error,
 * challenge_failed (plus invalid_url for addresses Estafette refuses).
 */
final class WebhookException extends \RuntimeException
{
    public function __construct(public readonly string $reason, string $message)
    {
        parent::__construct($message);
    }
}
