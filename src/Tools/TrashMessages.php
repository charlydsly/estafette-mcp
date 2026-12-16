<?php

declare(strict_types=1);

namespace Estafette\Tools;

final class TrashMessages extends SortingTool
{
    public function name(): string
    {
        return 'trash_messages';
    }

    public function title(): string
    {
        return 'Move to Trash';
    }

    public function description(): string
    {
        return 'Moves messages to the Trash folder. Nothing is ever deleted permanently: the user can restore them from the Trash.';
    }

    public function inputSchema(): array
    {
        return [
            'type' => 'object',
            'properties' => [
                'uidvalidity' => self::GENERATION,
                'folder' => self::folderProperty(),
                'uids' => self::uidsProperty(),
            ],
            'required' => ['uids'],
            'additionalProperties' => false,
        ];
    }

    public function call(array $arguments): array
    {
        $result = $this->mailbox->trash($this->string($arguments, 'folder', 'INBOX'), $this->uids($arguments), $this->int($arguments, 'uidvalidity', null));
        $this->audit->record('trash_messages', [
            'from' => $result['from'],
            'to' => $result['to'],
            'uids' => array_column($result['moved'], 'uid'),
        ]);

        return $result;
    }
}
