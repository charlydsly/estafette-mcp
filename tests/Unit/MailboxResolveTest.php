<?php

declare(strict_types=1);

namespace Estafette\Tests\Unit;

use Estafette\Imap\ImapClient;
use Estafette\Imap\ImapException;
use Estafette\Mail\Mailbox;
use Estafette\Tests\Support\FakeTransport;
use PHPUnit\Framework\TestCase;

final class MailboxResolveTest extends TestCase
{
    private function mailbox(): Mailbox
    {
        $fake = (new FakeTransport())
            ->on('/^LIST /', "* LIST (\\HasChildren) \".\" INBOX\r\n"
                . "* LIST (\\HasNoChildren) \".\" \"INBOX.Essai Estafette\"\r\n"
                . "* LIST (\\HasNoChildren) \".\" \"INBOX.Clients.Dupont\"\r\n"
                . "* LIST (\\HasNoChildren) \".\" \"INBOX.Projets.Notes\"\r\n"
                . "* LIST (\\HasNoChildren) \".\" \"INBOX.Clients.Notes\"\r\n"
                . "* LIST (\\HasNoChildren \\Trash) \".\" INBOX.Trash\r\n"
                . "{tag} OK done\r\n");

        return new Mailbox(static fn (): ImapClient => new ImapClient($fake));
    }

    public function testShortNameUnderInboxResolves(): void
    {
        self::assertSame('INBOX.Essai Estafette', $this->mailbox()->resolveFolder('Essai Estafette'));
        self::assertSame('INBOX.Essai Estafette', $this->mailbox()->resolveFolder('essai estafette'));
    }

    public function testUniqueLeafNameResolves(): void
    {
        self::assertSame('INBOX.Clients.Dupont', $this->mailbox()->resolveFolder('Dupont'));
    }

    public function testRoleResolves(): void
    {
        self::assertSame('INBOX.Trash', $this->mailbox()->resolveFolder('trash'));
    }

    public function testAmbiguousLeafNameIsRefused(): void
    {
        $this->expectException(ImapException::class);
        $this->mailbox()->resolveFolder('Notes');
    }
}
