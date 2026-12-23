<?php

declare(strict_types=1);

namespace App\Application\ApplyDeletion\Component;

use App\Application\ApplyDeletion\Data\Deletion;
use App\Application\ApplyUpdate\Data\Applied;
use App\Domain\Index;
use App\Domain\Meaning\Meanings;
use App\Domain\Registry;

/**
 * The document taken out of the index unless a newer event about it was applied already, then
 * remembered as deleted (a tombstone, kept 30 days), also when the index never had it. The index
 * or the store can be down: that throws.
 */
final readonly class RemoveWhenNewer
{
    public function __construct(private Index $index, private Registry $registry, private Meanings $meanings)
    {
    }

    public function __invoke(Deletion $deletion): Applied
    {
        $stored = $this->registry->stored($deletion->key);
        if ($stored !== null && !$stored->isOlderThan($deletion->eventTime)) {
            return new Applied($deletion->key, false);
        }
        $this->meanings->replace($deletion->key, []);
        $this->index->remove([$deletion->key]);
        $this->registry->recordDeleted($deletion->key, $deletion->eventTime, $deletion->receivedAt);

        return new Applied($deletion->key, true);
    }
}
