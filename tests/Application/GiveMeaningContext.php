<?php

declare(strict_types=1);

namespace App\Tests\Application;

use App\Application\GiveMeaning\Data\MeaningGiven;
use App\Application\GiveMeaning\Data\MeaningTurn;
use App\Application\GiveMeaning\Error\EmbedderNotAnswering;
use App\Application\GiveMeaning\GiveMeaning;
use App\Application\Search\ReadModel\Hit;
use App\Application\Search\ReadModel\HitPage;
use App\Application\Search\ReadModel\Order;
use App\Application\Search\ReadModel\SearchQuery;
use App\Application\Search\Search;
use Behat\Behat\Context\Context;
use Behat\Step\Then;
use Behat\Step\When;
use Turnout\Pipelines;
use Webmozart\Assert\Assert;

/** The steps of the GiveMeaning use case (features/give_meaning.feature). */
final class GiveMeaningContext implements Context
{
    public function __construct(private readonly Pipelines $pipelines, private readonly LastResult $lastResult)
    {
    }

    #[When('the worker gives documents their meaning')]
    public function gives(): void
    {
        $this->lastResult->value = $this->pipelines->run(GiveMeaning::class, new MeaningTurn());
    }

    #[When('the worker gives documents their meaning, checking the model')]
    public function givesCheckingTheModel(): void
    {
        $this->lastResult->value = $this->pipelines->run(GiveMeaning::class, new MeaningTurn(true));
    }

    #[Then('/^(?P<count>\d+) documents? (?:was|were) given (?:its|their) meaning$/')]
    public function given(int $count): void
    {
        Assert::eq($this->lastResult->value, new MeaningGiven($count, false));
    }

    #[Then('the documents wait')]
    public function wait(): void
    {
        Assert::isInstanceOf($this->lastResult->value, EmbedderNotAnswering::class);
    }

    #[Then('asking for :words finds :title')]
    public function finds(string $words, string $title): void
    {
        Assert::same($this->titles($words), [$title]);
    }

    #[Then('nothing is found for :words')]
    public function findsNothing(string $words): void
    {
        Assert::same($this->titles($words), []);
    }

    /** @return list<string> */
    private function titles(string $words): array
    {
        $page = $this->pipelines->run(Search::class, new SearchQuery($words, null, null, Order::Relevance, 20, 0));
        Assert::isInstanceOf($page, HitPage::class);

        return array_map(static fn (Hit $hit): string => $hit->title, $page->hits);
    }
}
