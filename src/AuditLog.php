<?php

declare(strict_types=1);

namespace Estafette;

/**
 * Rotating journal of every action that changes the mailbox: what, when,
 * mode and counts. No addresses, subjects, folder names or message IDs.
 * One JSON object per line, in storage/audit.log by default.
 */
final class AuditLog
{
    public function __construct(private readonly ?string $path, private readonly ?string $timezone = null, private readonly int $maxBytes = 1048576)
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
        if (isset($details['uids'])) {
            $details['messages'] = count($details['uids']);
        }
        $details = array_intersect_key($details, array_flip(['mark', 'mode', 'messages', 'recipients', 'attachments']));
        $line = json_encode(
            ['time' => $this->now(), 'action' => $action] + $details,
            JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE,
        );
        // A separate lock survives renames by concurrent PHP workers.
        $lock = @fopen($this->path . '.lock', 'c');
        if (!$lock || !flock($lock, LOCK_EX)) {
            error_log('Estafette: could not lock the audit log.');

            return;
        }
        try {
            clearstatcache(true, $this->path);
            if (is_file($this->path) && filesize($this->path) + strlen($line) + 1 > $this->maxBytes) {
                for ($i = 3; $i > 0; --$i) {
                    $from = $this->path . ($i === 1 ? '' : '.' . ($i - 1));
                    if (is_file($from) && !@rename($from, $this->path . '.' . $i)) {
                        error_log('Estafette: could not rotate the audit log.');
                        break;
                    }
                }
            }
            $old = umask(0077);
            try {
                if (@file_put_contents($this->path, $line . "\n", FILE_APPEND | LOCK_EX) !== strlen($line) + 1) {
                    error_log('Estafette: could not write the audit log.');
                }
            } finally {
                umask($old);
            }
            @chmod($this->path, 0600);
        } finally {
            fclose($lock);
        }
    }

    private function now(): string
    {
        $now = new \DateTimeImmutable();
        try {
            $now = $now->setTimezone(new \DateTimeZone($this->timezone ?? date_default_timezone_get()));
        } catch (\Exception) {
        }

        return $now->format(\DateTimeInterface::ATOM);
    }
}
