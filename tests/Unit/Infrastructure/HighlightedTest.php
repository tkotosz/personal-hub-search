<?php

declare(strict_types=1);

namespace App\Tests\Unit\Infrastructure;

use App\Application\Search\ReadModel\TextPart;
use App\Infrastructure\Meilisearch\Highlighted;
use PHPUnit\Framework\TestCase;

/** The engine's marked text made into parts: matches marked, nothing else kept of the markers. */
final class HighlightedTest extends TestCase
{
    public function testMatchesBecomeMarkedParts(): void
    {
        self::assertEquals(
            [
                new TextPart('Ride to ', false),
                new TextPart('Tihany', true),
                new TextPart(' and ', false),
                new TextPart('Keszthely', true),
            ],
            Highlighted::parts("Ride to \u{1}Tihany\u{2} and \u{1}Keszthely\u{2}", "\u{1}", "\u{2}"),
        );
    }

    public function testNeighboringMatchesAreOnePartAndATextWithoutMatchesIsOne(): void
    {
        self::assertEquals(
            [new TextPart('Tihany ride', true)],
            Highlighted::parts("\u{1}Tihany\u{2}\u{1} ride\u{2}", "\u{1}", "\u{2}"),
        );
        self::assertEquals([new TextPart('plain', false)], Highlighted::parts('plain', "\u{1}", "\u{2}"));
        self::assertSame([], Highlighted::parts('', "\u{1}", "\u{2}"));
    }
}
