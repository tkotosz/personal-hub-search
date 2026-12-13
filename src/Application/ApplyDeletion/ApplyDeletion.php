<?php

declare(strict_types=1);

namespace App\Application\ApplyDeletion;

use App\Application\ApplyDeletion\Component\ReadKey;
use App\Application\ApplyDeletion\Component\RemoveWhenNewer;
use App\Application\ApplyDeletion\Data\DocumentDeleted;
use App\Application\ApplyUpdate\Data\Applied;
use App\Domain\InvalidDocument;
use Turnout\Pipeline\BrokenPipe;
use Turnout\Pipeline\Pipeline;

/** The use case behind `<service>.searchDocument.deleted`: the document taken out of the index, a tombstone left. */
final readonly class ApplyDeletion
{
    /** @return Pipeline<DocumentDeleted, Applied, InvalidDocument|BrokenPipe> */
    public function __invoke(): Pipeline
    {
        return Pipeline::for(DocumentDeleted::class, 'Apply deletion')
            ->pipe(ReadKey::class)
            ->pipe(RemoveWhenNewer::class);
    }
}
