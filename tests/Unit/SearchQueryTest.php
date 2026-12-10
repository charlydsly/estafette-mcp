<?php

declare(strict_types=1);

namespace Estafette\Tests\Unit;

use Estafette\Imap\Literal;
use Estafette\Imap\SearchQuery;
use PHPUnit\Framework\TestCase;

final class SearchQueryTest extends TestCase
{
    public function testEmptyQueryMatchesAll(): void
    {
        self::assertSame(['ALL'], (new SearchQuery())->keys());
    }

    public function testAsciiValuesAreQuoted(): void
    {
        $query = (new SearchQuery())->from('alice@example.com')->since(new \DateTimeImmutable('2026-03-05'))->uidBelow(100);
        self::assertSame(['FROM', '"alice@example.com"', 'SINCE', '5-Mar-2026', 'UID', '1:99'], $query->keys());
        self::assertFalse($query->needsUtf8());
    }

    public function testNonAsciiUsesLiteral(): void
    {
        $query = (new SearchQuery())->subject('Été');
        self::assertInstanceOf(Literal::class, $query->keys()[1]);
        self::assertTrue($query->needsUtf8());
    }

    public function testAnyOfBuildsNestedOr(): void
    {
        $query = (new SearchQuery())->anyOf([
            (new SearchQuery())->header('Message-ID', 'a@example.com'),
            (new SearchQuery())->header('Message-ID', 'b@example.com'),
            (new SearchQuery())->to('x')->unseen(),
        ]);
        self::assertSame([
            'OR', 'HEADER', 'MESSAGE-ID', '"a@example.com"',
            'OR', 'HEADER', 'MESSAGE-ID', '"b@example.com"',
            '(', 'TO', '"x"', 'UNSEEN', ')',
        ], $query->keys());
    }
}
