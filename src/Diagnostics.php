<?php

declare(strict_types=1);

namespace Estafette;

use Estafette\Events\EventHealth;

/** Allowlist only. Neither exception strings nor server-supplied values belong here. */
final class Diagnostics
{
    public static function report(Application $app, bool $probe = false): array
    {
        try {
            $health = EventHealth::report($app);
        } catch (\Throwable) {
            $health = ['issues' => ['events_unavailable']];
        }
        $report = [
            'version' => Application::VERSION,
            'php' => PHP_MAJOR_VERSION . '.' . PHP_MINOR_VERSION,
            'storage_writable' => is_writable($app->storagePath()),
            'sqlite' => extension_loaded('pdo_sqlite'),
            'zip' => extension_loaded('zip'),
            'event_issues' => $health['issues'],
            'heartbeat_age_seconds' => $health['heartbeat_age_seconds'] ?? null,
            'imap' => null,
        ];
        if (!$probe) {
            return $report;
        }

        $start = hrtime(true);
        try {
            $imap = $app->connect();
            $imap->select('INBOX');
            $report['imap'] = [
                'ok' => true,
                'commands' => $imap->commandCount(),
                'partial' => $imap->hasCapability('PARTIAL', false),
                'list_status' => $imap->hasCapability('LIST-STATUS', false) || $imap->hasCapability('IMAP4REV2', false),
                'move' => $imap->hasCapability('MOVE', false),
                'uidplus' => $imap->hasCapability('UIDPLUS', false),
            ];
        } catch (\Throwable) {
            $report['imap'] = ['ok' => false];
        }
        $report['imap']['elapsed_ms'] = round((hrtime(true) - $start) / 1e6, 1);
        if (isset($imap)) {
            $imap->logout();
        }

        return $report;
    }
}
