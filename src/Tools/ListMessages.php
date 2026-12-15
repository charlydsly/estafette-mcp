<?php

declare(strict_types=1);

namespace Estafette\Tools;

final class ListMessages extends MailTool
{
    public function name(): string
    {
        return 'list_messages';
    }

    public function title(): string
    {
        return 'List messages';
    }

    public function description(): string
    {
        return 'Lists the most recent messages of a folder, newest first: sender, recipients, subject, date, flags and size, without the body. Use get_message to read one. Reading never marks a message as read.';
    }

    public function inputSchema(): array
    {
        return [
            'type' => 'object',
            'properties' => [
                'folder' => self::folderProperty(),
                'unread_only' => ['type' => 'boolean', 'default' => false, 'description' => 'Only unread messages.'],
            ] + self::paginationProperties(),
            'additionalProperties' => false,
        ];
    }

    public function call(array $arguments): array
    {
        return $this->mailbox->listMessages(
            $this->string($arguments, 'folder', 'INBOX'),
            $this->int($arguments, 'limit', 20, 1, 100),
            $this->bool($arguments, 'unread_only'),
            $this->int($arguments, 'before_uid', null, 1, 4294967295),
            $this->bool($arguments, 'include_attachments'),
        );
    }
}
