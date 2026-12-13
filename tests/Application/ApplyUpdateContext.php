<?php

declare(strict_types=1);

namespace App\Tests\Application;

use App\Application\ApplyUpdate\ApplyUpdate;
use App\Application\ApplyUpdate\Data\DocumentUpdated;
use App\Application\Search\ReadModel\Hit;
use App\Application\Search\ReadModel\HitPage;
use App\Application\Search\ReadModel\Order;
use App\Application\Search\ReadModel\SearchQuery;
use App\Application\Search\Search;
use App\Domain\InvalidDocument;
use App\Tests\Support\FixedClock;
use Behat\Behat\Context\Context;
use Behat\Step\Then;
use Behat\Step\When;
use Turnout\Pipelines;
use Webmozart\Assert\Assert;

/** The steps of the ApplyUpdate use case (features/apply_update.feature). */
final class ApplyUpdateContext implements Context
{
    public function __construct(
        private readonly Pipelines $pipelines,
        private readonly FixedClock $clock,
        private readonly LastResult $lastResult,
    ) {
    }

    #[When(
        '/^(?P<service>[a-z-]+) sends the (?P<type>[a-z]+) "(?P<id>[^"]+)" '
        . 'titled "(?P<title>[^"]+)" at (?P<time>\d\d:\d\d)$/',
    )]
    public function sends(string $service, string $type, string $id, string $title, string $time): void
    {
        $this->clock->now = DocumentsContext::at($time);
        $this->lastResult->value = $this->pipelines->run(ApplyUpdate::class, new DocumentUpdated(
            $service,
            DocumentsContext::document($type, $id, $title),
            DocumentsContext::at($time),
            DocumentsContext::at($time),
        ));
    }

    #[When(':service sends a document without a link')]
    public function sendsWithoutLink(string $service): void
    {
        $this->lastResult->value = $this->pipelines->run(ApplyUpdate::class, new DocumentUpdated(
            $service,
            ['type' => 'activity', 'id' => 'a1', 'title' => 'Morning ride'],
            $this->clock->now,
            $this->clock->now,
        ));
    }

    #[Then('the document is refused because :reason')]
    public function refused(string $reason): void
    {
        Assert::isInstanceOf($this->lastResult->value, InvalidDocument::class);
        Assert::startsWith($this->lastResult->value->reason, $reason);
    }

    #[Then('a search for :words finds :title')]
    public function aSearchFinds(string $words, string $title): void
    {
        $page = $this->pipelines->run(Search::class, new SearchQuery($words, null, null, Order::Relevance, 20, 0));
        Assert::isInstanceOf($page, HitPage::class);
        Assert::same(array_map(static fn (Hit $hit): string => $hit->title, $page->hits), [$title]);
    }
}
