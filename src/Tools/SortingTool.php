<?php

declare(strict_types=1);

namespace Estafette\Tools;

use Estafette\AuditLog;
use Estafette\Mail\Mailbox;
use Estafette\Mcp\ToolError;

/**
 * Base of the tools that change the mailbox: they are logged and never
 * delete anything permanently.
 */
abstract class SortingTool extends MailTool
{
    public function __construct(Mailbox $mailbox, protected readonly AuditLog $audit)
    {
        parent::__construct($mailbox);
    }

    public function annotations(): array
    {
        return [
            'readOnlyHint' => false,
            'destructiveHint' => false,
            'idempotentHint' => $this instanceof MarkMessages,
            'openWorldHint' => true,
        ];
    }

    /**
     * @param array<string, mixed> $args
     * @return list<int>
     */
    protected function uids(array $args): array
    {
        $value = $args['uids'] ?? null;
        if (is_int($value)) {
            $value = [$value];
        }
        if (!is_array($value) || $value === []) {
            throw new ToolError('"uids" must be a non-empty list of message uids.');
        }
        if (count($value) > 100) {
            throw new ToolError('At most 100 messages per call.');
        }
        $uids = [];
        foreach ($value as $uid) {
            if (is_string($uid) && ctype_digit($uid)) {
                $uid = (int) $uid;
            }
            if (!is_int($uid) || $uid < 1) {
                throw new ToolError('"uids" must contain positive integers.');
            }
            $uids[] = $uid;
        }

        return array_values(array_unique($uids));
    }

    /** @return array<string, mixed> */
    protected static function uidsProperty(): array
    {
        return [
            'type' => 'array',
            'items' => ['type' => 'integer', 'minimum' => 1],
            'minItems' => 1,
            'maxItems' => 100,
            'description' => 'Message uids from list_messages or search_messages, all in the same folder.',
        ];
    }
}
