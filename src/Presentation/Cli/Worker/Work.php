<?php

declare(strict_types=1);

namespace App\Presentation\Cli\Worker;

use AMQPChannel;
use App\Application\GiveMeaning\Data\MeaningGiven;
use App\Application\GiveMeaning\Data\MeaningTurn;
use App\Application\GiveMeaning\GiveMeaning;
use App\Application\PurgeTombstones\Data\Purged;
use App\Application\PurgeTombstones\Data\PurgeRequest;
use App\Application\PurgeTombstones\PurgeTombstones;
use App\Application\ReindexWhenEmpty\Data\Checked;
use App\Application\ReindexWhenEmpty\Data\EmptyCheck;
use App\Application\ReindexWhenEmpty\ReindexWhenEmpty;
use App\Presentation\Events\HandleEvent;
use App\Presentation\Events\Subscriptions;
use Closure;
use Generator;
use OpenTelemetry\Context\Context;
use PDO;
use Psr\Log\LoggerInterface;
use Throwable;
use Tkotosz\CloudEventsOutbox\Amqp\AmqpConsumer;
use Tkotosz\CloudEventsOutbox\Amqp\AmqpPublisher;
use Tkotosz\CloudEventsOutbox\Pdo\OutboxRelay;
use Turnout\Console\Outcome;
use Turnout\Console\Tone;
use Turnout\Pipeline\Ask;
use Turnout\Pipeline\BrokenPipe;
use Turnout\Pipeline\Effects;
use Turnout\Pipeline\Stop;
use Turnout\Pipelines;

/**
 * The worker's rounds, until asked to stop: the outbox sent to the broker, then the events
 * waiting on the service's queue handled. A round that fails is logged and the next one tries
 * again (a broker restarting, a database busy). After each round it reports, so a stop (Ctrl+C,
 * SIGTERM from `docker stop`) ends it between rounds. Its scheduled jobs: on start (and until it
 * worked), every service asked to send its documents when the index is empty; once a day, old
 * tombstones forgotten. In each round, after the events, a few of the documents waiting for it are
 * given their meaning (the embedder not answering is no failed round: it is tried again a minute
 * later); once a day also when none waits, so a new model is noticed.
 */
