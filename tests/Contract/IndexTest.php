<?php

declare(strict_types=1);

namespace App\Tests\Contract;

use App\Application\Search\ReadModel\Finder;
use App\Application\Search\ReadModel\FoundBy;
use App\Application\Search\ReadModel\Hit;
use App\Application\Search\ReadModel\Order;
use App\Application\Search\ReadModel\SearchQuery;
use App\Application\Search\ReadModel\TextPart;
use App\Domain\DocumentKey;
use App\Domain\Index;
use App\Domain\Meaning\Meaning;
use App\Domain\RecordRef;
use App\Domain\SearchDocument;
use App\Infrastructure\InMemory\InMemoryIndex;
use App\Infrastructure\Meilisearch\MeilisearchIndex;
use Closure;
use LogicException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpClient\HttpClient;

/**
 * A contract test: the same cases for the in-memory index the application tests use and the
 * Meilisearch one the service runs on. Meilisearch runs when `TEST_SEARCH_ENGINE_URL` and
 * `TEST_SEARCH_ENGINE_KEY` are set (`make test` starts one): its index emptied before each case.
 */
final class IndexTest extends TestCase
{
    /** @return iterable<string, array{Closure(): (Index&Finder)}> */
    public static function adapters(): iterable
    {
        yield 'in memory' => [static fn (): InMemoryIndex => new InMemoryIndex()];
        yield 'Meilisearch' => [static fn (): MeilisearchIndex => self::meilisearch()];
    }

    /** @param Closure(): (Index&Finder) $adapter */
    #[DataProvider('adapters')]
    public function testAWordFindsItsDocumentWithTheMatchMarked(Closure $adapter): void
    {
        $index = $adapter();
        $index->put(
            self::document('activities', 'activity', 'a1', 'Morning ride to Tihany', 'Along the lake shore'),
            null,
        );
        $index->put(self::document('activities', 'activity', 'a2', 'Evening run', 'Around the lake'), null);

        $page = $index->byWords(self::query('Tihany'), 20);

        self::assertSame(['Morning ride to Tihany'], array_map(static fn (Hit $h): string => $h->title, $page->hits));
        $hit = $page->hits[0];
        self::assertSame(
            ['activities', 'activity', 'a1', '/activitys/a1'],
            [$hit->service, $hit->type, $hit->documentId, $hit->link],
        );
        self::assertSame('2026-12-14T10:00:00', $hit->date?->format('Y-m-d\TH:i:s'));
        self::assertEquals([new TextPart('Tihany', true)], self::matched($hit->titleParts));
        self::assertSame([], $hit->snippet, 'only the title matched');
        self::assertSame(1, $page->total);
        self::assertSame([FoundBy::Words], $hit->foundBy);
        self::assertNull($hit->about);
    }

    /** @param Closure(): (Index&Finder) $adapter */
    #[DataProvider('adapters')]
    public function testAMatchInTheTextGivesASnippet(Closure $adapter): void
    {
        $index = $adapter();
        $index->put(self::document('activities', 'activity', 'a1', 'Morning ride', 'Along the lake shore'), null);

        $hit = $index->byWords(self::query('shore'), 20)->hits[0] ?? null;

        self::assertNotNull($hit);
        $matched = array_map(static fn (TextPart $p): string => $p->text, self::matched($hit->snippet));
        self::assertContains('shore', $matched);
    }

