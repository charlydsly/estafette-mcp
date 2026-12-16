<?php

declare(strict_types=1);

namespace Estafette\Events;

use Estafette\Imap\ImapClient;
use Estafette\Imap\ImapException;
use Estafette\Mail\Mailbox;

/**
 * Watches the mailbox for new email, records the events and sends the
 * webhooks.
 *
 * Built for shared hosting: cron starts it every minute, a lock keeps a
 * single copy running, it listens with IMAP IDLE (or checks every 30 seconds
 * when the server has no IDLE) for a limited time, then exits. Nothing is
 * missed between two runs: the last seen UID of each folder is stored, and
 * the next run starts from there.
 */
final class Watcher
{
    private const CHECK_EVERY = 30;
    private const IDLE_SLICE = 60;

    /**
     * @param \Closure(): ImapClient $connect opens a dedicated connection for IDLE
     * @param \Closure(string): void|null $logger
     */
    public function __construct(
        private readonly Mailbox $mailbox,
        private readonly MailEvents $events,
        private readonly EventStore $store,
        private readonly \Closure $connect,
        private readonly string $lockPath,
        private readonly ?\Closure $logger = null,
        private readonly ?ClaudeRoutine $routine = null,
    ) {
    }

    /**
     * Runs for at most $seconds. Returns the number of new emails recorded,
     * or null when another watcher already holds the lock.
     */
    public function run(int $seconds): ?int
    {
        $lock = @fopen($this->lockPath, 'c');
        if ($lock === false) {
            throw new \RuntimeException('Cannot open the lock file ' . $this->lockPath . '.');
        }
        if (!flock($lock, LOCK_EX | LOCK_NB)) {
            fclose($lock);

            return null;
        }
        try {
            return $this->loop(max(1, $seconds));
        } finally {
            flock($lock, LOCK_UN);
            fclose($lock);
        }
    }

    /**
     * One pass over the watched folders. Returns the number of new emails.
     */
    public function check(): int
    {
        [$count, $error] = $this->scan();
        if ($error !== null) {
            throw new ImapException($error);
        }

        return $count;
    }

    /** @return array{int, ?string} */
    private function scan(): array
    {
        $recorded = 0;
        $errors = [];
        foreach ($this->events->folders() as $folder) {
            $watch = MailEvents::watchKey($folder);
            try {
                do {
                    $state = $this->store->state($watch);
                    $result = $this->mailbox->newMessages($folder, $state['uidvalidity'] ?? null, $state['last_uid'] ?? null);
                    if ($result['reset'] && $state !== null) {
                        $this->store->resetWatch($watch, $result['uidvalidity'], $result['last_uid']);
                        $this->log('UIDVALIDITY changed. Review recent messages in ' . $folder);
                        break;
                    }
                    foreach ($result['messages'] as $summary) {
                        if ($this->events->record($watch, $result['uidvalidity'], $summary, checkpoint: true) !== null) {
                            ++$recorded;
                        }
                    }
                    // Update the health timestamp even when no messages arrived.
                    $this->store->saveState($watch, $result['uidvalidity'], $result['last_uid']);
                } while ($result['more']);
            } catch (ImapException $e) {
                $errors[] = $folder . ': ' . $e->getMessage();
                $this->log('Check failed for ' . end($errors));
            }
        }

        return [$recorded, $errors === [] ? null : implode(' | ', $errors)];
    }

    private function loop(int $seconds): int
    {
        $deadline = time() + $seconds;
        $this->store->prune();
        // Establish the routine cursor before collecting the first batch.
        $this->routine?->initialize();
        [$recorded, $scanError] = $this->scan();
        $this->deliver();

        $idle = null;
        $mode = 'polling';
        $inbox = $this->events->folders()[0];
        try {
            $idle = ($this->connect)();
            if ($idle->hasCapability('IDLE')) {
                $idle->select($this->mailbox->resolveFolder($inbox));
                $mode = 'idle';
            } else {
                $idle->logout();
                $idle = null;
            }
        } catch (ImapException $e) {
            $this->log('IDLE unavailable, checking every ' . self::CHECK_EVERY . ' seconds: ' . $e->getMessage());
            $idle = null;
        }
        $this->store->watcherSeen($scanError === null ? $mode : 'error', true, $scanError);

        while (($left = $deadline - time()) > 0) {
            $error = null;
            try {
                if ($idle !== null) {
                    $idle->idle((float) min($left, self::IDLE_SLICE));
                } else {
                    sleep(min($left, self::CHECK_EVERY));
                }
            } catch (ImapException $e) {
                // Lost connection or refused IDLE: carry on by polling.
                $error = $e->getMessage();
                $this->log('IDLE stopped: ' . $error);
                $idle = null;
                $mode = 'polling';
            }
            [$count, $scanError] = $this->scan();
            $recorded += $count;
            $this->deliver();
            $this->store->watcherSeen($scanError === null ? $mode : 'error', false, $scanError ?? $error);
        }
        try {
            $idle?->logout();
        } catch (ImapException) {
        }
        $this->mailbox->close();

        return $recorded;
    }

    /** Webhooks, then the Claude routine if one is set up. */
    private function deliver(): void
    {
        $this->events->deliverDue();
        $this->routine?->deliver();
    }

    private function log(string $message): void
    {
        if ($this->logger !== null) {
            ($this->logger)($message);
        }
    }
}
