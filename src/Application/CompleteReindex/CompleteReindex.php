<?php

declare(strict_types=1);

namespace App\Application\CompleteReindex;

use App\Application\CompleteReindex\Component\RemoveStale;
use App\Application\CompleteReindex\Data\ReindexAnswered;
use App\Application\CompleteReindex\Data\ReindexCompleted;
use Turnout\Pipeline\BrokenPipe;
use Turnout\Pipeline\Pipeline;

/** The use case behind `<service>.searchReindex.completed`: the answer recorded, what was not sent again removed. */
final readonly class CompleteReindex
{
    /** @return Pipeline<ReindexCompleted, ReindexAnswered, BrokenPipe> */
    public function __invoke(): Pipeline
    {
        return Pipeline::for(ReindexCompleted::class, 'Complete reindex')
            ->pipe(RemoveStale::class);
    }
}
