<?php

declare(strict_types=1);

namespace App\Application\PurgeTombstones\Data;

/** How many tombstones were forgotten. */
final readonly class Purged
{
    public function __construct(public int $count)
    {
    }
}
