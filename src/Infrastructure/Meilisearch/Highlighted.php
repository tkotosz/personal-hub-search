<?php

declare(strict_types=1);

namespace App\Infrastructure\Meilisearch;

use App\Application\Search\ReadModel\TextPart;

/** Text the engine marked (a match between two marker characters) made into parts: no markup leaves the service. */
final readonly class Highlighted
{
    /** @return list<TextPart> the parts in order, empty ones left out; a marker without its pair is dropped */
    public static function parts(string $text, string $start, string $end): array
    {
        $parts = [];
        $match = false;
        $current = '';
        $length = strlen($text);
        for ($i = 0; $i < $length; ++$i) {
            $character = $text[$i];
            if ($character === $start || $character === $end) {
                if ($current !== '') {
                    $parts[] = new TextPart($current, $match);
                }
                $current = '';
                $match = $character === $start;
                continue;
            }
            $current .= $character;
        }
        if ($current !== '') {
            $parts[] = new TextPart($current, $match);
        }

        return self::joined($parts);
    }

    /**
     * Neighbors with the same `match` joined into one part.
     *
     * @param list<TextPart> $parts
     * @return list<TextPart>
     */
    private static function joined(array $parts): array
    {
        $joined = [];
        foreach ($parts as $part) {
            $last = array_key_last($joined);
            if ($last !== null && $joined[$last]->match === $part->match) {
                $joined[$last] = new TextPart($joined[$last]->text . $part->text, $part->match);
            } else {
                $joined[] = $part;
            }
        }

        return $joined;
    }
}
