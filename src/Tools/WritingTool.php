<?php

declare(strict_types=1);

namespace Estafette\Tools;

use Estafette\AuditLog;
use Estafette\Mail\Mailbox;
use Estafette\Mail\Outbox;
use Estafette\Mail\Outgoing;
use Estafette\Mcp\ToolError;

/**
 * Base of the tools that write email. In draft mode (the default) they
 * create a draft in the Drafts folder; direct sending must be enabled by the
 * user ("send" access), and even then the agent may ask for a draft.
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
        return $this->canSend
            ? ' The email is SENT immediately, unless draft_only is true. Only send when the user explicitly asked to send; otherwise prefer a draft.'
            : ' Direct sending is disabled on this mailbox: a draft is created in the Drafts folder, and the user sends it from their mail app.';
    }

    /** @return array<string, mixed> */
    protected function modeProperties(): array
    {
        return $this->canSend
            ? ['draft_only' => ['type' => 'boolean', 'default' => false, 'description' => 'Save as a draft instead of sending.']]
            : [];
    }

    /**
     * @param array<string, mixed> $arguments
     * @return array<string, mixed>
     */
    protected function deliver(Outgoing $message, array $arguments, string $tool, array $context = []): array
    {
        $send = $this->canSend && !$this->bool($arguments, 'draft_only');
        $result = $send ? $this->outbox->send($message) : $this->outbox->saveDraft($message);
        $this->audit->record($tool, $context + [
            'mode' => $result['mode'],
            'to' => $message->to,
            'cc' => $message->cc,
            'bcc' => $message->bcc,
            'subject' => $message->subject,
            'message_id' => $result['message_id'],
        ]);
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
