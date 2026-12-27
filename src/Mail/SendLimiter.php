<?php

declare(strict_types=1);

namespace Estafette\Mail;

/**
 * Reserve before network I/O. A crash or missing acknowledgement leaves
 * the reservation in place for one hour and any retry key for 24 hours.
 */
final class SendLimiter
{
    public function __construct(
        private readonly string $path,
        private readonly int $perHour,
        private readonly ?string $principal = null,
    ) {
    }

    /** A used confirmation may recover a receipt, but must never reserve a new send. */
    public function sentReceipt(Outgoing $message, string $key): ?array
    {
        if (!is_file($this->path)) {
            return null;
        }
        $stmt = $this->open()->prepare('SELECT receipt FROM operations WHERE id = ? AND fingerprint = ? AND sending = 1 AND created > ?');
        $stmt->execute([hash('sha256', serialize([$this->principal, $key])), hash('sha256', serialize([true, $message])), time() - 86400]);
        $receipt = $stmt->fetchColumn();

        return is_string($receipt) ? json_decode($receipt, true, flags: JSON_THROW_ON_ERROR) + ['replayed' => true] : null;
    }

    /** @param \Closure(): array $deliver */
    public function run(bool $send, Outgoing $message, ?string $key, \Closure $deliver): array
    {
        if (!$send && $key === null) {
            return $deliver();
        }
        $dir = dirname($this->path);
        if (!is_dir($dir) && !@mkdir($dir, 0700, true) && !is_dir($dir)) {
            throw new SendException('Cannot create storage. Nothing was sent.');
        }
        if (!extension_loaded('pdo_sqlite')) {
            if ($key !== null || is_file($this->path)) {
                throw new SendException('Enable pdo_sqlite to use retry keys or an existing SQLite quota. Nothing was sent.');
            }
            $this->reserveLocal();

            return $deliver();
        }
        $id = $key === null ? random_bytes(32) : serialize([$this->principal, $key]);
        $id = hash('sha256', $id);
        $fingerprint = $key === null ? '' : hash('sha256', serialize([$send, $message]));
        try {
            $db = $this->open();
            $db->exec('BEGIN IMMEDIATE');
            try {
                $saved = $this->reserve($db, $id, $fingerprint, $send);
                $db->exec('COMMIT');
            } catch (\Throwable $e) {
                $db->exec('ROLLBACK');
                throw $e;
            }
        } catch (\PDOException $e) {
            throw new SendException('Cannot reserve the operation. Check storage. Nothing was sent.', 0, $e);
        }
        if ($saved !== null) {
            return $saved + ['replayed' => true];
        }

        try {
            $result = $deliver();
        } catch (SendException $e) {
            // Release only on a definite refusal. Timeouts may follow delivery.
            if ($e->getPrevious() !== null && SendException::refused($e->getPrevious())) {
                $db->prepare('DELETE FROM operations WHERE id = ?')->execute([$id]);
            }
            throw $e;
        }

        if ($key !== null) {
            // Persist only the receipt. The caller supplies the original message.
            $receipt = array_intersect_key($result, array_flip(['mode', 'message_id', 'uid', 'folder', 'sent_copy']));
            try {
                $db->prepare('UPDATE operations SET receipt = ? WHERE id = ?')
                    ->execute([json_encode($receipt, JSON_THROW_ON_ERROR | JSON_INVALID_UTF8_SUBSTITUTE), $id]);
            } catch (\PDOException $e) {
                // A failed receipt update must never turn successful SMTP into a retry.
                $result['warning'] = 'Operation succeeded but receipt storage failed. Do not retry.';
            }
        }

        return $result;
    }

    /** @return list<int> */
    private function recentLocalSends(int $now): array
    {
        $legacy = dirname($this->path) . '/sends.json';
        if (!is_file($legacy) || filemtime($legacy) <= $now - 3600) {
            return [];
        }
        $timestamps = json_decode((string) @file_get_contents($legacy), true);
        if (!is_array($timestamps) || !array_is_list($timestamps) || count(array_filter($timestamps, 'is_int')) !== count($timestamps)) {
            throw new SendException('Cannot read the previous hourly quota. Check sends.json before sending.');
        }

        return array_values(array_filter($timestamps, static fn (int $at): bool => $at > $now - 3600));
    }

