<?php

declare(strict_types=1);

namespace App\Tests\Unit\Domain;

use App\Domain\Meaning\Passages;
use App\Domain\SearchDocument;
use LogicException;
use PHPUnit\Framework\TestCase;

/** The texts a document is compared by meaning with. */
final class PassagesTest extends TestCase
{
    public function testTheTitleOnItsOwnThenTheTextWithoutCodes(): void
    {
        $text = "Floor lamp\nwhite, tall\nShop & Co.\n1595614729\nabc-224268754\nx.pdf";

        $passages = Passages::of(self::document($text));

        self::assertSame(['Floor lamp', "Floor lamp\nwhite, tall\nShop & Co.\nx.pdf"], $passages);
    }

    public function testATextOfCodesOnlyLeavesTheTitle(): void
    {
        self::assertSame(['Floor lamp'], Passages::of(self::document("13508911715\n13508911715.pdf")));
    }

    public function testADocumentThatIsNotDescribedHasNone(): void
    {
        self::assertSame([], Passages::of(self::document('white, tall', false)));
    }

    public function testALongTextIsSplitBetweenLinesAndALongLineAnywhere(): void
    {
        $line = str_repeat('ő', 700);
        $passages = Passages::of(self::document("$line\n$line\n" . str_repeat('x ', 900)));

        self::assertSame([10, 711, 711, 1211, 610], array_map(mb_strlen(...), $passages));
    }

    public function testTheLongestTextHasFewerThanTheMostPassages(): void
    {
        $passages = Passages::of(self::document(str_repeat('word ', 5000)));

        self::assertLessThanOrEqual(Passages::MOST, count($passages));
        self::assertGreaterThan(15, count($passages));
    }

    private static function document(string $text, bool $described = true): SearchDocument
    {
        $document = SearchDocument::from('inventory', [
            'type' => 'item',
            'id' => 'i1',
            'title' => 'Floor lamp',
            'text' => $text,
            'link' => '/inventory/i1',
            'described' => $described,
        ]);

        return $document instanceof SearchDocument ? $document : throw new LogicException($document->reason);
    }
}
