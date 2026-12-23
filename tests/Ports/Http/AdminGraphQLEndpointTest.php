<?php

declare(strict_types=1);

namespace App\Tests\Ports\Http;

use App\Application\RequestReindex\Data\ReindexRequest;
use App\Application\RequestReindex\RequestReindex;
use App\Application\Search\ReadModel\FoundBy;
use App\Application\Search\ReadModel\Hit;
use App\Application\Search\ReadModel\HitPage;
use App\Application\Search\ReadModel\Order;
use App\Application\Search\ReadModel\SearchQuery;
use App\Application\Search\ReadModel\TextPart;
use App\Application\Search\Search;
use App\Application\ShowStatus\ReadModel\ServiceStatus;
use App\Application\ShowStatus\ReadModel\Status;
use App\Application\ShowStatus\ShowStatus;
use App\Domain\InvalidServiceName;
use App\Domain\Reindex;
use App\Presentation\Http\GraphQL\AdminGraphQLEndpoint;
use App\Tests\TestContainer;
use LogicException;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\ServerRequestInterface;
use RuntimeException;
use Safe\DateTimeImmutable;
use Tkotosz\Container\Container;
use Turnout\Pipeline\BrokenPipe;
use Turnout\Pipeline\NotAccepted;
use Turnout\Pipelines;
use Turnout\Testing\Requests;
use Turnout\Testing\Responses;
use Turnout\Testing\StandIn;

/**
 * A port test: the GraphQL endpoint on requests, stand-ins in place of its use cases. It checks
 * the endpoint's own work: the arguments made into the use cases' commands (the cursor an offset),
 * and each result and error answered in GraphQL's shape (user errors, GraphQL errors).
 */
final class AdminGraphQLEndpointTest extends TestCase
{
    public function testTheArgumentsAreTheQueryAndTheHitsAreAnsweredInParts(): void
    {
        $search = StandIn::giving(new HitPage([new Hit(
            'activities',
            'activity',
            'a1',
            'Ride to Tihany',
            [new TextPart('Ride to ', false), new TextPart('Tihany', true)],
            [],
            '/activities/a1',
            new DateTimeImmutable('2026-12-14T10:00:00Z'),
            [FoundBy::Words, FoundBy::Meaning],
            null,
            '/brain/memories/owner/n1',
        )], true, 41, true));

        $answer = self::send(self::query(
            '{ search(query: "tihany", services: ["activities"], order: DATE, first: 99, after: "MjA=") '
            . '{ nodes { service type documentId title titleParts { text match } snippet { text } '
            . 'link date foundBy memoryLink } '
            . 'pageInfo { hasNextPage endCursor } totalCount meaningSkipped } }',
        ), [Search::class => $search]);

        self::assertEquals(new SearchQuery('tihany', ['activities'], null, Order::Date, 50, 20), $search->received());
        self::assertSame(['data' => ['search' => [
            'nodes' => [[
                'service' => 'activities',
                'type' => 'activity',
                'documentId' => 'a1',
                'title' => 'Ride to Tihany',
                'titleParts' => [['text' => 'Ride to ', 'match' => false], ['text' => 'Tihany', 'match' => true]],
                'snippet' => [],
                'link' => '/activities/a1',
                'date' => '2026-12-14T10:00:00.000Z',
                'foundBy' => ['WORDS', 'MEANING'],
                'memoryLink' => '/brain/memories/owner/n1',
            ]],
            'pageInfo' => ['hasNextPage' => true, 'endCursor' => 'MjE='],
            'totalCount' => 41,
            'meaningSkipped' => true,
        ]]], Responses::json($answer));
    }

    public function testACursorThatNamesNoOffsetStartsFromTheBeginning(): void
    {
        $search = StandIn::giving(HitPage::none());

        self::send(
            self::query('{ search(query: "x", after: "not a cursor") { totalCount } }'),
            [Search::class => $search],
        );

        self::assertEquals(new SearchQuery('x', null, null, Order::Relevance, 20, 0), $search->received());
    }

