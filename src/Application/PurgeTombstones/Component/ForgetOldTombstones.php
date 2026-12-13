<?php

declare(strict_types=1);

namespace App\Application\PurgeTombstones\Component;

use App\Application\PurgeTombstones\Data\Purged;
use App\Application\PurgeTombstones\Data\PurgeRequest;
use App\Domain\Registry;
use Psr\Clock\ClockInterface;

/**
 * Tombstones older than 30 days forgotten (contract/search.md: a deletion is remembered 30 days,
 * so an older update arriving late does not bring the thing back). The store can be down: that
 * throws.
 */
final readonly class ForgetOldTombstones
{
    public const string KEPT = '-30 days';

    public function __construct(private Registry $registry, private ClockInterface $clock)
    {
    }

    public function __invoke(PurgeRequest $request): Purged
    {
        return new Purged($this->registry->purgeTombstones($this->clock->now()->modify(self::KEPT)));
    }
}
