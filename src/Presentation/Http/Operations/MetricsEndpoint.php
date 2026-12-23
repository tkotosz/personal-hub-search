<?php

declare(strict_types=1);

namespace App\Presentation\Http\Operations;

use PDO;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Turnout\Http\Respond;
use Turnout\Http\Routing\Matched;
use Turnout\Http\Routing\Route;
use Turnout\Pipeline\BrokenPipe;
use Turnout\Pipeline\NotAccepted;
use Turnout\Pipeline\Pipeline;

/**
 * GET /metrics (personal-hub contract): Prometheus text, metric names `search_…`, read from the
 * database at each scrape: the events waiting in the outbox (an outbox that does not drain means
 * the worker or the broker is down; the platform's alert reads it), the documents in and the
 * tombstones kept.
 */
final readonly class MetricsEndpoint
{
    public function __construct(private PDO $pdo, private Respond $respond)
    {
    }

    /** @return Pipeline<ServerRequestInterface, ResponseInterface, NotAccepted|BrokenPipe> */
    public function __invoke(): Pipeline
    {
        return Pipeline::for(ServerRequestInterface::class, 'Metrics endpoint')
            ->pipe(Route::get('/metrics'))
            ->pipe(fn (Matched $matched): ResponseInterface => $this->respond
                ->text(200, $this->text())
                ->withHeader('content-type', 'text/plain; version=0.0.4; charset=utf-8'));
    }

    private function text(): string
    {
        return implode("\n", [
            '# HELP search_outbox_pending Events recorded and not yet sent to the broker.',
            '# TYPE search_outbox_pending gauge',
            'search_outbox_pending ' . $this->count('outbox'),
            '# HELP search_documents_total Documents in the index (not deleted).',
            '# TYPE search_documents_total gauge',
            'search_documents_total ' . $this->count('documents WHERE NOT deleted'),
            '# HELP search_tombstones_total Deleted documents remembered (30 days).',
            '# TYPE search_tombstones_total gauge',
            'search_tombstones_total ' . $this->count('documents WHERE deleted'),
            '# HELP search_meanings_waiting Documents not yet found by meaning (their vectors are not made).',
            '# TYPE search_meanings_waiting gauge',
            'search_meanings_waiting ' . $this->count('meanings WHERE vectors IS NULL'),
        ]) . "\n";
    }

    /**
     * @param 'outbox'|'documents WHERE NOT deleted'|'documents WHERE deleted'|'meanings WHERE vectors IS NULL' $table
     */
    private function count(string $table): int
    {
        $count = $this->pdo->query("SELECT COUNT(*) FROM $table");

        return $count === false ? 0 : (int) $count->fetchColumn();
    }
}