    public function testTheStatusIsAnswered(): void
    {
        $reindex = new Reindex(
            '01a27107-0000-7000-8000-000000000000',
            new DateTimeImmutable('2026-12-14T09:00:00Z'),
            null,
            ['files'],
        );
        $files = new ServiceStatus('files', 3, new DateTimeImmutable('2026-12-14T09:01:00Z'));
        $status = StandIn::giving(new Status(3, [$files], $reindex));

        $answer = self::send(self::query(
            '{ searchStatus { documentCount services { service documentCount lastUpdatedAt } '
            . 'lastReindex { reindexId requestedAt services completed } } }',
        ), [ShowStatus::class => $status]);

        self::assertSame(['data' => ['searchStatus' => [
            'documentCount' => 3,
            'services' => [['service' => 'files', 'documentCount' => 3, 'lastUpdatedAt' => '2026-12-14T09:01:00.000Z']],
            'lastReindex' => [
                'reindexId' => '01a27107-0000-7000-8000-000000000000',
                'requestedAt' => '2026-12-14T09:00:00.000Z',
                'services' => null,
                'completed' => ['files'],
            ],
        ]]], Responses::json($answer));
    }

    public function testAReindexIsAskedForAndARefusedNameIsAUserError(): void
    {
        $asked = StandIn::giving(new Reindex('r1', new DateTimeImmutable('2026-12-14T09:00:00Z'), ['files']));
        $refused = StandIn::giving(new InvalidServiceName(1, 'Bad!'));

        $ok = self::send(
            self::query('mutation { reindexSearch(services: ["files"]) { reindex { services } userErrors { code } } }'),
            [RequestReindex::class => $asked],
        );
        $no = self::send(
            self::query(
                'mutation { reindexSearch(services: ["files", "Bad!"]) '
                . '{ reindex { reindexId } userErrors { path code } } }',
            ),
            [RequestReindex::class => $refused],
        );

        self::assertEquals(new ReindexRequest(['files']), $asked->received());
        self::assertSame(
            ['data' => ['reindexSearch' => ['reindex' => ['services' => ['files']], 'userErrors' => []]]],
            Responses::json($ok),
        );
        self::assertSame(['data' => ['reindexSearch' => [
            'reindex' => null,
            'userErrors' => [['path' => ['services', '1'], 'code' => 'INVALID_SERVICE_NAME']],
        ]]], Responses::json($no));
    }

    public function testAnEngineThatIsDownIsAGraphQLError(): void
    {
        $answer = self::send(
            self::query('{ search(query: "x") { totalCount } }'),
            [Search::class => StandIn::giving(new BrokenPipe(new RuntimeException('down'), 'FindHits'))],
        );

        self::assertSame(200, Responses::status($answer));
        $json = Responses::json($answer);
        self::assertIsArray($json);
        self::assertArrayHasKey('errors', $json);
    }

    public function testTheSubgraphGivesItsSchemaToTheGateway(): void
    {
        $json = Responses::json(self::send(self::query('{ _service { sdl } }'), []));

        self::assertIsArray($json);
        self::assertIsArray($json['data'] ?? null);
        self::assertIsArray($json['data']['_service'] ?? null);
        self::assertIsString($json['data']['_service']['sdl'] ?? null);
        self::assertStringContainsString('type SearchHit', $json['data']['_service']['sdl']);
    }

    /** @param array<string, mixed> $variables */
    private static function query(string $query, array $variables = []): ServerRequestInterface
    {
        return Requests::json('/graphql/admin', ['query' => $query, 'variables' => $variables]);
    }

    /** @param array<class-string, StandIn> $standIns */
    private static function send(ServerRequestInterface $request, array $standIns): mixed
    {
        // the resolvers run the use cases through the container's Pipelines: the stand-ins go there
        $container = TestContainer::create([
            Pipelines::class => static fn (Container $c): Pipelines => new Pipelines($c)->with($standIns),
        ]);
        $endpoint = $container->get(Pipelines::class)->resolve(AdminGraphQLEndpoint::class);
        $answer = $endpoint($request);
        if ($answer instanceof NotAccepted) {
            throw new LogicException('The endpoint did not take the request');
        }

        return $answer;
    }
}
