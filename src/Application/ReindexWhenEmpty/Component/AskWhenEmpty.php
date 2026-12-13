<?php

declare(strict_types=1);

namespace App\Application\ReindexWhenEmpty\Component;

use App\Application\ReindexWhenEmpty\Data\Checked;
use App\Application\ReindexWhenEmpty\Data\EmptyCheck;
use App\Domain\Index;
use App\Domain\Reindexes;
use Psr\Clock\ClockInterface;

/**
 * Every service asked to send its documents when the index is empty (a new platform, or its
 * cache volume emptied), unless a reindex was asked for in the last hour: a platform with nothing
 * to find yet restarting does not ask again and again. The index or the store can be down: that
 * throws.
 */
final readonly class AskWhenEmpty
{
    public const string QUIET = '-1 hour';

    public function __construct(private Index $index, private Reindexes $reindexes, private ClockInterface $clock)
    {
    }

    public function __invoke(EmptyCheck $check): Checked
    {
        if ($this->index->count() > 0) {
            return new Checked(null);
        }
        $now = $this->clock->now();
        $last = $this->reindexes->last();
        if ($last !== null && $last->requestedAt > $now->modify(self::QUIET)) {
            return new Checked(null);
        }

        return new Checked($this->reindexes->request(null, $now));
    }
}
