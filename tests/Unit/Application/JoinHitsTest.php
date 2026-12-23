<?php

declare(strict_types=1);

namespace App\Tests\Unit\Application;

use App\Application\Search\Component\JoinHits;
use App\Application\Search\Data\Candidates;
use App\Application\Search\ReadModel\FoundBy;
use App\Application\Search\ReadModel\Hit;
use App\Application\Search\ReadModel\Order;
use App\Application\Search\ReadModel\SearchQuery;
use App\Application\Search\ReadModel\WordMatches;
use App\Domain\RecordRef;
use PHPUnit\Framework\TestCase;

/** The edges of joining the two lists: pages, counts, and memories of records. */
final class JoinHitsTest extends TestCase
{
    public function testPagesGoOnOverTheJoinedListAndWhatIsBeyondItIsCounted(): void
    {
        $words = new WordMatches([self::hit('a'), self::hit('b'), self::hit('c')], 1200);
        $meaning = [self::hit('d', by: FoundBy::Meaning)];

        $first = new JoinHits()(new Candidates(self::query(2, 0), $words, $meaning, false));
        $last = new JoinHits()(new Candidates(self::query(2, 2), $words, $meaning, true));

        self::assertSame(['a', 'd'], self::ids($first->hits));
        self::assertTrue($first->hasNextPage);
        self::assertSame(1201, $first->totalCount);
        self::assertFalse($first->meaningSkipped);
        self::assertSame(['b', 'c'], self::ids($last->hits));
        self::assertFalse($last->hasNextPage);
        self::assertTrue($last->meaningSkipped);
    }

    public function testARecordTakesTheBetterPlaceOfItsMemory(): void
    {
        $words = new WordMatches(
            [self::hit('n1', 'brain', 'r2'), self::hit('r1'), self::hit('r2'), self::hit('n2', 'brain', 'r2')],
            4,
        );

        $page = new JoinHits()(new Candidates(self::query(20, 0), $words, [], false));

        self::assertSame(['r2', 'r1'], self::ids($page->hits));
        self::assertSame(['/n1', null], array_map(static fn (Hit $h): ?string => $h->memoryLink, $page->hits));
        self::assertSame(2, $page->totalCount);
    }

    public function testADocumentAboutItselfStays(): void
    {
        $words = new WordMatches([self::hit('r1', 'activities', 'r1')], 1);

        $page = new JoinHits()(new Candidates(self::query(20, 0), $words, [], false));

        self::assertSame(['r1'], self::ids($page->hits));
    }

    /**
     * @param int<1, 50> $first
     * @param int<0, max> $offset
     */
    private static function query(int $first, int $offset): SearchQuery
    {
        return new SearchQuery('x', null, null, Order::Relevance, $first, $offset);
    }

    private static function hit(
        string $id,
        string $service = 'activities',
        ?string $about = null,
        FoundBy $by = FoundBy::Words,
    ): Hit {
        $record = $about === null ? null : new RecordRef('activities', $about);

        return new Hit($service, 'thing', $id, $id, [], [], "/$id", null, [$by], $record, null);
    }

    /**
     * @param list<Hit> $hits
     * @return list<string>
     */
    private static function ids(array $hits): array
    {
        return array_map(static fn (Hit $hit): string => $hit->documentId, $hits);
    }
}
