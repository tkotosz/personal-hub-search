<?php

declare(strict_types=1);

namespace App\Application\Search\ReadModel;

use RuntimeException;

/** The index as a search reads it. It can be down: that throws. */
interface Finder
{
    /**
     * The hits for words that are not blank: typos and word beginnings match.
     *
     * @throws RuntimeException the engine is down
     */
    public function find(SearchQuery $query): HitPage;
}
