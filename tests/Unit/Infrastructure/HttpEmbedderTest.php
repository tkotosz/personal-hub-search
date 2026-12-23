<?php

declare(strict_types=1);

namespace App\Tests\Unit\Infrastructure;

use App\Domain\Meaning\EmbedderDown;
use App\Domain\Meaning\Meaning;
use App\Domain\Meaning\TextRole;
use App\Infrastructure\Embedder\HttpEmbedder;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

/** The embedder's protocol (personal-hub contract/embedder.md): what is asked, and which answers count. */
final class HttpEmbedderTest extends TestCase
{
    public function testTheTextsAreSentAndTheirVectorsGiven(): void
    {
        $response = new MockResponse('{"model": "m1", "vectors": [[1, 0.5], [0, -1]]}');

        $meaning = self::embedder($response)->embed(TextRole::Passage, ['lamp', 'lámpa']);

        self::assertEquals(new Meaning('m1', [[1.0, 0.5], [0.0, -1.0]]), $meaning);
        self::assertSame('http://embedder:8090/embed', $response->getRequestUrl());
        $body = $response->getRequestOptions()['body'] ?? null;
        self::assertIsString($body);
        self::assertJsonStringEqualsJsonString('{"role": "passage", "texts": ["lamp", "lámpa"]}', $body);
    }

    /** @return iterable<string, array{MockResponse}> */
    public static function noAnswers(): iterable
    {
        yield 'an error' => [new MockResponse('{}', ['http_code' => 500])];
        yield 'no JSON' => [new MockResponse('sorry')];
        yield 'nobody there' => [new MockResponse('', ['error' => 'connection refused'])];
        yield 'no model' => [new MockResponse('{"vectors": [[1]]}')];
        yield 'a vector missing' => [new MockResponse('{"model": "m1", "vectors": []}')];
        yield 'an empty vector' => [new MockResponse('{"model": "m1", "vectors": [[]]}')];
        yield 'no numbers' => [new MockResponse('{"model": "m1", "vectors": [["a"]]}')];
    }

    #[DataProvider('noAnswers')]
    public function testAnythingElseIsNoAnswer(MockResponse $response): void
    {
        $this->expectException(EmbedderDown::class);

        self::embedder($response)->embed(TextRole::Question, ['lamp']);
    }

    public function testAHubWithoutAnEmbedderNeverAnswers(): void
    {
        $this->expectException(EmbedderDown::class);

        new HttpEmbedder(new MockHttpClient(), null, 1.0, 30.0)->embed(TextRole::Question, ['lamp']);
    }

    private static function embedder(MockResponse $response): HttpEmbedder
    {
        return new HttpEmbedder(new MockHttpClient($response), 'http://embedder:8090/', 1.0, 30.0);
    }
}
