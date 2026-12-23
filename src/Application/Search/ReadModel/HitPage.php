<?php

declare(strict_types=1);

namespace App\Application\Search\ReadModel;

/**
 * A page of hits, whether more follow, and how many there are (an estimate past 1000).
 * `meaningSkipped`: the embedder did not answer, so only the words were looked for.
 */
final readonly class HitPage
{
    /** @param list<Hit> $hits */
    public function __construct(
        public array $hits,
        public bool $hasNextPage,
        public int $totalCount,
        public bool $meaningSkipped,
    ) {
    }

    public static function none(): self
    {
        return new self([], false, 0, false);
    }
}
