<?php

declare(strict_types=1);

namespace App\Application\Search\ReadModel;

/** How hits are sorted: best match first, or the newest `date` first. */
enum Order
{
    case Relevance;
    case Date;
}
