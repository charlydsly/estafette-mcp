<?php

declare(strict_types=1);

namespace Estafette\Imap;

/**
 * The result of one tagged command: its untagged data and final status.
 */
final class StatusResponse
{
    /**
     * @param list<list<mixed>> $untagged parsed untagged responses ("*" stripped)
     */
    public function __construct(
        public readonly string $status,
        public readonly string $text,
        public readonly array $untagged,
    ) {
    }

    /**
     * Untagged responses of one type, e.g. "LIST" or "FETCH" (for FETCH and
     * EXISTS the number comes first: ["12", "FETCH", [...]]).
     *
     * @return list<list<mixed>>
     */
    public function ofType(string $type): array
    {
        $out = [];
        foreach ($this->untagged as $tokens) {
            $first = is_string($tokens[0] ?? null) ? strtoupper($tokens[0]) : null;
            $second = is_string($tokens[1] ?? null) ? strtoupper($tokens[1]) : null;
            if ($first === $type || $second === $type) {
                $out[] = $tokens;
            }
        }

        return $out;
    }
}
