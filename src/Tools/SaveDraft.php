<?php

declare(strict_types=1);

namespace Estafette\Tools;

use Estafette\Mail\Outgoing;
use Estafette\Mcp\ToolError;

final class SaveDraft extends WritingTool
{
    public function name(): string
    {
        return 'save_draft';
    }

    public function title(): string
    {
        return 'Save a draft';
    }

    public function description(): string
    {
        return 'Writes a new email and saves it in the Drafts folder without sending it. The body is Markdown; the user\'s HTML signature is added automatically.';
    }

    public function inputSchema(): array
    {
        return [
            'type' => 'object',
            'properties' => [
                'to' => self::addressesProperty('Recipients.'),
                'cc' => self::addressesProperty('Copy recipients.'),
                'bcc' => self::addressesProperty('Hidden copy recipients.'),
                'subject' => ['type' => 'string'],
                'body' => self::bodyProperty(),
                'attachments' => self::attachmentsProperty(),
            ] + $this->modeProperties(),
            'required' => ['to', 'subject', 'body'],
            'additionalProperties' => false,
        ];
    }

    public function call(array $arguments): array
    {
        return $this->deliver($this->message($arguments), $arguments, 'save_draft');
    }

    /** @param array<string, mixed> $arguments */
    public function message(array $arguments): Outgoing
    {
        $subject = $this->string($arguments, 'subject');
        if ($subject === null) {
            throw new ToolError('"subject" is required.');
        }

        return new Outgoing(
            to: $this->addresses($arguments, 'to', true),
            subject: $subject,
            markdown: $this->body($arguments),
            cc: $this->addresses($arguments, 'cc'),
            bcc: $this->addresses($arguments, 'bcc'),
            attachments: $this->attachments($arguments),
        );
    }
}
