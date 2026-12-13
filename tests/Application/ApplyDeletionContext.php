<?php

declare(strict_types=1);

namespace App\Tests\Application;

use App\Application\ApplyDeletion\ApplyDeletion;
use App\Application\ApplyDeletion\Data\DocumentDeleted;
use App\Tests\Support\FixedClock;
use Behat\Behat\Context\Context;
use Behat\Step\When;
use Turnout\Pipelines;

/** The steps of the ApplyDeletion use case (features/apply_deletion.feature). */
final class ApplyDeletionContext implements Context
{
    public function __construct(
        private readonly Pipelines $pipelines,
        private readonly FixedClock $clock,
        private readonly LastResult $lastResult,
    ) {
    }

    #[When('/^(?P<service>[a-z-]+) deletes the (?P<type>[a-z]+) "(?P<id>[^"]+)" at (?P<time>\d\d:\d\d)$/')]
    public function deletes(string $service, string $type, string $id, string $time): void
    {
        $this->clock->now = DocumentsContext::at($time);
        $this->lastResult->value = $this->pipelines->run(ApplyDeletion::class, new DocumentDeleted(
            $service,
            ['type' => $type, 'id' => $id],
            DocumentsContext::at($time),
            DocumentsContext::at($time),
        ));
    }
}
