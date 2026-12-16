<?php

declare(strict_types=1);

namespace Estafette\Imap;

/**
 * Builds UID SEARCH keys from simple filters, with UTF-8 literals when needed.
 */
final class SearchQuery
{
    /** @var list<string|Literal> */
    private array $keys = [];
    private bool $utf8 = false;

    public function from(string $value): self
    {
        return $this->text('FROM', $value);
    }

    public function to(string $value): self
    {
        return $this->text('TO', $value);
    }

    public function cc(string $value): self
    {
        return $this->text('CC', $value);
    }

    public function subject(string $value): self
    {
        return $this->text('SUBJECT', $value);
    }

    /** Searches headers and body. */
    public function fullText(string $value): self
    {
        return $this->text('TEXT', $value);
    }

    public function body(string $value): self
    {
        return $this->text('BODY', $value);
    }

    public function header(string $field, string $value): self
    {
        $this->keys[] = 'HEADER';
        $this->keys[] = strtoupper(preg_replace('/[^A-Za-z0-9-]/', '', $field) ?? '');
        $this->keys[] = $this->string($value);

        return $this;
    }

    /** Messages received on or after this day. */
    public function since(\DateTimeInterface $date): self
    {
        $this->keys[] = 'SINCE';
        $this->keys[] = $date->format('j-M-Y');

        return $this;
    }

    /** Messages received strictly before this day. */
    public function before(\DateTimeInterface $date): self
    {
        $this->keys[] = 'BEFORE';
        $this->keys[] = $date->format('j-M-Y');

        return $this;
    }

    public function unseen(): self
    {
        $this->keys[] = 'UNSEEN';

        return $this;
    }

    public function seen(): self
    {
        $this->keys[] = 'SEEN';

        return $this;
    }

    public function flagged(): self
    {
        $this->keys[] = 'FLAGGED';

        return $this;
    }

    public function answered(bool $answered = true): self
    {
        $this->keys[] = $answered ? 'ANSWERED' : 'UNANSWERED';

        return $this;
    }

    public function larger(int $bytes): self
    {
        $this->keys[] = 'LARGER';
        $this->keys[] = (string) $bytes;

        return $this;
    }

    public function smaller(int $bytes): self
    {
        $this->keys[] = 'SMALLER';
        $this->keys[] = (string) $bytes;

        return $this;
    }

    /** Restricts to UIDs strictly below $uid (pagination cursor). */
    public function uidBelow(int $uid): self
    {
        $this->keys[] = 'UID';
        $this->keys[] = $uid > 1 ? '1:' . ($uid - 1) : '0';

        return $this;
    }

    /** Restricts to UIDs strictly above $uid (new-mail cursor). */
    public function uidAbove(int $uid): self
    {
        $this->keys[] = 'UID';
        $this->keys[] = ($uid + 1) . ':*';

        return $this;
    }

    /**
     * Matches any of the given queries (nested IMAP OR).
     *
     * @param list<SearchQuery> $queries
     */
    public function anyOf(array $queries): self
    {
        $queries = array_values(array_filter($queries, static fn (self $q) => $q->keys !== []));
        if ($queries === []) {
            return $this;
        }
        $this->keys = array_merge($this->keys, self::orTree($queries));
        foreach ($queries as $query) {
            $this->utf8 = $this->utf8 || $query->utf8;
        }

        return $this;
    }

    /** @return list<string|Literal> */
    public function keys(): array
    {
        return $this->keys === [] ? ['ALL'] : $this->keys;
    }

    public function needsUtf8(): bool
    {
        return $this->utf8;
    }

    public function isEmpty(): bool
    {
        return $this->keys === [];
    }

    /**
     * @param list<SearchQuery> $queries
     * @return list<string|Literal>
     */
    private static function orTree(array $queries): array
    {
        if (count($queries) === 1) {
            return self::group($queries[0]);
        }
        $first = array_shift($queries);

        return array_merge(['OR'], self::group($first), self::orTree($queries));
    }

    /** @return list<string|Literal> */
    private static function group(self $query): array
    {
        if (count($query->keys) <= 3 && !in_array('OR', $query->keys, true)) {
            // A single key (with its arguments) needs no parentheses.
            return self::isSingleKey($query->keys) ? $query->keys : self::paren($query->keys);
        }

        return self::paren($query->keys);
    }

    /** @param list<string|Literal> $keys */
    private static function isSingleKey(array $keys): bool
    {
        $first = is_string($keys[0]) ? $keys[0] : '';
        $arity = match ($first) {
            'HEADER' => 3,
            'UNSEEN', 'SEEN', 'FLAGGED', 'ANSWERED', 'UNANSWERED', 'ALL' => 1,
            default => 2,
        };

        return count($keys) === $arity;
    }

    /**
     * @param list<string|Literal> $keys
     * @return list<string|Literal>
     */
    private static function paren(array $keys): array
    {
        // Parentheses glue to the first and last tokens; literals keep their own place.
        $out = ['('];
        foreach ($keys as $key) {
            $out[] = $key;
        }
        $out[] = ')';

        return $out;
    }

    private function text(string $key, string $value): self
    {
        $this->keys[] = $key;
        $this->keys[] = $this->string($value);

        return $this;
    }

    private function string(string $value): string|Literal
    {
        $value = str_replace(["\r", "\n"], ' ', $value);
        if (preg_match('/^[\x20-\x7e]*$/', $value) === 1) {
            return '"' . addcslashes($value, '"\\') . '"';
        }
        $this->utf8 = true;

        return new Literal($value);
    }
}
