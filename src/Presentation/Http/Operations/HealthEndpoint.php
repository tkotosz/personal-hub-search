<?php

declare(strict_types=1);

namespace App\Presentation\Http\Operations;

use App\Domain\Index;
use PDO;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Throwable;
use Turnout\Http\Respond;
use Turnout\Http\Routing\Matched;
use Turnout\Http\Routing\Route;
use Turnout\Pipeline\BrokenPipe;
use Turnout\Pipeline\NotAccepted;
use Turnout\Pipeline\Pipeline;

/**
 * GET /health (personal-hub contract): 200 `{"status": "ok", "checks": {"database": "ok", "engine":
 * "ok"}}`, or 503 with `failing` and the check that failed. The container's health check and the
 * platform's contract check read it.
 */
final readonly class HealthEndpoint
{
    public function __construct(private PDO $pdo, private Index $index, private Respond $respond)
    {
    }

    /** @return Pipeline<ServerRequestInterface, ResponseInterface, NotAccepted|BrokenPipe> */
    public function __invoke(): Pipeline
    {
        return Pipeline::for(ServerRequestInterface::class, 'Health endpoint')
            ->pipe(Route::get('/health'))
            ->pipe(fn (Matched $matched): ResponseInterface => $this->answer());
    }

    private function answer(): ResponseInterface
    {
        try {
            $this->pdo->query('SELECT 1');
            $database = 'ok';
        } catch (Throwable) {
            $database = 'down';
        }
        $engine = $this->index->isUp() ? 'ok' : 'down';
        $ok = $database === 'ok' && $engine === 'ok';

        return $this->respond->json($ok ? 200 : 503, [
            'status' => $ok ? 'ok' : 'failing',
            'checks' => ['database' => $database, 'engine' => $engine],
        ]);
    }
}
