<?php

declare(strict_types=1);

namespace Estafette\Mail;

use ZBateson\MailMimeParser\Header\AddressHeader;
use ZBateson\MailMimeParser\Header\DateHeader;
use ZBateson\MailMimeParser\Header\HeaderConsts;
use ZBateson\MailMimeParser\IMessage;
use ZBateson\MailMimeParser\Message;

/**
 * Wraps zbateson/mail-mime-parser: decoded headers, readable body, attachments.
 */
final class MessageParser
{
    public static function parse(string $raw): IMessage
    {
        return Message::from($raw, false);
    }

    /**
     * @return array{message_id: ?string, date: ?string, from: ?array{name: ?string, email: string}, reply_to: list<array{name: ?string, email: string}>, to: list<array{name: ?string, email: string}>, cc: list<array{name: ?string, email: string}>, subject: string, in_reply_to: ?string, references: list<string>, content_type: ?string}
     */
    public static function headers(IMessage $message): array
    {
        $from = self::addresses($message, HeaderConsts::FROM);

        return [
            'message_id' => self::messageId($message->getHeaderValue(HeaderConsts::MESSAGE_ID)),
            'date' => self::date($message),
            'from' => $from[0] ?? null,
            'reply_to' => self::addresses($message, HeaderConsts::REPLY_TO),
            'to' => self::addresses($message, HeaderConsts::TO),
            'cc' => self::addresses($message, HeaderConsts::CC),
            'subject' => Text::utf8(trim((string) $message->getSubject())),
            'in_reply_to' => self::messageId($message->getHeaderValue(HeaderConsts::IN_REPLY_TO)),
            'references' => self::messageIds(self::rawHeader($message, 'References')),
            'content_type' => $message->getHeaderValue(HeaderConsts::CONTENT_TYPE),
        ];
    }

    /**
     * @return array{text: string, source: string, html_available: bool}
     */
    public static function body(IMessage $message): array
    {
        $text = $message->getTextContent();
        $html = $message->getHtmlContent();
        if ($text !== null && trim($text) !== '') {
            return ['text' => Text::tidy(Text::utf8($text)), 'source' => 'text/plain', 'html_available' => $html !== null];
        }
        if ($html !== null) {
            return ['text' => HtmlToText::convert(Text::utf8($html)), 'source' => 'text/html', 'html_available' => true];
        }

        return ['text' => '', 'source' => 'none', 'html_available' => false];
    }

    /**
     * @return list<array{filename: string, content_type: string, size: int, inline: bool}>
     */
    public static function attachments(IMessage $message): array
    {
        $out = [];
        foreach ($message->getAllAttachmentParts() as $index => $part) {
            $filename = $part->getFilename();
            $size = 0;
            try {
                $stream = $part->getContentStream();
                $size = $stream?->getSize() ?? strlen((string) $part->getContent());
            } catch (\Throwable) {
                // A truncated or broken part: report it without a size.
            }
            $out[] = [
                'filename' => Text::utf8($filename !== null && $filename !== '' ? $filename : 'attachment-' . ($index + 1)),
                'content_type' => (string) $part->getContentType(),
                'size' => (int) $size,
                'inline' => strtolower((string) $part->getContentDisposition()) === 'inline',
            ];
        }

        return $out;
    }

    /** @return list<array{name: ?string, email: string}> */
    private static function addresses(IMessage $message, string $name): array
    {
        $header = $message->getHeader($name);
        if (!$header instanceof AddressHeader) {
            return [];
        }
        $out = [];
        foreach ($header->getAddresses() as $address) {
            $email = trim((string) $address->getEmail());
            if ($email === '') {
                continue;
            }
            $display = trim((string) $address->getName());
            $out[] = ['name' => $display !== '' ? Text::utf8($display) : null, 'email' => Text::utf8($email)];
        }

        return $out;
    }

    private static function date(IMessage $message): ?string
    {
        $header = $message->getHeader(HeaderConsts::DATE);
        if ($header instanceof DateHeader && $header->getDateTime() !== null) {
            return $header->getDateTime()->format(\DateTimeInterface::ATOM);
        }

        return null;
    }

    private static function rawHeader(IMessage $message, string $name): ?string
    {
        $header = $message->getHeader($name);

        return $header?->getRawValue();
    }

    private static function messageId(?string $value): ?string
    {
        $ids = self::messageIds($value);

        return $ids[0] ?? null;
    }

    /** @return list<string> */
    private static function messageIds(?string $value): array
    {
        if ($value === null || trim($value) === '') {
            return [];
        }
        if (preg_match_all('/<([^<>\s]+)>/', $value, $m) && $m[1] !== []) {
            return array_values(array_unique($m[1]));
        }
        $value = trim($value, " \t\r\n<>");

        return $value === '' ? [] : [$value];
    }
}
