<?php

declare(strict_types=1);

namespace App\Tests\Application;

use App\Application\ReindexWhenEmpty\Data\EmptyCheck;
use App\Application\ReindexWhenEmpty\ReindexWhenEmpty;
use App\Infrastructure\InMemory\InMemoryRegistry;
use Behat\Behat\Context\Context;
use Behat\Step\Then;
use Behat\Step\When;
use Turnout\Pipelines;
use Webmozart\Assert\Assert;

/** The steps of the ReindexWhenEmpty use case (features/reindex_when_empty.feature). */
final class ReindexWhenEmptyContext implements Context
{
    public function __construct(
        private readonly Pipelines $pipelines,
        private readonly InMemoryRegistry $registry,
        private readonly LastResult $lastResult,
    ) {
    }

    #[When('the worker starts')]
    public function theWorkerStarts(): void
    {
        $this->lastResult->value = $this->pipelines->run(ReindexWhenEmpty::class, new EmptyCheck());
    }

    #[Then('only one reindex was asked for')]
    public function onlyOne(): void
    {
        Assert::count($this->registry->announced, 1);
    }
}
