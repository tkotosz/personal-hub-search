<?php

declare(strict_types=1);

namespace App\Infrastructure\Meilisearch;

use App\Application\Search\ReadModel\Finder;
use App\Application\Search\ReadModel\Hit;
use App\Application\Search\ReadModel\HitPage;
use App\Application\Search\ReadModel\Order;
use App\Application\Search\ReadModel\SearchQuery;
use App\Domain\DocumentKey;
use App\Domain\Index;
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
 * one index, `documents`, its primary key the SHA-1 of the document's key (Meilisearch allows only
 * `a-zA-Z0-9-_` in ids). Every write waits for Meilisearch's task to finish, so a write that
 * failed throws (and its event is tried again) and the next read sees it. Only this class knows
 * the engine.
 */
final readonly class MeilisearchIndex implements Index, Finder
{
    public const string INDEX = 'documents';

    /** the characters the engine marks a match with (SearchDocument takes control characters out of documents) */
    private const string START = "\u{1}";
    private const string END = "\u{2}";

    public function __construct(
        private HttpClientInterface $http,
        private string $url,
        private string $key,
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
            'filterableAttributes' => ['service', 'type'],
            'sortableAttributes' => ['dateTs'],
        ]);
    }

    public function put(SearchDocument $document): void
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
        ]]);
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

    public function find(SearchQuery $query): HitPage
    {
        $filters = [];
        if ($query->services !== null) {
            $filters[] = 'service IN [' . implode(', ', array_map(self::quoted(...), $query->services)) . ']';
        }
        if ($query->types !== null) {
            $filters[] = 'type IN [' . implode(', ', array_map(self::quoted(...), $query->types)) . ']';
        }
        $answer = $this->call('POST', '/indexes/' . self::INDEX . '/search', array_filter([
            'q' => $query->words,
            'offset' => $query->offset,
            'limit' => $query->first + 1,
            'filter' => $filters === [] ? null : implode(' AND ', $filters),
            'sort' => $query->order === Order::Date ? ['dateTs:desc'] : null,
            'attributesToRetrieve' => ['service', 'type', 'documentId', 'title', 'link', 'date'],
            'attributesToHighlight' => ['title', 'text'],
            'attributesToCrop' => ['text'],
            'cropLength' => 30,
            'cropMarker' => '…',
            'highlightPreTag' => self::START,
            'highlightPostTag' => self::END,
        ], static fn (mixed $value): bool => $value !== null), allowStatus: 404);
        $rows = is_array($answer['hits'] ?? null) ? array_values($answer['hits']) : [];
        $hits = [];
        foreach (array_slice($rows, 0, $query->first) as $row) {
            if (is_array($row)) {
                $hits[] = self::hit($row);
            }
        }
        $total = is_int($answer['estimatedTotalHits'] ?? null) ? $answer['estimatedTotalHits'] : count($rows);

        return new HitPage($hits, count($rows) > $query->first, max($total, $query->offset + count($hits)));
    }

    /** @param array<array-key, mixed> $row */
    private static function hit(array $row): Hit
    {
        $formatted = is_array($row['_formatted'] ?? null) ? $row['_formatted'] : [];
        $title = is_string($row['title'] ?? null) ? $row['title'] : '';
        $text = is_string($formatted['text'] ?? null) ? $formatted['text'] : '';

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
            // the snippet only when the text itself matched
            str_contains($text, self::START) ? Highlighted::parts($text, self::START, self::END) : [],
            is_string($row['link'] ?? null) ? $row['link'] : '/',
            self::date($row['date'] ?? null),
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
     * @param array<array-key, mixed> $body
     * @throws RuntimeException the engine is down, or refused the write
     */
    private function task(string $method, string $path, array $body, ?string $allowError = null): void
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
