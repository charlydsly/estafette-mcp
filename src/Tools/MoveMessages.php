<?php

declare(strict_types=1);

namespace Estafette\Tools;

use Estafette\Mcp\ToolError;

final class MoveMessages extends SortingTool
{
    public function name(): string
    {
        return 'move_messages';
    }

    public function title(): string
    {
        return 'Move messages';
    }

    public function description(): string
    {
        return 'Moves messages to another folder (by name or role, e.g. "archive"). Returns the new uids in the destination when the server reports them. Use create_folder first if the destination does not exist.';
    }

    public function inputSchema(): array
    {
        return [
            'type' => 'object',
            'properties' => [
                'uidvalidity' => self::GENERATION,
                'folder' => self::folderProperty() + ['description' => 'Folder the messages are in.'],
                'uids' => self::uidsProperty(),
                'destination' => ['type' => 'string', 'description' => 'Destination folder name or role (archive, junk, inbox…).'],
            ],
            'required' => ['uids', 'destination'],
            'additionalProperties' => false,
        ];
    }

    public function call(array $arguments): array
    {
        $destination = $this->string($arguments, 'destination');
        if ($destination === null) {
            throw new ToolError('"destination" is required.');
        }
        $result = $this->mailbox->move($this->string($arguments, 'folder', 'INBOX'), $this->uids($arguments), $destination, $this->int($arguments, 'uidvalidity', null));
        $this->audit->record('move_messages', [
            'from' => $result['from'],
            'to' => $result['to'],
            'uids' => array_column($result['moved'], 'uid'),
        ]);

        return $result;
    }
}
