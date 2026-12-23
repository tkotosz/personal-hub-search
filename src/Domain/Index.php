<?php

declare(strict_types=1);

namespace App\Domain;

use App\Domain\Meaning\Meaning;
use RuntimeException;

/**
 * The search engine's index of documents. It can be down: that throws. Which engine it is is
 * the adapter's business (contract/search.md: nothing outside the search service depends on it).
 */
interface Index
{
    /**
     * The index set up (created, its settings applied); harmless to repeat.
     *
     * @throws RuntimeException the engine is down
     */
    public function prepare(): void;

    /**
     * Puts the document in, in place of an earlier one with its key. Without a meaning it is
     * found by its words only.
     *
     * @throws RuntimeException the engine is down
     */
    public function put(SearchDocument $document, ?Meaning $meaning): void;

    /**
     * Gives a document that is in the index its meaning; one that is not in it is ignored.
     *
     * @throws RuntimeException the engine is down
     */
    public function giveMeaning(DocumentKey $key, Meaning $meaning): void;

    /**
     * Takes the documents with these keys out; keys not in it are ignored.
     *
     * @param list<DocumentKey> $keys
     * @throws RuntimeException the engine is down
     */
    public function remove(array $keys): void;

    /** @throws RuntimeException the engine is down */
    public function count(): int;

    /** Whether the engine answers. */
    public function isUp(): bool;
}
