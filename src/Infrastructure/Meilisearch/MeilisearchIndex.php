<?php

declare(strict_types=1);

namespace App\Infrastructure\Meilisearch;

use App\Application\Search\ReadModel\Finder;
use App\Application\Search\ReadModel\FoundBy;
use App\Application\Search\ReadModel\Hit;
use App\Application\Search\ReadModel\Order;
use App\Application\Search\ReadModel\SearchQuery;
use App\Application\Search\ReadModel\WordMatches;
use App\Domain\DocumentKey;
use App\Domain\Index;
use App\Domain\Meaning\Meaning;
use App\Domain\RecordRef;
use App\Domain\SearchDocument;
use DateTimeImmutable;
use DateTimeZone;
use Exception;
use RuntimeException;
use Safe\DateTimeImmutable as SafeDateTimeImmutable;
use Symfony\Contracts\HttpClient\Exception\ExceptionInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;

/**
 * The index in Meilisearch, over its HTTP API (https://www.meilisearch.com/docs/reference/api):
 * one index, `things`, its primary key the SHA-1 of the document's key (Meilisearch allows only
 * `a-zA-Z0-9-_` in ids). Every write waits for Meilisearch's task to finish, so a write that
 * failed throws (and its event is tried again) and the next read sees it. A document compared by
 * meaning carries its vectors, made by the embedder and not by the engine (`userProvided`), and the
 * version of the model that made them; every other one says it has none, as the engine refuses a
 * document that says nothing. Only this class knows the engine.
 */
