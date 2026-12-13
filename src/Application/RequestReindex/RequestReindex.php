<?php

declare(strict_types=1);

namespace App\Application\RequestReindex;

use App\Application\RequestReindex\Component\AskServices;
use App\Application\RequestReindex\Component\CheckServices;
use App\Application\RequestReindex\Data\ReindexRequest;
use App\Domain\InvalidServiceName;
use App\Domain\Reindex;
use Turnout\Pipeline\BrokenPipe;
use Turnout\Pipeline\Pipeline;

/** The use case behind `reindexSearch`: the services asked to send their documents again. */
final readonly class RequestReindex
{
    /** @return Pipeline<ReindexRequest, Reindex, InvalidServiceName|BrokenPipe> */
    public function __invoke(): Pipeline
    {
        return Pipeline::for(ReindexRequest::class, 'Request reindex')
            ->pipe(CheckServices::class)
            ->pipe(AskServices::class);
    }
}
