<?php

declare(strict_types=1);

namespace Estafette\Events;

use Estafette\Mcp\JsonRpcError;
use Estafette\OAuth\Store;

/**
 * Events, watcher state, webhook subscriptions and deliveries, in the same
 * SQLite file as the OAuth data. Events are kept for 7 days, which is how
 * far back a client can replay.
 */
final class EventStore
{
    public const RETENTION_SECONDS = 7 * 86_400;

    private \PDO $pdo;

    public function __construct(string $path)
    {
        if (!extension_loaded('pdo_sqlite')) {
            throw new \RuntimeException('The pdo_sqlite PHP extension is required for events.');
        }
        $dir = dirname($path);
        if (!is_dir($dir)) {
            mkdir($dir, 0700, true);
        }
        $new = !is_file($path);
        $this->pdo = new \PDO('sqlite:' . $path, null, null, [\PDO::ATTR_ERRMODE => \PDO::ERRMODE_EXCEPTION]);
        if ($new) {
            @chmod($path, 0600);
        }
        $this->pdo->exec('PRAGMA busy_timeout = 10000');
        $this->migrate();
    }

    private function migrate(): void
    {
        $this->pdo->exec(<<<'SQL'
            CREATE TABLE IF NOT EXISTS mail_events (
                seq INTEGER PRIMARY KEY AUTOINCREMENT,
                event_id TEXT NOT NULL UNIQUE,
                name TEXT NOT NULL,
                watch TEXT NOT NULL,
                occurred_at INTEGER NOT NULL,
                data TEXT NOT NULL
            );
            CREATE TABLE IF NOT EXISTS watch_resets (
                watch TEXT PRIMARY KEY,
                reset_at INTEGER NOT NULL
            );
            CREATE TABLE IF NOT EXISTS watch_state (
                watch TEXT PRIMARY KEY,
                uidvalidity INTEGER,
                last_uid INTEGER,
                updated_at INTEGER NOT NULL
            );
            CREATE TABLE IF NOT EXISTS event_subscriptions (
                id TEXT PRIMARY KEY,
                principal TEXT NOT NULL,
                url TEXT NOT NULL,
                name TEXT NOT NULL,
                arguments TEXT NOT NULL,
                watch TEXT NOT NULL,
                secret TEXT NOT NULL,
                expires_at INTEGER NOT NULL,
                created_at INTEGER NOT NULL
            );
            CREATE TABLE IF NOT EXISTS event_deliveries (
                subscription_id TEXT NOT NULL,
                seq INTEGER NOT NULL,
                status TEXT NOT NULL,
                attempts INTEGER NOT NULL DEFAULT 0,
                next_attempt_at INTEGER NOT NULL,
                last_error TEXT,
                PRIMARY KEY (subscription_id, seq)
            );
            CREATE INDEX IF NOT EXISTS pending_deliveries ON event_deliveries (next_attempt_at, seq) WHERE status = 'pending';
            CREATE INDEX IF NOT EXISTS events_by_folder ON mail_events (watch, name, seq);
            CREATE TABLE IF NOT EXISTS verified_endpoints (
                principal TEXT NOT NULL,
                url TEXT NOT NULL,
                verified_at INTEGER NOT NULL,
                PRIMARY KEY (principal, url)
            );
            CREATE TABLE IF NOT EXISTS routine_state (
                id INTEGER PRIMARY KEY CHECK (id = 1),
                last_seq INTEGER NOT NULL,
                next_attempt_at INTEGER NOT NULL DEFAULT 0,
                attempts INTEGER NOT NULL DEFAULT 0,
                last_fired_at INTEGER,
                last_status TEXT,
                last_error TEXT
            );
            CREATE TABLE IF NOT EXISTS watcher_runs (
                id INTEGER PRIMARY KEY CHECK (id = 1),
                started_at INTEGER,
                seen_at INTEGER,
                mode TEXT,
                last_error TEXT
            );
            SQL);
    }

