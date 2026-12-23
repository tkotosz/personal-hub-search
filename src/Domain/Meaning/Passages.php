<?php

declare(strict_types=1);

namespace App\Domain\Meaning;

use App\Domain\SearchDocument;
use Tkotosz\NoThrow\NoThrow;

/**
 * The texts a document is compared by meaning with: its title on its own, and its text in parts,
 * each under the title. On its own, because a short title is lost among order numbers and shop
 * names; in parts, because the model reads only the beginning of a long text. Lines that are only a
 * number or a code (an order number, a file name) mean nothing and are left out. A document that is
 * not `described` has none: names of films or rides say nothing about what they are.
 */
final class Passages
{
    /** About how long a part may be, in characters: well within what the model reads (512 tokens). */
    public const int PART = 1200;

    /** The most passages of a document, the title included (a text of 20 000 characters has 18). */
    public const int MOST = 20;

    /** @return list<string> */
    #[NoThrow]
    public static function of(SearchDocument $document): array
    {
        if (!$document->described) {
            return [];
        }
        $passages = [$document->title];
        foreach (self::parts(self::meant($document)) as $part) {
            $passages[] = "$document->title\n$part";
        }

        return array_slice($passages, 0, self::MOST);
    }

    /** @return list<string> the lines of the text that say something */
    #[NoThrow]
    private static function meant(SearchDocument $document): array
    {
        $lines = [];
        foreach (explode("\n", $document->text) as $line) {
            $line = trim($line);
            // @phpstan-ignore theCodingMachineSafe.function (a fixed, valid pattern on valid UTF-8: false never comes)
            $isCode = preg_match('/^\S*\d{4,}\S*$/u', $line) === 1;
            if ($line !== '' && $line !== $document->title && !$isCode) {
                $lines[] = $line;
            }
        }

        return $lines;
    }

    /**
     * @param list<string> $lines
     * @return list<string> the lines together, in parts of at most `PART` characters, split between
     *     lines, a longer line anywhere
     */
    #[NoThrow]
    private static function parts(array $lines): array
    {
        $parts = [];
        $part = '';
        foreach ($lines as $line) {
            foreach (mb_str_split($line, self::PART) as $piece) {
                if ($part !== '' && mb_strlen($part) + 1 + mb_strlen($piece) > self::PART) {
                    $parts[] = $part;
                    $part = '';
                }
                $part = $part === '' ? $piece : "$part\n$piece";
            }
        }

        return $part === '' ? $parts : [...$parts, $part];
    }
}
