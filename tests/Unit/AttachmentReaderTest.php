<?php

declare(strict_types=1);

namespace Estafette\Tests\Unit;

use Estafette\Mail\AttachmentReader;
use Estafette\Tests\Support\Files;
use PHPUnit\Framework\TestCase;

final class AttachmentReaderTest extends TestCase
{
    public function testReadsPdfText(): void
    {
        $read = AttachmentReader::read(Files::pdf('Devis 2027 total 1200 EUR'), 'application/pdf', 'devis.pdf');

        self::assertSame('text', $read['kind']);
        self::assertStringContainsString('Devis 2027 total 1200 EUR', $read['text']);
    }

    public function testReadsDocxParagraphs(): void
    {
        $read = AttachmentReader::read(Files::docx('Bonjour', 'Cahier des charges'), 'application/octet-stream', 'brief.docx');

        self::assertSame('text', $read['kind']);
        self::assertSame("Bonjour\nCahier des charges", $read['text']);
    }

    public function testConvertsCharsetAndHtml(): void
    {
        $csv = AttachmentReader::read(mb_convert_encoding("nom;ville\nZoé;Orléans", 'ISO-8859-1', 'UTF-8'), 'text/csv', 'liste.csv', 'iso-8859-1');
        self::assertStringContainsString('Zoé;Orléans', $csv['text']);

        $html = AttachmentReader::read('<p>Bonjour <b>Claire</b></p><script>x()</script>', 'text/html', 'page.html');
        self::assertStringContainsString('Bonjour', $html['text']);
        self::assertStringNotContainsString('<b>', $html['text']);
    }

    public function testImagesAndUnreadableFiles(): void
    {
        self::assertSame(['kind' => 'image', 'mime_type' => 'image/png'], AttachmentReader::read(Files::png(), 'image/png', 'logo.png'));
        self::assertSame('image', AttachmentReader::read(Files::png(), 'application/octet-stream', 'logo.png')['kind']);
        self::assertSame('none', AttachmentReader::read('PK...', 'application/zip', 'site.zip')['kind']);
        self::assertSame('none', AttachmentReader::read('not a pdf', 'application/pdf', 'broken.pdf')['kind']);
    }
}