    /** @param Closure(): (Index&Finder) $adapter */
    #[DataProvider('adapters')]
    public function testFiltersOrderAndRemoval(Closure $adapter): void
    {
        $index = $adapter();
        $index->put(self::document('activities', 'activity', 'a1', 'Tihany ride', '', '2026-12-01T10:00:00Z'), null);
        $index->put(self::document('activities', 'activity', 'a2', 'Tihany run', '', '2026-12-10T10:00:00Z'), null);
        $index->put(self::document('files', 'file', 'f1', 'Tihany map', '', '2026-12-05T10:00:00Z'), null);

        $files = $index->byWords(self::query('tihany', services: ['files']), 20);
        $activities = $index->byWords(self::query('tihany', types: ['activity']), 20);
        $newestFirst = $index->byWords(self::query('tihany', order: Order::Date), 2);

        self::assertSame(['Tihany map'], self::titles($files->hits));
        self::assertEqualsCanonicalizing(['Tihany ride', 'Tihany run'], self::titles($activities->hits));
        self::assertSame(['Tihany run', 'Tihany map'], self::titles($newestFirst->hits));
        self::assertSame(3, $newestFirst->total);
        self::assertSame(3, $index->count());

        $index->remove([self::key('files', 'file', 'f1'), self::key('files', 'file', 'never')]);

        self::assertSame(2, $index->count());
        self::assertSame([], $index->byWords(self::query('lease'), 20)->hits);
    }

    /** @param Closure(): (Index&Finder) $adapter */
    #[DataProvider('adapters')]
    public function testADocumentPutAgainReplacesTheEarlierOne(Closure $adapter): void
    {
        $index = $adapter();
        $index->put(self::document('activities', 'activity', 'a1', 'Morning ride', ''), null);
        $index->put(self::document('activities', 'activity', 'a1', 'Evening ride', ''), null);

        self::assertSame(1, $index->count());
        self::assertSame(['Evening ride'], self::titles($index->byWords(self::query('ride'), 20)->hits));
        self::assertTrue($index->isUp());
    }

    /** @param Closure(): (Index&Finder) $adapter */
    #[DataProvider('adapters')]
    public function testDocumentsWithEveryWordOrElseWithSome(Closure $adapter): void
    {
        $index = $adapter();
        $index->put(self::document('activities', 'activity', 'a1', 'Morning ride', ''), null);
        $index->put(self::document('activities', 'activity', 'a2', 'Morning run', ''), null);

        self::assertSame(['Morning run'], self::titles($index->byWords(self::query('morning run'), 20)->hits));
        self::assertSame(['Morning run'], self::titles($index->byWords(self::query('run abroad'), 20)->hits));
    }

    /** @param Closure(): (Index&Finder) $adapter */
    #[DataProvider('adapters')]
    public function testTheNearestInMeaningNearestFirst(Closure $adapter): void
    {
        $index = $adapter();
        $lamp = self::document('inventory', 'item', 'i1', 'Floor lamp', 'Stands in the corner');
        $index->put($lamp, new Meaning('m1', [[0.0, 0.0, 1.0], [1.0, 0.0, 0.0]]));
        $index->put(self::document('inventory', 'item', 'i2', 'Bell', ''), new Meaning('m1', [[0.8, 0.6, 0.0]]));
        $index->put(self::document('bills', 'bill', 'b1', 'Light bill', ''), new Meaning('m1', [[0.6, 0.8, 0.0]]));
        $index->put(self::document('inventory', 'item', 'i3', 'Other model', ''), new Meaning('m2', [[1.0, 0.0, 0.0]]));
        $index->put(self::document('media', 'movie', 'f1', 'No meaning', ''), null);
        $question = new Meaning('m1', [[1.0, 0.0, 0.0]]);

        $near = $index->byMeaning(self::query('zzz'), $question, 20);

        self::assertSame(['Floor lamp', 'Bell', 'Light bill'], self::titles($near));
        self::assertSame([FoundBy::Meaning], $near[0]->foundBy);
        self::assertEquals([new TextPart('Stands in the corner', false)], $near[0]->snippet);
        self::assertSame(['Floor lamp'], self::titles($index->byMeaning(self::query('zzz'), $question, 1)));
        self::assertSame(
            ['Light bill'],
            self::titles($index->byMeaning(self::query('zzz', services: ['bills']), $question, 20)),
        );
    }

