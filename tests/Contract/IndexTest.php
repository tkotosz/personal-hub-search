<?php

declare(strict_types=1);

namespace App\Tests\Contract;

use App\Application\Search\ReadModel\Finder;
use App\Application\Search\ReadModel\Hit;
use App\Application\Search\ReadModel\Order;
use App\Application\Search\ReadModel\SearchQuery;
use App\Application\Search\ReadModel\TextPart;
use App\Domain\DocumentKey;
use App\Domain\Index;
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
        $index->put(self::document('activities', 'activity', 'a1', 'Morning ride to Tihany', 'Along the lake shore'));
        $index->put(self::document('activities', 'activity', 'a2', 'Evening run', 'Around the lake'));

        $page = $index->find(self::query('Tihany'));

        self::assertSame(['Morning ride to Tihany'], array_map(static fn (Hit $h): string => $h->title, $page->hits));
        $hit = $page->hits[0];
        self::assertSame(
            ['activities', 'activity', 'a1', '/activitys/a1'],
            [$hit->service, $hit->type, $hit->documentId, $hit->link],
        );
        self::assertSame('2026-12-14T10:00:00', $hit->date?->format('Y-m-d\TH:i:s'));
        self::assertEquals([new TextPart('Tihany', true)], self::matched($hit->titleParts));
        self::assertSame([], $hit->snippet, 'only the title matched');
        self::assertSame(1, $page->totalCount);
        self::assertFalse($page->hasNextPage);
    }

    /** @param Closure(): (Index&Finder) $adapter */
    #[DataProvider('adapters')]
    public function testAMatchInTheTextGivesASnippet(Closure $adapter): void
    {
        $index = $adapter();
        $index->put(self::document('activities', 'activity', 'a1', 'Morning ride', 'Along the lake shore'));

        $hit = $index->find(self::query('shore'))->hits[0] ?? null;

        self::assertNotNull($hit);
        $matched = array_map(static fn (TextPart $p): string => $p->text, self::matched($hit->snippet));
        self::assertContains('shore', $matched);
    }

    /** @param Closure(): (Index&Finder) $adapter */
    #[DataProvider('adapters')]
    public function testFiltersOrderPagesAndRemoval(Closure $adapter): void
    {
        $index = $adapter();
        $index->put(self::document('activities', 'activity', 'a1', 'Tihany ride', '', '2026-12-01T10:00:00Z'));
        $index->put(self::document('activities', 'activity', 'a2', 'Tihany run', '', '2026-12-10T10:00:00Z'));
        $index->put(self::document('files', 'file', 'f1', 'Tihany map', '', '2026-12-05T10:00:00Z'));

        $files = $index->find(self::query('tihany', services: ['files']));
        $activities = $index->find(self::query('tihany', types: ['activity']));
        $newestFirst = $index->find(self::query('tihany', order: Order::Date, first: 2));
        $rest = $index->find(self::query('tihany', order: Order::Date, first: 2, offset: 2));

        self::assertSame(['Tihany map'], self::titles($files->hits));
        self::assertEqualsCanonicalizing(['Tihany ride', 'Tihany run'], self::titles($activities->hits));
        self::assertSame(['Tihany run', 'Tihany map'], self::titles($newestFirst->hits));
        self::assertTrue($newestFirst->hasNextPage);
        self::assertSame(3, $newestFirst->totalCount);
        self::assertSame(['Tihany ride'], self::titles($rest->hits));
        self::assertFalse($rest->hasNextPage);
        self::assertSame(3, $index->count());

        $index->remove([self::key('files', 'file', 'f1'), self::key('files', 'file', 'never')]);

        self::assertSame(2, $index->count());
        self::assertSame([], $index->find(self::query('lease'))->hits);
    }

    /** @param Closure(): (Index&Finder) $adapter */
    #[DataProvider('adapters')]
    public function testADocumentPutAgainReplacesTheEarlierOne(Closure $adapter): void
    {
        $index = $adapter();
        $index->put(self::document('activities', 'activity', 'a1', 'Morning ride', ''));
        $index->put(self::document('activities', 'activity', 'a1', 'Evening ride', ''));

        self::assertSame(1, $index->count());
        self::assertSame(['Evening ride'], self::titles($index->find(self::query('ride'))->hits));
        self::assertTrue($index->isUp());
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
     * @param int<1, 50> $first
     * @param int<0, max> $offset
     */
    private static function query(
        string $words,
        ?array $services = null,
        ?array $types = null,
        Order $order = Order::Relevance,
        int $first = 20,
        int $offset = 0,
    ): SearchQuery {
        return new SearchQuery($words, $services, $types, $order, $first, $offset);
    }

    private static function document(
        string $service,
        string $type,
        string $id,
        string $title,
        string $text,
        string $date = '2026-12-14T10:00:00Z',
    ): SearchDocument {
        $document = SearchDocument::from($service, [
            'type' => $type,
            'id' => $id,
            'title' => $title,
            'text' => $text,
            'link' => "/{$type}s/$id",
            'date' => $date,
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
        $index = new MeilisearchIndex($http, $url, $key);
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
