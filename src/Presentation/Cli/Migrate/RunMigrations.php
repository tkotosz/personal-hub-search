<?php

declare(strict_types=1);

namespace App\Presentation\Cli\Migrate;

use AMQPChannel;
use App\Domain\Index;
use App\Presentation\Events\Subscriptions;
use PDO;
use Tkotosz\CloudEventsOutbox\Amqp\AmqpConsumer;
use Turnout\Console\NoInput;
use Turnout\Console\Outcome;
use Turnout\Database\Migrations;

/**
 * The migrations not run yet, run; the exchange and the queue declared; the index set up (its
 * settings applied). A database, broker or engine that is down throws.
 */
final readonly class RunMigrations
{
    public function __construct(private PDO $pdo, private AMQPChannel $channel, private Index $index)
    {
    }

    public function __invoke(NoInput $input): Outcome
    {
        $ran = new Migrations($this->pdo, dirname(__DIR__, 4) . '/migrations')->run();
        new AmqpConsumer($this->channel, Subscriptions::QUEUE, Subscriptions::PATTERNS)->setUp();
        $this->index->prepare();

        return Outcome::text(
            $ran === [] ? 'No migration to run' : 'Ran: ' . implode(', ', $ran),
            sprintf('Queue %s bound to %s', Subscriptions::QUEUE, implode(', ', Subscriptions::PATTERNS)),
            'Index set up',
        );
    }
}
