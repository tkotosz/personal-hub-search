<?php

declare(strict_types=1);

namespace App\Application\Search;

use App\Application\Search\Component\AskMeaning;
use App\Application\Search\Component\FindCandidates;
use App\Application\Search\Component\JoinHits;
use App\Application\Search\ReadModel\HitPage;
use App\Application\Search\ReadModel\SearchQuery;
use Turnout\Pipeline\BrokenPipe;
use Turnout\Pipeline\Pipeline;

/** The use case that only reads: the documents matching the owner's words or their meaning. */
final readonly class Search
{
    /** @return Pipeline<SearchQuery, HitPage, BrokenPipe> */
    public function __invoke(): Pipeline
    {
        return Pipeline::for(SearchQuery::class, 'Search')
            ->pipe(AskMeaning::class)
            ->pipe(FindCandidates::class)
            ->pipe(JoinHits::class);
    }
}