    /**
     * Reserve the SQLite writer before reading state. Never perform network
     * I/O in this callback.
     *
     * @template T
     * @param \Closure(): T $operation
     * @return T
     */
    public function write(\Closure $operation): mixed
    {
        $this->pdo->exec('BEGIN IMMEDIATE');
        try {
            $result = $operation();
            $this->pdo->exec('COMMIT');

            return $result;
        } catch (\Throwable $e) {
            $this->pdo->exec('ROLLBACK');
            throw $e;
        }
    }

    /** Replay the full retained backlog without loading its messages into PHP. */
    public function replay(string $id, string $name, string $watch, int $from, int $notBefore): void
    {
        $this->run(
            "INSERT OR IGNORE INTO event_deliveries (subscription_id, seq, status, attempts, next_attempt_at)
             SELECT ?, seq, 'pending', 0, ? FROM mail_events
             WHERE name = ? AND watch = ? AND seq > ? AND occurred_at >= ?",
            [$id, time(), $name, $watch, $from, $notBefore],
        );
    }

    // Watcher -------------------------------------------------------------

    /** @return array{uidvalidity: ?int, last_uid: ?int}|null */
    public function state(string $watch): ?array
    {
        $row = $this->one('SELECT uidvalidity, last_uid FROM watch_state WHERE watch = ?', [$watch]);

        return $row === null ? null : ['uidvalidity' => self::int($row['uidvalidity']), 'last_uid' => self::int($row['last_uid'])];
    }

    public function saveState(string $watch, ?int $uidvalidity, int $lastUid): void
    {
        $this->run(
            'INSERT INTO watch_state (watch, uidvalidity, last_uid, updated_at) VALUES (?, ?, ?, ?)
             ON CONFLICT (watch) DO UPDATE SET uidvalidity = excluded.uidvalidity, last_uid = excluded.last_uid, updated_at = excluded.updated_at',
            [$watch, $uidvalidity, $lastUid, time()],
        );
    }

    public function lastCheck(string $watch): ?int
    {
        $row = $this->one('SELECT updated_at FROM watch_state WHERE watch = ? AND uidvalidity IS NOT NULL', [$watch]);

        return self::int($row['updated_at'] ?? null);
    }

    /** @return array{active: int, pending: int, overdue: int, failed: int} */
    public function queueHealth(int $now, int $grace): array
    {
        $row = $this->one(
            "SELECT COUNT(DISTINCT s.id) AS active,
                    SUM(d.status = 'pending') AS pending,
                    SUM(d.status = 'pending' AND d.next_attempt_at < ?) AS overdue,
                    SUM(d.status IN ('failed', 'dropped')) AS failed
             FROM event_subscriptions s LEFT JOIN event_deliveries d ON d.subscription_id = s.id
             WHERE s.expires_at > ?",
            [$now - $grace, $now],
        );

        return [
            'active' => (int) $row['active'],
            'pending' => (int) $row['pending'],
            'overdue' => (int) $row['overdue'],
            'failed' => (int) $row['failed'],
        ];
    }

    /** Keep generation changes visible even after the next successful poll. */
    public function resetWatch(string $watch, int $generation, int $lastUid): void
    {
        $this->write(function () use ($watch, $generation, $lastUid): void {
            $this->run('INSERT OR REPLACE INTO watch_resets (watch, reset_at) VALUES (?, ?)', [$watch, time()]);
            $this->saveState($watch, $generation, $lastUid);
        });
    }

    /** @return list<array{watch: string, reset_at: int}> */
    public function recentResets(): array
    {
        return $this->all('SELECT watch, reset_at FROM watch_resets WHERE reset_at >= ?', [time() - self::RETENTION_SECONDS]);
    }

    public function watcherSeen(string $mode, bool $starting = false, ?string $error = null): void
    {
        $now = time();
        $this->run(
            'INSERT INTO watcher_runs (id, started_at, seen_at, mode, last_error) VALUES (1, ?, ?, ?, ?)
             ON CONFLICT (id) DO UPDATE SET started_at = CASE WHEN ? THEN excluded.started_at ELSE watcher_runs.started_at END,
             seen_at = excluded.seen_at, mode = excluded.mode, last_error = excluded.last_error',
            [$now, $now, $mode, $error, $starting ? 1 : 0],
        );
    }

