<?php

declare(strict_types=1);

namespace App\Tests\Application;

use App\Application\Search\ReadModel\FoundBy;
use App\Application\Search\ReadModel\Hit;
use App\Application\Search\ReadModel\HitPage;
use App\Application\Search\ReadModel\Order;
use App\Application\Search\ReadModel\SearchQuery;
use App\Application\Search\ReadModel\TextPart;
use App\Application\Search\Search;
use Behat\Behat\Context\Context;
use Behat\Step\Then;
use Behat\Step\When;
use Turnout\Pipelines;
use Webmozart\Assert\Assert;

/** The steps of the Search use case (features/search.feature). */
final class SearchContext implements Context
{
    public function __construct(private readonly Pipelines $pipelines, private readonly LastResult $lastResult)
    {
    }

    #[When('the owner searches for :words')]
    public function searches(string $words): void
    {
        $this->lastResult->value = $this->pipelines->run(
            Search::class,
            new SearchQuery($words, null, null, Order::Relevance, 20, 0),
        );
    }

    #[When('the owner searches :service for :words')]
    public function searchesIn(string $service, string $words): void
    {
        $this->lastResult->value = $this->pipelines->run(
            Search::class,
            new SearchQuery($words, [$service], null, Order::Relevance, 20, 0),
        );
    }

    #[When('the owner searches for :words by date')]
    public function searchesByDate(string $words): void
    {
        $this->lastResult->value = $this->pipelines->run(
            Search::class,
            new SearchQuery($words, null, null, Order::Date, 20, 0),
        );
    }

    #[Then(':title was found by its meaning only')]
    public function foundByMeaning(string $title): void
    {
        $hits = array_values(array_filter($this->page()->hits, static fn (Hit $hit): bool => $hit->title === $title));
        Assert::count($hits, 1);
        Assert::same($hits[0]->foundBy, [FoundBy::Meaning]);
    }

    #[Then('the first hit is of :service, with the memory :link')]
    public function withTheMemory(string $service, string $link): void
    {
        $hit = $this->page()->hits[0] ?? null;
        Assert::notNull($hit);
        Assert::same([$hit->service, $hit->memoryLink], [$service, $link]);
    }

    #[Then('the answer says the meaning was skipped')]
    public function meaningSkipped(): void
    {
        Assert::true($this->page()->meaningSkipped);
    }

    #[Then('the hits are :titles')]
    public function theHitsAre(string $titles): void
    {
        $found = array_map(static fn (Hit $hit): string => $hit->title, $this->page()->hits);
        Assert::same($found, explode(', ', $titles));
    }

    #[Then("the first hit's title marks :word")]
    public function marks(string $word): void
    {
        $hit = $this->page()->hits[0] ?? null;
        Assert::notNull($hit);
        $marked = array_values(array_filter($hit->titleParts, static fn (TextPart $p): bool => $p->match));
        Assert::eq($marked, [new TextPart($word, true)]);
    }

    #[Then('there are no hits')]
    public function noHits(): void
    {
        Assert::eq($this->page(), HitPage::none());
    }

    private function page(): HitPage
    {
        Assert::isInstanceOf($this->lastResult->value, HitPage::class);

        return $this->lastResult->value;
    }
}
