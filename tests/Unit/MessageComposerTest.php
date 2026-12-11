<?php

declare(strict_types=1);

namespace Estafette\Tests\Unit;

use Estafette\Mail\MessageComposer;
use Estafette\Mail\Outgoing;
use Estafette\Mail\Signature;
use PHPUnit\Framework\TestCase;

final class MessageComposerTest extends TestCase
{
    private function composer(?Signature $signature = null): MessageComposer
    {
        return new MessageComposer('me@example.com', 'Camille Exemple', $signature ?? new Signature(
            '<table><tr><td><b>Camille Exemple</b><br>Studio Exemple</td></tr></table>',
            "Camille Exemple\nStudio Exemple",
        ));
    }

    public function testMarkdownBecomesHtmlAndTextWithSignature(): void
    {
        $email = $this->composer()->compose(new Outgoing(
            to: ['claire@example.org'],
            subject: 'Devis été',
            markdown: "Bonjour Claire,\n\nVoici **le devis** :\n\n- logo\n- site\n\n<script>alert(1)</script>",
            bcc: ['archive@example.com'],
        ));
        $html = (string) $email->getHtmlBody();
        $text = (string) $email->getTextBody();

        self::assertStringContainsString('<strong>le devis</strong>', $html);
        self::assertStringContainsString('<li>logo</li>', $html);
        self::assertStringNotContainsString('<script>', $html);
        self::assertStringContainsString('&lt;script&gt;', $html);
        self::assertStringContainsString('<b>Camille Exemple</b>', $html);
        self::assertStringContainsString("-- \nCamille Exemple\nStudio Exemple", $text);
        self::assertSame('Camille Exemple', $email->getFrom()[0]->getName());
        self::assertMatchesRegularExpression('/^[0-9a-f]{24}@example\.com$/', (string) MessageComposer::messageId($email));
    }

    public function testSingleLineBreaksStayInHtml(): void
    {
        $email = $this->composer(Signature::none())->compose(new Outgoing(
            to: ['claire@example.org'],
            subject: 'Merci',
            markdown: "Merci pour votre retour.\n\nBien à vous,\nCamille\nGraphiste",
        ));
        $html = (string) $email->getHtmlBody();

        self::assertStringContainsString("<p>Bien à vous,<br>\nCamille<br>\nGraphiste</p>", $html);
        self::assertStringContainsString('<p>Merci pour votre retour.</p>', $html);
        self::assertStringContainsString("Bien à vous,\nCamille\nGraphiste", (string) $email->getTextBody());
    }

    public function testBodyAndSignatureUseSparkSections(): void
    {
        $html = (string) $this->composer()->compose(new Outgoing(
            to: ['claire@example.org'],
            subject: 'Devis',
            markdown: 'Bonjour Claire,',
        ))->getHtmlBody();

        self::assertMatchesRegularExpression('#<div name="messageBodySection"><div style="[^"]+"><p>Bonjour Claire,</p>#', $html);
        self::assertStringContainsString('<div name="messageSignatureSection" class="estafette-signature"><table>', $html);
        self::assertLessThan(
            strpos($html, 'messageSignatureSection'),
            strpos($html, 'messageBodySection'),
        );

        $unsigned = (string) $this->composer(Signature::none())->compose(new Outgoing(
            to: ['claire@example.org'],
            subject: 'Devis',
            markdown: 'Bonjour Claire,',
        ))->getHtmlBody();
        self::assertStringNotContainsString('messageSignatureSection', $unsigned);
    }

    public function testReplyHeadersAndQuote(): void
    {
        $email = $this->composer(Signature::none())->compose(new Outgoing(
            to: ['claire@example.org'],
            subject: 'Re: Devis',
            markdown: 'Merci !',
            inReplyTo: 'msg-2@example.org',
            references: ['msg-1@example.org', 'msg-2@example.org'],
            quoted: ['header' => 'On 2026-12-08 09:30, Claire <claire@example.org> wrote:', 'text' => "Ligne 1\nLigne 2"],
        ));
        $raw = $email->toString();

        self::assertStringContainsString('In-Reply-To: <msg-2@example.org>', $raw);
        self::assertStringContainsString('References: <msg-1@example.org> <msg-2@example.org>', $raw);
        self::assertStringContainsString("> Ligne 1\n> Ligne 2", (string) $email->getTextBody());
        self::assertStringContainsString('<blockquote', (string) $email->getHtmlBody());
        self::assertStringNotContainsString('-- ', (string) $email->getTextBody());
    }

    public function testSignatureFileKeepsOnlyBodyAndDropsScripts(): void
    {
        $dir = sys_get_temp_dir() . '/estafette-sig-' . bin2hex(random_bytes(4));
        mkdir($dir);
        file_put_contents($dir . '/signature.html', '<html><head><style>x{}</style></head><body><!-- note interne --><p>Camille</p><script>bad()</script><!--\nautre note\n--></body></html>');
        $signature = Signature::fromFiles($dir . '/signature.html', $dir . '/signature.txt');

        self::assertSame('<p>Camille</p>', $signature->html);
        self::assertSame('Camille', $signature->text);
        array_map('unlink', glob($dir . '/*') ?: []);
        rmdir($dir);
    }
}
