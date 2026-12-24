<?php

declare(strict_types=1);

namespace Estafette\Tools;

final class ListFolders extends MailTool
{
    public function name(): string
    {
        return 'list_folders';
    }

    public function title(): string
    {
        return 'List folders';
    }

    public function description(): string
    {
        return 'Lists the mailbox folders with their role (inbox, sent, drafts, trash, junk, archive) and, by default, their message and unread counts. For folder discovery or role lookup set include_counts=false to avoid a separate request per folder on older servers. Request counts only when needed.';
    }

    public function inputSchema(): array
    {
        return [
            'type' => 'object',
            'properties' => [
                'include_counts' => ['type' => 'boolean', 'default' => true, 'description' => 'Include message and unread counts (slower with many folders).'],
            ],
            'additionalProperties' => false,
        ];
    }

    public function call(array $arguments): array
    {
        return ['folders' => $this->mailbox->folders($this->bool($arguments, 'include_counts', true))];
    }
}
