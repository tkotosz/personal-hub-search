<?php

declare(strict_types=1);

namespace App\Tests\Contract;

use App\Domain\DocumentKey;
use App\Domain\Meaning\Meaning;
use App\Domain\Meaning\Meanings;
use App\Domain\Meaning\Waiting;
use App\Infrastructure\InMemory\InMemoryMeanings;
use App\Infrastructure\Postgres\Connection;
use App\Infrastructure\Postgres\PostgresMeanings;
use Closure;
use LogicException;
use PDO;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Turnout\Database\Migrations;

/**
 * A contract test: the same cases for the in-memory meanings the application tests use and the
 * PostgreSQL ones the service runs on (with `TEST_DATABASE_URL`, as RegistryTest).
 */
final class MeaningsTest extends TestCase
{
    private static ?PDO $pdo = null;

    /** @return iterable<string, array{Closure(): Meanings}> */
    public static function adapters(): iterable
    {
        yield 'in memory' => [static fn (): Meanings => new InMemoryMeanings()];
        yield 'PostgreSQL' => [static fn (): Meanings => self::postgres()];
    }

    protected function tearDown(): void
    {
        if (self::$pdo !== null) {
            self::$pdo->exec('DROP SCHEMA IF EXISTS meanings_test CASCADE');
            self::$pdo = null;
        }
    }

    /** @param Closure(): Meanings $adapter */
    #[DataProvider('adapters')]
    public function testPassagesWaitUntilTheirVectorsAreKept(Closure $adapter): void
    {
        $meanings = $adapter();
        $passages = ['Állólámpa', "Állólámpa\n\"Tall\" / white"];
        $meaning = new Meaning('m1', [[1.0, 0.0, -0.5], [0.0, 0.25, 0.0]]);

        self::assertNull($meanings->next());
        self::assertNull($meanings->replace(self::key('i1'), $passages));
        $waiting = $meanings->next();
        self::assertNotNull($waiting);
        self::assertEquals(new Waiting(self::key('i1'), $passages), $waiting);
        $meanings->keep($waiting, $meaning);

        self::assertNull($meanings->next());
        self::assertEquals($meaning, $meanings->replace(self::key('i1'), $passages), 'unchanged: they stay');
        self::assertNull($meanings->replace(self::key('i1'), ['Lamp']), 'changed: they wait');
        self::assertEquals(new Waiting(self::key('i1'), ['Lamp']), $meanings->next());
    }

    /** @param Closure(): Meanings $adapter */
    #[DataProvider('adapters')]
    public function testVectorsForPassagesChangedMeanwhileAreNotKept(Closure $adapter): void
    {
        $meanings = $adapter();
        $meanings->replace(self::key('i1'), ['Lamp']);
        $waiting = $meanings->next() ?? throw new LogicException('none waits');
        $meanings->replace(self::key('i1'), ['Bell']);

        $meanings->keep($waiting, new Meaning('m1', [[1.0]]));

        self::assertEquals(new Waiting(self::key('i1'), ['Bell']), $meanings->next());
    }

    /** @param Closure(): Meanings $adapter */
    #[DataProvider('adapters')]
    public function testNoPassagesForgetTheDocument(Closure $adapter): void
    {
        $meanings = $adapter();
        $meanings->replace(self::key('i1'), ['Lamp']);

        self::assertNull($meanings->replace(self::key('i1'), []));
        self::assertNull($meanings->next());
    }

    /** @param Closure(): Meanings $adapter */
    #[DataProvider('adapters')]
    public function testVectorsOfAnotherModelAreForgotten(Closure $adapter): void
    {
        $meanings = $adapter();
        foreach (['i1' => 'm1', 'i2' => 'm2'] as $id => $model) {
            $meanings->replace(self::key($id), ['Lamp']);
            $meanings->keep(new Waiting(self::key($id), ['Lamp']), new Meaning($model, [[1.0]]));
        }

        self::assertSame(1, $meanings->forgetOtherModels('m2'));
        self::assertSame(0, $meanings->forgetOtherModels('m2'));
        self::assertEquals(new Waiting(self::key('i1'), ['Lamp']), $meanings->next());
    }

    private static function key(string $id): DocumentKey
    {
        $key = DocumentKey::from('inventory', 'item', $id);

        return $key instanceof DocumentKey ? $key : throw new LogicException('no key');
    }

    private static function postgres(): Meanings
    {
        $url = getenv('TEST_DATABASE_URL');
        if (!is_string($url) || $url === '') {
            self::markTestSkipped('No PostgreSQL: set TEST_DATABASE_URL');
        }
        self::$pdo = Connection::fromUrl($url);
        self::$pdo->exec(
            'DROP SCHEMA IF EXISTS meanings_test CASCADE; CREATE SCHEMA meanings_test; '
            . 'SET search_path TO meanings_test',
        );
        new Migrations(self::$pdo, dirname(__DIR__, 2) . '/migrations')->run();

        return new PostgresMeanings(self::$pdo);
    }
}
