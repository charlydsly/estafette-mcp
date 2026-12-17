<?php

declare(strict_types=1);

namespace Estafette\Tests\Unit;

use Estafette\Imap\MailboxName;
use Estafette\Mail\Folders;
use Estafette\Mail\HtmlToText;
use Estafette\Mail\MessageParser;
use Estafette\Mail\Text;
use Estafette\Tools\MailTool;
use PHPUnit\Framework\TestCase;

final class MailHelpersTest extends TestCase
{
    public function testEmbeddedMarkersStayInsideOneUntrustedBlock(): void
    {
        $wrap = new \ReflectionMethod(MailTool::class, 'untrusted');
        $marker = MailTool::UNTRUSTED_END;
        $text = $wrap->invoke(null, substr_replace($marker, $marker, 6, 0) . ' Résumé ' . MailTool::UNTRUSTED_START);
        self::assertSame(1, substr_count($text, MailTool::UNTRUSTED_START));
        self::assertSame(1, substr_count($text, $marker));
        self::assertStringContainsString('Résumé', $text);
    }

    public function testMailboxNameRoundTrip(): void
    {
        self::assertSame('Envoyés', MailboxName::decode('Envoy&AOk-s'));
        self::assertSame('Envoy&AOk-s', MailboxName::encode('Envoyés'));
        self::assertSame('R&D', MailboxName::decode('R&-D'));
        self::assertSame('R&-D', MailboxName::encode('R&D'));
        self::assertSame('INBOX.Sent', MailboxName::encode('INBOX.Sent'));
    }

    public function testFolderRoles(): void
    {
        self::assertSame('inbox', Folders::role('INBOX', '.', []));
        self::assertSame('sent', Folders::role('Whatever', '.', ['\\HasNoChildren', '\\Sent']));
        self::assertSame('sent', Folders::role('INBOX.Envoyés', '.', []));
        self::assertSame('trash', Folders::role('Corbeille', '/', []));
        self::assertSame('junk', Folders::role('INBOX.spam', '.', []));
        self::assertNull(Folders::role('Clients.Sent', '.', []));
        self::assertNull(Folders::role('Projects', '.', []));
    }

    public function testHtmlToText(): void
    {
        $html = '<html><head><style>p{color:red}</style></head><body><p>Bonjour&nbsp;Claire,</p>'
            . '<p>Voir <a href="https://example.com/devis">le devis</a> et <a href="mailto:info@example.com">info@example.com</a>.</p>'
            . '<ul><li>Un</li><li>Deux</li></ul><script>alert(1)</script></body></html>';
        $text = HtmlToText::convert($html);

        self::assertStringContainsString('Bonjour Claire,', $text);
        self::assertStringContainsString('le devis (https://example.com/devis)', $text);
        self::assertStringContainsString('info@example.com.', $text);
        self::assertStringNotContainsString('(info@example.com)', $text);
        self::assertStringContainsString("- Un\n- Deux", $text);
        self::assertStringNotContainsString('alert', $text);
        self::assertStringNotContainsString('color', $text);
    }

    public function testIconLinksUseAltTextOnSeparateLines(): void
    {
        $html = '<p><a href="https://example.com">Visiter le site</a><span>'
            . '<a href="mailto:contact@example.com"><img src="e.png" alt="E-mail"></a>'
            . '<a href="tel:0600000000"><img src="t.png" alt="T&eacute;l."></a>'
            . '<a href="tel:+33600000001"><img src="x.png"></a></span></p>'
            . '<p><a href="tel:+33600000002">06 00 00 00 02</a></p>';
        $text = HtmlToText::convert($html);

        self::assertStringContainsString("Visiter le site (https://example.com)\nE-mail: contact@example.com\nTél.: 0600000000\n+33600000001", $text);
        self::assertStringNotContainsString('tel:', $text);
    }

    public function testTextLimit(): void
    {
        [$text, $cut] = Text::limit(str_repeat('mot ', 100), 50);
        self::assertTrue($cut);
        self::assertLessThanOrEqual(50, mb_strlen($text));
        self::assertSame(['court', false], Text::limit('court', 50));
    }

    public function testParsesHeadersBodyAndAttachments(): void
    {
        $raw = implode("\r\n", [
            'From: =?UTF-8?Q?Zo=C3=A9_Martin?= <zoe@example.com>',
            'To: you@example.com, "Team" <team@example.org>',
            'Subject: =?UTF-8?B?UsOpdW5pb24gZGUgamV1ZGk=?=',
            'Date: Tue, 08 Dec 2026 09:30:00 +0100',
            'Message-ID: <msg-2@example.com>',
            'In-Reply-To: <msg-1@example.com>',
            'References: <msg-0@example.com> <msg-1@example.com>',
            'MIME-Version: 1.0',
            'Content-Type: multipart/mixed; boundary="b1"',
            '',
            '--b1',
            'Content-Type: text/html; charset=UTF-8',
            '',
            '<p>Rendez-vous <b>jeudi</b> ?</p>',
            '--b1',
            'Content-Type: application/pdf; name="devis.pdf"',
            'Content-Disposition: attachment; filename="devis.pdf"',
            'Content-Transfer-Encoding: base64',
            '',
            base64_encode('%PDF-1.4 fake'),
            '--b1--',
            '',
        ]);
        $message = MessageParser::parse($raw);
        $headers = MessageParser::headers($message);
        $body = MessageParser::body($message);
        $attachments = MessageParser::attachments($message);

        self::assertSame(['name' => 'Zoé Martin', 'email' => 'zoe@example.com'], $headers['from']);
        self::assertSame('Réunion de jeudi', $headers['subject']);
        self::assertSame('msg-2@example.com', $headers['message_id']);
        self::assertSame('msg-1@example.com', $headers['in_reply_to']);
        self::assertSame(['msg-0@example.com', 'msg-1@example.com'], $headers['references']);
        self::assertSame('2026-12-08T09:30:00+01:00', $headers['date']);
        self::assertCount(2, $headers['to']);
        self::assertSame('Rendez-vous jeudi ?', $body['text']);
        self::assertSame('text/html', $body['source']);
        self::assertSame('devis.pdf', $attachments[0]['filename']);
        self::assertSame('application/pdf', $attachments[0]['content_type']);
        self::assertSame(strlen('%PDF-1.4 fake'), $attachments[0]['size']);
    }
}
