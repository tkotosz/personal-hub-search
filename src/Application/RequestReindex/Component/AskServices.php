<?php

declare(strict_types=1);

namespace App\Application\RequestReindex\Component;

use App\Application\RequestReindex\Data\ServiceNames;
use App\Domain\Reindex;
use App\Domain\Reindexes;
use Psr\Clock\ClockInterface;

/** The reindex recorded and announced, asked now. The store can be down: that throws. */
final readonly class AskServices
{
    public function __construct(private Reindexes $reindexes, private ClockInterface $clock)
    {
    }

    public function __invoke(ServiceNames $services): Reindex
    {
        return $this->reindexes->request($services->names, $this->clock->now());
    }
}
