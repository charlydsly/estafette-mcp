<?php

declare(strict_types=1);

namespace Estafette\Tools;

use Estafette\Imap\SearchQuery;
use Estafette\Mcp\ToolError;

final class SearchMessages extends MailTool
{
    public function name(): string
    {
        return 'search_messages';
    }

    public function title(): string
    {
        return 'Search messages';
    }

    public function description(): string
    {
        return 'Searches one folder on the mail server. All given filters must match. Text matching depends on the IMAP server. Prefer full addresses. Results are newest first, without the body; use get_message to read one.';
    }

    public function inputSchema(): array
    {
        return [
            'type' => 'object',
            'properties' => [
                'folder' => self::folderProperty(),
                'from' => ['type' => 'string', 'description' => 'Sender address or name contains this text.'],
                'to' => ['type' => 'string', 'description' => 'A recipient (To or Cc) contains this text.'],
                'subject' => ['type' => 'string', 'description' => 'Subject contains this text.'],
                'text' => ['type' => 'string', 'description' => 'Headers or body contain this text.'],
                'body' => ['type' => 'string', 'description' => 'Body contains this text.'],
                'cc' => ['type' => 'string', 'description' => 'Cc contains this text.'],
                'message_id' => ['type' => 'string', 'description' => 'Message-ID header contains this text.'],
                'answered' => ['type' => 'boolean', 'description' => 'Match messages with (true) or without (false) the IMAP Answered flag.'],
                'larger_than' => ['type' => 'integer', 'minimum' => 0, 'maximum' => 4294967295, 'description' => 'Message size in bytes, exclusive lower bound.'],
                'smaller_than' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 4294967295, 'description' => 'Message size in bytes, exclusive upper bound.'],
                'count_only' => ['type' => 'boolean', 'default' => false, 'description' => 'Return only the total for this folder and filters. Omit pagination and attachment options.'],
                'since' => ['type' => 'string', 'format' => 'date', 'description' => 'Received on or after this day (YYYY-MM-DD).'],
                'before' => ['type' => 'string', 'format' => 'date', 'description' => 'Received before this day (YYYY-MM-DD), that day excluded.'],
                'unread_only' => ['type' => 'boolean', 'default' => false],
                'flagged_only' => ['type' => 'boolean', 'default' => false],
            ] + self::paginationProperties(),
            'additionalProperties' => false,
        ];
    }

    public function call(array $arguments): array
    {
        $query = new SearchQuery();
        foreach (['from' => 'from', 'cc' => 'cc', 'subject' => 'subject', 'body' => 'body', 'text' => 'fullText'] as $key => $method) {
            if (($value = $this->string($arguments, $key)) !== null) {
                $query->$method($value);
            }
        }
        if (($to = $this->string($arguments, 'to')) !== null) {
            $query->anyOf([(new SearchQuery())->to($to), (new SearchQuery())->cc($to)]);
        }
        if (($id = $this->string($arguments, 'message_id')) !== null) {
            $query->header('Message-ID', $id);
        }
        $since = $this->date($arguments, 'since');
        $before = $this->date($arguments, 'before');
        if ($since !== null && $before !== null && $since >= $before) {
            throw new ToolError('"since" must be earlier than "before".');
        }
        if ($since !== null) {
            $query->since($since);
        }
        if ($before !== null) {
            $query->before($before);
        }
        $larger = $this->int($arguments, 'larger_than', null, 0, 4294967295);
        $smaller = $this->int($arguments, 'smaller_than', null, 1, 4294967295);
        if ($larger !== null && $smaller !== null && $larger + 1 >= $smaller) {
            throw new ToolError('The exclusive size bounds must allow at least one message size.');
        }
        if ($larger !== null) {
            $query->larger($larger);
        }
        if ($smaller !== null) {
            $query->smaller($smaller);
        }
        if (isset($arguments['answered'])) {
            $query->answered($this->bool($arguments, 'answered'));
        }
        if ($this->bool($arguments, 'unread_only')) {
            $query->unseen();
        }
        if ($this->bool($arguments, 'flagged_only')) {
            $query->flagged();
        }
        $folder = $this->string($arguments, 'folder', 'INBOX');
        if ($this->bool($arguments, 'count_only')) {
            if (isset($arguments['before_uid']) || $this->bool($arguments, 'include_attachments')) {
                throw new ToolError('Omit before_uid and include_attachments with count_only.');
            }

            return $this->mailbox->countMessages($folder, $query);
        }
        if ($query->isEmpty()) {
            throw new ToolError('Give at least one filter, or use list_messages.');
        }

        return $this->mailbox->search(
            $folder,
            $query,
            $this->int($arguments, 'limit', 20, 1, 100),
            $this->int($arguments, 'before_uid', null, 1, 4294967295),
            $this->bool($arguments, 'include_attachments'),
        );
    }
}
