<?php

declare(strict_types=1);

namespace App\Domain\Meaning;

/** The platform's embedder: texts in, their meaning out (personal-hub contract/embedder.md). */
interface Embedder
{
    /**
     * @param non-empty-list<string> $texts
     * @return Meaning a vector for each text, in the same order
     * @throws EmbedderDown it did not answer in time, or answered something else
     */
    public function embed(TextRole $role, array $texts): Meaning;
}
