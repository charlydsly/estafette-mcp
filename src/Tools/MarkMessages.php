<?php

declare(strict_types=1);

namespace Estafette\Tools;

use Estafette\Mcp\ToolError;

final class MarkMessages extends SortingTool
{
    public function name(): string
    {
        return 'mark_messages';
    }

    public function title(): string
    {
        return 'Mark messages';
    }

    public function description(): string
    {
        return 'Marks messages as read, unread, flagged (starred) or unflagged.';
    }

    public function inputSchema(): array
    {
        return [
            'type' => 'object',
            'properties' => [
                'uidvalidity' => self::GENERATION,
                'folder' => self::folderProperty(),
                'uids' => self::uidsProperty(),
                'action' => ['type' => 'string', 'enum' => ['read', 'unread', 'flagged', 'unflagged']],
            ],
            'required' => ['uids', 'action'],
            'additionalProperties' => false,
        ];
    }

    public function call(array $arguments): array
    {
        $action = $this->string($arguments, 'action');
        if (!in_array($action, ['read', 'unread', 'flagged', 'unflagged'], true)) {
            throw new ToolError('"action" must be read, unread, flagged or unflagged.');
        }
        $result = $this->mailbox->mark($this->string($arguments, 'folder', 'INBOX'), $this->uids($arguments), $action, $this->int($arguments, 'uidvalidity', null));
        $this->audit->record('mark_messages', [
            'folder' => $result['folder'],
            'mark' => $action,
            'uids' => $result['updated'],
        ]);

        return $result;
    }
}
