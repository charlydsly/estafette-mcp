<?php

declare(strict_types=1);

namespace Estafette;

/**
 * Append-only journal of every action that changes the mailbox: what, when,
 * where and on which message UIDs. Never the content of a message.
 * One JSON object per line, in storage/audit.log by default.
 */
final class AuditLog
{
    public function __construct(private readonly ?string $path)
    {
    }

    /** @param array<string, mixed> $details */
    public function record(string $action, array $details): void
    {
        if ($this->path === null) {
            return;
        }
        $dir = dirname($this->path);
        if (!is_dir($dir)) {
            @mkdir($dir, 0700, true);
        }
        $line = json_encode(
            ['time' => (new \DateTimeImmutable())->format(\DateTimeInterface::ATOM), 'action' => $action] + $details,
            JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE,
        );
        @file_put_contents($this->path, $line . "\n", FILE_APPEND | LOCK_EX);
    }
}
