<?php

declare(strict_types=1);

namespace App\Application\CompleteReindex\Data;

/**
 * A service's answer to a reindex recorded: how many of its documents it did not send again
 * (taken out of the index), or that no such reindex was asked for (`known` false: nothing done).
 */
final readonly class ReindexAnswered
{
    public function __construct(public string $service, public bool $known, public int $removed)
    {
    }
}
