<?php

declare(strict_types=1);

namespace App\Application\Search\ReadModel;

/** A page of hits, whether more follow, and how many there are (an estimate past 1000). */
final readonly class HitPage
{
    /** @param list<Hit> $hits */
    public function __construct(public array $hits, public bool $hasNextPage, public int $totalCount)
    {
    }

    public static function none(): self
    {
        return new self([], false, 0);
    }
}
