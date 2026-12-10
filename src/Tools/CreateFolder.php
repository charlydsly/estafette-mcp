<?php

declare(strict_types=1);

namespace Estafette\Tools;

use Estafette\Mcp\ToolError;

final class CreateFolder extends SortingTool
{
    public function name(): string
    {
        return 'create_folder';
    }

    public function title(): string
    {
        return 'Create a folder';
    }

    public function description(): string
    {
        return 'Creates a folder, at the top level or inside a parent folder. The server layout is respected (on cPanel hosts, top-level folders live under INBOX). Returns the exact name to use with move_messages.';
    }

    public function annotations(): array
    {
        return ['idempotentHint' => false] + parent::annotations();
    }

    public function inputSchema(): array
    {
        return [
            'type' => 'object',
            'properties' => [
                'name' => ['type' => 'string', 'description' => 'New folder name, e.g. "Prospects".'],
                'parent' => ['type' => 'string', 'description' => 'Optional parent folder name or role.'],
            ],
            'required' => ['name'],
            'additionalProperties' => false,
        ];
    }

    public function call(array $arguments): array
    {
        $name = $this->string($arguments, 'name');
        if ($name === null) {
            throw new ToolError('"name" is required.');
        }
        $result = $this->mailbox->createFolder($name, $this->string($arguments, 'parent'));
        $this->audit->record('create_folder', ['folder' => $result['created']]);

        return $result;
    }
}
