<?php

declare(strict_types=1);

namespace Estafette\Tests\Support;

use Estafette\Imap\Transport;

/**
 * Scripted IMAP server for unit tests.
 *
 * Each rule maps a command pattern (matched against "COMMAND args", without
 * the tag) to the server lines to send back; "{tag}" is replaced by the tag.
 */
final class FakeTransport implements Transport
{
    private string $buffer;
    /** @var list<array{0: string, 1: ?string}> */
    private array $rules = [];
    /** @var list<string> */
    public array $commands = [];
    private string $pending = '';

    public function __construct(string $greeting = "* OK [CAPABILITY IMAP4rev1 LITERAL+ AUTH=PLAIN SASL-IR] ready\r\n")
    {
        $this->buffer = $greeting;
    }

    public function on(string $pattern, ?string $response): self
    {
        $this->rules[] = [$pattern, $response];

        return $this;
    }

    public function readLine(): string
    {
        $pos = strpos($this->buffer, "\n");
        if ($pos === false) {
            throw new \RuntimeException("FakeTransport: no more data. Commands so far:\n" . implode("\n", $this->commands));
        }
        $line = substr($this->buffer, 0, $pos + 1);
        $this->buffer = substr($this->buffer, $pos + 1);

        return $line;
    }

    public function readBytes(int $length): string
    {
        $data = substr($this->buffer, 0, $length);
        $this->buffer = substr($this->buffer, $length);

        return $data;
    }

    public function write(string $data): void
    {
        $this->pending .= $data;
        if (!str_ends_with($this->pending, "\r\n")) {
            return;
        }
        // A synchronizing literal waits for "+": answer it and keep collecting.
        if (preg_match('/\{\d+\}\r\n$/', $this->pending)) {
            $this->buffer .= "+ go ahead\r\n";

            return;
        }
        $command = $this->pending;
        $this->pending = '';
        [$tag, $rest] = explode(' ', rtrim($command, "\r\n"), 2) + [1 => ''];
        $this->commands[] = $rest;
        foreach ($this->rules as [$pattern, $response]) {
            if (preg_match($pattern, $rest)) {
                if ($response === null) {
                    throw new \Estafette\Imap\ConnectionException('Lost acknowledgement');
                }
                $this->buffer .= str_replace('{tag}', $tag, $response);

                return;
            }
        }
        $this->buffer .= $tag . " BAD unexpected command in test\r\n";
    }

    public function enableTls(): void
    {
    }

    public function waitReadable(float $seconds): bool
    {
        return $this->buffer !== '';
    }

    /** Lines the server sends on its own (for IDLE). */
    public function push(string $lines): void
    {
        $this->buffer .= $lines;
    }

    public function close(): void
    {
    }
}
