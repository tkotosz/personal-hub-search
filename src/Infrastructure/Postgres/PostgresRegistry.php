<?php

declare(strict_types=1);

namespace App\Infrastructure\Postgres;

use App\Application\ShowStatus\ReadModel\ServiceStatus;
use App\Application\ShowStatus\ReadModel\Status;
use App\Application\ShowStatus\ReadModel\StatusView;
use App\Domain\DocumentKey;
use App\Domain\InvalidDocument;
use App\Domain\Registry;
use App\Domain\Reindex;
use App\Domain\Reindexes;
use App\Domain\Stored;
use App\Infrastructure\Uuid7;
use DateTimeImmutable;
use DateTimeZone;
use PDO;
use PDOException;
use RuntimeException;
use Throwable;
use Tkotosz\CloudEventsOutbox\EventRecorder;

use function Safe\json_decode;
use function Safe\json_encode;
use function Safe\preg_match;

/**
 * The registry and the reindexes in the service's PostgreSQL database (`migrations/001-search.sql`).
 * A reindex and its `search.reindex.requested` event (into the outbox table, through the same
 * connection) are saved in one transaction.
 */
final readonly class PostgresRegistry implements Registry, Reindexes, StatusView
{
    /** how a time is written to the database: UTC, microseconds */
    private const string TIME = 'Y-m-d H:i:s.uP';

    /** how a time is read back: PostgreSQL's to_char() pattern, and PHP's for it */
    private const string TEXT = "'YYYY-MM-DD\"T\"HH24:MI:SS.US\"Z\"'";
    private const string READ = 'Y-m-d\TH:i:s.u\Z';

    public function __construct(private PDO $pdo, private EventRecorder $events)
    {
    }

    public function stored(DocumentKey $key): ?Stored
    {
        $row = $this->one(
            "SELECT to_char(event_time AT TIME ZONE 'UTC', " . self::TEXT . ') AS event_time, deleted '
            . 'FROM documents WHERE service = ? AND type = ? AND id = ?',
            [$key->service, $key->type, $key->id],
        );

        return $row === null
            ? null
            : new Stored(self::time($row['event_time'] ?? null), (bool) ($row['deleted'] ?? false));
    }

    public function recordUpdated(DocumentKey $key, DateTimeImmutable $eventTime, DateTimeImmutable $appliedAt): void
    {
        $this->record($key, $eventTime, $appliedAt, false);
    }

    public function recordDeleted(DocumentKey $key, DateTimeImmutable $eventTime, DateTimeImmutable $appliedAt): void
    {
        $this->record($key, $eventTime, $appliedAt, true);
    }

    public function appliedBefore(string $service, DateTimeImmutable $before): array
    {
        $keys = [];
        foreach (
            $this->all(
                'SELECT service, type, id FROM documents WHERE service = ? AND NOT deleted AND applied_at < ?',
                [$service, $before->format(self::TIME)],
            ) as $row
        ) {
            $key = DocumentKey::from(self::text($row['service'] ?? null), $row['type'] ?? null, $row['id'] ?? null);
            if ($key instanceof InvalidDocument) {
                throw new RuntimeException("A stored document has no valid key: $key->reason");
            }
            $keys[] = $key;
        }

        return $keys;
    }

    public function purgeTombstones(DateTimeImmutable $before): int
    {
        try {
            $delete = $this->pdo->prepare('DELETE FROM documents WHERE deleted AND applied_at < ?');
            $delete->execute([$before->format(self::TIME)]);

            return $delete->rowCount();
        } catch (PDOException $exception) {
            throw self::down($exception);
        }
    }

    public function request(?array $services, DateTimeImmutable $at): Reindex
    {
        $reindex = new Reindex(Uuid7::at($at), $at, $services);
        try {
            $this->pdo->beginTransaction();
            $this->pdo->prepare('INSERT INTO reindexes (reindex_id, requested_at, services) VALUES (?, ?, ?)')
                ->execute([$reindex->id, $at->format(self::TIME), $services === null ? null : json_encode($services)]);
            $this->events->record(
                'search.reindex.requested',
                $reindex->id,
                ['reindexId' => $reindex->id, 'services' => $services],
            );
            $this->pdo->commit();
        } catch (Throwable $exception) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw self::down($exception);
        }

        return $reindex;
    }

    public function answer(string $reindexId, string $service, int $count, DateTimeImmutable $at): ?Reindex
    {
        if (preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/', $reindexId) !== 1) {
            return null;
        }
        if ($this->reindex($reindexId) === null) {
            return null;
        }
        try {
            $this->pdo->prepare(
                'INSERT INTO reindex_answers (reindex_id, service, count, completed_at) VALUES (?, ?, ?, ?) '
                . 'ON CONFLICT (reindex_id, service) DO UPDATE SET count = EXCLUDED.count, '
                . 'completed_at = EXCLUDED.completed_at',
            )->execute([$reindexId, $service, $count, $at->format(self::TIME)]);
        } catch (PDOException $exception) {
            throw self::down($exception);
        }

        return $this->reindex($reindexId);
    }

    public function last(): ?Reindex
    {
        $row = $this->one('SELECT reindex_id FROM reindexes ORDER BY reindex_id DESC LIMIT 1', []);

        return $row === null ? null : $this->reindex(self::text($row['reindex_id'] ?? null));
    }

    public function status(): Status
    {
        $services = [];
        foreach (
            $this->all(
                "SELECT service, COUNT(*) AS count, "
                . "to_char(MAX(applied_at) AT TIME ZONE 'UTC', " . self::TEXT . ') AS last '
                . 'FROM documents WHERE NOT deleted GROUP BY service ORDER BY service',
                [],
            ) as $row
        ) {
            $services[] = new ServiceStatus(
                self::text($row['service'] ?? null),
                is_numeric($row['count'] ?? null) ? (int) $row['count'] : 0,
                self::time($row['last'] ?? null),
            );
        }

        return new Status(
            array_sum(array_map(static fn (ServiceStatus $s): int => $s->documentCount, $services)),
            $services,
            $this->last(),
        );
    }

    private function record(
        DocumentKey $key,
        DateTimeImmutable $eventTime,
        DateTimeImmutable $appliedAt,
        bool $deleted,
    ): void {
        try {
            $this->pdo->prepare(
                'INSERT INTO documents (service, type, id, event_time, applied_at, deleted) VALUES (?, ?, ?, ?, ?, ?) '
                . 'ON CONFLICT (service, type, id) DO UPDATE SET event_time = EXCLUDED.event_time, '
                . 'applied_at = EXCLUDED.applied_at, deleted = EXCLUDED.deleted',
            )->execute([
                $key->service,
                $key->type,
                $key->id,
                $eventTime->format(self::TIME),
                $appliedAt->format(self::TIME),
                $deleted ? 'true' : 'false',
            ]);
        } catch (PDOException $exception) {
            throw self::down($exception);
        }
    }

    private function reindex(string $id): ?Reindex
    {
        $row = $this->one(
            "SELECT reindex_id, to_char(requested_at AT TIME ZONE 'UTC', " . self::TEXT . ') AS requested_at, services '
            . 'FROM reindexes WHERE reindex_id = CAST(? AS uuid)',
            [$id],
        );
        if ($row === null) {
            return null;
        }
        $completed = array_map(
            static fn (array $answer): string => self::text($answer['service'] ?? null),
            $this->all(
                'SELECT service FROM reindex_answers WHERE reindex_id = CAST(? AS uuid) ORDER BY service',
                [$id],
            ),
        );
        $services = is_string($row['services'] ?? null) ? json_decode($row['services'], true) : null;

        return new Reindex(
            self::text($row['reindex_id'] ?? null),
            self::time($row['requested_at'] ?? null),
            is_array($services) ? array_values(array_filter($services, is_string(...))) : null,
            $completed,
        );
    }

    /**
     * @param list<string|int|null> $parameters
     * @return array<array-key, mixed>|null
     */
    private function one(string $sql, array $parameters): ?array
    {
        return $this->all($sql, $parameters)[0] ?? null;
    }

    /**
     * @param list<string|int|null> $parameters
     * @return list<array<array-key, mixed>>
     */
    private function all(string $sql, array $parameters): array
    {
        try {
            $statement = $this->pdo->prepare($sql);
            $statement->execute($parameters);
            $rows = [];
            foreach ($statement->fetchAll(PDO::FETCH_ASSOC) as $row) {
                $rows[] = is_array($row) ? $row : [];
            }

            return $rows;
        } catch (PDOException $exception) {
            throw self::down($exception);
        }
    }

    private static function text(mixed $value): string
    {
        return is_string($value) ? $value : throw new RuntimeException('A stored value is not text');
    }

    private static function time(mixed $value): DateTimeImmutable
    {
        $time = is_string($value)
            ? DateTimeImmutable::createFromFormat(self::READ, $value, new DateTimeZone('UTC'))
            : false;

        return $time === false ? throw new RuntimeException('A stored time is not a time') : $time;
    }

    private static function down(Throwable $exception): RuntimeException
    {
        return $exception instanceof RuntimeException && !$exception instanceof PDOException
            ? $exception
            : new RuntimeException('The search registry could not be used: ' . $exception->getMessage(), 0, $exception);
    }
}
