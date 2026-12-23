<?php

declare(strict_types=1);

namespace App\Tests\Application;

use App\Application\GiveMeaning\Data\MeaningGiven;
use App\Application\GiveMeaning\Data\MeaningTurn;
use App\Application\GiveMeaning\GiveMeaning;
use App\Infrastructure\InMemory\InMemoryEmbedder;
use Behat\Behat\Context\Context;
use Behat\Step\Given;
use Turnout\Pipelines;
use Webmozart\Assert\Assert;

/** Steps more than one feature uses: what words mean, the embedder's state, documents given their meaning before. */
final class MeaningContext implements Context
{
    public function __construct(private readonly Pipelines $pipelines, private readonly InMemoryEmbedder $embedder)
    {
    }

    #[Given(':one and :other mean the same')]
    public function meanTheSame(string $one, string $other): void
    {
        $this->embedder->concepts = [$one => 1, $other => 1];
    }

    #[Given('the embedder does not answer')]
    public function doesNotAnswer(): void
    {
        $this->embedder->up = false;
    }

    #[Given('the embedder has a new model')]
    public function newModel(): void
    {
        $this->embedder->model = 'test-model@2';
    }

    #[Given('the worker gave documents their meaning')]
    public function gave(): void
    {
        Assert::isInstanceOf($this->pipelines->run(GiveMeaning::class, new MeaningTurn()), MeaningGiven::class);
    }
}
