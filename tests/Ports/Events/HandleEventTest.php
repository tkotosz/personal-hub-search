<?php

declare(strict_types=1);

namespace App\Tests\Ports\Events;

use App\Application\ApplyDeletion\ApplyDeletion;
use App\Application\ApplyDeletion\Data\DocumentDeleted;
use App\Application\ApplyUpdate\ApplyUpdate;
use App\Application\ApplyUpdate\Data\Applied;
use App\Application\ApplyUpdate\Data\DocumentUpdated;
use App\Application\CompleteReindex\CompleteReindex;
use App\Application\CompleteReindex\Data\ReindexAnswered;
use App\Application\CompleteReindex\Data\ReindexCompleted;
use App\Domain\DocumentKey;
use App\Domain\InvalidDocument;
use App\Presentation\Events\HandleEvent;
use App\Tests\Support\FixedClock;
use App\Tests\TestContainer;
use CloudEvents\V1\CloudEvent;
use LogicException;
use PDO;
use PHPUnit\Framework\TestCase;
use Psr\Clock\ClockInterface;
use RuntimeException;
use Safe\DateTimeImmutable;
use Tkotosz\CloudEventsOutbox\Pdo\Deduplication;
use Tkotosz\Container\Container;
use Tkotosz\Types\Type;
use Turnout\Pipeline\BrokenPipe;
use Turnout\Pipeline\DomainError;
use Turnout\Pipeline\Pipeline;
use Turnout\Pipelines;
use Turnout\Testing\StandIn;

/**
 * A port test of the way in for events: each event type made into its use case's command (the
 * sender is the event's source, the order the event's time), handled once (a repeat skipped), an
 * event whose type is not its source's dropped, a refused document dropped, and a use case that
 * broke thrown, so the message stays on the queue.
 */
final class HandleEventTest extends TestCase
{
    public function testAnUpdateIsTheCommandAndARepeatIsSkipped(): void
    {
        $received = [];
        $handle = self::handler([ApplyUpdate::class => self::keeping($received, new Applied(self::key(), true))]);
        $data = ['type' => 'activity', 'id' => 'a1', 'title' => 'Ride', 'link' => '/activities/a1'];
        $time = new DateTimeImmutable('2026-12-14T07:00:00Z');
        $event = new CloudEvent('e1', 'activities', 'activities.searchDocument.updated', $data, time: $time);

        $handle($event);
        $handle($event);

        self::assertEquals(
            [new DocumentUpdated('activities', $data, $time, new DateTimeImmutable('2026-12-14T08:00:00Z'))],
            $received,
        );
    }

    public function testADeletionAndAReindexAnswerAreTheirCommands(): void
    {
        $delete = StandIn::giving(new Applied(self::key(), true));
        $complete = StandIn::giving(new ReindexAnswered('files', true, 0));
        $handle = self::handler([ApplyDeletion::class => $delete, CompleteReindex::class => $complete]);

        $handle(new CloudEvent('e1', 'files', 'files.searchDocument.deleted', ['type' => 'file', 'id' => 'f1']));
        $handle(new CloudEvent('e2', 'files', 'files.searchReindex.completed', ['reindexId' => 'r1', 'count' => 2]));

        $now = new DateTimeImmutable('2026-12-14T08:00:00Z');
        self::assertEquals(
            new DocumentDeleted('files', ['type' => 'file', 'id' => 'f1'], $now, $now),
            $delete->received(),
        );
        self::assertEquals(
            new ReindexCompleted('files', ['reindexId' => 'r1', 'count' => 2], $now),
            $complete->received(),
        );
    }

    public function testAnEventWhoseTypeIsNotItsSourcesIsDroppedAndARefusedDocumentToo(): void
    {
        $received = [];
        $refused = new InvalidDocument('title is missing');
        $handle = self::handler([ApplyUpdate::class => self::keeping($received, $refused)]);

        $handle(new CloudEvent('e1', 'files', 'activities.searchDocument.updated', []));
        $handle(new CloudEvent('e2', 'files', 'files.searchDocument.updated', []));

        self::assertCount(1, $received, 'only the second reached the use case, and nothing threw');
    }

    public function testAUseCaseThatBrokeThrows(): void
    {
        $broke = new BrokenPipe(new RuntimeException('engine down'), 'PutWhenNewer');
        $handle = self::handler([ApplyUpdate::class => StandIn::giving($broke)]);

        try {
            $handle(new CloudEvent('e1', 'activities', 'activities.searchDocument.updated', []));
            self::fail('The failure was swallowed');
        } catch (RuntimeException $e) {
            self::assertStringContainsString('engine down', $e->getMessage());
        }
    }

    /**
     * A use case standing in that keeps every command it is given and gives `$result`.
     *
     * @param list<mixed> $received
     * @return Pipeline<mixed, mixed, DomainError>
     */
    private static function keeping(array &$received, mixed $result): Pipeline
    {
        $keep = static function (mixed $command) use (&$received, $result): mixed {
            $received[] = $command;

            return $result;
        };

        return Pipeline::for(Type::mixed(), 'Keeping')->pipe($keep);
    }

    private static function key(): DocumentKey
    {
        $key = DocumentKey::from('activities', 'activity', 'a1');

        return $key instanceof DocumentKey ? $key : throw new LogicException('no key');
    }

    /** @param array<class-string, StandIn|Pipeline<mixed, mixed, DomainError>> $standIns */
    private static function handler(array $standIns): HandleEvent
    {
        $pdo = new PDO('sqlite::memory:', options: [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
        $pdo->exec(
            'CREATE TABLE processed_events (consumer TEXT, event_id TEXT, processed_at TEXT, '
            . 'PRIMARY KEY (consumer, event_id))',
        );

        return TestContainer::create([
            Pipelines::class => static fn (Container $c): Pipelines => new Pipelines($c)->with($standIns),
            Deduplication::class => new Deduplication($pdo),
            ClockInterface::class => new FixedClock(),
        ])->get(HandleEvent::class);
    }
}
