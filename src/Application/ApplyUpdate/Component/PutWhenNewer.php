<?php

declare(strict_types=1);

namespace App\Application\ApplyUpdate\Component;

use App\Application\ApplyUpdate\Data\Applied;
use App\Application\ApplyUpdate\Data\NewVersion;
use App\Domain\Index;
use App\Domain\Meaning\Meanings;
use App\Domain\Meaning\Passages;
use App\Domain\Registry;

/**
 * The document put in the index unless a newer event about it was applied already (an update or
 * a deletion: a tombstone keeps an older update out), then remembered. It is found by its words at
 * once, and by its meaning when its passages are the ones embedded before; otherwise they wait for
 * the worker. The index or the store can be down: that throws, and the event is tried again.
 */
final readonly class PutWhenNewer
{
    public function __construct(private Index $index, private Registry $registry, private Meanings $meanings)
    {
    }

    public function __invoke(NewVersion $version): Applied
    {
        $key = $version->document->key;
        $stored = $this->registry->stored($key);
        if ($stored !== null && !$stored->isOlderThan($version->eventTime)) {
            return new Applied($key, false);
        }
        $meaning = $this->meanings->replace($key, Passages::of($version->document));
        $this->index->put($version->document, $meaning);
        $this->registry->recordUpdated($key, $version->eventTime, $version->receivedAt);

        return new Applied($key, true);
    }
}
