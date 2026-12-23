<?php

declare(strict_types=1);

namespace App\Application\CompleteReindex\Component;

use App\Application\CompleteReindex\Data\ReindexAnswered;
use App\Application\CompleteReindex\Data\ReindexCompleted;
use App\Domain\Index;
use App\Domain\Meaning\Meanings;
use App\Domain\Registry;
use App\Domain\Reindexes;

/**
 * The answer recorded; the service's documents applied before the reindex was asked for (things
 * deleted while no event got through) taken out of the index and remembered as deleted. An
 * answer to an unknown reindex does nothing. The index or the store can be down: that throws.
 */
final readonly class RemoveStale
{
    public function __construct(
        private Reindexes $reindexes,
        private Registry $registry,
        private Index $index,
        private Meanings $meanings,
    ) {
    }

    public function __invoke(ReindexCompleted $completed): ReindexAnswered
    {
        $reindexId = $completed->data['reindexId'] ?? null;
        $count = $completed->data['count'] ?? 0;
        $reindex = is_string($reindexId)
            ? $this->reindexes->answer(
                $reindexId,
                $completed->service,
                is_int($count) ? $count : 0,
                $completed->receivedAt,
            )
            : null;
        if ($reindex === null) {
            return new ReindexAnswered($completed->service, false, 0);
        }
        $stale = $this->registry->appliedBefore($completed->service, $reindex->requestedAt);
        if ($stale !== []) {
            $this->index->remove($stale);
            foreach ($stale as $key) {
                $this->meanings->replace($key, []);
                $this->registry->recordDeleted($key, $reindex->requestedAt, $completed->receivedAt);
            }
        }

        return new ReindexAnswered($completed->service, true, count($stale));
    }
}
