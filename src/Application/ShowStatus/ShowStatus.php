<?php

declare(strict_types=1);

namespace App\Application\ShowStatus;

use App\Application\ShowStatus\Component\ReadStatus;
use App\Application\ShowStatus\ReadModel\Status;
use App\Application\ShowStatus\ReadModel\StatusQuery;
use Turnout\Pipeline\BrokenPipe;
use Turnout\Pipeline\Pipeline;

/** The use case that only reads: what is in the index, by service, and the last reindex. */
final readonly class ShowStatus
{
    /** @return Pipeline<StatusQuery, Status, BrokenPipe> */
    public function __invoke(): Pipeline
    {
        return Pipeline::for(StatusQuery::class, 'Show status')
            ->pipe(ReadStatus::class);
    }
}
