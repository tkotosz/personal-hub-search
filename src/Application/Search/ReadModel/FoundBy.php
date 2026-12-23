<?php

declare(strict_types=1);

namespace App\Application\Search\ReadModel;

/** What found a hit: the words of the query, or its meaning. */
enum FoundBy
{
    case Words;
    case Meaning;
}
