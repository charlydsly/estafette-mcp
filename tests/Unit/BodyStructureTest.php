<?php

declare(strict_types=1);

namespace Estafette\Tests\Unit;

use Estafette\Imap\BodyStructure;
use Estafette\Imap\ResponseParser;
use PHPUnit\Framework\TestCase;

final class BodyStructureTest extends TestCase
{
    public function testListsAttachmentsFromNestedStructure(): void
    {
        $raw = '1 FETCH (UID 1 BODYSTRUCTURE ((("TEXT" "PLAIN" ("CHARSET" "UTF-8") NIL NIL "QUOTED-PRINTABLE" 120 4 NIL NIL NIL NIL)'
            . '("TEXT" "HTML" ("CHARSET" "UTF-8") NIL NIL "QUOTED-PRINTABLE" 900 20 NIL NIL NIL NIL) "ALTERNATIVE" ("BOUNDARY" "alt") NIL NIL NIL)'
            . '("IMAGE" "PNG" ("NAME" "logo.png") "<logo@example.com>" NIL "BASE64" 4000 NIL ("INLINE" ("FILENAME" "logo.png")) NIL NIL)'
            . '("APPLICATION" "PDF" NIL NIL NIL "BASE64" 1200000 NIL ("ATTACHMENT" ("FILENAME*" "utf-8\'\'devis%20%C3%A9t%C3%A9.pdf")) NIL NIL)'
            . ' "MIXED" ("BOUNDARY" "b1") NIL NIL NIL))' . "\r\n";
        $tokens = (new ResponseParser())->parse($raw);
        $structure = $tokens[2][3];

        self::assertSame([
            ['part' => '2', 'filename' => 'logo.png', 'content_type' => 'image/png', 'size' => 3000, 'inline' => true],
            ['part' => '3', 'filename' => 'devis été.pdf', 'content_type' => 'application/pdf', 'size' => 900000, 'inline' => false],
        ], BodyStructure::attachments($structure));
        self::assertSame('base64', BodyStructure::find($structure, '3')['encoding']);
        self::assertNull(BodyStructure::find($structure, '1.1'));
    }

    public function testSinglePartAttachmentIsPartOne(): void
    {
        $tokens = (new ResponseParser())->parse('1 FETCH (UID 1 BODYSTRUCTURE ("APPLICATION" "PDF" ("NAME" "a.pdf") NIL NIL "BASE64" 400 NIL NIL NIL NIL))' . "\r\n");

        self::assertSame('1', BodyStructure::attachments($tokens[2][3])[0]['part']);
    }
}
