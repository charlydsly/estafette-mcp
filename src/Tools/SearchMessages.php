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
        return 'Searches one folder on the mail server. All given filters must match. Text filters are case-insensitive substrings. Results are newest first, without the body; use get_message to read one.';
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
        $hasFilter = false;
        if (($from = $this->string($arguments, 'from')) !== null) {
            $query->from($from);
            $hasFilter = true;
        }
        if (($to = $this->string($arguments, 'to')) !== null) {
            $query->anyOf([(new SearchQuery())->to($to), (new SearchQuery())->cc($to)]);
            $hasFilter = true;
        }
        if (($subject = $this->string($arguments, 'subject')) !== null) {
            $query->subject($subject);
            $hasFilter = true;
        }
        if (($text = $this->string($arguments, 'text')) !== null) {
            $query->fullText($text);
            $hasFilter = true;
        }
        if (($since = $this->date($arguments, 'since')) !== null) {
            $query->since($since);
            $hasFilter = true;
        }
        if (($before = $this->date($arguments, 'before')) !== null) {
            $query->before($before);
            $hasFilter = true;
        }
        if ($this->bool($arguments, 'unread_only')) {
            $query->unseen();
            $hasFilter = true;
        }
        if ($this->bool($arguments, 'flagged_only')) {
            $query->flagged();
            $hasFilter = true;
        }
        if (!$hasFilter) {
            throw new ToolError('Give at least one filter (from, to, subject, text, since, before, unread_only, flagged_only), or use list_messages.');
        }

        return $this->mailbox->search(
            $this->string($arguments, 'folder', 'INBOX'),
            $query,
            $this->int($arguments, 'limit', 20, 1, 100),
            $this->int($arguments, 'before_uid', null),
        );
    }
}
