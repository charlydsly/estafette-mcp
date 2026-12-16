<?php

declare(strict_types=1);

namespace Estafette\Tools;

final class GetThread extends MailTool
{
    public function name(): string
    {
        return 'get_thread';
    }

    public function title(): string
    {
        return 'Get a conversation';
    }

    public function description(): string
    {
        return 'Finds related messages in the source folder, Inbox and Sent (replies and sent answers, via Message-ID and References), oldest first, without bodies. Use get_message to read any of them.';
    }

    public function inputSchema(): array
    {
        return [
            'type' => 'object',
            'properties' => [
                'uidvalidity' => self::GENERATION,
                'folder' => self::folderProperty(),
                'uid' => ['type' => 'integer', 'minimum' => 1, 'description' => 'Any message of the conversation.'],
                'limit' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 100, 'default' => 50],
            ],
            'required' => ['uid'],
            'additionalProperties' => false,
        ];
    }

    public function call(array $arguments): array
    {
        return $this->mailbox->thread(
            $this->string($arguments, 'folder', 'INBOX'),
            $this->requiredInt($arguments, 'uid'),
            $this->int($arguments, 'limit', 50, 1, 100),
            $this->int($arguments, 'uidvalidity', null),
        );
    }
}
