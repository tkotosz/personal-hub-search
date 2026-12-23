<?php

declare(strict_types=1);

namespace App\Application\Search\ReadModel;

use App\Domain\Meaning\Meaning;
use RuntimeException;

/** The index as a search reads it. It can be down: that throws. */
interface Finder
{
    /**
     * The first `$most` hits for words that are not blank, in the query's order: the documents
     * with every word, or, when none has them all, those with some. Typos and word beginnings match.
     *
     * @param positive-int $most
     * @throws RuntimeException the engine is down
     */
    public function byWords(SearchQuery $query, int $most): WordMatches;

    /**
     * The `$most` documents nearest in meaning, nearest first, whether they are near or not: the
     * model's distances do not tell a good match from a bad one. Only documents whose meaning was
     * made by the same version of the model.
     *
     * @param Meaning $question the query's own meaning, one vector
     * @param positive-int $most
     * @return list<Hit>
     * @throws RuntimeException the engine is down
     */
    public function byMeaning(SearchQuery $query, Meaning $question, int $most): array;
}
