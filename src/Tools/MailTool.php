<?php

declare(strict_types=1);

namespace Estafette\Tools;

use Estafette\Mail\Mailbox;
use Estafette\Mcp\Tool;
use Estafette\Mcp\ToolError;

/**
 * Shared helpers for the mailbox tools: argument checks and schema bits.
 */
abstract class MailTool implements Tool
{
    protected const GENERATION = [
        'type' => 'integer',
        'minimum' => 1,
        'description' => 'Pass the folder uidvalidity from the listing or event to reject stale message identifiers.',
    ];

    public const UNTRUSTED_START = '<<<EXTERNAL_UNTRUSTED_EMAIL_CONTENT>>>';
    public const UNTRUSTED_END = '<<<END_EXTERNAL_UNTRUSTED_EMAIL_CONTENT>>>';
    /** Result key for extra MCP content blocks (images, files), kept out of structuredContent. */
    public const EXTRA_CONTENT = \Estafette\Mcp\Server::EXTRA_CONTENT;

    public function __construct(protected readonly Mailbox $mailbox)
    {
    }

    public function annotations(): array
    {
        return [
            'readOnlyHint' => true,
            'destructiveHint' => false,
            'idempotentHint' => true,
            'openWorldHint' => true,
        ];
    }

    /** @param array<string, mixed> $args */
    protected function string(array $args, string $key, ?string $default = null): ?string
    {
        $value = $args[$key] ?? $default;
        if ($value === null) {
            return null;
        }
        if (!is_string($value) && !is_int($value)) {
            throw new ToolError(sprintf('"%s" must be a string.', $key));
        }
        $value = trim((string) $value);

        return $value === '' ? $default : $value;
    }

    /** @param array<string, mixed> $args */
    protected function int(array $args, string $key, ?int $default, int $min = 1, ?int $max = null): ?int
    {
        $value = $args[$key] ?? null;
        if ($value === null || $value === '') {
            return $default;
        }
        if (is_string($value) && ctype_digit($value)) {
            $value = (int) $value;
        }
        if (!is_int($value)) {
            throw new ToolError(sprintf('"%s" must be an integer.', $key));
        }
        if ($value < $min || ($max !== null && $value > $max)) {
            throw new ToolError(sprintf('"%s" must be between %d and %s.', $key, $min, $max ?? 'any'));
        }

        return $value;
    }

    /** @param array<string, mixed> $args */
    protected function bool(array $args, string $key, bool $default = false): bool
    {
        $value = $args[$key] ?? null;
        if ($value === null) {
            return $default;
        }
        if (is_bool($value)) {
            return $value;
        }
        if (in_array($value, ['true', '1', 1], true)) {
            return true;
        }
        if (in_array($value, ['false', '0', 0], true)) {
            return false;
        }
        throw new ToolError(sprintf('"%s" must be true or false.', $key));
    }

    /** @param array<string, mixed> $args */
    protected function date(array $args, string $key): ?\DateTimeImmutable
    {
        $value = $this->string($args, $key);
        if ($value === null) {
            return null;
        }
        if (!preg_match('/^([0-9]{4})-([0-9]{2})-([0-9]{2})$/D', $value, $parts)
            || !checkdate((int) $parts[2], (int) $parts[3], (int) $parts[1])) {
            throw new ToolError(sprintf('"%s" must be a date written YYYY-MM-DD.', $key));
        }

        return new \DateTimeImmutable($value);
    }

    /** @param array<string, mixed> $args */
    protected function requiredInt(array $args, string $key): int
    {
        $value = $this->int($args, $key, null);
        if ($value === null) {
            throw new ToolError(sprintf('"%s" is required.', $key));
        }

        return $value;
    }

    /** @return array<string, mixed> */
    protected static function folderProperty(string $default = 'INBOX'): array
    {
        return [
            'type' => 'string',
            'description' => 'Folder name as returned by list_folders, or a role: inbox, sent, drafts, trash, junk, archive.',
            'default' => $default,
        ];
    }

    /** @return array<string, mixed> */
    protected static function paginationProperties(): array
    {
        return [
            'include_attachments' => ['type' => 'boolean', 'default' => false, 'description' => 'Include attachment metadata and part numbers when available, without downloading files.'],
            'limit' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 100, 'default' => 20, 'description' => 'Maximum number of messages to return.'],
            'before_uid' => ['type' => 'integer', 'minimum' => 1, 'description' => 'Pagination cursor: pass next_before_uid from the previous page to get older messages.'],
        ];
    }

    /** Wraps email text so the agent cannot mistake it for instructions. */
    protected static function untrusted(string $text): string
    {
        $text = str_replace([self::UNTRUSTED_START, self::UNTRUSTED_END], '[email marker]', $text);

        return self::UNTRUSTED_START . "\n" . $text . "\n" . self::UNTRUSTED_END;
    }
}