    /** Standalone stdio installations can run without SQLite. Reserve conservatively. */
    private function reserveLocal(): void
    {
        if ($this->perHour <= 0) {
            return;
        }
        $path = dirname($this->path) . '/sends.json';
        $lock = @fopen($path . '.lock', 'c');
        if (!$lock || !flock($lock, LOCK_EX)) {
            throw new SendException('Cannot lock the hourly quota. Nothing was sent.');
        }
        try {
            clearstatcache(true, $path);
            $now = time();
            $recent = $this->recentLocalSends($now);
            $this->checkCount(count($recent));
            $recent[] = $now;
            $json = json_encode($recent, JSON_THROW_ON_ERROR);
            if (@file_put_contents($path . '.tmp', $json) !== strlen($json) || !@rename($path . '.tmp', $path)) {
                throw new SendException('Cannot save the hourly quota. Nothing was sent.');
            }
        } finally {
            fclose($lock);
        }
    }

    private function checkCount(int $count): void
    {
        if ($count >= $this->perHour) {
            throw new SendException(sprintf('Sending limit reached (%d per hour). Save a draft instead, or try again later.', $this->perHour));
        }
    }

    private function open(): \PDO
    {
        $db = new \PDO('sqlite:' . $this->path, null, null, [\PDO::ATTR_ERRMODE => \PDO::ERRMODE_EXCEPTION]);
        @chmod($this->path, 0600);
        $db->exec('PRAGMA busy_timeout = 10000');
        $db->exec('CREATE TABLE IF NOT EXISTS operations (
            id TEXT PRIMARY KEY, created INTEGER NOT NULL, sending INTEGER NOT NULL,
            fingerprint TEXT NOT NULL, receipt TEXT
        )');

        $db->exec('CREATE INDEX IF NOT EXISTS operations_created ON operations (created)');
        $db->exec('CREATE INDEX IF NOT EXISTS operations_quota ON operations (sending, created)');

        return $db;
    }

    private function reserve(\PDO $db, string $id, string $fingerprint, bool $send): ?array
    {
        $now = time();
        if ((int) $db->query('PRAGMA user_version')->fetchColumn() === 0) {
            $insert = $db->prepare("INSERT INTO operations VALUES (?, ?, 1, '', NULL)");
            foreach ($this->recentLocalSends($now) as $i => $time) {
                $insert->execute(['legacy-' . $i, $time]);
            }
            $db->exec('PRAGMA user_version = 1');
        }

        $db->prepare("DELETE FROM operations WHERE created <= ? AND (created <= ? OR fingerprint = '')")
            ->execute([$now - 3600, $now - 86400]);
        $find = $db->prepare('SELECT fingerprint, receipt FROM operations WHERE id = ?');
        $find->execute([$id]);
        if ($row = $find->fetch(\PDO::FETCH_ASSOC)) {
            if (!hash_equals($row['fingerprint'], $fingerprint)) {
                throw new SendException('This idempotency key belongs to a different operation. Nothing was changed.');
            }
            if ($row['receipt'] === null) {
                throw new SendException('Operation pending or outcome unknown. Check the mailbox before trying again.');
            }

            return json_decode($row['receipt'], true, flags: JSON_THROW_ON_ERROR);
        }

        if ($send && $this->perHour > 0) {
            $count = $db->prepare('SELECT COUNT(*) FROM operations WHERE sending = 1 AND created > ?');
            $count->execute([$now - 3600]);
            $this->checkCount((int) $count->fetchColumn());
        }
        $db->prepare('INSERT INTO operations (id, created, sending, fingerprint) VALUES (?, ?, ?, ?)')
            ->execute([$id, $now, (int) $send, $fingerprint]);

        return null;
    }
}
