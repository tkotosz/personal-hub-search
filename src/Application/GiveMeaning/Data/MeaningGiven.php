<?php

declare(strict_types=1);

namespace App\Application\GiveMeaning\Data;

/** How many documents were given their meaning, and whether more may wait. */
final readonly class MeaningGiven
{
    public function __construct(public int $documents, public bool $more)
    {
    }
}
