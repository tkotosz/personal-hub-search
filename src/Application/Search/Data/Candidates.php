<?php

declare(strict_types=1);

namespace App\Application\Search\Data;

use App\Application\Search\ReadModel\Hit;
use App\Application\Search\ReadModel\SearchQuery;
use App\Application\Search\ReadModel\WordMatches;

/** What the words found and what the meaning found, each in its own order. */
final readonly class Candidates
{
    /** @param list<Hit> $byMeaning */
    public function __construct(
        public SearchQuery $query,
        public WordMatches $byWords,
        public array $byMeaning,
        public bool $meaningSkipped,
    ) {
    }
}
