<?php

declare(strict_types=1);

namespace App\Presentation\Events;

use App\Application\ApplyDeletion\ApplyDeletion;
use App\Application\ApplyDeletion\Data\DocumentDeleted;
use App\Application\ApplyUpdate\ApplyUpdate;
use App\Application\ApplyUpdate\Data\DocumentUpdated;
use App\Application\CompleteReindex\CompleteReindex;
use App\Application\CompleteReindex\Data\ReindexCompleted;
use App\Domain\InvalidDocument;
use CloudEvents\V1\CloudEventInterface;
use OpenTelemetry\API\Globals;
use OpenTelemetry\API\Trace\Propagation\TraceContextPropagator;
use OpenTelemetry\API\Trace\SpanKind;
use OpenTelemetry\API\Trace\StatusCode;
use Psr\Clock\ClockInterface;
use Psr\Log\LoggerInterface;
use RuntimeException;
use Throwable;
use Tkotosz\CloudEventsOutbox\Pdo\Deduplication;
use Turnout\Pipeline\BrokenPipe;
use Turnout\Pipelines;

/**
 * The way in for events: each event the worker takes from the queue, handled once (deduplicated by
 * its id, in the work's transaction) by the use case for its type, inside a consumer span that
 * continues the trace of the change that recorded it. The sending service is the event's
 * `source`, and the type must start with it (a service sends only its own documents). A use
 * case's `BrokenPipe` throws, so the message goes back on the queue and is tried again in a later
 * round; a document that breaks the contract is logged and dropped (trying again would not fix it).
 */
final readonly class HandleEvent
{
    public function __construct(
        private Pipelines $pipelines,
        private Deduplication $once,
        private ClockInterface $clock,
        private LoggerInterface $logger,
    ) {
    }

    /** @throws Throwable what the work throws: the event stays on the queue */
    public function __invoke(CloudEventInterface $event): void
    {
        $parent = TraceContextPropagator::getInstance()->extract(array_filter([
            'traceparent' => $event->getExtension('traceparent'),
            'tracestate' => $event->getExtension('tracestate'),
        ], is_string(...)));
        $span = Globals::tracerProvider()->getTracer('search')
            ->spanBuilder('consume ' . $event->getType())
            ->setSpanKind(SpanKind::KIND_CONSUMER)
            ->setParent($parent)
            ->startSpan();
        $scope = $span->activate();
        try {
            $ran = $this->once->once(Subscriptions::QUEUE, $event, $this->work(...));
            $this->logger->info($ran ? 'Event handled' : 'Event seen before: skipped', [
                'eventType' => $event->getType(),
                'eventId' => $event->getId(),
            ]);
        } catch (Throwable $exception) {
            $span->recordException($exception);
            $span->setStatus(StatusCode::STATUS_ERROR, $exception->getMessage());
            throw $exception;
        } finally {
            $scope->detach();
            $span->end();
        }
    }

    /** @throws RuntimeException when the use case's store is down */
    private function work(CloudEventInterface $event): void
    {
        $service = $event->getSource();
        $type = $event->getType();
        $data = $event->getData();
        $data = is_array($data) ? $data : [];
        $now = $this->clock->now();
        $time = $event->getTime() ?? $now;
        if (!str_starts_with($type, "$service.")) {
            $this->logger->warning(
                'Event dropped: its type is not its source\'s',
                ['eventType' => $type, 'source' => $service],
            );

            return;
        }
        $result = match (substr($type, strlen($service) + 1)) {
            'searchDocument.updated' => $this->pipelines->run(
                ApplyUpdate::class,
                new DocumentUpdated($service, $data, $time, $now),
            ),
            'searchDocument.deleted' => $this->pipelines->run(
                ApplyDeletion::class,
                new DocumentDeleted($service, $data, $time, $now),
            ),
            'searchReindex.completed' => $this->pipelines->run(
                CompleteReindex::class,
                new ReindexCompleted($service, $data, $now),
            ),
            default => null, // bound by mistake: nothing to do
        };
        if ($result instanceof InvalidDocument) {
            $this->logger->warning('Search document rejected: {reason}', [
                'reason' => $result->reason,
                'eventType' => $type,
                'eventId' => $event->getId(),
            ]);
        }
        if ($result instanceof BrokenPipe) {
            throw new RuntimeException(
                "Handling {$event->getType()} broke: {$result->exception->getMessage()}",
                0,
                $result->exception,
            );
        }
    }
}
