<?php

declare(strict_types=1);

namespace Estafette\Mail;

/**
 * An email the agent wants to write, before composition.
 * The body is Markdown: Estafette turns it into HTML and plain text.
 */
final class Outgoing
{
    /**
     * @param list<string> $to
     * @param list<string> $cc
     * @param list<string> $bcc
     * @param list<string> $references Message-IDs, without angle brackets
     * @param array{header: string, text: string, forward?: bool}|null $quoted original message shown under the reply (forward: copied without quote marks)
     * @param list<array{filename: string, content_type: string, data: string}> $attachments
     */
    public function __construct(
        public readonly array $to,
        public readonly string $subject,
        public readonly string $markdown,
        public readonly array $cc = [],
        public readonly array $bcc = [],
        public readonly ?string $inReplyTo = null,
        public readonly array $references = [],
        public readonly ?array $quoted = null,
        public readonly array $attachments = [],
    ) {
    }

    /**
     * The same message with more attachments.
     *
     * @param list<array{filename: string, content_type: string, data: string}> $attachments
     */
    public function withAttachments(array $attachments): self
    {
        if ($attachments === []) {
            return $this;
        }

        return new self($this->to, $this->subject, $this->markdown, $this->cc, $this->bcc, $this->inReplyTo, $this->references, $this->quoted, [...$this->attachments, ...$attachments]);
    }

    /** Total size of the attachments, in bytes. */
    public function attachmentBytes(): int
    {
        return array_sum(array_map(static fn (array $a): int => strlen($a['data']), $this->attachments));
    }

    /** @return list<string> */
    public function allRecipients(): array
    {
        return array_values(array_unique(array_merge($this->to, $this->cc, $this->bcc)));
    }
}
