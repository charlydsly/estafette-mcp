<?php

declare(strict_types=1);

namespace Estafette\Events;

use Estafette\Application;

/** Local monitoring only. Never return raw errors, names, URLs or event data. */
final class EventHealth
{
    public const MAX_AGE = 180;

    /** @return array<string, mixed> */
    public static function report(Application $app, bool $requireWebhook = false, ?int $now = null): array
    {
        $now ??= time();
        if ($app->config()->get('events.enabled', true) === false) {
            return ['ok' => false, 'issues' => ['events_disabled']];
        }
        if (!extension_loaded('pdo_sqlite')) {
            return ['ok' => false, 'issues' => ['sqlite_missing']];
        }

        $store = $app->eventStore();
        $run = $store->watcher();
        $issues = [];
        $age = isset($run['seen_at']) ? $now - $run['seen_at'] : null;
        if ($age === null) {
            $issues[] = 'never_started';
        } elseif ($age < 0 || $age > self::MAX_AGE) {
            $issues[] = 'heartbeat_invalid';
        }
        if (($run['mode'] ?? null) === 'error') {
            $issues[] = 'imap_error';
        }

        $folders = array_unique(array_map(MailEvents::watchKey(...), $app->watchedFolders()));
        $stale = 0;
        foreach ($folders as $watch) {
            $updated = $store->lastCheck($watch);
            if ($updated === null || $updated > $now || $now - $updated > self::MAX_AGE) {
                ++$stale;
            }
        }
        if ($stale > 0) {
            $issues[] = 'folders_stale';
        }

        $queue = $store->queueHealth($now, self::MAX_AGE);
        if ($requireWebhook && $queue['active'] === 0) {
            $issues[] = 'no_active_webhook';
        }
        if ($queue['overdue'] > 0) {
            $issues[] = 'webhook_overdue';
        }
        if ($queue['failed'] > 0) {
            $issues[] = 'webhook_failed';
        }

        $routinePending = null;
        if (trim((string) $app->config()->get('events.claude_routine.url', '')) !== '') {
            $state = $store->routineState();
            if ($app->claudeRoutine() === null) {
                $issues[] = 'routine_invalid';
            } elseif ($state === null) {
                $issues[] = 'routine_not_started';
            } else {
                $routinePending = $store->countEventsSince($state['last_seq'], MailEvents::NAME);
                if ($state['last_status'] === 'failed') {
                    $issues[] = 'routine_failed';
                }
            }
        }

        return [
            'ok' => $issues === [],
            'issues' => $issues,
            'checked_at' => gmdate(DATE_ATOM, $now),
            'heartbeat_age_seconds' => $age,
            'folders' => count($folders),
            'stale_folders' => $stale,
            'webhooks' => $queue,
            'routine_pending' => $routinePending,
        ];
    }
}
