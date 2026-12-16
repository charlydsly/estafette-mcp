<?php

declare(strict_types=1);

namespace Estafette\Tools;

final class ForwardMessage extends WritingTool
{
    public function name(): string
    {
        return 'forward_message';
    }

    public function title(): string
    {
        return 'Forward an email';
    }

    public function description(): string
    {
        return 'Forwards a message with its attachments (unless include_attachments is false), plus any files given in attachments: subject "Fwd:", your note on top, the original below. The body is Markdown; the signature is added automatically.' . $this->modeSentence();
    }

    public function inputSchema(): array
    {
        return [
            'type' => 'object',
            'properties' => [
                'uidvalidity' => self::GENERATION,
                'folder' => self::folderProperty(),
                'uid' => ['type' => 'integer', 'minimum' => 1, 'description' => 'The message to forward.'],
                'to' => self::addressesProperty('Recipients.'),
                'cc' => self::addressesProperty('Copy recipients.'),
                'body' => self::bodyProperty() + ['default' => ''],
                'include_attachments' => ['type' => 'boolean', 'default' => true, 'description' => 'Attach the original message\'s files.'],
                'attachments' => self::attachmentsProperty(),
            ] + $this->modeProperties(),
            'required' => ['uid', 'to'],
            'additionalProperties' => false,
        ];
    }

    public function call(array $arguments): array
    {
        $folder = $this->string($arguments, 'folder', 'INBOX');
        $uid = $this->requiredInt($arguments, 'uid');
        $body = is_string($arguments['body'] ?? null) ? $arguments['body'] : '';
        $attachments = $this->attachments($arguments);
        $message = $this->outbox->forward(
            $folder,
            $uid,
            $this->addresses($arguments, 'to', true),
            $body,
            $this->addresses($arguments, 'cc'),
            $this->bool($arguments, 'include_attachments', true),
            $this->int($arguments, 'uidvalidity', null),
        )->withAttachments($attachments);

        return $this->deliver($message, $arguments, 'forward_message');
    }
}
