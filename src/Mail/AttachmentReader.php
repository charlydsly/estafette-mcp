<?php

declare(strict_types=1);

namespace Estafette\Mail;

/**
 * Turns a decoded attachment into something an agent can read: plain text
 * (text files, HTML, PDF, Word, OpenDocument), an image to look at, or
 * nothing readable (the agent can still attach the file to a draft).
 */
final class AttachmentReader
{
    /** Images that agents can look at directly. */
    private const IMAGE_TYPES = ['image/png', 'image/jpeg', 'image/gif', 'image/webp'];

    /** Types read as text, besides text/*. */
    private const TEXT_TYPES = [
        'application/json', 'application/xml', 'application/csv', 'application/x-csv',
        'application/ics', 'application/x-yaml', 'application/yaml', 'application/x-sh',
    ];

    private const TEXT_EXTENSIONS = ['txt', 'csv', 'tsv', 'md', 'json', 'xml', 'ics', 'vcf', 'yaml', 'yml', 'log', 'html', 'htm', 'eml'];

    /**
     * @return array{kind: 'text'|'image'|'none', text?: string, format?: string, mime_type?: string, reason?: string}
     */
    public static function read(string $data, string $contentType, string $filename, ?string $charset = null): array
    {
        $type = strtolower(trim(explode(';', $contentType)[0]));
        $extension = strtolower(pathinfo($filename, PATHINFO_EXTENSION));

        if ($type === 'application/octet-stream' && $extension !== '') {
            $guessed = self::typeFromExtension($extension);
            $type = $guessed ?? $type;
        }

        if (in_array($type, self::IMAGE_TYPES, true)) {
            return ['kind' => 'image', 'mime_type' => $type];
        }
        if ($type === 'message/rfc822' || $extension === 'eml') {
            $message = MessageParser::parse($data);
            $headers = MessageParser::headers($message);
            $from = $headers['from'] === null ? '' : $headers['from']['email'];

            return ['kind' => 'text', 'format' => 'message/rfc822', 'text' => sprintf("From: %s\nSubject: %s\nDate: %s\n\n%s", $from, $headers['subject'], (string) $headers['date'], MessageParser::body($message)['text'])];
        }
        if ($type === 'text/html' || in_array($extension, ['html', 'htm'], true)) {
            return ['kind' => 'text', 'format' => 'text/html', 'text' => HtmlToText::convert(self::utf8($data, $charset))];
        }
        if (str_starts_with($type, 'text/') || in_array($type, self::TEXT_TYPES, true) || in_array($extension, self::TEXT_EXTENSIONS, true)) {
            return ['kind' => 'text', 'format' => $type, 'text' => Text::tidy(self::utf8($data, $charset))];
        }
        if ($type === 'application/pdf' || $extension === 'pdf') {
            return self::pdf($data);
        }
        if ($extension === 'docx' || $type === 'application/vnd.openxmlformats-officedocument.wordprocessingml.document') {
            return self::zipXml($data, 'word/document.xml', 'docx');
        }
        if ($extension === 'odt' || $type === 'application/vnd.oasis.opendocument.text') {
            return self::zipXml($data, 'content.xml', 'odt');
        }

        return ['kind' => 'none', 'reason' => sprintf('Estafette cannot read "%s" files as text. You can still attach this file to an email (attachments: from_message).', $type)];
    }

    /** A content type from a file name, for attachments sent without one. */
    public static function typeFromExtension(string $extension): ?string
    {
        $types = \Symfony\Component\Mime\MimeTypes::getDefault()->getMimeTypes(strtolower($extension));

        return $types[0] ?? null;
    }

    /** @return array{kind: 'text'|'none', text?: string, format?: string, reason?: string} */
    private static function pdf(string $data): array
    {
        if (!class_exists(\Smalot\PdfParser\Parser::class) || !function_exists('gzuncompress')) {
            return ['kind' => 'none', 'reason' => 'PDF reading needs the PHP zlib extension.'];
        }
        try {
            $config = new \Smalot\PdfParser\Config();
            $config->setRetainImageContent(false);
            $config->setDecodeMemoryLimit(50_000_000);
            $text = (new \Smalot\PdfParser\Parser([], $config))->parseContent($data)->getText();
        } catch (\Throwable) {
            return ['kind' => 'none', 'reason' => 'This PDF could not be read (damaged, encrypted or unusual).'];
        }
        $text = Text::tidy(Text::utf8($text));
        if (trim($text) === '') {
            return ['kind' => 'none', 'reason' => 'This PDF contains no text (probably a scan or images only).'];
        }

        return ['kind' => 'text', 'format' => 'application/pdf', 'text' => $text];
    }

    /** @return array{kind: 'text'|'none', text?: string, format?: string, reason?: string} */
    private static function zipXml(string $data, string $entry, string $format): array
    {
        if (!class_exists(\ZipArchive::class)) {
            return ['kind' => 'none', 'reason' => sprintf('Reading .%s files needs the PHP zip extension.', $format)];
        }
        $file = tempnam(sys_get_temp_dir(), 'estafette');
        if ($file === false) {
            return ['kind' => 'none', 'reason' => 'No temporary folder to read this file.'];
        }
        try {
            file_put_contents($file, $data);
            $zip = new \ZipArchive();
            if ($zip->open($file, \ZipArchive::RDONLY) !== true) {
                return ['kind' => 'none', 'reason' => sprintf('This .%s file could not be opened.', $format)];
            }
            $stat = $zip->statName($entry);
            // Refuse zip bombs: the document XML stays reasonable in real files.
            $xml = $stat !== false && $stat['size'] <= 30_000_000 ? $zip->getFromName($entry) : false;
            $zip->close();
        } finally {
            @unlink($file);
        }
        if (!is_string($xml)) {
            return ['kind' => 'none', 'reason' => sprintf('This .%s file could not be read.', $format)];
        }
        // Paragraphs, line breaks and tabs become text breaks; other tags go.
        $xml = preg_replace(['#</(w:p|text:p|text:h)>#', '#<(w:br|text:line-break)[^>]*/>#', '#<(w:tab|text:tab)[^>]*/>#'], ["\n", "\n", "\t"], $xml) ?? $xml;
        $text = html_entity_decode(strip_tags($xml), ENT_QUOTES | ENT_XML1, 'UTF-8');

        return ['kind' => 'text', 'format' => $format, 'text' => Text::tidy(Text::utf8($text))];
    }

    private static function utf8(string $data, ?string $charset): string
    {
        if ($charset !== null && $charset !== '' && strtolower($charset) !== 'utf-8' && strtolower($charset) !== 'us-ascii') {
            $converted = @mb_convert_encoding($data, 'UTF-8', $charset);
            if (is_string($converted)) {
                return $converted;
            }
        }

        return Text::utf8($data);
    }
}
