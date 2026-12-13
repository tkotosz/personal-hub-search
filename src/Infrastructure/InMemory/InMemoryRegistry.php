<?php

declare(strict_types=1);

namespace App\Infrastructure\InMemory;

use App\Application\ShowStatus\ReadModel\ServiceStatus;
use App\Application\ShowStatus\ReadModel\Status;
use App\Application\ShowStatus\ReadModel\StatusView;
use App\Domain\DocumentKey;
use App\Domain\Registry;
use App\Domain\Reindex;
use App\Domain\Reindexes;
use App\Domain\Stored;
use App\Infrastructure\Uuid7;
use DateTimeImmutable;

use function Safe\json_encode;

/**
 * The registry and the reindexes in memory: for the application tests. The events a real store
 * announces are only listed (`announced`).
 */
final class InMemoryRegistry implements Registry, Reindexes, StatusView
{
    /** @var array<string, array{key: DocumentKey, stored: Stored, appliedAt: DateTimeImmutable}> */
    private array $documents = [];

    /** @var array<string, Reindex> by id, oldest first */
    private array $reindexes = [];

    /** @var list<string> the event types the real store would have recorded, with their data as JSON */
    public array $announced = [];

    public function stored(DocumentKey $key): ?Stored
    {
        return ($this->documents[$key->asString()] ?? null)['stored'] ?? null;
    }

    public function recordUpdated(DocumentKey $key, DateTimeImmutable $eventTime, DateTimeImmutable $appliedAt): void
    {
        $this->documents[$key->asString()] = [
            'key' => $key,
            'stored' => new Stored($eventTime, false),
            'appliedAt' => $appliedAt,
        ];
    }

    public function recordDeleted(DocumentKey $key, DateTimeImmutable $eventTime, DateTimeImmutable $appliedAt): void
    {
        $this->documents[$key->asString()] = [
            'key' => $key,
            'stored' => new Stored($eventTime, true),
            'appliedAt' => $appliedAt,
        ];
    }

    public function appliedBefore(string $service, DateTimeImmutable $before): array
    {
        $keys = [];
        foreach ($this->documents as $document) {
            $theirs = $document['key']->service === $service && !$document['stored']->deleted;
            if ($theirs && $document['appliedAt'] < $before) {
                $keys[] = $document['key'];
            }
        }

        return $keys;
    }

    public function purgeTombstones(DateTimeImmutable $before): int
    {
        $old = array_filter(
            $this->documents,
            static fn (array $d): bool => $d['stored']->deleted && $d['appliedAt'] < $before,
        );
        $this->documents = array_diff_key($this->documents, $old);

        return count($old);
    }

    public function request(?array $services, DateTimeImmutable $at): Reindex
    {
        $reindex = new Reindex(Uuid7::at($at), $at, $services);
        $this->reindexes[$reindex->id] = $reindex;
        $this->announced[] = 'search.reindex.requested '
            . json_encode(['reindexId' => $reindex->id, 'services' => $services]);

        return $reindex;
    }

    public function answer(string $reindexId, string $service, int $count, DateTimeImmutable $at): ?Reindex
    {
        $reindex = $this->reindexes[$reindexId] ?? null;
        if ($reindex === null) {
            return null;
        }
        $completed = array_values(array_unique([...$reindex->completed, $service]));
        sort($completed);

        $answered = new Reindex($reindex->id, $reindex->requestedAt, $reindex->services, $completed);
        $this->reindexes[$reindexId] = $answered;

        return $answered;
    }

    public function last(): ?Reindex
    {
        return $this->reindexes === [] ? null : $this->reindexes[array_key_last($this->reindexes)];
    }

    public function status(): Status
    {
        $services = [];
        foreach ($this->documents as $document) {
            if ($document['stored']->deleted) {
                continue;
            }
            $name = $document['key']->service;
            $last = $services[$name]['last'] ?? null;
            $services[$name] = [
                'count' => ($services[$name]['count'] ?? 0) + 1,
                'last' => $last === null || $document['appliedAt'] > $last ? $document['appliedAt'] : $last,
            ];
        }
        ksort($services);
        $list = [];
        foreach ($services as $name => $service) {
            $list[] = new ServiceStatus($name, $service['count'], $service['last']);
        }

        $count = array_sum(array_map(static fn (ServiceStatus $s): int => $s->documentCount, $list));

        return new Status($count, $list, $this->last());
    }
}
