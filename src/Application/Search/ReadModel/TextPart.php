<?php

declare(strict_types=1);

namespace App\Application\Search\ReadModel;

/** A piece of a hit's title or snippet; `match` for the words that matched the query. */
final readonly class TextPart
{
    public function __construct(public string $text, public bool $match)
    {
    }
}
