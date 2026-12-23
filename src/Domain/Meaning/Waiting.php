<?php

declare(strict_types=1);

namespace App\Domain\Meaning;

use App\Domain\DocumentKey;
use Tkotosz\NoThrow\NoThrow;

/** A document whose passages have yet to be given their vectors. */
final readonly class Waiting
{
    /** @param non-empty-list<string> $passages */
    #[NoThrow]
    public function __construct(public DocumentKey $key, public array $passages)
    {
    }
}
