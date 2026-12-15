<?php

declare(strict_types=1);

namespace Estafette\Tools;

use Estafette\Application;
use Estafette\Mcp\Tool;
use Estafette\Update\ReleaseChecker;

final class CheckUpdates implements Tool
{
    public function __construct(private readonly ReleaseChecker $checker)
    {
    }

    public function name(): string
    {
        return 'check_updates';
    }

    public function title(): string
    {
        return 'Check Estafette updates';
    }

    public function description(): string
    {
        return 'Check GitHub Releases for an Estafette update using the settings cache. Only checks versions. Installation is up to the owner in /settings.';
    }

    public function inputSchema(): array
    {
        return ['type' => 'object', 'additionalProperties' => false];
    }

    public function annotations(): array
    {
        return ['readOnlyHint' => true, 'destructiveHint' => false, 'idempotentHint' => true, 'openWorldHint' => true];
    }

    public function call(array $arguments): array
    {
        $status = $this->checker->status();
        $known = $status['error'] === null && $status['latest'] !== null;

        return [
            'installed_version' => Application::VERSION,
            'checked_at' => gmdate(DATE_ATOM, $status['checked_at']),
            'latest_version' => $known ? $status['latest']['version'] : null,
            'update_available' => $known ? $this->checker->newer($status) !== null : null,
            'error' => $status['error'] ?? ($known ? null : 'no_matching_release'),
        ];
    }
}
