<?php

declare(strict_types=1);

namespace App\Application\Search\Component;

use App\Application\Search\Data\Candidates;
use App\Application\Search\ReadModel\FoundBy;
use App\Application\Search\ReadModel\Hit;
use App\Application\Search\ReadModel\HitPage;

/**
 * The two lists made one, by rank: a document scores 1 / (60 + its rank) in each list that has it
 * (reciprocal rank fusion), so one found by both comes before one found by either alone. The lists'
 * own scores can't be compared. A thing called exactly what was asked for comes before all others,
 * also those found by both. Then one hit for one thing: a document about another found record
 * (a memory of an activity) is taken out, its link given to the record's hit, which takes the
 * better place of the two. Then the page asked for.
 */
final readonly class JoinHits
{
    private const int RANK_WEIGHT = 60;

    /** more than any place in the two lists gives */
    private const float CALLED_THAT = 1.0;

    public function __invoke(Candidates $candidates): HitPage
    {
        $hits = [];
        $scores = [];
        foreach ([$candidates->byWords->hits, $candidates->byMeaning] as $list) {
            foreach ($list as $rank => $hit) {
                $key = "$hit->service/$hit->type/$hit->documentId";
                $scores[$key] = ($scores[$key] ?? 0.0) + 1 / (self::RANK_WEIGHT + $rank + 1);
                // found by both: the words' hit, which has the matches marked
                $hits[$key] = isset($hits[$key]) ? self::foundByBoth($hits[$key]) : $hit;
            }
        }
        $asked = mb_strtolower(trim($candidates->query->words));
        $records = [];
        foreach ($hits as $key => $hit) {
            $records[$hit->record()->asString()] = $key;
            if (mb_strtolower(trim($hit->title)) === $asked) {
                $scores[$key] = ($scores[$key] ?? 0.0) + self::CALLED_THAT;
            }
        }
        foreach ($hits as $key => $hit) {
            $record = $hit->about === null ? null : $records[$hit->about->asString()] ?? null;
            if ($record === null || $record === $key || !isset($hits[$record])) {
                continue;
            }
            $hits[$record] = self::withMemory($hits[$record], $hit->link);
            $scores[$record] = max($scores[$record] ?? 0.0, $scores[$key] ?? 0.0);
            unset($hits[$key]);
        }
        // equal scores keep their order: the words' hits first
        uksort($hits, static fn (string $a, string $b): int => ($scores[$b] ?? 0.0) <=> ($scores[$a] ?? 0.0));
        $query = $candidates->query;
        $beyond = max(0, $candidates->byWords->total - count($candidates->byWords->hits));

        return new HitPage(
            array_slice(array_values($hits), $query->offset, $query->first),
            count($hits) > $query->offset + $query->first,
            count($hits) + $beyond,
            $candidates->meaningSkipped,
        );
    }

    private static function foundByBoth(Hit $hit): Hit
    {
        return self::changed($hit, [FoundBy::Words, FoundBy::Meaning], $hit->memoryLink);
    }

    private static function withMemory(Hit $hit, string $link): Hit
    {
        return self::changed($hit, $hit->foundBy, $hit->memoryLink ?? $link);
    }

    /** @param non-empty-list<FoundBy> $foundBy */
    private static function changed(Hit $hit, array $foundBy, ?string $memoryLink): Hit
    {
        return new Hit(
            $hit->service,
            $hit->type,
            $hit->documentId,
            $hit->title,
            $hit->titleParts,
            $hit->snippet,
            $hit->link,
            $hit->date,
            $foundBy,
            $hit->about,
            $memoryLink,
        );
    }
}
