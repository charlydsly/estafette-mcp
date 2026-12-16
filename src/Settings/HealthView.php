<?php

declare(strict_types=1);

namespace Estafette\Settings;

use Estafette\Application;
use Estafette\Ui\Html;
use Estafette\Ui\Lang;

/** Local observations only. Never expose endpoint URLs, subscription keys or server errors. */
final class HealthView
{
    public function __construct(private Lang $lang, private array $report)
    {
    }

    private function row(string $tone, string $title, string $detail): string
    {
        $icon = match ($tone) {
            'ok' => 'check', 'bad' => 'error', 'warn' => 'warning', default => 'info',
        };

        return '<div class="es-health es-health--' . $tone . '"><span>' . Html::icon($icon) . '</span><div><strong>'
            . Html::e($this->lang->t('health.' . $title)) . '</strong><p>' . Html::e($detail) . '</p></div></div>';
    }

    public function diagnostics(): string
    {
        $report = $this->report;
        $html = '';
        foreach (['storage_writable', 'sqlite', 'zip'] as $key) {
            $ok = $report[$key];
            $html .= $this->row($ok ? 'ok' : ($key === 'zip' ? 'warn' : 'bad'), $key,
                $this->lang->t('health.' . $key . ($ok ? '_ok' : '_fix')));
        }
        if ($report['imap'] !== null) {
            $ok = $report['imap']['ok'];
            $html .= $this->row($ok ? 'ok' : 'bad', 'imap', $this->lang->t($ok ? 'health.imap_ok' : 'health.imap_fix'));
        } else {
            $html .= $this->row('idle', 'imap', $this->lang->t('health.imap_idle'));
        }

        return $html;
    }

    public function watcher(): string
    {
        $t = $this->lang->t(...);
        $issues = $this->report['event_issues'];
        if (in_array('events_disabled', $issues, true)) {
            return $this->row('idle', 'watch', $t('health.disabled'));
        }
        if (array_intersect(['events_unavailable', 'sqlite_missing'], $issues)) {
            return $this->row('bad', 'watch', $t('health.unavailable'));
        }
        $age = $this->report['heartbeat_age_seconds'];
        [$tone, $copy] = match (true) {
            in_array('imap_error', $issues, true) => ['bad', 'imap_fix'],
            $age === null => ['idle', 'never'],
            in_array('heartbeat_invalid', $issues, true) => ['bad', 'stopped'],
            in_array('folders_stale', $issues, true) => ['warn', 'stale'],
            default => ['ok', 'running'],
        };
        $last = $age === null || $age < 0 ? '' : ' ' . $t('health.last', ['time' => gmdate('Y-m-d H:i:s', time() - $age) . ' UTC']);

        return $this->row($tone, 'watch', $t('health.' . $copy) . $last);
    }

    public function alerts(Application $app, array $connections): string
    {
        $t = $this->lang->t(...);
        $issues = $this->report['event_issues'];
        $html = $this->watcher();
        if (array_intersect(['events_disabled', 'events_unavailable', 'sqlite_missing'], $issues)) {
            return $html;
        }
        $clients = array_column($connections, 'name', 'client_id');
        $active = [];
        try {
            foreach ($app->eventStore()->subscriptions() as $sub) {
                if ($sub['expires_at'] > time() && isset($clients[$sub['principal']])) {
                    $active[] = $clients[$sub['principal']];
                }
            }
        } catch (\Throwable) {
            return $html . $this->row('bad', 'subscription', $t('health.unavailable'));
        }
        $html .= $this->row($active ? 'ok' : 'idle', 'subscription', $active
            ? $t('health.clients', ['names' => implode(', ', array_unique($active))]) : $t('health.none'));
        if ($app->config()->get('events.claude_routine.url')) {
            $routine = array_intersect(['routine_failed', 'routine_invalid', 'routine_not_started'], $issues);
            $html .= $this->row($routine ? 'warn' : 'idle', 'routine', $t('health.' . ($routine ? reset($routine) : 'configured')));
        }
        $failed = array_intersect($issues, ['webhook_failed', 'webhook_overdue']);
        $html .= $this->row($failed ? 'bad' : 'idle', 'receipt', $t($failed ? 'health.failed' : 'health.manual'));

        return $html;
    }
}
