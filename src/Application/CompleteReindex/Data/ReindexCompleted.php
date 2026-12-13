<?php

declare(strict_types=1);

namespace App\Application\CompleteReindex\Data;

use DateTimeImmutable;

/** The command: a `<service>.searchReindex.completed` event's sender and `data` (`{reindexId, count}`). */
final readonly class ReindexCompleted
{
    /** @param array<array-key, mixed> $data */
    public function __construct(public string $service, public array $data, public DateTimeImmutable $receivedAt)
    {
    }
}
