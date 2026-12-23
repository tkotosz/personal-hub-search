<?php

declare(strict_types=1);

namespace App\Application\Search\Component;

use App\Application\Search\Data\Candidates;
use App\Application\Search\Data\Question;
use App\Application\Search\ReadModel\Finder;
use App\Application\Search\ReadModel\WordMatches;
use RuntimeException;

/** What the words find and what the meaning finds; blank words find nothing (not everything). */
final readonly class FindCandidates
{
    /** The most hits by words looked at: as many as the engine gives. */
    public const int BY_WORDS = 1000;

    /** Few: there are always nearest documents, near or not. */
    public const int BY_MEANING = 20;

    public function __construct(private Finder $finder)
    {
    }

    /** @throws RuntimeException the engine is down */
    public function __invoke(Question $question): Candidates
    {
        $query = $question->query;
        if (trim($query->words) === '') {
            return new Candidates($query, new WordMatches([], 0), [], false);
        }

        return new Candidates(
            $query,
            $this->finder->byWords($query, self::BY_WORDS),
            $question->meaning === null
                ? []
                : $this->finder->byMeaning($query, $question->meaning, self::BY_MEANING),
            $question->skipped,
        );
    }
}
