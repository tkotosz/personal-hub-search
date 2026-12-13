<?php

declare(strict_types=1);

namespace App\Tests\Application;

use App\Application\PurgeTombstones\Data\Purged;
use App\Application\PurgeTombstones\Data\PurgeRequest;
use App\Application\PurgeTombstones\PurgeTombstones;
use App\Tests\Support\FixedClock;
use Behat\Behat\Context\Context;
use Behat\Step\Then;
use Behat\Step\When;
use Safe\DateTimeImmutable;
use Turnout\Pipelines;
use Webmozart\Assert\Assert;

/** The steps of the PurgeTombstones use case (features/purge_tombstones.feature). */
final class PurgeTombstonesContext implements Context
{
    public function __construct(
        private readonly Pipelines $pipelines,
        private readonly FixedClock $clock,
        private readonly LastResult $lastResult,
    ) {
    }

    #[When('the tombstones are purged')]
    public function purged(): void
    {
        $this->clock->now = new DateTimeImmutable('2026-12-14T08:00:00Z');
        $this->lastResult->value = $this->pipelines->run(PurgeTombstones::class, new PurgeRequest());
    }

    #[Then(':count tombstone(s) is/are forgotten')]
    public function forgotten(int $count): void
    {
        Assert::eq($this->lastResult->value, new Purged($count));
    }
}
