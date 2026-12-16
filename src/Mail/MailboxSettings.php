<?php

declare(strict_types=1);

namespace Estafette\Mail;

/**
 * Limits that protect memory, the IMAP server and the agent's context.
 */
final class MailboxSettings
{
    public function __construct(
        /** Bytes fetched at most for one message (attachments beyond are not read). */
        public readonly int $maxFetchBytes = 400_000,
        /** Characters of body text returned by default. */
        public readonly int $defaultBodyChars = 20_000,
        /** Messages returned at most by one list or search call. */
        public readonly int $maxListLimit = 100,
        /** Time zone of the dates returned to the agent (e.g. "Europe/Paris"); null keeps PHP's default. */
        public readonly ?string $timezone = null,
        public readonly bool $allowTrash = true,
    ) {
    }
}
