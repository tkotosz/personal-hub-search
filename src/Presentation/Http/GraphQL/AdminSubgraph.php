<?php

declare(strict_types=1);

namespace App\Presentation\Http\GraphQL;

use App\Application\RequestReindex\Data\ReindexRequest;
use App\Application\RequestReindex\RequestReindex;
use App\Application\Search\ReadModel\FoundBy;
use App\Application\Search\ReadModel\Hit;
use App\Application\Search\ReadModel\Order;
use App\Application\Search\ReadModel\SearchQuery;
use App\Application\Search\ReadModel\TextPart;
use App\Application\Search\Search;
use App\Application\ShowStatus\ReadModel\ServiceStatus;
use App\Application\ShowStatus\ReadModel\StatusQuery;
use App\Application\ShowStatus\ShowStatus;
use App\Domain\InvalidServiceName;
use App\Domain\Reindex;
use DateTimeImmutable;
use DateTimeZone;
use RuntimeException;
use Safe\Exceptions\UrlException;
use Tkotosz\GraphQLFederation\Subgraph;
use Turnout\Pipeline\BrokenPipe;
use Turnout\Pipelines;

use function Safe\base64_decode;
use function Safe\file_get_contents;

/**
 * The admin GraphQL subgraph (`schema/admin.graphql`, a Federation v2 subgraph): each field that
 * needs one resolved by running a use case. Expected problems come back as `userErrors`; an engine
 * or store that is down (a `BrokenPipe`) is a GraphQL error, as the conventions say. The cursor is
 * the offset of the next hit, base64-encoded: opaque to clients.
 */
final class AdminSubgraph
{
    private ?Subgraph $subgraph = null;

    public function __construct(private readonly Pipelines $pipelines)
    {
    }

    public function subgraph(): Subgraph
    {
        return $this->subgraph ??= new Subgraph(
            sdl: file_get_contents(dirname(__DIR__, 4) . '/schema/admin.graphql'),
            resolvers: [
                'Query.search' => fn (mixed $root, array $args): array => $this->search($args),
                'Query.searchStatus' => fn (): array => $this->status(),
                'Mutation.reindexSearch' => fn (mixed $root, array $args): array => $this->reindex($args),
            ],
        );
    }

    /**
     * @param array<string, mixed> $args
     * @return array<string, mixed>
     */
    private function search(array $args): array
    {
        $first = is_int($args['first'] ?? null) ? max(1, min(50, $args['first'])) : 20;
        $offset = self::offset(is_string($args['after'] ?? null) ? $args['after'] : null);
        $page = $this->pipelines->run(Search::class, new SearchQuery(
            is_string($args['query'] ?? null) ? $args['query'] : '',
            self::strings($args['services'] ?? null),
            self::strings($args['types'] ?? null),
            ($args['order'] ?? null) === 'DATE' ? Order::Date : Order::Relevance,
            $first,
            $offset,
        ));
        if ($page instanceof BrokenPipe) {
            throw new RuntimeException('The search could not be run', 0, $page->exception);
        }

        return [
            'nodes' => array_map(self::hit(...), $page->hits),
            'pageInfo' => [
                'hasNextPage' => $page->hasNextPage,
                'endCursor' => $page->hits === [] ? null : base64_encode((string) ($offset + count($page->hits))),
            ],
            'totalCount' => $page->totalCount,
            'meaningSkipped' => $page->meaningSkipped,
        ];
    }

    /** @return array<string, mixed> */
    private function status(): array
    {
        $status = $this->pipelines->run(ShowStatus::class, new StatusQuery());
        if ($status instanceof BrokenPipe) {
            throw new RuntimeException('The status could not be read', 0, $status->exception);
        }

        return [
            'documentCount' => $status->documentCount,
            'services' => array_map(static fn (ServiceStatus $service): array => [
                'service' => $service->service,
                'documentCount' => $service->documentCount,
                'lastUpdatedAt' => $service->lastUpdatedAt === null ? null : self::time($service->lastUpdatedAt),
            ], $status->services),
            'lastReindex' => $status->lastReindex === null ? null : self::reindexOf($status->lastReindex),
        ];
    }

    /**
     * @param array<string, mixed> $args
     * @return array<string, mixed>
     */
    private function reindex(array $args): array
    {
        $reindex = $this->pipelines->run(
            RequestReindex::class,
            new ReindexRequest(self::strings($args['services'] ?? null)),
        );

        return match (true) {
            $reindex instanceof Reindex => ['reindex' => self::reindexOf($reindex), 'userErrors' => []],
            $reindex instanceof InvalidServiceName => ['reindex' => null, 'userErrors' => [[
                'path' => ['services', (string) $reindex->index],
                'code' => 'INVALID_SERVICE_NAME',
                'message' => 'A service name is a-z, 0-9 and -, starting with a letter, at most 50 characters.',
            ]]],
            $reindex instanceof BrokenPipe => throw new RuntimeException(
                'The reindex could not be asked for',
                0,
                $reindex->exception,
            ),
        };
    }

    /** @return array<string, mixed> */
    private static function hit(Hit $hit): array
    {
        return [
            'service' => $hit->service,
            'type' => $hit->type,
            'documentId' => $hit->documentId,
            'title' => $hit->title,
            'titleParts' => array_map(self::part(...), $hit->titleParts),
            'snippet' => array_map(self::part(...), $hit->snippet),
            'link' => $hit->link,
            'date' => $hit->date === null ? null : self::time($hit->date),
            'foundBy' => array_map(static fn (FoundBy $by): string => match ($by) {
                FoundBy::Words => 'WORDS',
                FoundBy::Meaning => 'MEANING',
            }, $hit->foundBy),
            'memoryLink' => $hit->memoryLink,
        ];
    }

    /** @return array{text: string, match: bool} */
    private static function part(TextPart $part): array
    {
        return ['text' => $part->text, 'match' => $part->match];
    }

    /** @return array<string, mixed> */
    private static function reindexOf(Reindex $reindex): array
    {
        return [
            'reindexId' => $reindex->id,
            'requestedAt' => self::time($reindex->requestedAt),
            'services' => $reindex->services,
            'completed' => $reindex->completed,
        ];
    }

    /** @return list<string>|null */
    private static function strings(mixed $value): ?array
    {
        return is_array($value) ? array_values(array_filter($value, is_string(...))) : null;
    }

    /** @return int<0, max> the offset a cursor names; a cursor that names none starts from the beginning */
    private static function offset(?string $cursor): int
    {
        if ($cursor === null) {
            return 0;
        }
        try {
            $decoded = base64_decode($cursor, true);
        } catch (UrlException) {
            return 0;
        }

        return ctype_digit($decoded) ? max(0, (int) $decoded) : 0;
    }

    private static function time(DateTimeImmutable $time): string
    {
        return $time->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d\TH:i:s.v\Z');
    }
}
