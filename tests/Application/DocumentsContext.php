<?php

declare(strict_types=1);

namespace App\Tests\Application;

use App\Application\ApplyDeletion\ApplyDeletion;
use App\Application\ApplyDeletion\Data\DocumentDeleted;
use App\Application\ApplyUpdate\ApplyUpdate;
use App\Application\ApplyUpdate\Data\Applied;
use App\Application\ApplyUpdate\Data\DocumentUpdated;
use App\Application\RequestReindex\Data\ReindexRequest;
use App\Application\RequestReindex\RequestReindex;
use App\Domain\DocumentKey;
use App\Domain\Reindex;
use App\Infrastructure\InMemory\InMemoryIndex;
use App\Infrastructure\InMemory\InMemoryRegistry;
use App\Tests\Support\FixedClock;
use Behat\Behat\Context\Context;
use Behat\Step\Given;
use Behat\Step\Then;
use Safe\DateTimeImmutable;
use Turnout\Pipelines;
use Webmozart\Assert\Assert;

/**
 * Steps more than one feature uses: documents sent and deleted before the scenario's use case,
 * reindexes asked for, and what the index holds and the registry announced. A time `10:00` is on
 * the day of the tests (2026-12-14, UTC); each step sets the clock to it, so a document is applied
 * when its event says.
 */
final class DocumentsContext implements Context
{
    public function __construct(
        private readonly Pipelines $pipelines,
        private readonly InMemoryIndex $index,
        private readonly InMemoryRegistry $registry,
        private readonly FixedClock $clock,
        private readonly LastResult $lastResult,
    ) {
    }

    public static function at(string $time): DateTimeImmutable
    {
        return new DateTimeImmutable("2026-12-14T$time:00Z");
    }

    /** @return array<string, mixed> a document's `data` */
    public static function document(string $type, string $id, string $title): array
    {
        return [
            'type' => $type,
            'id' => $id,
            'title' => $title,
            'link' => "/{$type}s/$id",
            'text' => "The $type $title",
        ];
    }

    #[Given(
        '/^(?P<service>[a-z-]+) sent the (?P<type>[a-z]+) "(?P<id>[^"]+)" '
        . 'titled "(?P<title>[^"]+)" at (?P<time>\d\d:\d\d)$/',
    )]
    public function sent(string $service, string $type, string $id, string $title, string $time): void
    {
        $this->applied($service, self::document($type, $id, $title), $time);
    }

    #[Given(
        '/^(?P<service>[a-z-]+) sent the described (?P<type>[a-z]+) "(?P<id>[^"]+)" '
        . 'titled "(?P<title>[^"]+)" at (?P<time>\d\d:\d\d)$/',
    )]
    public function sentDescribed(string $service, string $type, string $id, string $title, string $time): void
    {
        $this->applied($service, ['described' => true] + self::document($type, $id, $title), $time);
    }

    #[Given(
        '/^(?P<service>[a-z-]+) sent the (?P<type>[a-z]+) "(?P<id>[^"]+)" titled "(?P<title>[^"]+)" '
        . 'about "(?P<record>[^"]+)" of (?P<owner>[a-z-]+) at (?P<time>\d\d:\d\d)$/',
    )]
    public function sentAbout(
        string $service,
        string $type,
        string $id,
        string $title,
        string $record,
        string $owner,
        string $time,
    ): void {
        $about = ['service' => $owner, 'id' => $record];
        $this->applied($service, ['about' => $about] + self::document($type, $id, $title), $time);
    }

    #[Given('/^(?P<service>[a-z-]+) deleted the (?P<type>[a-z]+) "(?P<id>[^"]+)" at (?P<time>\d\d:\d\d)$/')]
    public function deleted(string $service, string $type, string $id, string $time): void
    {
        $this->deletedOn($service, $type, $id, self::at($time));
    }

    #[Given(':service deleted the :type :id :days days ago')]
    public function deletedDaysAgo(string $service, string $type, string $id, int $days): void
    {
        $this->deletedOn($service, $type, $id, self::at('08:00')->modify("-$days days"));
    }

    #[Given('/^the owner asked for a reindex at (?P<time>\d\d:\d\d)$/')]
    public function askedAt(string $time): void
    {
        $this->clock->now = self::at($time);
        Assert::isInstanceOf($this->pipelines->run(RequestReindex::class, new ReindexRequest(null)), Reindex::class);
    }

    #[Given('the owner asked for a reindex :minutes minutes ago')]
    public function askedMinutesAgo(int $minutes): void
    {
        $now = $this->clock->now;
        $this->clock->now = $now->modify("-$minutes minutes");
        Assert::isInstanceOf($this->pipelines->run(RequestReindex::class, new ReindexRequest(null)), Reindex::class);
        $this->clock->now = $now;
    }

    #[Then('the index holds the :type :id of :service')]
    public function theIndexHolds(string $type, string $id, string $service): void
    {
        $keys = array_map(static fn (DocumentKey $k): string => $k->asString(), $this->index->keys());
        Assert::eq($keys, ["$service/$type/$id"]);
    }

    #[Then('the index holds nothing')]
    public function theIndexHoldsNothing(): void
    {
        Assert::same($this->index->count(), 0);
    }

    #[Then(':event is announced for every service')]
    public function announcedForEveryService(string $event): void
    {
        Assert::count($this->registry->announced, 1);
        Assert::startsWith($this->registry->announced[0], "$event ");
        Assert::endsWith($this->registry->announced[0], '"services":null}');
    }

    #[Then(':event is announced for :first and :second')]
    public function announcedFor(string $event, string $first, string $second): void
    {
        Assert::count($this->registry->announced, 1);
        Assert::startsWith($this->registry->announced[0], "$event ");
        Assert::endsWith($this->registry->announced[0], "\"services\":[\"$first\",\"$second\"]}");
    }

    #[Then('nothing is announced')]
    public function nothingIsAnnounced(): void
    {
        Assert::same($this->registry->announced, []);
    }

    #[Then('the event was applied')]
    public function theEventWasApplied(): void
    {
        Assert::isInstanceOf($this->lastResult->value, Applied::class);
        Assert::true($this->lastResult->value->applied);
    }

    #[Then('the event changed nothing')]
    public function theEventChangedNothing(): void
    {
        Assert::isInstanceOf($this->lastResult->value, Applied::class);
        Assert::false($this->lastResult->value->applied);
    }

    /** @param array<string, mixed> $data */
    private function applied(string $service, array $data, string $time): void
    {
        $this->clock->now = self::at($time);
        $applied = $this->pipelines->run(
            ApplyUpdate::class,
            new DocumentUpdated($service, $data, self::at($time), self::at($time)),
        );
        Assert::isInstanceOf($applied, Applied::class);
    }

    private function deletedOn(string $service, string $type, string $id, DateTimeImmutable $time): void
    {
        $this->clock->now = $time;
        $applied = $this->pipelines->run(
            ApplyDeletion::class,
            new DocumentDeleted($service, ['type' => $type, 'id' => $id], $time, $time),
        );
        Assert::isInstanceOf($applied, Applied::class);
    }
}