final readonly class Work
{
    /** seconds until the embedder is asked again after it did not answer */
    private const int EMBEDDER_RETRY = 60;

    public function __construct(
        private PDO $pdo,
        private AMQPChannel $channel,
        private HandleEvent $handle,
        private Pipelines $pipelines,
        private LoggerInterface $logger,
    ) {
    }

    /** @return Generator<int, Round, mixed, Outcome> */
    #[Effects]
    public function __invoke(WorkerInput $input): Generator
    {
        $relay = new OutboxRelay($this->pdo, new AmqpPublisher($this->channel));
        $consumer = new AmqpConsumer($this->channel, Subscriptions::QUEUE, Subscriptions::PATTERNS);
        $failed = new FailedRounds();
        $embedding = new EmbeddingTurns(self::EMBEDDER_RETRY);
        $checked = false;
        $purgedOn = null;
        $modelCheckedOn = null;
        for ($round = 1;; ++$round) {
            $checked = $checked || $this->onRootContext($this->checkEmpty(...));
            $today = gmdate('Y-m-d');
            if ($purgedOn !== $today && $this->onRootContext($this->purge(...))) {
                $purgedOn = $today;
            }
            $result = $this->onRootContext(fn (): ?array => $this->round($relay, $consumer));
            if ($result === null && $failed->oneMore()) {
                $this->logger->error('Worker rounds failed in a row: stopping, to start again with new connections', [
                    'rounds' => $failed->inARow(),
                ]);

                return Outcome::failure(
                    "{$failed->inARow()} rounds failed in a row: stopping, so the container starts again with new"
                    . ' connections',
                );
            }
            if ($result !== null) {
                $failed->none();
                if ($this->onRootContext(fn (): bool => $this->giveMeaning($embedding, $modelCheckedOn !== $today))) {
                    $modelCheckedOn = $today;
                }
            }
            [$sent, $handled] = $result ?? [0, 0];
            if ($input->once || (yield from Ask::for(new Round($round, $sent, $handled))) instanceof Stop) {
                return Outcome::text()->with(Tone::Note, "Stopped after $round rounds");
            }
            if ($sent === 0 && $handled === 0 && !$embedding->more()) {
                sleep($input->pause);
            }
        }
    }

    /**
     * Work on the root context (a round, a scheduled job): its spans (the outbox's queries, an
     * event's consumer span, a job's run) start traces of their own, and its log lines name no
     * trace. The worker's run has a span too (the container's Observer), open as long as the
     * worker runs: work inside it would make the worker's whole life one trace.
     *
     * @template T
     * @param Closure(): T $work
     * @return T
     */
    private function onRootContext(Closure $work): mixed
    {
        $scope = Context::getRoot()->activate();
        try {
            return $work();
        } finally {
            $scope->detach();
        }
    }

    /** Whether the empty-index check ran (a failure is logged, and tried again next round). */
    private function checkEmpty(): bool
    {
        $checked = $this->pipelines->run(ReindexWhenEmpty::class, new EmptyCheck());
        if (!$checked instanceof Checked) {
            $this->logger->error(
                'The empty-index check failed: {message}',
                ['message' => $checked->exception->getMessage()],
            );

            return false;
        }
        if ($checked->reindex !== null) {
            $this->logger->info('The index is empty: every service asked to send its documents', [
                'reindexId' => $checked->reindex->id,
            ]);
        }

        return true;
    }

    /** Whether today's purge ran (a failure is logged, and tried again next round). */
    private function purge(): bool
    {
        $purged = $this->pipelines->run(PurgeTombstones::class, new PurgeRequest());
        if (!$purged instanceof Purged) {
            $this->logger->error(
                'The tombstone purge failed: {message}',
                ['message' => $purged->exception->getMessage()],
            );

            return false;
        }
        $this->logger->info('Tombstones purged', ['count' => $purged->count]);

        return true;
    }

    /**
     * A few of the waiting documents given their meaning, when it is its turn: whether the embedder
     * answered. A failure of the index or the store is logged, and tried again as the embedder is.
     */
    private function giveMeaning(EmbeddingTurns $embedding, bool $checkModel): bool
    {
        if (!$embedding->itsTurn()) {
            return false;
        }
        $given = $this->pipelines->run(GiveMeaning::class, new MeaningTurn($checkModel));
        if ($given instanceof MeaningGiven) {
            $embedding->done($given->more);
            if ($given->documents > 0) {
                $this->logger->info('Documents given their meaning', ['count' => $given->documents]);
            }

            return true;
        }
        $first = $embedding->notAnswering();
        if ($given instanceof BrokenPipe) {
            $this->logger->error(
                'Documents could not be given their meaning: {message}',
                ['message' => $given->exception->getMessage()],
            );
        } elseif ($first) {
            $this->logger->notice('The embedder did not answer: documents wait, found by their words meanwhile', [
                'reason' => $given->reason,
            ]);
        }

        return false;
    }

    /** @return array{int, int}|null how many events it sent, and handled; null when the round failed */
    private function round(OutboxRelay $relay, AmqpConsumer $consumer): ?array
    {
        $sent = 0;
        $handled = 0;
        try {
            // at most 100 of each a round, so a stop never waits long
            $sent = $relay->relay(100);
            $handled = $consumer->receive($this->handle, 100);
        } catch (Throwable $exception) {
            $this->logger->error(
                'A worker round failed: {message}',
                ['message' => $exception->getMessage(), 'exception' => $exception],
            );

            return null;
        }
        if ($sent > 0 || $handled > 0) {
            $this->logger->info('Worker round', ['sent' => $sent, 'handled' => $handled]);
        }

        return [$sent, $handled];
    }
}
