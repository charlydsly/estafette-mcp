<?php

declare(strict_types=1);

namespace Estafette\Tools;

use Estafette\AuditLog;
use Estafette\Mail\Mailbox;
use Estafette\Mail\Outbox;
use Estafette\Mcp\ToolError;

final class UpdateDraft extends WritingTool
{
    public function __construct(
        Mailbox $mailbox,
        Outbox $outbox,
        AuditLog $audit,
        private readonly SaveDraft $draft,
        private readonly string $storage,
    ) {
        parent::__construct($mailbox, $outbox, $audit, false);
    }

    public function name(): string
    {
        return 'update_draft';
    }

    public function title(): string
    {
        return 'Replace a draft';
    }

    public function description(): string
    {
        return 'Replace a draft after reading it. Supply the exact Drafts folder, UID and UIDVALIDITY and ALL new fields including cc, bcc and attachments (empty arrays clear them). Confirm unknown hidden recipients with the user. Keeps reply headers and moves the previous version to Estafette Versions. Never sends. Check Drafts before retrying.';
    }

    public function annotations(): array
    {
        return ['destructiveHint' => true] + parent::annotations();
    }

    public function inputSchema(): array
    {
        $schema = $this->draft->inputSchema();
        unset($schema['properties']['idempotency_key']);
        $schema['properties'] += [
            'folder' => ['type' => 'string', 'minLength' => 1],
            'uid' => ['type' => 'integer', 'minimum' => 1],
            'uidvalidity' => self::GENERATION,
        ];
        $schema['required'] = array_keys($schema['properties']);

        return $schema;
    }

    public function call(array $arguments): array
    {
        $schema = $this->inputSchema();
        $present = array_filter($arguments, static fn ($value) => $value !== null);
        if (array_diff_key($arguments, $schema['properties']) || array_diff_key($schema['properties'], $present)) {
            throw new ToolError('Provide all draft fields and the exact folder, uid and uidvalidity.');
        }
        $folder = $this->string($arguments, 'folder');
        if ($folder === null) {
            throw new ToolError('Provide the exact Drafts folder.');
        }
        $uid = $this->requiredInt($arguments, 'uid');
        $generation = $this->requiredInt($arguments, 'uidvalidity');
        $message = $this->draft->message($arguments);

        // Serialize edits across PHP workers sharing this installation.
        if (!is_dir($this->storage) && !@mkdir($this->storage, 0700, true) && !is_dir($this->storage)) {
            throw new ToolError('Cannot create storage.');
        }
        $lock = @fopen($this->storage . '/draft.lock', 'c');
        if (!$lock || !flock($lock, LOCK_EX | LOCK_NB)) {
            throw new ToolError('Cannot lock drafts. Refresh Drafts before editing again.');
        }
        try {
            $result = $this->outbox->updateDraft($folder, $uid, $generation, $message);
            $this->audit->record($this->name(), ['mode' => 'draft', 'recipients' => count($message->allRecipients()), 'attachments' => count($message->attachments)]);

            return $result;
        } finally {
            fclose($lock);
        }
    }
}
