<?php

declare(strict_types=1);

namespace Estafette\OAuth;

use Estafette\Events\EventStore;

/**
 * Everything the authorization server remembers, in one SQLite file in
 * storage/. Codes and tokens are kept as SHA-256 hashes only: a copy of the
 * file gives nobody access to the mailbox.
 */
final class Store
{
    public const ACTIVE_CLIENT = 'SELECT 1 FROM tokens WHERE client_id = ? AND revoked = 0 AND expires_at > ? LIMIT 1';

    private \PDO $pdo;
    private bool $writing = false;

    public function __construct(string $path)
    {
        if (!extension_loaded('pdo_sqlite')) {
            throw new \RuntimeException('The pdo_sqlite PHP extension is required for remote access.');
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
        $this->pdo->exec('PRAGMA busy_timeout = 5000');
        $this->migrate();
    }

    public static function hash(string $secret): string
    {
        return hash('sha256', $secret);
    }

    private function migrate(): void
    {
        $this->pdo->exec(<<<'SQL'
            CREATE TABLE IF NOT EXISTS connection_limits (
                family TEXT PRIMARY KEY,
                level TEXT NOT NULL
            );
            DROP TABLE IF EXISTS approvals;
            CREATE TABLE IF NOT EXISTS connection_actions (
                family TEXT PRIMARY KEY, sort INTEGER NOT NULL, trash INTEGER NOT NULL
            );
            CREATE TABLE IF NOT EXISTS chat_confirmations (
                request_key TEXT PRIMARY KEY, family TEXT, digest TEXT NOT NULL,
                reference TEXT NOT NULL, used INTEGER NOT NULL, expires INTEGER NOT NULL
            );
            CREATE INDEX IF NOT EXISTS confirmations_expiry ON chat_confirmations (expires);
            CREATE INDEX IF NOT EXISTS confirmations_family ON chat_confirmations (family);
            CREATE TABLE IF NOT EXISTS clients (
                client_id TEXT PRIMARY KEY,
                secret_hash TEXT,
                name TEXT NOT NULL,
                redirect_uris TEXT NOT NULL,
                auth_method TEXT NOT NULL,
                source TEXT NOT NULL,
                created_at INTEGER NOT NULL,
                expires_at INTEGER
            );
            CREATE TABLE IF NOT EXISTS codes (
                code_hash TEXT PRIMARY KEY,
                client_id TEXT NOT NULL,
                redirect_uri TEXT NOT NULL,
                challenge TEXT NOT NULL,
                resource TEXT NOT NULL,
                scope TEXT NOT NULL,
                expires_at INTEGER NOT NULL,
                used INTEGER NOT NULL DEFAULT 0
            );
            CREATE TABLE IF NOT EXISTS tokens (
                token_hash TEXT PRIMARY KEY,
                kind TEXT NOT NULL,
                client_id TEXT NOT NULL,
                resource TEXT NOT NULL,
                scope TEXT NOT NULL,
                family TEXT NOT NULL,
                created_at INTEGER NOT NULL,
                expires_at INTEGER NOT NULL,
                revoked INTEGER NOT NULL DEFAULT 0
            );
            CREATE INDEX IF NOT EXISTS tokens_family ON tokens (family);
            CREATE INDEX IF NOT EXISTS tokens_client ON tokens (client_id, revoked, expires_at);
            CREATE TABLE IF NOT EXISTS events (
                kind TEXT NOT NULL,
                ip TEXT NOT NULL,
                at INTEGER NOT NULL
            );
            CREATE INDEX IF NOT EXISTS events_kind_at ON events (kind, at);
            SQL);
    }

    /**
     * Serialize OAuth writes before reading one-use grants. Nested operations
     * (e.g. revocation on replay) share the outer transaction.
     *
     * @template T
     * @param \Closure(): T $operation
     * @return T
     */
    public function transaction(\Closure $operation): mixed
    {
        if ($this->writing) {
            return $operation();
        }
        $this->pdo->exec('BEGIN IMMEDIATE');
        $this->writing = true;
        try {
            $result = $operation();
            $this->pdo->exec('COMMIT');

            return $result;
        } catch (\Throwable $e) {
            $this->pdo->exec('ROLLBACK');
            throw $e;
        } finally {
            $this->writing = false;
        }
    }

    // Clients -------------------------------------------------------------

    /** @param list<string> $redirectUris */
    public function saveClient(string $clientId, ?string $secretHash, string $name, array $redirectUris, string $authMethod, string $source, ?int $expiresAt = null): void
    {
        $this->pdo->prepare('REPLACE INTO clients (client_id, secret_hash, name, redirect_uris, auth_method, source, created_at, expires_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?)')
            ->execute([$clientId, $secretHash, $name, json_encode($redirectUris, JSON_UNESCAPED_SLASHES), $authMethod, $source, time(), $expiresAt]);
    }

    /** @return array{client_id: string, secret_hash: ?string, name: string, redirect_uris: list<string>, auth_method: string, source: string, created_at: int, expires_at: ?int}|null */
    public function client(string $clientId): ?array
    {
        $stmt = $this->pdo->prepare('SELECT * FROM clients WHERE client_id = ?');
        $stmt->execute([$clientId]);
        $row = $stmt->fetch(\PDO::FETCH_ASSOC);
        if ($row === false) {
            return null;
        }
        $row['redirect_uris'] = json_decode((string) $row['redirect_uris'], true) ?: [];
        $row['created_at'] = (int) $row['created_at'];
        $row['expires_at'] = $row['expires_at'] === null ? null : (int) $row['expires_at'];

        return $row;
    }

    public function countClients(string $source): int
    {
        $stmt = $this->pdo->prepare('SELECT COUNT(*) FROM clients WHERE source = ?');
        $stmt->execute([$source]);

        return (int) $stmt->fetchColumn();
    }

    // Authorization codes -------------------------------------------------

    public function saveCode(string $code, string $clientId, string $redirectUri, string $challenge, string $resource, string $scope, int $ttl): void
    {
        $this->pdo->prepare('INSERT INTO codes (code_hash, client_id, redirect_uri, challenge, resource, scope, expires_at) VALUES (?, ?, ?, ?, ?, ?, ?)')
            ->execute([self::hash($code), $clientId, $redirectUri, $challenge, $resource, $scope, time() + $ttl]);
    }

    /**
     * Marks the code as used and returns it. A second use returns it with
     * used = 1, so the caller can revoke what the first use produced.
     *
     * @return array{code_hash: string, client_id: string, redirect_uri: string, challenge: string, resource: string, scope: string, expires_at: int, used: int}|null
     */
    public function consumeCode(string $code): ?array
    {
        return $this->transaction(function () use ($code): ?array {
            $hash = self::hash($code);
            $stmt = $this->pdo->prepare('SELECT * FROM codes WHERE code_hash = ?');
            $stmt->execute([$hash]);
            $row = $stmt->fetch(\PDO::FETCH_ASSOC);
            if ($row === false) {
                return null;
            }
            $this->pdo->prepare('UPDATE codes SET used = 1 WHERE code_hash = ?')->execute([$hash]);
            $row['expires_at'] = (int) $row['expires_at'];
            $row['used'] = (int) $row['used'];

            return $row;
        });
    }

    // Tokens --------------------------------------------------------------

    public function saveToken(string $token, string $kind, string $clientId, string $resource, string $scope, string $family, int $ttl): void
    {
        $this->pdo->prepare('INSERT INTO tokens (token_hash, kind, client_id, resource, scope, family, created_at, expires_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?)')
            ->execute([self::hash($token), $kind, $clientId, $resource, $scope, $family, time(), time() + $ttl]);
    }

    /** @return array{token_hash: string, kind: string, client_id: string, resource: string, scope: string, family: string, created_at: int, expires_at: int, revoked: int}|null */
    public function token(string $token, string $kind): ?array
    {
        $stmt = $this->pdo->prepare('SELECT * FROM tokens WHERE token_hash = ? AND kind = ?');
        $stmt->execute([self::hash($token), $kind]);
        $row = $stmt->fetch(\PDO::FETCH_ASSOC);
        if ($row === false) {
            return null;
        }
        foreach (['created_at', 'expires_at', 'revoked'] as $key) {
            $row[$key] = (int) $row[$key];
        }

        return $row;
    }

    /** Revokes a refresh token; returns false if it was already revoked (a replay). */
    public function revokeToken(string $tokenHash): bool
    {
        $stmt = $this->pdo->prepare('UPDATE tokens SET revoked = 1 WHERE token_hash = ? AND revoked = 0');
        $stmt->execute([$tokenHash]);

        return $stmt->rowCount() === 1;
    }

    public function connectionAccess(string $family): ?string
    {
        $query = $this->pdo->prepare('SELECT l.level FROM tokens t LEFT JOIN connection_limits l ON t.family = l.family
            WHERE t.family = ? AND t.revoked = 0 AND t.expires_at > ? LIMIT 1');
        $query->execute([$family, time()]);
        $cap = $query->fetchColumn();

        return $cap === false ? 'read' : $cap;
    }

    /** @return array{sort:bool,trash:bool} */
    public function connectionActions(string $family): array
    {
        $stmt = $this->pdo->prepare('SELECT sort, trash FROM connection_actions WHERE family = ?');
        $stmt->execute([$family]);
        $row = $stmt->fetch(\PDO::FETCH_ASSOC);
        $level = $this->connectionAccess($family);
        return [
            'sort' => $level !== 'read' && (!$row || $row['sort']),
            'trash' => $level !== 'read' && ($row ? (bool) $row['trash'] : in_array($level, [null, 'delete'], true)),
        ];
    }

    public function limitConnection(string $family, ?string $level, ?bool $sort = null, ?bool $trash = null): void
    {
        if ($level !== null && !in_array($level, \Estafette\Application::ACCESS_LEVELS, true)) {
            throw new \InvalidArgumentException('Invalid access level.');
        }
        $this->transaction(function () use ($family, $level, $sort, $trash): void {
            $this->forgetConnection($family);
            if ($sort !== null && $trash !== null) {
                $this->pdo->prepare('INSERT INTO connection_actions VALUES (?, ?, ?)')->execute([$family, (int) $sort, (int) $trash]);
            }
            if ($level !== null) {
                $this->pdo->prepare('INSERT INTO connection_limits VALUES (?, ?)')->execute([$family, $level]);
            }
        });
    }

    private function forgetConnection(string $family): void
    {
        $this->pdo->prepare('DELETE FROM connection_actions WHERE family = ?')->execute([$family]);
        $this->pdo->prepare('DELETE FROM connection_limits WHERE family = ?')->execute([$family]);
        $this->pdo->prepare('DELETE FROM chat_confirmations WHERE family = ?')->execute([$family]);
    }

    /**
     * Bind a retry to the exact preview without persisting message content.
     * The assistant, not the reference, is responsible for asking the user.
     * @return array{status:string,reference?:string,expires?:int}
     */
    public function confirmInChat(?string $family, string $key, string $digest, ?string $reference): array
    {
        return $this->transaction(function () use ($family, $key, $digest, $reference): array {
            if ($family !== null && in_array($this->connectionAccess($family), ['read', 'draft'], true)) {
                return ['status' => 'denied'];
            }
            $now = time();
            $this->pdo->prepare('DELETE FROM chat_confirmations WHERE expires < ?')->execute([$now - 86400]);
            $request = hash('sha256', serialize([$family, $key]));
            $stmt = $this->pdo->prepare('SELECT * FROM chat_confirmations WHERE request_key = ?');
            $stmt->execute([$request]);
            $row = $stmt->fetch(\PDO::FETCH_ASSOC);
            if (!$row) {
                if ($reference !== null) {
                    return ['status' => 'invalid'];
                }
                $id = bin2hex(random_bytes(16));
                $this->pdo->prepare('INSERT INTO chat_confirmations VALUES (?, ?, ?, ?, 0, ?)')
                    ->execute([$request, $family, $digest, $id, $now + 600]);
                return ['status' => 'pending', 'reference' => $id, 'expires' => $now + 600];
            }
            if (!hash_equals($row['digest'], $digest)) {
                return ['status' => 'changed'];
            }
            if ($row['used']) {
                return ['status' => 'used'];
            }
            if ($row['expires'] <= $now) {
                return ['status' => 'expired'];
            }
            if ($reference === null) {
                return ['status' => 'pending', 'reference' => $row['reference'], 'expires' => $row['expires']];
            }
            if (!hash_equals($row['reference'], $reference)) {
                return ['status' => 'invalid'];
            }
            $this->pdo->prepare('UPDATE chat_confirmations SET used = 1 WHERE request_key = ?')->execute([$request]);
            return ['status' => 'granted'];
        });
    }

    public function hasNewConnectionRules(): bool
    {
        return (bool) $this->pdo->query("SELECT EXISTS(SELECT 1 FROM connection_actions)
            OR EXISTS(SELECT 1 FROM connection_limits WHERE level = 'confirm')")->fetchColumn();
    }

    public function clearConfirmations(): void
    {
        $this->pdo->exec('DELETE FROM chat_confirmations');
    }

    public function revokeFamily(string $family): void
    {
        $this->transaction(function () use ($family): void {
            $this->forgetConnection($family);
            $this->pdo->prepare('UPDATE tokens SET revoked = 1 WHERE family = ?')->execute([$family]);
            $client = $this->pdo->prepare('SELECT client_id FROM tokens WHERE family = ? LIMIT 1');
            $client->execute([$family]);
            $id = $client->fetchColumn();
            if (is_string($id) && !self::hasConnection($this->pdo, $id)) {
                EventStore::disconnect($this->pdo, $id);
            }
        });
    }

    private static function hasConnection(\PDO $db, string $clientId): bool
    {
        $stmt = $db->prepare(self::ACTIVE_CLIENT);
        $stmt->execute([$clientId, time()]);

        return $stmt->fetchColumn() !== false;
    }

    public function revokeAll(): int
    {
        return $this->transaction(function (): int {
            $count = $this->pdo->exec('UPDATE tokens SET revoked = 1 WHERE revoked = 0');
            $this->pdo->exec('DELETE FROM connection_actions');
            $this->pdo->exec('DELETE FROM connection_limits');
            $this->pdo->exec('DELETE FROM chat_confirmations');
            $this->pdo->exec('DELETE FROM codes');
            EventStore::disconnect($this->pdo, null);

            return (int) $count;
        });
    }

    /**
     * Active connections: one line per token family that still has a valid
     * refresh or access token.
     *
     * @return list<array{family: string, client_id: string, name: string, created_at: int, last_used: int}>
     */
    public function connections(): array
    {
        $rows = $this->pdo->query(<<<'SQL'
            SELECT t.family, t.client_id, COALESCE(c.name, t.client_id) AS name, MIN(t.created_at) AS created_at, MAX(t.created_at) AS last_used
            FROM tokens t LEFT JOIN clients c ON c.client_id = t.client_id
            GROUP BY t.family
            HAVING SUM(CASE WHEN t.revoked = 0 AND t.expires_at > strftime('%s','now') THEN 1 ELSE 0 END) > 0
            ORDER BY last_used DESC
            SQL)->fetchAll(\PDO::FETCH_ASSOC);

        return array_map(static fn (array $r): array => [
            'family' => (string) $r['family'],
            'client_id' => (string) $r['client_id'],
            'name' => (string) $r['name'],
            'created_at' => (int) $r['created_at'],
            'last_used' => (int) $r['last_used'],
        ], $rows);
    }

    // Rate limiting -------------------------------------------------------

    public function recordEvent(string $kind, string $ip): void
    {
        $this->pdo->prepare('INSERT INTO events (kind, ip, at) VALUES (?, ?, ?)')->execute([$kind, $ip, time()]);
    }

    public function countEvents(string $kind, int $sinceSeconds, ?string $ip = null): int
    {
        $sql = 'SELECT COUNT(*) FROM events WHERE kind = ? AND at > ?';
        $args = [$kind, time() - $sinceSeconds];
        if ($ip !== null) {
            $sql .= ' AND ip = ?';
            $args[] = $ip;
        }
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($args);

        return (int) $stmt->fetchColumn();
    }

    public function clearEvents(string $kind): void
    {
        $this->pdo->prepare('DELETE FROM events WHERE kind = ?')->execute([$kind]);
    }

    /** Removes what has expired, so the file stays small. */
    public function prune(): void
    {
        $now = time();
        $this->pdo->prepare('DELETE FROM codes WHERE expires_at < ?')->execute([$now - 3600]);
        $this->pdo->prepare('DELETE FROM chat_confirmations WHERE expires < ?')->execute([$now - 86400]);
        $this->transaction(function () use ($now): void {
            $this->pdo->prepare('DELETE FROM tokens WHERE expires_at < ?')->execute([$now - 86400]);
            $this->pdo->exec('DELETE FROM connection_actions WHERE NOT EXISTS (SELECT 1 FROM tokens WHERE tokens.family = connection_actions.family)');
            $this->pdo->exec('DELETE FROM connection_limits WHERE NOT EXISTS (SELECT 1 FROM tokens WHERE tokens.family = connection_limits.family)');
        });
        $this->pdo->prepare('DELETE FROM events WHERE at < ?')->execute([$now - 86400]);
        $this->pdo->prepare("DELETE FROM clients WHERE source = 'cimd' AND expires_at < ?")->execute([$now]);
    }
}
