<?php

declare(strict_types=1);

namespace App\Application\Search\ReadModel;

/** The hits found by words, in order, and how many there are in all (an estimate past 1000). */
final readonly class WordMatches
{
    /** @param list<Hit> $hits */
    public function __construct(public array $hits, public int $total)
    {
    }
}
