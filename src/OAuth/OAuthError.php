<?php

declare(strict_types=1);

namespace Estafette\OAuth;

/** An OAuth error with its standard code (invalid_request, invalid_grant…). */
final class OAuthError extends \RuntimeException
{
    public function __construct(public readonly string $error, string $description, public readonly int $status = 400)
    {
        parent::__construct($description);
    }
}
