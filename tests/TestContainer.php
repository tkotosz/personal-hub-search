<?php

declare(strict_types=1);

namespace App\Tests;

use App\Application\Search\ReadModel\Finder;
use App\Application\ShowStatus\ReadModel\StatusView;
use App\Domain\Index;
use App\Domain\Meaning\Embedder;
use App\Domain\Meaning\Meanings;
use App\Domain\Registry;
use App\Domain\Reindexes;
use App\Infrastructure\InMemory\InMemoryEmbedder;
use App\Infrastructure\InMemory\InMemoryIndex;
use App\Infrastructure\InMemory\InMemoryMeanings;
use App\Infrastructure\InMemory\InMemoryRegistry;
use App\Tests\Support\FixedClock;
use PDO;
use Psr\Clock\ClockInterface;
use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;
use Tkotosz\Container\Container;
use Turnout\Kernel;
use Turnout\Trace\Traces;

/**
 * The application's own container (config/services.php, as the kernel boots it) with the in-memory
 * registry, index, meanings and embedder in place of PostgreSQL, Meilisearch and the model, a
 * fixed clock, and an SQLite database
 * in memory with the service's tables for what reads the database directly (health, metrics): what
 * the application tests (Behat calls `create()` for each scenario, behat.php), the port tests and
 * the end-to-end tests run on. No broker: nothing here sends or takes events.
 */
final class TestContainer
{
    private function __construct()
    {
    }

    /** @param array<string, string|object|null> $services more to put in place (a port test's stand-ins) */
    public static function create(array $services = []): Container
    {
        return self::kernel($services)->container();
    }

    /** @param array<string, string|object|null> $services */
    public static function kernel(array $services = []): Kernel
    {
        $registry = new InMemoryRegistry();
        $index = new InMemoryIndex();
        $embedder = new InMemoryEmbedder();
        $clock = new FixedClock();

        return Kernel::boot(dirname(__DIR__), [
            InMemoryRegistry::class => $registry,
            Registry::class => $registry,
            Reindexes::class => $registry,
            StatusView::class => $registry,
            InMemoryIndex::class => $index,
            Index::class => $index,
            Finder::class => $index,
            Meanings::class => new InMemoryMeanings(),
            InMemoryEmbedder::class => $embedder,
            Embedder::class => $embedder,
            FixedClock::class => $clock,
            ClockInterface::class => $clock,
            PDO::class => self::database(),
            // what the service logs, kept out of the tests' output
            LoggerInterface::class => new NullLogger(),
            // no runs kept: a test's failures are its own output
            Traces::class => null,
            ...$services,
        ]);
    }

    /** SQLite in memory with the tables the health and metrics endpoints read. */
    public static function database(): PDO
    {
        $pdo = new PDO('sqlite::memory:', options: [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
        $pdo->exec('CREATE TABLE documents (id TEXT PRIMARY KEY, deleted BOOLEAN)');
        $pdo->exec('CREATE TABLE outbox (id TEXT PRIMARY KEY)');
        $pdo->exec('CREATE TABLE meanings (id TEXT PRIMARY KEY, vectors TEXT)');

        return $pdo;
    }
}
