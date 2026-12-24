<?php

declare(strict_types=1);

namespace Estafette\Imap;

/**
 * Turns one IMAP response (literals included) into PHP values.
 *
 * - atoms and strings (quoted or literal) become PHP strings;
 * - NIL becomes null;
 * - parenthesized lists become arrays.
 *
 * Atoms keep their bracketed sections whole, so `BODY[HEADER.FIELDS (FROM)]`
 * stays one token.
 */
final class ResponseParser
{
    private string $data = '';
    private int $pos = 0;
    private int $length = 0;

    /** @return list<mixed> */
    public function parse(string $response): array
    {
        $this->data = $response;
        $this->pos = 0;
        $this->length = strlen($response);

        $tokens = [];
        while (true) {
            $this->skipSpaces();
            if ($this->pos >= $this->length || $this->peek() === "\r" || $this->peek() === "\n") {
                break;
            }
            if ($this->peek() === ')') {
                // Unbalanced parenthesis from a broken server: ignore it.
                $this->pos++;
                continue;
            }
            $tokens[] = $this->value();
        }

        return $tokens;
    }

    private function value(int $depth = 0): mixed
    {
        $char = $this->peek();

        return match ($char) {
            '(' => $this->parseList($depth + 1),
            '"' => $this->quoted(),
            '{' => $this->literal(),
            default => $this->atom(),
        };
    }

    /** @return list<mixed> */
    private function parseList(int $depth): array
    {
        if ($depth > 128) {
            throw new ImapException('IMAP response nested too deeply.');
        }
        $this->pos++; // (
        $items = [];
        while (true) {
            $this->skipSpaces();
            if ($this->pos >= $this->length) {
                return $items;
            }
            $char = $this->peek();
            if ($char === ')') {
                $this->pos++;

                return $items;
            }
            if ($char === "\r" || $char === "\n") {
                // Truncated response: return what we have.
                return $items;
            }
            $items[] = $this->value($depth);
        }
    }

    private function quoted(): string
    {
        $this->pos++; // opening quote
        $out = '';
        while ($this->pos < $this->length) {
            $char = $this->data[$this->pos];
            if ($char === '\\' && $this->pos + 1 < $this->length) {
                $out .= $this->data[$this->pos + 1];
                $this->pos += 2;
                continue;
            }
            if ($char === '"') {
                $this->pos++;

                return $out;
            }
            $out .= $char;
            $this->pos++;
        }

        return $out;
    }

    private function literal(): string
    {
        $end = strpos($this->data, '}', $this->pos);
        if ($end === false) {
            return $this->atom();
        }
        $length = substr($this->data, $this->pos + 1, $end - $this->pos - 1);
        if (!preg_match('/^\d+\+?$/D', $length)) {
            throw new ImapException('Invalid IMAP literal length.');
        }
        $size = (int) $length;
        $this->pos = $end + 1;
        if (substr($this->data, $this->pos, 2) === "\r\n") {
            $this->pos += 2;
        } elseif (($this->data[$this->pos] ?? '') === "\n") {
            $this->pos++;
        }
        if ($size > $this->length - $this->pos) {
            throw new ImapException('Truncated IMAP literal.');
        }
        $value = substr($this->data, $this->pos, $size);
        $this->pos += $size;

        return $value;
    }

    private function atom(): ?string
    {
        $start = $this->pos;
        $depth = 0;
        while ($this->pos < $this->length) {
            $char = $this->data[$this->pos];
            if ($char === '[') {
                $depth++;
            } elseif ($char === ']') {
                $depth = max(0, $depth - 1);
            } elseif ($depth === 0 && ($char === ' ' || $char === '(' || $char === ')' || $char === '{' || $char === "\r" || $char === "\n")) {
                // "{" cannot be part of an atom: some servers glue a literal to it ("BODY[]<0>{581}").
                break;
            } elseif ($char === "\r" || $char === "\n") {
                break;
            }
            $this->pos++;
        }
        $atom = substr($this->data, $start, $this->pos - $start);
        if ($atom === '' && $this->pos < $this->length) {
            // Never loop forever on an unexpected character.
            $this->pos++;
        }

        return strcasecmp($atom, 'NIL') === 0 ? null : $atom;
    }

    private function skipSpaces(): void
    {
        while ($this->pos < $this->length && $this->data[$this->pos] === ' ') {
            $this->pos++;
        }
    }

    private function peek(): string
    {
        return $this->data[$this->pos] ?? '';
    }
}
