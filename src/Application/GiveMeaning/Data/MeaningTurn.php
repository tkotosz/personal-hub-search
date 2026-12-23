<?php

declare(strict_types=1);

namespace App\Application\GiveMeaning\Data;

/**
 * The command: a few of the waiting documents given their meaning. `$checkModel`: the embedder is
 * asked for its model's version even when none waits, so a new model is noticed.
 */
final readonly class MeaningTurn
{
    public function __construct(public bool $checkModel = false)
    {
    }
}
