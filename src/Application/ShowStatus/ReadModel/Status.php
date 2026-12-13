<?php

declare(strict_types=1);

namespace App\Application\ShowStatus\ReadModel;

use App\Domain\Reindex;

/** The documents in, by service, and the last reindex asked for. */
final readonly class Status
{
    /** @param list<ServiceStatus> $services by name */
    public function __construct(public int $documentCount, public array $services, public ?Reindex $lastReindex)
    {
    }
}
