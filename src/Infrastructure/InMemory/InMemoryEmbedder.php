<?php

declare(strict_types=1);

namespace App\Infrastructure\InMemory;

use App\Domain\Meaning\Embedder;
use App\Domain\Meaning\EmbedderDown;
use App\Domain\Meaning\Meaning;
use App\Domain\Meaning\TextRole;

/**
 * The embedder in memory: for the application tests, which tell it which words mean the same
 * (`$concepts`: a word to its concept). A text's vector counts its concepts; a text with none points
 * where no concept does.
 */
final class InMemoryEmbedder implements Embedder
{
    /** @var array<string, int<0, 7>> the concept of each known word (lower case) */
    public array $concepts = [];

    public string $model = 'test-model@1';

    public bool $up = true;

    /** @var list<string> the passages embedded, for the tests' checks */
    public array $embedded = [];

    public function embed(TextRole $role, array $texts): Meaning
    {
        if (!$this->up) {
            throw new EmbedderDown('The embedder is switched off');
        }
        $vectors = [];
        foreach ($texts as $text) {
            $vector = [0.0, 0.0, 0.0, 0.0, 0.0, 0.0, 0.0, 0.0, 0.1];
            foreach ($this->concepts as $word => $concept) {
                $vector[$concept] += (float) mb_substr_count(mb_strtolower($text), $word);
            }
            $vectors[] = $vector;
            if ($role === TextRole::Passage) {
                $this->embedded[] = $text;
            }
        }

        return new Meaning($this->model, $vectors);
    }
}
