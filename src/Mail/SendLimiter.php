<?php

declare(strict_types=1);

namespace Estafette\Mail;

/**
 * Caps the number of emails sent per hour, so a misled agent cannot flood
 * anyone. Timestamps are kept in a small JSON file.
 */
final class SendLimiter
{
    public function __construct(private readonly ?string $path, private readonly int $perHour)
    {
    }

    /** @throws SendException when the cap is reached */
    public function check(int $count = 1): void
    {
        if ($this->perHour <= 0) {
            return;
        }
        $recent = $this->recent();
        if (count($recent) + $count > $this->perHour) {
            throw new SendException(sprintf('Sending limit reached (%d emails per hour). Save a draft instead, or try again later.', $this->perHour));
        }
    }

    public function record(int $count = 1): void
    {
        if ($this->path === null) {
            return;
        }
        $recent = $this->recent();
        for ($i = 0; $i < $count; $i++) {
            $recent[] = time();
        }
        $dir = dirname($this->path);
        if (!is_dir($dir)) {
            @mkdir($dir, 0700, true);
        }
        @file_put_contents($this->path, json_encode($recent), LOCK_EX);
    }

    /** @return list<int> */
    private function recent(): array
    {
        if ($this->path === null || !is_file($this->path)) {
            return [];
        }
        $data = json_decode((string) file_get_contents($this->path), true);
        $limit = time() - 3600;

        return is_array($data) ? array_values(array_filter($data, static fn ($t): bool => is_int($t) && $t > $limit)) : [];
    }
}
