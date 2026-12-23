<?php

declare(strict_types=1);

namespace App\Application\Search\Data;

use App\Application\Search\ReadModel\SearchQuery;
use App\Domain\Meaning\Meaning;

/** The query with its meaning: null when it is not looked for, or `$skipped` as the embedder did not answer. */
final readonly class Question
{
    public function __construct(public SearchQuery $query, public ?Meaning $meaning, public bool $skipped)
    {
    }
}