final readonly class MeilisearchIndex implements Index, Finder
{
    public const string INDEX = 'things';

    /** the index before search by meaning: vectors can't be added to an index with documents in it */
    private const string OLD_INDEX = 'documents';

    /** the engine's name for the vectors we give it */
    private const string EMBEDDER = 'meaning';

    /** the characters the engine marks a match with (SearchDocument takes control characters out of documents) */
    private const string START = "\u{1}";
    private const string END = "\u{2}";

    public function __construct(
        private HttpClientInterface $http,
        private string $url,
        private string $key,
        private int $dimensions,
        private float $taskTimeout = 10.0,
    ) {
    }

    public function prepare(): void
    {
        $this->task(
            'POST',
            '/indexes',
            ['uid' => self::INDEX, 'primaryKey' => 'key'],
            allowError: 'index_already_exists',
        );
        $this->task('PATCH', '/indexes/' . self::INDEX . '/settings', [
            // best first: a match in the title, then in the keywords, then in the text
            'searchableAttributes' => ['title', 'keywords', 'text'],
            'filterableAttributes' => ['service', 'type', 'meaningModel'],
            'sortableAttributes' => ['dateTs'],
            'embedders' => [self::EMBEDDER => ['source' => 'userProvided', 'dimensions' => $this->dimensions]],
        ]);
        $this->task('DELETE', '/indexes/' . self::OLD_INDEX, null, allowError: 'index_not_found');
    }

    public function put(SearchDocument $document, ?Meaning $meaning): void
    {
        $this->task('POST', '/indexes/' . self::INDEX . '/documents', [[
            'key' => self::id($document->key),
            'service' => $document->key->service,
            'type' => $document->key->type,
            'documentId' => $document->key->id,
            'title' => $document->title,
            'text' => $document->text,
            'link' => $document->link,
            'date' => $document->date?->format('Y-m-d\TH:i:s.v\Z'),
            'dateTs' => $document->date?->getTimestamp(),
            'language' => $document->language,
            'keywords' => $document->keywords,
            'about' => $document->about === null
                ? null
                : ['service' => $document->about->service, 'id' => $document->about->id],
            ...self::vectors($meaning),
        ]]);
    }

    public function giveMeaning(DocumentKey $key, Meaning $meaning): void
    {
        $id = self::id($key);
        $path = '/indexes/' . self::INDEX . '/documents';
        // the engine would make a document of a key it does not have
        if ($this->call('GET', "$path/$id?fields=key", null, allowStatus: 404) !== []) {
            $this->task('PUT', $path, [['key' => $id, ...self::vectors($meaning)]]);
        }
    }

    public function remove(array $keys): void
    {
        foreach (array_chunk($keys, 1000) as $chunk) {
            $this->task(
                'POST',
                '/indexes/' . self::INDEX . '/documents/delete-batch',
                array_map(self::id(...), $chunk),
            );
        }
    }

    public function count(): int
    {
        $stats = $this->call('GET', '/indexes/' . self::INDEX . '/stats', null, allowStatus: 404);

        return is_int($stats['numberOfDocuments'] ?? null) ? $stats['numberOfDocuments'] : 0;
    }

    public function isUp(): bool
    {
        try {
            return ($this->call('GET', '/health', null)['status'] ?? null) === 'available';
        } catch (RuntimeException) {
            return false;
        }
    }

    public function byWords(SearchQuery $query, int $most): WordMatches
    {
        $asked = [
            'limit' => $most,
            'sort' => $query->order === Order::Date ? ['dateTs:desc'] : null,
        ];
        // every word; none has them all: some of them, the rare words before the common ones
        $all = $this->search($query, [...$asked, 'matchingStrategy' => 'all'], FoundBy::Words);

        return $all->hits === []
            ? $this->search($query, [...$asked, 'matchingStrategy' => 'frequency'], FoundBy::Words)
            : $all;
    }

    public function byMeaning(SearchQuery $query, Meaning $question, int $most): array
    {
        return $this->search($query, [
            'limit' => $most,
            'vector' => $question->vectors[0],
            'hybrid' => ['embedder' => self::EMBEDDER, 'semanticRatio' => 1.0],
        ], FoundBy::Meaning, ['meaningModel = ' . self::quoted($question->model)])->hits;
    }

    /**
     * @param array<string, mixed> $asked
     * @param list<string> $filters besides the query's own
     */
    private function search(SearchQuery $query, array $asked, FoundBy $foundBy, array $filters = []): WordMatches
    {
        if ($query->services !== null) {
            $filters[] = 'service IN [' . implode(', ', array_map(self::quoted(...), $query->services)) . ']';
        }
        if ($query->types !== null) {
            $filters[] = 'type IN [' . implode(', ', array_map(self::quoted(...), $query->types)) . ']';
        }
        $answer = $this->call('POST', '/indexes/' . self::INDEX . '/search', array_filter([
            'q' => $query->words,
            'filter' => $filters === [] ? null : implode(' AND ', $filters),
            'attributesToRetrieve' => ['service', 'type', 'documentId', 'title', 'link', 'date', 'about'],
            'attributesToHighlight' => ['title', 'text'],
            'attributesToCrop' => ['text'],
            'cropLength' => 30,
            'cropMarker' => '…',
            'highlightPreTag' => self::START,
            'highlightPostTag' => self::END,
            ...$asked,
        ], static fn (mixed $value): bool => $value !== null), allowStatus: 404);
        $hits = [];
        foreach (is_array($answer['hits'] ?? null) ? $answer['hits'] : [] as $row) {
            if (is_array($row)) {
                $hits[] = self::hit($row, $foundBy);
            }
        }
        $total = is_int($answer['estimatedTotalHits'] ?? null) ? $answer['estimatedTotalHits'] : 0;

        return new WordMatches($hits, max($total, count($hits)));
    }

    /** @return array<string, mixed> what a document says of its meaning */
    private static function vectors(?Meaning $meaning): array
    {
        return [
            'meaningModel' => $meaning?->model,
            '_vectors' => [self::EMBEDDER => $meaning === null
                ? null
                : ['embeddings' => $meaning->vectors, 'regenerate' => false]],
        ];
    }

    /** @param array<array-key, mixed> $row */
    private static function hit(array $row, FoundBy $foundBy): Hit
    {
        $formatted = is_array($row['_formatted'] ?? null) ? $row['_formatted'] : [];
        $title = is_string($row['title'] ?? null) ? $row['title'] : '';
        $text = is_string($formatted['text'] ?? null) ? $formatted['text'] : '';
        $about = RecordRef::from($row['about'] ?? null);

        return new Hit(
            is_string($row['service'] ?? null) ? $row['service'] : '',
            is_string($row['type'] ?? null) ? $row['type'] : '',
            is_string($row['documentId'] ?? null) ? $row['documentId'] : '',
            $title,
            Highlighted::parts(
                is_string($formatted['title'] ?? null) ? $formatted['title'] : $title,
                self::START,
                self::END,
            ),
            // the snippet only when the text itself matched, or its meaning did
            $text !== '' && ($foundBy === FoundBy::Meaning || str_contains($text, self::START))
                ? Highlighted::parts($text, self::START, self::END)
                : [],
            is_string($row['link'] ?? null) ? $row['link'] : '/',
            self::date($row['date'] ?? null),
            [$foundBy],
            $about instanceof RecordRef ? $about : null,
            null,
        );
    }

    private static function date(mixed $value): ?DateTimeImmutable
    {
        if (!is_string($value)) {
            return null;
        }
        try {
            return new SafeDateTimeImmutable($value)->setTimezone(new DateTimeZone('UTC'));
        } catch (Exception) {
            return null;
        }
    }

    private static function id(DocumentKey $key): string
    {
        return sha1($key->service . "\0" . $key->type . "\0" . $key->id);
    }

    /** A value in Meilisearch's filter syntax: in double quotes, `"` and `\` escaped. */
    private static function quoted(string $value): string
    {
        return '"' . addcslashes($value, '"\\') . '"';
    }

    /**
     * A write: the call, then its task waited for until it finished. A task that failed throws,
     * unless its error code is `$allowError` (an index that exists already).
     *
     * @param array<array-key, mixed>|null $body
     * @throws RuntimeException the engine is down, or refused the write
     */
    private function task(string $method, string $path, ?array $body, ?string $allowError = null): void
    {
        $answer = $this->call($method, $path, $body);
        $uid = $answer['taskUid'] ?? null;
        if (!is_int($uid)) {
            throw new RuntimeException("Meilisearch gave no task for $method $path");
        }
        $deadline = microtime(true) + $this->taskTimeout;
        do {
            $task = $this->call('GET', "/tasks/$uid", null);
            $status = $task['status'] ?? null;
            if ($status === 'succeeded') {
                return;
            }
            if ($status === 'failed' || $status === 'canceled') {
                $error = is_array($task['error'] ?? null) ? $task['error'] : [];
                if ($allowError !== null && ($error['code'] ?? null) === $allowError) {
                    return;
                }
                throw new RuntimeException(sprintf(
                    'Meilisearch task %d (%s %s) %s: %s',
                    $uid,
                    $method,
                    $path,
                    $status,
                    is_string($error['message'] ?? null) ? $error['message'] : 'no reason given',
                ));
            }
            usleep(20000);
        } while (microtime(true) < $deadline);
        throw new RuntimeException("Meilisearch task $uid ($method $path) did not finish in {$this->taskTimeout} s");
    }

    /**
     * @param array<array-key, mixed>|null $body
     * @return array<array-key, mixed> the JSON answer (empty for `$allowStatus`)
     * @throws RuntimeException the engine is down, or answered with an error
     */
    private function call(string $method, string $path, ?array $body, ?int $allowStatus = null): array
    {
        try {
            $response = $this->http->request($method, rtrim($this->url, '/') . $path, array_filter([
                'headers' => ['Authorization' => "Bearer $this->key"],
                'json' => $body,
                'timeout' => 10,
            ], static fn (mixed $value): bool => $value !== null));
            $status = $response->getStatusCode();
            if ($status === $allowStatus) {
                return [];
            }
            if ($status >= 300) {
                throw new RuntimeException(
                    "Meilisearch answered $method $path with $status: " . $response->getContent(false),
                );
            }

            return $response->toArray();
        } catch (ExceptionInterface $exception) {
            throw new RuntimeException(
                "Meilisearch could not be reached ($method $path): {$exception->getMessage()}",
                0,
                $exception,
            );
        }
    }
}
