<?php

declare(strict_types=1);

namespace App\Domain\Meaning;

use App\Domain\DocumentKey;
use RuntimeException;

/**
 * The passages of the documents compared by meaning, and their vectors once the embedder made
 * them: kept here and not only in the index, so an index made anew needs no text embedded again.
 * It can be down, as a database can: that throws.
 */
interface Meanings
{
    /**
     * The document's passages from now on. None: it is not compared by meaning, and what was kept
     * is forgotten.
     *
     * @param list<string> $passages
     * @return Meaning|null its vectors when the passages did not change since they were made; null
     *     when they have yet to be made
     * @throws RuntimeException the store is down
     */
    public function replace(DocumentKey $key, array $passages): ?Meaning;

    /**
     * A document whose vectors have yet to be made; null when there is none.
     *
     * @phpstan-impure another one, or none, after `keep()` or `replace()`
     * @throws RuntimeException the store is down
     */
    public function next(): ?Waiting;

    /**
     * Keeps the vectors made for the passages `$waiting` had.
     *
     * @throws RuntimeException the store is down
     */
    public function keep(Waiting $waiting, Meaning $meaning): void;

    /**
     * Forgets the vectors made by any other version of the model: their documents wait again.
     *
     * @return int how many documents
     * @throws RuntimeException the store is down
     */
    public function forgetOtherModels(string $model): int;
}
