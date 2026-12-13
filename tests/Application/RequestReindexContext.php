<?php

declare(strict_types=1);

namespace App\Tests\Application;

use App\Application\RequestReindex\Data\ReindexRequest;
use App\Application\RequestReindex\RequestReindex;
use App\Domain\InvalidServiceName;
use Behat\Behat\Context\Context;
use Behat\Step\Then;
use Behat\Step\When;
use Turnout\Pipelines;
use Webmozart\Assert\Assert;

/** The steps of the RequestReindex use case (features/request_reindex.feature). */
final class RequestReindexContext implements Context
{
    public function __construct(private readonly Pipelines $pipelines, private readonly LastResult $lastResult)
    {
    }

    #[When('the owner asks for a reindex')]
    public function asksEveryService(): void
    {
        $this->lastResult->value = $this->pipelines->run(RequestReindex::class, new ReindexRequest(null));
    }

    #[When('the owner asks :first and :second for a reindex')]
    public function asksTwo(string $first, string $second): void
    {
        $this->lastResult->value = $this->pipelines->run(RequestReindex::class, new ReindexRequest([$first, $second]));
    }

    #[When('the owner asks :name for a reindex')]
    public function asksOne(string $name): void
    {
        $this->lastResult->value = $this->pipelines->run(RequestReindex::class, new ReindexRequest([$name]));
    }

    #[Then('the service name at :index is refused')]
    public function refused(int $index): void
    {
        Assert::isInstanceOf($this->lastResult->value, InvalidServiceName::class);
        Assert::same($this->lastResult->value->index, $index);
    }
}
