<?php

declare(strict_types=1);

namespace App\Application\PurgeTombstones;

use App\Application\PurgeTombstones\Component\ForgetOldTombstones;
use App\Application\PurgeTombstones\Data\Purged;
use App\Application\PurgeTombstones\Data\PurgeRequest;
use Turnout\Pipeline\BrokenPipe;
use Turnout\Pipeline\Pipeline;

/** The use case the worker runs once a day: tombstones past 30 days forgotten. */
final readonly class PurgeTombstones
{
    /** @return Pipeline<PurgeRequest, Purged, BrokenPipe> */
    public function __invoke(): Pipeline
    {
        return Pipeline::for(PurgeRequest::class, 'Purge tombstones')
            ->pipe(ForgetOldTombstones::class);
    }
}
