<?php

declare(strict_types=1);

namespace App\Application\ShowStatus\ReadModel;

use DateTimeImmutable;

/** One sending service: how many of its documents are in, and when one was last applied. */
final readonly class ServiceStatus
{
    public function __construct(
        public string $service,
        public int $documentCount,
        public ?DateTimeImmutable $lastUpdatedAt,
    ) {
    }
}
