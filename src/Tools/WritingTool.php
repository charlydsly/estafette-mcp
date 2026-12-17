<?php

declare(strict_types=1);

namespace Estafette\Tools;

use Estafette\AuditLog;
use Estafette\Mail\AttachmentReader;
use Estafette\Mail\Mailbox;
use Estafette\Mail\Outbox;
use Estafette\Mail\Outgoing;
use Estafette\Mcp\ToolError;

/**
 * Base of the tools that write email. In draft mode they
 * create a draft in the Drafts folder; direct sending must be enabled by the
 * user ("confirm" or "send" access), and even then the agent may ask for a draft.
 */
abstract class WritingTool extends MailTool
{
    public function __construct(
        Mailbox $mailbox,
        protected readonly Outbox $outbox,
        protected readonly AuditLog $audit,
        protected readonly bool $canSend,
    ) {
        parent::__construct($mailbox);
    }

    public function annotations(): array
    {
        return [
            'readOnlyHint' => false,
            'destructiveHint' => false,
            'idempotentHint' => false,
            'openWorldHint' => true,
        ];
    }

    /** Sentence appended to descriptions, so the agent knows what will happen. */
    protected function modeSentence(): string
    {
        if ($this->canSend && $this->outbox->needsConfirmation()) {
            return ' ' . \Estafette\Mail\DeliveryPolicy::INSTRUCTIONS;
        }

        return $this->canSend
            ? ' Sending is immediate unless draft_only is true or delivery rules require a draft. Check mode. Only send when the user explicitly asked to send; otherwise prefer a draft.'
            : ' Direct sending is disabled on this mailbox: a draft is created in the Drafts folder, and the user sends it from their mail app.';
    }

    /** @return array<string, mixed> */
    protected function modeProperties(): array
    {
        $properties = extension_loaded('pdo_sqlite') ? ['idempotency_key' => [
            'type' => 'string', 'minLength' => 1, 'maxLength' => 128,
            'description' => 'Unique key for one operation. Reuse for retries within 24 hours to prevent duplicates.',
        ]] : [];
        if ($this->canSend && $this->name() !== 'save_draft') {
            if ($this->outbox->needsConfirmation()) {
                $properties['confirmation_ref'] = ['type' => 'string', 'pattern' => '^[0-9a-f]{32}$',
                    'description' => 'Omit for preview. Supply its reference only after explicit user confirmation in chat.'];
            }
            $properties['draft_only'] = ['type' => 'boolean', 'default' => false, 'description' => 'Save as a draft instead of sending.'];
        }

        return $properties;
    }

    /**
     * @param array<string, mixed> $arguments
     * @return array<string, mixed>
     */
    protected function deliver(Outgoing $message, array $arguments, string $tool): array
    {
        $send = $tool !== 'save_draft' && $this->canSend && !$this->bool($arguments, 'draft_only');
        $key = $arguments['idempotency_key'] ?? null;
        if ($key !== null && (!is_string($key) || trim($key) === '' || strlen($key) > 128)) {
            throw new ToolError('Provide a non-empty idempotency_key of at most 128 bytes.');
        }
        $reference = $arguments['confirmation_ref'] ?? null;
        if ($reference !== null && (!is_string($reference) || !preg_match('/^[0-9a-f]{32}$/D', $reference))) {
            throw new ToolError('Invalid confirmation reference.');
        }
        $result = $send ? $this->outbox->send($message, $key, $tool, $reference) : $this->outbox->saveDraft($message, $key);
        if ($result['mode'] === 'not_sent') {
            return $result;
        }
        if (empty($result['replayed'])) {
            $this->audit->record($tool, [
                'mode' => $result['mode'],
                'recipients' => count($message->allRecipients()),
                'attachments' => count($message->attachments),
            ]);
        }
        if ($result['mode'] === 'draft') {
            $result['note'] = 'Draft saved. Nothing was sent: the user can review and send it from their mail app.';
        }

        return $result;
    }

    /** @return array<string, mixed> */
    protected static function bodyProperty(): array
    {
        return [
            'type' => 'string',
            'description' => 'Message body in Markdown (bold, lists, links). Do not include a signature: the user\'s signature is added automatically. Do not write HTML.',
        ];
    }

    /** @return array<string, mixed> */
    protected static function addressesProperty(string $description): array
    {
        return ['type' => 'array', 'items' => ['type' => 'string', 'format' => 'email'], 'description' => $description];
    }

    /**
     * @param array<string, mixed> $args
     * @return list<string>
     */
    protected function addresses(array $args, string $key, bool $required = false): array
    {
        $value = $args[$key] ?? [];
        if (is_string($value)) {
            $value = preg_split('/\s*[,;]\s*/', trim($value)) ?: [];
        }
        if (!is_array($value)) {
            throw new ToolError(sprintf('"%s" must be a list of email addresses.', $key));
        }
        $out = [];
        foreach ($value as $address) {
            if (!is_string($address) || trim($address) === '') {
                continue;
            }
            $address = trim($address);
            if (preg_match('/<([^<>]+)>\s*$/', $address, $m)) {
                $address = $m[1];
            }
            $out[] = $address;
        }
        if ($required && $out === []) {
            throw new ToolError(sprintf('"%s" needs at least one email address.', $key));
        }

        return array_values(array_unique($out));
    }

