<?php

declare(strict_types=1);

namespace App\Tests\Unit\Presentation\Cli\Worker;

use App\Presentation\Cli\Worker\EmbeddingTurns;
use PHPUnit\Framework\TestCase;

/** When the worker embeds: at once while stale vectors wait, and a minute after the embedder did not answer. */
final class EmbeddingTurnsTest extends TestCase
{
    public function testItIsItsTurnAtTheStart(): void
    {
        $turns = new EmbeddingTurns(60);

        self::assertTrue($turns->itsTurn());
        self::assertFalse($turns->more());
    }

    public function testWhileMoreWaitTheWorkerDoesNotPause(): void
    {
        $turns = new EmbeddingTurns(60);

        $turns->done(true);
        self::assertTrue($turns->more());
        self::assertTrue($turns->itsTurn());

        $turns->done(false);
        self::assertFalse($turns->more());
    }

    public function testAfterTheEmbedderDidNotAnswerItWaitsAndSaysSoOnlyOnce(): void
    {
        $turns = new EmbeddingTurns(60);
        $turns->done(true);

        self::assertTrue($turns->notAnswering());
        self::assertFalse($turns->itsTurn());
        self::assertFalse($turns->more());
        self::assertFalse($turns->notAnswering());

        $turns->done(false);
        self::assertTrue($turns->notAnswering());
    }

    public function testItIsItsTurnAgainWhenTheWaitIsOver(): void
    {
        $turns = new EmbeddingTurns(1);
        $turns->notAnswering();
        self::assertFalse($turns->itsTurn());

        sleep(1);

        self::assertTrue($turns->itsTurn());
    }
}
