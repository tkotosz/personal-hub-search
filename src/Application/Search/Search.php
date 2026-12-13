<?php

declare(strict_types=1);

namespace App\Application\Search;

use App\Application\Search\Component\FindHits;
use App\Application\Search\ReadModel\HitPage;
use App\Application\Search\ReadModel\SearchQuery;
use Turnout\Pipeline\BrokenPipe;
use Turnout\Pipeline\Pipeline;

/** The use case that only reads: the documents matching the owner's words, through the read model. */
final readonly class Search
{
    /** @return Pipeline<SearchQuery, HitPage, BrokenPipe> */
    public function __invoke(): Pipeline
    {
        return Pipeline::for(SearchQuery::class, 'Search')
            ->pipe(FindHits::class);
    }
}