    /** @return array{started_at: ?int, seen_at: ?int, mode: ?string, last_error: ?string}|null */
    public function watcher(): ?array
    {
        $row = $this->one('SELECT started_at, seen_at, mode, last_error FROM watcher_runs WHERE id = 1');

        return $row === null ? null : [
            'started_at' => self::int($row['started_at']),
            'seen_at' => self::int($row['seen_at']),
            'mode' => $row['mode'],
            'last_error' => $row['last_error'],
        ];
    }

    // Events --------------------------------------------------------------

    /**
     * @param array<string, mixed> $data
     * @return int|null the new sequence number, or null when the event was already recorded
     */
    public function addEvent(string $eventId, string $name, string $watch, int $occurredAt, array $data): ?int
    {
        // Checked first: an ignored INSERT would still use up a sequence number.
        if ($this->one('SELECT 1 AS ok FROM mail_events WHERE event_id = ?', [$eventId]) !== null) {
            return null;
        }
        $statement = $this->run(
            'INSERT OR IGNORE INTO mail_events (event_id, name, watch, occurred_at, data) VALUES (?, ?, ?, ?, ?)',
            [$eventId, $name, $watch, $occurredAt, json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE)],
        );

        return $statement->rowCount() === 0 ? null : (int) $this->pdo->lastInsertId();
    }

    /** Overlapping snapshots are safe. Keep message data out of validation logs. */
    public function validationEvents(): iterable
    {
        $rows = $this->run('SELECT seq, event_id, occurred_at FROM mail_events WHERE name = ? ORDER BY seq', [MailEvents::NAME]);
        while ($row = $rows->fetch(\PDO::FETCH_ASSOC)) {
            yield ['type' => 'event', 'id' => $row['event_id'], 'seq' => (int) $row['seq'], 'at' => (int) $row['occurred_at']];
        }
    }

    public function latestSeq(): int
    {
        // The AUTOINCREMENT counter survives pruning, so cursors keep moving forward.
        $row = $this->one("SELECT seq FROM sqlite_sequence WHERE name = 'mail_events'");

        return $row === null ? 0 : (int) $row['seq'];
    }

    public function oldestSeq(): ?int
    {
        $row = $this->one('SELECT MIN(seq) AS seq FROM mail_events');

        return self::int($row['seq'] ?? null);
    }

    /**
     * @return list<array{seq: int, event_id: string, name: string, watch: string, occurred_at: int, data: array<string, mixed>}>
     */
    public function eventsAfter(int $seq, string $name, string $watch, int $notBefore, int $limit): array
    {
        $rows = $this->all(
            'SELECT seq, event_id, name, watch, occurred_at, data FROM mail_events
             WHERE seq > ? AND name = ? AND watch = ? AND occurred_at >= ? ORDER BY seq LIMIT ?',
            [$seq, $name, $watch, $notBefore, $limit],
        );

        return array_map(self::toEvent(...), $rows);
    }

    /**
     * Events of every watched folder after $seq, oldest first.
     *
     * @return list<array{seq: int, event_id: string, name: string, watch: string, occurred_at: int, data: array<string, mixed>}>
     */
    public function eventsSince(int $seq, string $name, int $limit): array
    {
        $rows = $this->all(
            'SELECT seq, event_id, name, watch, occurred_at, data FROM mail_events
             WHERE seq > ? AND name = ? ORDER BY seq LIMIT ?',
            [$seq, $name, $limit],
        );

        return array_map(self::toEvent(...), $rows);
    }

    public function countEventsSince(int $seq, string $name): int
    {
        return (int) ($this->one('SELECT COUNT(*) AS n FROM mail_events WHERE seq > ? AND name = ?', [$seq, $name])['n'] ?? 0);
    }

    /** Count and sample the same bounded range, including matches beyond the first batch. */
    public function routineBatch(int $after, int $through, array $watches, int $limit): array
    {
        $where = ' FROM mail_events WHERE seq > ? AND seq <= ? AND name = ?';
        $args = [$after, $through, MailEvents::NAME];
        if ($watches !== []) {
            $where .= ' AND watch IN (' . implode(',', array_fill(0, count($watches), '?')) . ')';
            array_push($args, ...array_values($watches));
        }
        $count = (int) $this->one('SELECT COUNT(*) AS n' . $where, $args)['n'];
        $rows = $limit === 0 ? [] : $this->all('SELECT seq, event_id, name, watch, occurred_at, data' . $where . ' ORDER BY seq LIMIT ?', [...$args, $limit]);

        return [$count, array_map(self::toEvent(...), $rows)];
    }

    // Claude routine ------------------------------------------------------

    /** @return array{last_seq: int, next_attempt_at: int, attempts: int, last_fired_at: ?int, last_status: ?string, last_error: ?string}|null */
    public function routineState(): ?array
    {
        $row = $this->one('SELECT last_seq, next_attempt_at, attempts, last_fired_at, last_status, last_error FROM routine_state WHERE id = 1');
        if ($row === null) {
            return null;
        }

        return [
            'last_seq' => (int) $row['last_seq'],
            'next_attempt_at' => (int) $row['next_attempt_at'],
            'attempts' => (int) $row['attempts'],
            'last_fired_at' => self::int($row['last_fired_at']),
            'last_status' => $row['last_status'] === null ? null : (string) $row['last_status'],
            'last_error' => $row['last_error'] === null ? null : (string) $row['last_error'],
        ];
    }

    public function saveRoutineState(int $lastSeq, int $nextAttemptAt, int $attempts, ?int $lastFiredAt, ?string $lastStatus, ?string $lastError): void
    {
        $this->run(
            'INSERT INTO routine_state (id, last_seq, next_attempt_at, attempts, last_fired_at, last_status, last_error) VALUES (1, ?, ?, ?, ?, ?, ?)
             ON CONFLICT(id) DO UPDATE SET last_seq = excluded.last_seq, next_attempt_at = excluded.next_attempt_at, attempts = excluded.attempts,
             last_fired_at = excluded.last_fired_at, last_status = excluded.last_status, last_error = excluded.last_error',
            [$lastSeq, $nextAttemptAt, $attempts, $lastFiredAt, $lastStatus, $lastError],
        );
    }

    /** @return array{seq: int, event_id: string, name: string, watch: string, occurred_at: int, data: array<string, mixed>}|null */
    public function event(int $seq): ?array
    {
        $row = $this->one('SELECT seq, event_id, name, watch, occurred_at, data FROM mail_events WHERE seq = ?', [$seq]);

        return $row === null ? null : self::toEvent($row);
    }

    // Subscriptions -------------------------------------------------------

    public function saveSubscription(string $id, string $principal, string $url, string $name, string $arguments, string $watch, string $secret, int $expiresAt): bool
    {
        $existed = $this->subscription($id) !== null;
        $this->insertForClient(
            $principal,
            'INSERT INTO event_subscriptions (id, principal, url, name, arguments, watch, secret, expires_at, created_at) SELECT ?, ?, ?, ?, ?, ?, ?, ?, ?',
            [$id, $principal, $url, $name, $arguments, $watch, $secret, $expiresAt, time()],
            ' ON CONFLICT (id) DO UPDATE SET secret = excluded.secret, expires_at = excluded.expires_at',
        );

        return !$existed;
    }

    /** @return array<string, mixed>|null */
    public function subscription(string $id): ?array
    {
        $row = $this->one('SELECT * FROM event_subscriptions WHERE id = ?', [$id]);
        if ($row !== null) {
            $row['expires_at'] = (int) $row['expires_at'];
        }

        return $row;
    }

    /** @return list<array<string, mixed>> active subscriptions for this event and watched folder */
    public function activeSubscriptions(string $name, string $watch): array
    {
        return $this->all('SELECT * FROM event_subscriptions WHERE name = ? AND watch = ? AND expires_at > ?', [$name, $watch, time()]);
    }

    /** @return list<array<string, mixed>> */
    public function subscriptions(): array
    {
        return $this->all('SELECT id, principal, url, name, watch, expires_at, created_at FROM event_subscriptions ORDER BY created_at');
    }

    public function countSubscriptions(): int
    {
        return (int) ($this->one('SELECT COUNT(*) AS n FROM event_subscriptions WHERE expires_at > ?', [time()])['n'] ?? 0);
    }

    public function deleteSubscription(string $id): bool
    {
        $deleted = $this->run('DELETE FROM event_subscriptions WHERE id = ?', [$id])->rowCount() > 0;
        $this->run('DELETE FROM event_deliveries WHERE subscription_id = ?', [$id]);

        return $deleted;
    }

    /** Removes the subscriptions of one agent (or of all agents with null). */
    public function deleteSubscriptionsOf(?string $principal): int
    {
        return self::disconnect($this->pdo, $principal);
    }

    /** Use the OAuth writer's connection so revocation and cleanup commit together. */
    public static function disconnect(\PDO $db, ?string $principal): int
    {
        if (!$db->query("SELECT 1 FROM sqlite_master WHERE type = 'table' AND name = 'event_subscriptions'")->fetchColumn()) {
            return 0;
        }
        $where = $principal === null ? '' : ' WHERE principal = ?';
        $args = $principal === null ? [] : [$principal];
        $db->prepare('DELETE FROM event_deliveries WHERE subscription_id IN (SELECT id FROM event_subscriptions' . $where . ')')->execute($args);
        $db->prepare('DELETE FROM verified_endpoints' . $where)->execute($args);
        $delete = $db->prepare('DELETE FROM event_subscriptions' . $where);
        $delete->execute($args);

        return $delete->rowCount();
    }

    public function connected(string $principal): bool
    {
        return $this->one(Store::ACTIVE_CLIENT, [$principal, time()]) !== null;
    }

    /**
     * Check authorization in the INSERT itself. The owner might have revoked
     * access while the verification request was in flight.
     *
     * @param list<mixed> $values
     */
    private function insertForClient(string $principal, string $sql, array $values, string $onConflict = ''): void
    {
        $sql .= ' WHERE EXISTS (' . Store::ACTIVE_CLIENT . ')';
        array_push($values, $principal, time());
        if ($this->run($sql . $onConflict, $values)->rowCount() === 0) {
            throw new JsonRpcError(-32024, 'The agent is no longer connected.');
        }
    }

    public function isVerified(string $principal, string $url): bool
    {
        return $this->one('SELECT 1 AS ok FROM verified_endpoints WHERE principal = ? AND url = ?', [$principal, $url]) !== null;
    }

    public function markVerified(string $principal, string $url): void
    {
        $this->insertForClient(
            $principal,
            'INSERT OR REPLACE INTO verified_endpoints (principal, url, verified_at) SELECT ?, ?, ?',
            [$principal, $url, time()],
        );
    }

    // Deliveries ----------------------------------------------------------

    public function enqueue(string $subscriptionId, int $seq): void
    {
        $this->run(
            "INSERT OR IGNORE INTO event_deliveries (subscription_id, seq, status, attempts, next_attempt_at) VALUES (?, ?, 'pending', 0, ?)",
            [$subscriptionId, $seq, time()],
        );
    }

    /** Lowest event still waiting for this subscription, or null. */
    public function oldestPending(string $subscriptionId): ?int
    {
        $row = $this->one("SELECT MIN(seq) AS seq FROM event_deliveries WHERE subscription_id = ? AND status = 'pending'", [$subscriptionId]);

        return self::int($row['seq'] ?? null);
    }

    /** @return list<array{subscription_id: string, seq: int, attempts: int}> */
    public function dueDeliveries(int $limit = 50): array
    {
        $rows = $this->all(
            "SELECT d.subscription_id, d.seq, d.attempts FROM event_deliveries d
             JOIN event_subscriptions s ON s.id = d.subscription_id
             WHERE d.status = 'pending' AND d.next_attempt_at <= ? AND s.expires_at > ?
             ORDER BY d.next_attempt_at, d.seq LIMIT ?",
            [time(), time(), $limit],
        );

        return array_map(static fn (array $r): array => [
            'subscription_id' => (string) $r['subscription_id'],
            'seq' => (int) $r['seq'],
            'attempts' => (int) $r['attempts'],
        ], $rows);
    }

    public function deliveryDone(string $subscriptionId, int $seq, string $status, int $attempts, ?string $error = null): void
    {
        $this->run(
            'UPDATE event_deliveries SET status = ?, attempts = ?, last_error = ? WHERE subscription_id = ? AND seq = ?',
            [$status, $attempts, $error, $subscriptionId, $seq],
        );
    }

    public function deliveryRetry(string $subscriptionId, int $seq, int $attempts, int $nextAttemptAt, string $error): void
    {
        $this->run(
            'UPDATE event_deliveries SET attempts = ?, next_attempt_at = ?, last_error = ? WHERE subscription_id = ? AND seq = ?',
            [$attempts, $nextAttemptAt, $error, $subscriptionId, $seq],
        );
    }

    /** @return array<string, int> number of deliveries by status */
    public function deliveryCounts(): array
    {
        $out = [];
        foreach ($this->all('SELECT status, COUNT(*) AS n FROM event_deliveries GROUP BY status') as $row) {
            $out[(string) $row['status']] = (int) $row['n'];
        }

        return $out;
    }

    public function prune(): void
    {
        if ($this->one("SELECT 1 FROM sqlite_master WHERE type = 'table' AND name = 'chat_confirmations'") !== null) {
            $this->pdo->prepare('DELETE FROM chat_confirmations WHERE expires < ?')->execute([time() - 86400]);
        }
        // A standalone watcher may run before OAuth has ever been configured.
        if ($this->one("SELECT 1 FROM sqlite_master WHERE type = 'table' AND name = 'tokens'") !== null) {
            $this->pdo->beginTransaction();
            try {
                // Take the writer lock before inspecting active connections.
                $this->run('DELETE FROM verified_endpoints WHERE NOT EXISTS (
                    SELECT 1 FROM tokens WHERE client_id = verified_endpoints.principal AND revoked = 0 AND expires_at > ?
                )', [time()]);
                foreach ($this->all('SELECT DISTINCT principal FROM event_subscriptions') as $row) {
                    if (!$this->connected($row['principal'])) {
                        self::disconnect($this->pdo, $row['principal']);
                    }
                }
                $this->pdo->commit();
            } catch (\Throwable $e) {
                $this->pdo->rollBack();
                throw $e;
            }
        }
        $limit = time() - self::RETENTION_SECONDS;
        $this->run('DELETE FROM watch_resets WHERE reset_at < ?', [$limit]);
        $this->run('DELETE FROM mail_events WHERE occurred_at < ?', [$limit]);
        $this->run('DELETE FROM event_deliveries WHERE seq NOT IN (SELECT seq FROM mail_events)');
        // Expired subscriptions are kept a day, so a late refresh still finds its key.
        foreach ($this->all('SELECT id FROM event_subscriptions WHERE expires_at < ?', [time() - 86_400]) as $row) {
            $this->deleteSubscription((string) $row['id']);
        }
    }

    // Helpers -------------------------------------------------------------

    /** @param list<mixed> $params */
    private function run(string $sql, array $params = []): \PDOStatement
    {
        $statement = $this->pdo->prepare($sql);
        $statement->execute($params);

        return $statement;
    }

    /**
     * @param list<mixed> $params
     * @return array<string, mixed>|null
     */
    private function one(string $sql, array $params = []): ?array
    {
        $row = $this->run($sql, $params)->fetch(\PDO::FETCH_ASSOC);

        return $row === false ? null : $row;
    }

    /**
     * @param list<mixed> $params
     * @return list<array<string, mixed>>
     */
    private function all(string $sql, array $params = []): array
    {
        return $this->run($sql, $params)->fetchAll(\PDO::FETCH_ASSOC);
    }

    private static function int(mixed $value): ?int
    {
        return $value === null ? null : (int) $value;
    }

    /**
     * @param array<string, mixed> $row
     * @return array{seq: int, event_id: string, name: string, watch: string, occurred_at: int, data: array<string, mixed>}
     */
    private static function toEvent(array $row): array
    {
        return [
            'seq' => (int) $row['seq'],
            'event_id' => (string) $row['event_id'],
            'name' => (string) $row['name'],
            'watch' => (string) $row['watch'],
            'occurred_at' => (int) $row['occurred_at'],
            'data' => json_decode((string) $row['data'], true) ?: [],
        ];
    }
}
