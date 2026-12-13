<?php

declare(strict_types=1);

namespace App\Application\ReindexWhenEmpty;

use App\Application\ReindexWhenEmpty\Component\AskWhenEmpty;
use App\Application\ReindexWhenEmpty\Data\Checked;
use App\Application\ReindexWhenEmpty\Data\EmptyCheck;
use Turnout\Pipeline\BrokenPipe;
use Turnout\Pipeline\Pipeline;

/** The use case the worker runs as it starts: an empty index filled again by asking every service. */
final readonly class ReindexWhenEmpty
{
    /** @return Pipeline<EmptyCheck, Checked, BrokenPipe> */
    public function __invoke(): Pipeline
    {
        return Pipeline::for(EmptyCheck::class, 'Reindex when empty')
            ->pipe(AskWhenEmpty::class);
    }
}
