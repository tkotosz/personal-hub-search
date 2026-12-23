<?php

declare(strict_types=1);

namespace App\Application\GiveMeaning;

use App\Application\GiveMeaning\Component\EmbedWaiting;
use App\Application\GiveMeaning\Data\MeaningGiven;
use App\Application\GiveMeaning\Data\MeaningTurn;
use App\Application\GiveMeaning\Error\EmbedderNotAnswering;
use Turnout\Pipeline\BrokenPipe;
use Turnout\Pipeline\Pipeline;

/** The use case the worker runs after its rounds: the documents waiting for it made findable by meaning. */
final readonly class GiveMeaning
{
    /** @return Pipeline<MeaningTurn, MeaningGiven, EmbedderNotAnswering|BrokenPipe> */
    public function __invoke(): Pipeline
    {
        return Pipeline::for(MeaningTurn::class, 'Give meaning')
            ->pipe(EmbedWaiting::class);
    }
}
