<?php

declare(strict_types=1);

namespace App\Domain;

use DateTimeImmutable;
use RuntimeException;

/** The reindexes asked for and the services' answers. It can be down, as a database can: that throws. */
interface Reindexes
{
    /**
     * Records a reindex and announces it (`search.reindex.requested`) in the same transaction:
     * both are saved, or neither.
     *
     * @param list<string>|null $services
     * @throws RuntimeException the store is down
     */
    public function request(?array $services, DateTimeImmutable $at): Reindex;

    /**
     * Records a service's answer to a reindex; null when no such reindex was asked for.
     *
     * @throws RuntimeException the store is down
     */
    public function answer(string $reindexId, string $service, int $count, DateTimeImmutable $at): ?Reindex;

    /** @throws RuntimeException the store is down */
    public function last(): ?Reindex;
}