    /** @param Closure(): (Index&Finder) $adapter */
    #[DataProvider('adapters')]
    public function testAMeaningGivenLaterAndTakenByANewVersion(Closure $adapter): void
    {
        $index = $adapter();
        $document = self::document('inventory', 'item', 'i1', 'Floor lamp', '');
        $question = new Meaning('m1', [[1.0, 0.0, 0.0]]);
        $index->put($document, null);

        $index->giveMeaning($document->key, new Meaning('m1', [[1.0, 0.0, 0.0]]));
        $index->giveMeaning(self::key('inventory', 'item', 'never'), new Meaning('m1', [[1.0, 0.0, 0.0]]));

        self::assertSame(1, $index->count(), 'a document that is not in the index is not made by its meaning');
        self::assertSame(['Floor lamp'], self::titles($index->byMeaning(self::query('zzz'), $question, 20)));
        self::assertSame(['Floor lamp'], self::titles($index->byWords(self::query('lamp'), 20)->hits));

        $index->put($document, null);

        self::assertSame([], $index->byMeaning(self::query('zzz'), $question, 20));
    }

    /** @param Closure(): (Index&Finder) $adapter */
    #[DataProvider('adapters')]
    public function testWhatADocumentIsAbout(Closure $adapter): void
    {
        $index = $adapter();
        $about = ['service' => 'activities', 'id' => 'a1'];
        $index->put(self::document('brain', 'memory', 'n1', 'Morning ride', '', about: $about), null);

        $hit = $index->byWords(self::query('ride'), 20)->hits[0] ?? null;

        self::assertEquals(new RecordRef('activities', 'a1'), $hit?->about);
    }

    /**
     * @param list<TextPart> $parts
     * @return list<TextPart> the matching ones
     */
    private static function matched(array $parts): array
    {
        return array_values(array_filter($parts, static fn (TextPart $p): bool => $p->match));
    }

    /**
     * @param list<Hit> $hits
     * @return list<string>
     */
    private static function titles(array $hits): array
    {
        return array_map(static fn (Hit $h): string => $h->title, $hits);
    }

    /**
     * @param list<string>|null $services
     * @param list<string>|null $types
     */
    private static function query(
        string $words,
        ?array $services = null,
        ?array $types = null,
        Order $order = Order::Relevance,
    ): SearchQuery {
        return new SearchQuery($words, $services, $types, $order, 20, 0);
    }

    /** @param array{service: string, id: string}|null $about */
    private static function document(
        string $service,
        string $type,
        string $id,
        string $title,
        string $text,
        string $date = '2026-12-14T10:00:00Z',
        ?array $about = null,
    ): SearchDocument {
        $document = SearchDocument::from($service, [
            'type' => $type,
            'id' => $id,
            'title' => $title,
            'text' => $text,
            'link' => "/{$type}s/$id",
            'date' => $date,
            'about' => $about,
        ]);

        return $document instanceof SearchDocument ? $document : throw new LogicException($document->reason);
    }

    private static function key(string $service, string $type, string $id): DocumentKey
    {
        $key = DocumentKey::from($service, $type, $id);

        return $key instanceof DocumentKey ? $key : throw new LogicException('no key');
    }

    private static function meilisearch(): MeilisearchIndex
    {
        $url = getenv('TEST_SEARCH_ENGINE_URL');
        $key = getenv('TEST_SEARCH_ENGINE_KEY');
        if (!is_string($url) || $url === '' || !is_string($key)) {
            self::markTestSkipped('No Meilisearch: set TEST_SEARCH_ENGINE_URL and TEST_SEARCH_ENGINE_KEY');
        }
        $http = HttpClient::create();
        $headers = ['headers' => ['Authorization' => "Bearer $key"]];
        $http->request('DELETE', "$url/indexes/" . MeilisearchIndex::INDEX, $headers)
            ->getStatusCode();
        $index = new MeilisearchIndex($http, $url, $key, 3);
        // the deletion is a task too: wait until the index is gone (prepare() then makes it anew)
        for (
            $i = 0; $i < 100 && $http->request('GET', "$url/indexes/" . MeilisearchIndex::INDEX, [
            'headers' => ['Authorization' => "Bearer $key"],
            ])->getStatusCode() !== 404; ++$i
        ) {
            usleep(20000);
        }
        $index->prepare();

        return $index;
    }
}
