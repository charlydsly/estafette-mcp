<?php

declare(strict_types=1);

namespace Estafette\Tests\Unit;

use Estafette\Imap\BodyStructure;
use Estafette\Imap\MailboxName;
use Estafette\Imap\ResponseParser;
use Estafette\Mail\AttachmentReader;
use Estafette\Mail\MessageParser;
use PHPUnit\Framework\TestCase;

final class GeneratedMailTest extends TestCase
{
    public function testGeneratedMimeAndFetchRoundTrips(): void
    {
        $parser = new ResponseParser();
        $random = new \Random\Randomizer(new \Random\Engine\Mt19937(1234));
        for ($i = 0; $i < 48; ++$i) {
            $charset = ['UTF-8', 'ISO-8859-1', 'Windows-1252'][$i % 3];
            $value = ['Résumé & café', 'Été 42', 'Noël'][intdiv($i, 3) % 3] . ' ' . $random->getInt(1, 99999);
            $folder = $value . ' 東京';
            self::assertSame($folder, MailboxName::decode(MailboxName::encode($folder)));
            $bytes = mb_convert_encoding($value, $charset, 'UTF-8');
            $encoding = $i % 2 ? 'base64' : 'quoted-printable';
            $encoded = $i % 2 ? base64_encode($bytes) : quoted_printable_encode($bytes);
            $binary = $random->getBytes($random->getInt(1, 513));
            $mime = "MIME-Version: 1.0\r\nContent-Type: multipart/mixed; boundary=part$i\r\n\r\n"
                . "--part$i\r\nContent-Type: text/plain; charset=$charset\r\nContent-Transfer-Encoding: $encoding\r\n\r\n$encoded\r\n"
                . "--part$i\r\nContent-Type: application/octet-stream\r\nContent-Disposition: attachment; filename=test.bin\r\n"
                . "Content-Transfer-Encoding: base64\r\n\r\n" . chunk_split(base64_encode($binary)) . "--part$i--\r\n";
            $tokens = $parser->parse("1 FETCH (UID 42 BODY[] {" . strlen($mime) . "}\r\n$mime)\r\n");
            self::assertSame($mime, $tokens[2][3]);
            $message = MessageParser::parse($tokens[2][3]);
            self::assertSame($value, MessageParser::body($message)['text']);
            self::assertSame($binary, $message->getAttachmentPart(0)->getContent());
            self::assertSame($value, AttachmentReader::read($bytes, 'text/plain', 'test.txt', $charset)['text']);
            $structure = [['TEXT', 'PLAIN'], ['APPLICATION', 'OCTET-STREAM', null, null, null, 'BASE64', strlen(base64_encode($binary))], 'MIXED'];
            self::assertSame('2', BodyStructure::attachments($structure)[0]['part']);
        }
    }
}
