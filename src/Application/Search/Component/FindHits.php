<?php

declare(strict_types=1);

namespace App\Application\Search\Component;

use App\Application\Search\ReadModel\Finder;
use App\Application\Search\ReadModel\HitPage;
use App\Application\Search\ReadModel\SearchQuery;

/** The hits; blank words find nothing (not everything). The engine can be down: that throws. */
final readonly class FindHits
{
    public function __construct(private Finder $finder)
    {
    }

    public function __invoke(SearchQuery $query): HitPage
    {
        return trim($query->words) === '' ? HitPage::none() : $this->finder->find($query);
    }
}
