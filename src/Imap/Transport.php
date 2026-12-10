<?php

declare(strict_types=1);

namespace Estafette\Imap;

/**
 * Byte stream to an IMAP server. Abstracted so tests can replay a scripted server.
 */
interface Transport
{
    /** Reads one line, CRLF included. */
    public function readLine(): string;

    /** Reads exactly $length bytes (used for IMAP literals). */
    public function readBytes(int $length): string;

    public function write(string $data): void;

    /** Upgrades the connection to TLS (STARTTLS). */
    public function enableTls(): void;

    public function close(): void;

    /** Waits until data can be read, for at most $seconds. */
    public function waitReadable(float $seconds): bool;
}
