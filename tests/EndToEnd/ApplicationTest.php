<?php

declare(strict_types=1);

namespace App\Tests\EndToEnd;

use App\Tests\TestContainer;
use PHPUnit\Framework\TestCase;
use Turnout\Testing\Requests;
use Turnout\Testing\Responses;

/**
 * End to end, a few on purpose: the service booted as `public/index.php` boots it, its middleware
 * included, on the test container's stores; the contract's endpoints answered, and a reindex asked
 * for and read back through GraphQL. The rules are the features', the answers the port tests'.
 */
final class ApplicationTest extends TestCase
{
    public function testTheContractsEndpointsAnswer(): void
    {
        $kernel = TestContainer::kernel();

        $health = $kernel->handle(Requests::get('/health'));
        $metrics = $kernel->handle(Requests::get('/metrics'));
        $tools = $kernel->handle(Requests::get('/mcp-tools/admin.graphql'));

        self::assertSame(
            ['status' => 'ok', 'checks' => ['database' => 'ok', 'engine' => 'ok']],
            Responses::json($health),
        );
        self::assertStringContainsString("search_outbox_pending 0\n", (string) $metrics->getBody());
        self::assertSame('application/graphql; charset=utf-8', $tools->getHeaderLine('content-type'));
        self::assertStringContainsString('@mcpTool(name: "search_find"', (string) $tools->getBody());
        self::assertNotSame('', $health->getHeaderLine('x-correlation-id'), 'the middleware ran');
    }

    public function testAReindexAskedForIsTheStatusLastReindex(): void
    {
        $kernel = TestContainer::kernel();

        $kernel->handle(Requests::json('/graphql/admin', [
            'query' => 'mutation { reindexSearch(services: ["files"]) { reindex { reindexId } } }',
        ]));
        $status = $kernel->handle(Requests::json('/graphql/admin', [
            'query' => '{ searchStatus { documentCount lastReindex { services completed } } }',
        ]));

        self::assertSame(
            ['data' => ['searchStatus' => [
                'documentCount' => 0,
                'lastReindex' => ['services' => ['files'], 'completed' => []],
            ]]],
            Responses::json($status),
        );
    }
}
