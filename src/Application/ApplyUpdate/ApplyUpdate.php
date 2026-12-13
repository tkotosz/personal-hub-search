<?php

declare(strict_types=1);

namespace App\Application\ApplyUpdate;

use App\Application\ApplyUpdate\Component\PutWhenNewer;
use App\Application\ApplyUpdate\Component\ReadDocument;
use App\Application\ApplyUpdate\Data\Applied;
use App\Application\ApplyUpdate\Data\DocumentUpdated;
use App\Domain\InvalidDocument;
use Turnout\Pipeline\BrokenPipe;
use Turnout\Pipeline\Pipeline;

/** The use case behind `<service>.searchDocument.updated`: the document checked, then put in the index if it is news. */
final readonly class ApplyUpdate
{
    /** @return Pipeline<DocumentUpdated, Applied, InvalidDocument|BrokenPipe> */
    public function __invoke(): Pipeline
    {
        return Pipeline::for(DocumentUpdated::class, 'Apply update')
            ->pipe(ReadDocument::class)
            ->pipe(PutWhenNewer::class);
    }
}