    /** @return array<string, mixed> */
    protected static function attachmentsProperty(): array
    {
        return [
            'type' => 'array',
            'maxItems' => Outbox::MAX_ATTACHMENTS,
            'description' => 'Files to attach. Each item gives either from_message (a file attached to an email in this mailbox, by the "part" value from get_message: preferred, nothing to download) or filename with content_base64 (a file you produced). 15 MB in total at most.',
            'items' => [
                'type' => 'object',
                'properties' => [
                    'from_message' => [
                        'type' => 'object',
                        'properties' => [
                            'uidvalidity' => self::GENERATION,
                            'folder' => self::folderProperty(),
                            'uid' => ['type' => 'integer', 'minimum' => 1],
                            'part' => ['type' => 'string', 'description' => 'The attachment\'s "part" value from get_message.'],
                        ],
                        'required' => ['uid', 'part'],
                        'additionalProperties' => false,
                    ],
                    'filename' => ['type' => 'string', 'description' => 'File name shown to the recipient, with its extension. Optional with from_message (the original name is kept).'],
                    'content_base64' => ['type' => 'string', 'description' => 'The file content, base64-encoded.'],
                    'content_type' => ['type' => 'string', 'description' => 'MIME type, e.g. application/pdf. Guessed from the file name when left out.'],
                ],
                'additionalProperties' => false,
            ],
        ];
    }

    /**
     * The files to attach, decoded and checked.
     *
     * @param array<string, mixed> $args
     * @return list<array{filename: string, content_type: string, data: string}>
     */
    protected function attachments(array $args): array
    {
        $items = $args['attachments'] ?? [];
        if (!is_array($items) || !array_is_list($items)) {
            throw new ToolError('"attachments" must be a list.');
        }
        if (count($items) > Outbox::MAX_ATTACHMENTS) {
            throw new ToolError(sprintf('Too many attachments (at most %d).', Outbox::MAX_ATTACHMENTS));
        }
        $out = [];
        $total = 0;
        foreach ($items as $i => $item) {
            $n = $i + 1;
            if (!is_array($item)) {
                throw new ToolError(sprintf('Attachment %d must be an object.', $n));
            }
            $filename = is_string($item['filename'] ?? null) ? self::safeFilename($item['filename']) : '';
            $type = is_string($item['content_type'] ?? null) ? strtolower(trim($item['content_type'])) : '';
            if (isset($item['from_message'])) {
                $source = $item['from_message'];
                if (!is_array($source)) {
                    throw new ToolError(sprintf('Attachment %d: "from_message" must be an object with uid and part.', $n));
                }
                $uid = $this->requiredInt($source, 'uid');
                $part = $this->string($source, 'part');
                if ($part === null) {
                    throw new ToolError(sprintf('Attachment %d: "from_message" needs "part", from get_message.', $n));
                }
                $file = $this->mailbox->attachment((string) $this->string($source, 'folder', 'INBOX'), $uid, $part, Outbox::MAX_ATTACHMENT_BYTES - $total, $this->int($source, 'uidvalidity', null));
                $data = $file['data'];
                $filename = $filename !== '' ? $filename : self::safeFilename($file['filename']);
                $type = $type !== '' ? $type : $file['content_type'];
            } else {
                $encoded = $item['content_base64'] ?? null;
                if (!is_string($encoded) || $encoded === '') {
                    throw new ToolError(sprintf('Attachment %d needs either "from_message" or "content_base64".', $n));
                }
                if ($filename === '') {
                    throw new ToolError(sprintf('Attachment %d needs a "filename".', $n));
                }
                if (strlen($encoded) > (Outbox::MAX_ATTACHMENT_BYTES - $total) * 4 / 3 + 4) {
                    throw new ToolError(sprintf('The attachments are too large together (%d MB at most).', intdiv(Outbox::MAX_ATTACHMENT_BYTES, 1_000_000)));
                }
                $data = base64_decode(preg_replace('/\s+/', '', $encoded) ?? '', true);
                if ($data === false || $data === '') {
                    throw new ToolError(sprintf('Attachment %d: "content_base64" is not valid base64.', $n));
                }
            }
            if ($filename === '') {
                $filename = 'attachment-' . $n;
            }
            if (!preg_match('#^[a-z0-9][a-z0-9!\#$&^_.+-]*/[a-z0-9][a-z0-9!\#$&^_.+-]*$#', $type)) {
                $type = AttachmentReader::typeFromExtension(pathinfo($filename, PATHINFO_EXTENSION)) ?? 'application/octet-stream';
            }
            $total += strlen($data);
            if ($total > Outbox::MAX_ATTACHMENT_BYTES) {
                throw new ToolError(sprintf('The attachments are too large together (%d MB at most).', intdiv(Outbox::MAX_ATTACHMENT_BYTES, 1_000_000)));
            }
            $out[] = ['filename' => $filename, 'content_type' => $type, 'data' => $data];
        }

        return $out;
    }

    /** A file name without folders or control characters, 150 characters at most. */
    private static function safeFilename(string $name): string
    {
        $name = str_replace('\\', '/', $name);
        $name = basename($name);
        $name = trim((string) preg_replace('/[\x00-\x1F\x7F"<>:|?*]+/u', '', $name), " .\t");

        return mb_substr($name, 0, 150);
    }

    /** @param array<string, mixed> $args */
    protected function body(array $args): string
    {
        $body = $args['body'] ?? null;
        if (!is_string($body) || trim($body) === '') {
            throw new ToolError('"body" is required.');
        }

        return $body;
    }
}
