<?php

declare(strict_types=1);

namespace App\Domain;

use DateTimeImmutable;
use RuntimeException;

/**
 * What the service remembers of each document (not its text: that is the index's), for the
 * contract's order rule and for reindexing. It can be down, as a database can: that throws.
 */
interface Registry
{
    /** @throws RuntimeException the store is down */
    public function stored(DocumentKey $key): ?Stored;

    /**
     * Remembers that the document was put in the index, from an event of `$eventTime`.
     *
     * @throws RuntimeException the store is down
     */
    public function recordUpdated(DocumentKey $key, DateTimeImmutable $eventTime, DateTimeImmutable $appliedAt): void;

    /**
     * Remembers the document as deleted (a tombstone), from an event of `$eventTime`.
     *
     * @throws RuntimeException the store is down
     */
    public function recordDeleted(DocumentKey $key, DateTimeImmutable $eventTime, DateTimeImmutable $appliedAt): void;

    /**
     * A service's documents (not deleted) last applied before `$before`: those its reindex did not
     * send again.
     *
     * @return list<DocumentKey>
     * @throws RuntimeException the store is down
     */
    public function appliedBefore(string $service, DateTimeImmutable $before): array;

    /**
     * Forgets tombstones applied before `$before`.
     *
     * @return int how many
     * @throws RuntimeException the store is down
     */
    public function purgeTombstones(DateTimeImmutable $before): int;
}
