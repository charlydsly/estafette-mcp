<?php

declare(strict_types=1);

namespace Estafette\Tests\Unit;

use Estafette\Imap\ResponseParser;
use PHPUnit\Framework\TestCase;

final class ResponseParserTest extends TestCase
{
    public function testMalformedAndExcessiveResponsesAreRejected(): void
    {
        foreach (["{-1}\r\n", "{5}\r\nabc", str_repeat('(', 129)] as $raw) {
            try {
                (new ResponseParser())->parse($raw);
                self::fail('Invalid response accepted');
            } catch (\Estafette\Imap\ImapException $e) {
                self::assertNotEmpty($e->getMessage());
            }
        }
    }

    public function testParsesListResponse(): void
    {
        $tokens = (new ResponseParser())->parse("LIST (\\HasNoChildren \\Sent) \".\" \"INBOX.Sent\"\r\n");
        self::assertSame(['LIST', ['\\HasNoChildren', '\\Sent'], '.', 'INBOX.Sent'], $tokens);
    }

    public function testParsesNilAndQuotedEscapes(): void
    {
        $tokens = (new ResponseParser())->parse("LIST () NIL \"Dossier \\\"cité\\\"\"\r\n");
        self::assertSame(['LIST', [], null, 'Dossier "cité"'], $tokens);
    }

    public function testParsesFetchWithLiteralAndSectionAtom(): void
    {
        $header = "Subject: Hello\r\nFrom: a@example.com\r\n\r\n";
        $raw = '12 FETCH (UID 345 FLAGS (\\Seen $Forwarded) RFC822.SIZE 2048 BODY[HEADER.FIELDS (SUBJECT FROM)] {'
            . strlen($header) . "}\r\n" . $header . ")\r\n";
        $tokens = (new ResponseParser())->parse($raw);

        self::assertSame('12', $tokens[0]);
        self::assertSame('FETCH', $tokens[1]);
        self::assertSame([
            'UID', '345',
            'FLAGS', ['\\Seen', '$Forwarded'],
            'RFC822.SIZE', '2048',
            'BODY[HEADER.FIELDS (SUBJECT FROM)]', $header,
        ], $tokens[2]);
    }

    public function testParsesPartialBodySection(): void
    {
        $tokens = (new ResponseParser())->parse("1 FETCH (UID 7 BODY[]<0> {5}\r\nHello)\r\n");
        self::assertSame(['UID', '7', 'BODY[]<0>', 'Hello'], $tokens[2]);
    }

    public function testKeepsResponseCodeAsOneToken(): void
    {
        $tokens = (new ResponseParser())->parse("OK [UIDVALIDITY 1700000000] UIDs valid\r\n");
        self::assertSame(['OK', '[UIDVALIDITY 1700000000]', 'UIDs', 'valid'], $tokens);
    }

    public function testLiteralGluedToSectionName(): void
    {
        $tokens = (new ResponseParser())->parse("3 FETCH (UID 3 BODY[]<0>{5}\r\nHello)\r\n");
        self::assertSame(['UID', '3', 'BODY[]<0>', 'Hello'], $tokens[2]);
    }
}
