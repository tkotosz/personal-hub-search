<?php

declare(strict_types=1);

namespace App\Tests\Contract;

use App\Application\ShowStatus\ReadModel\ServiceStatus;
use App\Application\ShowStatus\ReadModel\StatusView;
use App\Domain\DocumentKey;
use App\Domain\Registry;
use App\Domain\Reindexes;
use App\Domain\Stored;
use App\Infrastructure\InMemory\InMemoryRegistry;
use App\Infrastructure\Postgres\Connection;
use App\Infrastructure\Postgres\PostgresRegistry;
use Closure;
use LogicException;
use PDO;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Safe\DateTimeImmutable;
use Tkotosz\CloudEventsOutbox\EventRecorder;
use Tkotosz\CloudEventsOutbox\Pdo\PdoOutbox;
use Turnout\Database\Migrations;

/**
 * A contract test: the same cases for the in-memory registry the application tests use and the
 * PostgreSQL one the service runs on. PostgreSQL runs when `TEST_DATABASE_URL` is set (`make test`
 * sets it to the test database): each case in a schema of its own, dropped after it.
 */
final class RegistryTest extends TestCase
{
    private static ?PDO $pdo = null;

    /** @return iterable<string, array{Closure(): (Registry&Reindexes&StatusView)}> */
    public static function adapters(): iterable
    {
        yield 'in memory' => [static fn (): InMemoryRegistry => new InMemoryRegistry()];
        yield 'PostgreSQL' => [static fn (): PostgresRegistry => self::postgres()];
    }

    protected function tearDown(): void
    {
        if (self::$pdo !== null) {
            self::$pdo->exec('DROP SCHEMA IF EXISTS contract_test CASCADE');
            self::$pdo = null;
        }
    }

    /** @param Closure(): (Registry&Reindexes&StatusView) $adapter */
    #[DataProvider('adapters')]
    public function testADocumentIsRememberedUpdatedThenDeleted(Closure $adapter): void
    {
        $registry = $adapter();
        $key = self::key('activities', 'activity', 'a1');

        self::assertNull($registry->stored($key));
        $registry->recordUpdated($key, self::at('10:00:00.000001'), self::at('10:00:01'));
        self::assertEquals(new Stored(self::at('10:00:00.000001'), false), $registry->stored($key));
        $registry->recordDeleted($key, self::at('10:05'), self::at('10:05:01'));
        self::assertEquals(new Stored(self::at('10:05'), true), $registry->stored($key));
        self::assertNull($registry->stored(self::key('files', 'activity', 'a1')));
    }

    /** @param Closure(): (Registry&Reindexes&StatusView) $adapter */
    #[DataProvider('adapters')]
    public function testAServicesDocumentsAppliedBeforeATimeAreFoundAndOldTombstonesPurged(Closure $adapter): void
    {
        $registry = $adapter();
        $registry->recordUpdated(self::key('activities', 'activity', 'old'), self::at('09:00'), self::at('09:00'));
        $registry->recordUpdated(self::key('activities', 'activity', 'new'), self::at('11:00'), self::at('11:00'));
        $registry->recordDeleted(self::key('activities', 'activity', 'gone'), self::at('09:00'), self::at('09:00'));
        $registry->recordUpdated(self::key('files', 'file', 'f1'), self::at('09:00'), self::at('09:00'));

        $before = $registry->appliedBefore('activities', self::at('10:00'));

        self::assertEquals([self::key('activities', 'activity', 'old')], $before);
        self::assertSame(1, $registry->purgeTombstones(self::at('10:00')));
        self::assertSame(0, $registry->purgeTombstones(self::at('10:00')));
        self::assertNull($registry->stored(self::key('activities', 'activity', 'gone')));
    }

    /** @param Closure(): (Registry&Reindexes&StatusView) $adapter */
    #[DataProvider('adapters')]
    public function testAReindexIsAskedForAndAnswered(Closure $adapter): void
    {
        $registry = $adapter();

        $all = $registry->request(null, self::at('10:00'));
        $some = $registry->request(['activities', 'files'], self::at('11:00'));
        $answered = $registry->answer($some->id, 'files', 4, self::at('11:01'));
        $again = $registry->answer($some->id, 'activities', 0, self::at('11:02'));

        self::assertNull($all->services);
        self::assertSame(['files'], $answered?->completed);
        self::assertSame(['activities', 'files'], $again?->completed);
        $last = $registry->last();
        self::assertEquals($again, $last);
        self::assertSame(['activities', 'files'], $last?->services);
        self::assertSame('2026-12-14T11:00:00', $last->requestedAt->format('Y-m-d\TH:i:s'));
        self::assertNull($registry->answer('01a27107-0000-7000-8000-000000000000', 'files', 1, self::at('12:00')));
        self::assertNull($registry->answer('not an id', 'files', 1, self::at('12:00')));
    }

    /** @param Closure(): (Registry&Reindexes&StatusView) $adapter */
    #[DataProvider('adapters')]
    public function testTheStatusCountsDocumentsByService(Closure $adapter): void
    {
        $registry = $adapter();
        $registry->recordUpdated(self::key('files', 'file', 'f1'), self::at('09:00'), self::at('09:00'));
        $registry->recordUpdated(self::key('activities', 'activity', 'a1'), self::at('09:00'), self::at('09:00'));
        $registry->recordUpdated(self::key('activities', 'activity', 'a2'), self::at('10:00'), self::at('10:00'));
        $registry->recordDeleted(self::key('activities', 'activity', 'a3'), self::at('11:00'), self::at('11:00'));

        $status = $registry->status();

        self::assertSame(3, $status->documentCount);
        self::assertEquals([
            new ServiceStatus('activities', 2, self::at('10:00')),
            new ServiceStatus('files', 1, self::at('09:00')),
        ], $status->services);
        self::assertNull($status->lastReindex);
    }

    private static function key(string $service, string $type, string $id): DocumentKey
    {
        $key = DocumentKey::from($service, $type, $id);

        return $key instanceof DocumentKey ? $key : throw new LogicException('no key');
    }

    private static function at(string $time): DateTimeImmutable
    {
        return new DateTimeImmutable("2026-12-14T{$time}Z");
    }

    private static function postgres(): PostgresRegistry
    {
        $url = getenv('TEST_DATABASE_URL');
        if (!is_string($url) || $url === '') {
            self::markTestSkipped('No PostgreSQL: set TEST_DATABASE_URL');
        }
        self::$pdo = Connection::fromUrl($url);
        self::$pdo->exec(
            'DROP SCHEMA IF EXISTS contract_test CASCADE; CREATE SCHEMA contract_test; '
            . 'SET search_path TO contract_test',
        );
        new Migrations(self::$pdo, dirname(__DIR__, 2) . '/migrations')->run();

        return new PostgresRegistry(self::$pdo, new EventRecorder(new PdoOutbox(self::$pdo), 'search'));
    }
}
