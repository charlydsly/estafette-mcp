<?php

declare(strict_types=1);

namespace Estafette\Update;

/** An update that could not be checked or installed. The reason is a short key the pages translate. */
final class UpdateException extends \RuntimeException
{
    public function __construct(public readonly string $reason, string $message = '')
    {
        parent::__construct($message !== '' ? $message : $reason);
    }
}
