<?php

declare(strict_types=1);

namespace App\Presentation\Cli\Worker;

use AMQPChannel;
use App\Presentation\Events\HandleEvent;
use App\Presentation\Events\Subscriptions;
use Generator;
use PDO;
use Psr\Log\LoggerInterface;
use Throwable;
use Tkotosz\CloudEventsOutbox\Amqp\AmqpConsumer;
use Tkotosz\CloudEventsOutbox\Amqp\AmqpPublisher;
use Tkotosz\CloudEventsOutbox\Pdo\OutboxRelay;
use Turnout\Console\Outcome;
use Turnout\Console\Tone;
use Turnout\Pipeline\Ask;
use Turnout\Pipeline\Effects;
use Turnout\Pipeline\Stop;

/**
 * The worker's rounds, until asked to stop: the outbox sent to the broker, then the events
 * waiting on the service's queue handled. A round that fails is logged and the next one tries
 * again (a broker restarting, a database busy). After each round it reports, so a stop (Ctrl+C,
 * SIGTERM from `docker stop`) ends it between rounds. Scheduled jobs (a daily purge of
 * soft-deleted data, `PersonalHub\Sdk\Purge\PurgeRunner`) go here too, when the service has them.
 */
final readonly class Work
{
    public function __construct(
        private PDO $pdo,
        private AMQPChannel $channel,
        private HandleEvent $handle,
        private LoggerInterface $logger,
    ) {
    }

    /** @return Generator<int, Round, mixed, Outcome> */
    #[Effects]
    public function __invoke(WorkerInput $input): Generator
    {
        $relay = new OutboxRelay($this->pdo, new AmqpPublisher($this->channel));
        $consumer = new AmqpConsumer($this->channel, Subscriptions::QUEUE, Subscriptions::PATTERNS);
        for ($round = 1;; ++$round) {
            [$sent, $handled] = $this->round($relay, $consumer);
            if ($input->once || (yield from Ask::for(new Round($round, $sent, $handled))) instanceof Stop) {
                return Outcome::text()->with(Tone::Note, "Stopped after $round rounds");
            }
            if ($sent === 0 && $handled === 0) {
                sleep($input->pause);
            }
        }
    }

    /** @return array{int, int} how many events it sent, and handled */
    private function round(OutboxRelay $relay, AmqpConsumer $consumer): array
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
        }
        if ($sent > 0 || $handled > 0) {
            $this->logger->info('Worker round', ['sent' => $sent, 'handled' => $handled]);
        }

        return [$sent, $handled];
    }
}
