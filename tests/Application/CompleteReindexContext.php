<?php

declare(strict_types=1);

namespace App\Tests\Application;

use App\Application\CompleteReindex\CompleteReindex;
use App\Application\CompleteReindex\Data\ReindexAnswered;
use App\Application\CompleteReindex\Data\ReindexCompleted;
use App\Infrastructure\InMemory\InMemoryRegistry;
use App\Tests\Support\FixedClock;
use Behat\Behat\Context\Context;
use Behat\Step\Then;
use Behat\Step\When;
use Turnout\Pipelines;
use Webmozart\Assert\Assert;

/** The steps of the CompleteReindex use case (features/complete_reindex.feature). */
final class CompleteReindexContext implements Context
{
    public function __construct(
        private readonly Pipelines $pipelines,
        private readonly InMemoryRegistry $registry,
        private readonly FixedClock $clock,
        private readonly LastResult $lastResult,
    ) {
    }

    #[When('/^(?P<service>[a-z-]+) answers the reindex with (?P<count>\d+) documents? at (?P<time>\d\d:\d\d)$/')]
    public function answers(string $service, int $count, string $time): void
    {
        $reindex = $this->registry->last();
        Assert::notNull($reindex, 'a reindex was asked for first');
        $this->clock->now = DocumentsContext::at($time);
        $this->lastResult->value = $this->pipelines->run(CompleteReindex::class, new ReindexCompleted(
            $service,
            ['reindexId' => $reindex->id, 'count' => $count],
            DocumentsContext::at($time),
        ));
    }

    #[When(':service answers an unknown reindex')]
    public function answersUnknown(string $service): void
    {
        $this->lastResult->value = $this->pipelines->run(CompleteReindex::class, new ReindexCompleted(
            $service,
            ['reindexId' => '01a27107-0000-7000-8000-000000000000', 'count' => 3],
            $this->clock->now,
        ));
    }

    #[Then(':count document(s) is/are removed')]
    public function removed(int $count): void
    {
        Assert::isInstanceOf($this->lastResult->value, ReindexAnswered::class);
        Assert::true($this->lastResult->value->known);
        Assert::same($this->lastResult->value->removed, $count);
    }

    #[Then('the answer is ignored')]
    public function ignored(): void
    {
        Assert::isInstanceOf($this->lastResult->value, ReindexAnswered::class);
        Assert::false($this->lastResult->value->known);
    }
}
