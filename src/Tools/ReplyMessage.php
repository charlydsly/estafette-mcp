<?php

declare(strict_types=1);

namespace Estafette\Tools;

final class ReplyMessage extends WritingTool
{
    public function name(): string
    {
        return 'reply_message';
    }

    public function title(): string
    {
        return 'Reply to an email';
    }

    public function description(): string
    {
        return 'Replies to a message (to the sender, or to everyone with reply_all), in the same conversation: subject "Re:", threading headers and the original quoted below. The body is Markdown; the signature is added automatically.' . $this->modeSentence();
    }

    public function inputSchema(): array
    {
        return [
            'type' => 'object',
            'properties' => [
                'uidvalidity' => self::GENERATION,
                'folder' => self::folderProperty(),
                'uid' => ['type' => 'integer', 'minimum' => 1, 'description' => 'The message to reply to.'],
                'body' => self::bodyProperty(),
                'reply_all' => ['type' => 'boolean', 'default' => false, 'description' => 'Also reply to the other recipients.'],
                'cc' => self::addressesProperty('Extra copy recipients.'),
                'include_original_attachments' => ['type' => 'boolean', 'default' => false, 'description' => 'Attach the original message\'s files again (replies usually leave them out).'],
                'attachments' => self::attachmentsProperty(),
            ] + $this->modeProperties(),
            'required' => ['uid', 'body'],
            'additionalProperties' => false,
        ];
    }

    public function call(array $arguments): array
    {
        $folder = $this->string($arguments, 'folder', 'INBOX');
        $uid = $this->requiredInt($arguments, 'uid');
        $attachments = $this->attachments($arguments);
        $message = $this->outbox->reply(
            $folder,
            $uid,
            $this->body($arguments),
            $this->bool($arguments, 'reply_all'),
            $this->addresses($arguments, 'cc'),
            $this->bool($arguments, 'include_original_attachments'),
            $this->int($arguments, 'uidvalidity', null),
        )->withAttachments($attachments);

        return $this->deliver($message, $arguments, 'reply_message');
    }
}
