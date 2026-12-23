<?php

declare(strict_types=1);

namespace App\Infrastructure\Embedder;

use App\Domain\Meaning\Embedder;
use App\Domain\Meaning\EmbedderDown;
use App\Domain\Meaning\Meaning;
use App\Domain\Meaning\TextRole;
use Symfony\Contracts\HttpClient\Exception\ExceptionInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;

/**
 * The platform's embedder over HTTP (personal-hub contract/embedder.md): `POST /embed` with
 * `{"role": "question"|"passage", "texts": [...]}` gives `{"model": "<version>", "vectors": [[...], ...]}`.
 * A question has a short time limit, as a search waits for it; passages, from the worker, a long one.
 */
final readonly class HttpEmbedder implements Embedder
{
    /** @param string|null $url null: this hub has none, so it never answers */
    public function __construct(
        private HttpClientInterface $http,
        private ?string $url,
        private float $questionSeconds,
        private float $passageSeconds,
    ) {
    }

    public function embed(TextRole $role, array $texts): Meaning
    {
        if ($this->url === null) {
            throw new EmbedderDown('There is no embedder (EMBEDDER_URL is not set)');
        }
        $seconds = $role === TextRole::Question ? $this->questionSeconds : $this->passageSeconds;
        try {
            $answer = $this->http->request('POST', rtrim($this->url, '/') . '/embed', [
                'json' => ['role' => $role->value, 'texts' => $texts],
                'timeout' => $seconds,
                'max_duration' => $seconds,
            ])->toArray();
        } catch (ExceptionInterface $exception) {
            throw new EmbedderDown("The embedder did not answer: {$exception->getMessage()}", 0, $exception);
        }
        $model = $answer['model'] ?? null;
        $vectors = is_array($answer['vectors'] ?? null) ? array_map(self::vector(...), $answer['vectors']) : [];
        if (!is_string($model) || $model === '' || $vectors === [] || count($vectors) !== count($texts)) {
            throw new EmbedderDown('The embedder answered without a model and a vector for each text');
        }

        return new Meaning($model, array_values($vectors));
    }

    /** @return non-empty-list<float> */
    private static function vector(mixed $values): array
    {
        $numbers = [];
        foreach (is_array($values) ? $values : [] as $value) {
            if (!is_float($value) && !is_int($value)) {
                throw new EmbedderDown('The embedder gave a vector that holds something else than numbers');
            }
            $numbers[] = (float) $value;
        }

        return $numbers === [] ? throw new EmbedderDown('The embedder gave an empty vector') : $numbers;
    }
}
