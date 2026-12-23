<?php

declare(strict_types=1);

namespace App\Infrastructure\InMemory;

use App\Application\Search\ReadModel\Finder;
use App\Application\Search\ReadModel\FoundBy;
use App\Application\Search\ReadModel\Hit;
use App\Application\Search\ReadModel\Order;
use App\Application\Search\ReadModel\SearchQuery;
use App\Application\Search\ReadModel\TextPart;
use App\Application\Search\ReadModel\WordMatches;
use App\Domain\DocumentKey;
use App\Domain\Index;
use App\Domain\Meaning\Meaning;
use App\Domain\SearchDocument;

use function Safe\preg_match;
use function Safe\preg_split;

/**
 * The index in memory: for the application tests. It matches the way the real engine does at
 * its simplest (a word of the query found as the beginning of a word in the title, keywords or
 * text, any case), without typos or ranking beyond "matches in the title first"; by meaning, the
 * nearest vector of each document by cosine.
 */
final class InMemoryIndex implements Index, Finder
{
    /** @var array<string, SearchDocument> by key */
    private array $documents = [];

    /** @var array<string, Meaning> by key */
    private array $meanings = [];

    public bool $up = true;

    public function prepare(): void
    {
    }

    public function put(SearchDocument $document, ?Meaning $meaning): void
    {
        $this->documents[$document->key->asString()] = $document;
        unset($this->meanings[$document->key->asString()]);
        if ($meaning !== null) {
            $this->giveMeaning($document->key, $meaning);
        }
    }

    public function giveMeaning(DocumentKey $key, Meaning $meaning): void
    {
        if (isset($this->documents[$key->asString()])) {
            $this->meanings[$key->asString()] = $meaning;
        }
    }

    public function remove(array $keys): void
    {
        foreach ($keys as $key) {
            unset($this->documents[$key->asString()], $this->meanings[$key->asString()]);
        }
    }

    public function count(): int
    {
        return count($this->documents);
    }

    public function isUp(): bool
    {
        return $this->up;
    }

    /** @return list<DocumentKey> what is in, for the tests' checks */
    public function keys(): array
    {
        return array_values(array_map(static fn (SearchDocument $d): DocumentKey => $d->key, $this->documents));
    }

    public function byWords(SearchQuery $query, int $most): WordMatches
    {
        $words = self::words($query);
        $all = $this->having($query, $words, count($words));
        $found = $all === [] ? $this->having($query, $words, 1) : $all;
        usort($found, static fn (array $a, array $b): int => $query->order === Order::Date
            ? ($b['document']->date <=> $a['document']->date)
            : ($b['inTitle'] <=> $a['inTitle']));

        return new WordMatches(
            array_map(
                static fn (array $f): Hit => self::hit($f['document'], $words, FoundBy::Words),
                array_slice($found, 0, $most),
            ),
            count($found),
        );
    }

    public function byMeaning(SearchQuery $query, Meaning $question, int $most): array
    {
        $near = [];
        foreach ($this->meanings as $key => $meaning) {
            $document = $this->documents[$key] ?? null;
            if ($document === null || $meaning->model !== $question->model || !self::asked($document, $query)) {
                continue;
            }
            $likeness = array_map(
                static fn (array $vector): float => self::likeness($vector, $question->vectors[0]),
                $meaning->vectors,
            );
            $near[] = ['document' => $document, 'likeness' => max($likeness)];
        }
        usort($near, static fn (array $a, array $b): int => $b['likeness'] <=> $a['likeness']);
        $words = self::words($query);

        return array_map(
            static fn (array $n): Hit => self::hit($n['document'], $words, FoundBy::Meaning),
            array_slice($near, 0, $most),
        );
    }

    /**
     * @param list<string> $words
     * @return list<array{document: SearchDocument, inTitle: bool}> those with at least `$least` of the words
     */
    private function having(SearchQuery $query, array $words, int $least): array
    {
        $found = [];
        foreach ($this->documents as $document) {
            $everything = "$document->title $document->text " . implode(' ', $document->keywords);
            $has = count(array_filter($words, static fn (string $w): bool => self::matches($everything, [$w])));
            if (self::asked($document, $query) && $has >= max(1, $least)) {
                $found[] = ['document' => $document, 'inTitle' => self::matches($document->title, $words)];
            }
        }

        return $found;
    }

    private static function asked(SearchDocument $document, SearchQuery $query): bool
    {
        return ($query->services === null || in_array($document->key->service, $query->services, true))
            && ($query->types === null || in_array($document->key->type, $query->types, true));
    }

    /** @return list<string> */
    private static function words(SearchQuery $query): array
    {
        return array_values(array_filter(
            preg_split('/\s+/u', mb_strtolower(trim($query->words))),
            static fn (string $word): bool => $word !== '',
        ));
    }

    /**
     * The cosine of the angle between the two.
     *
     * @param non-empty-list<float> $a
     * @param non-empty-list<float> $b
     */
    private static function likeness(array $a, array $b): float
    {
        $dot = 0.0;
        $lengths = [0.0, 0.0];
        foreach ($a as $i => $value) {
            $other = $b[$i] ?? 0.0;
            $dot += $value * $other;
            $lengths = [$lengths[0] + $value ** 2, $lengths[1] + $other ** 2];
        }

        return $lengths[0] * $lengths[1] === 0.0 ? 0.0 : $dot / sqrt($lengths[0] * $lengths[1]);
    }

    /** @param list<string> $words */
    private static function matches(string $text, array $words): bool
    {
        foreach ($words as $word) {
            if (preg_match('/(^|\W)' . preg_quote($word, '/') . '/iu', $text) === 1) {
                return true;
            }
        }

        return false;
    }

    /** @param list<string> $words */
    private static function hit(SearchDocument $document, array $words, FoundBy $foundBy): Hit
    {
        return new Hit(
            $document->key->service,
            $document->key->type,
            $document->key->id,
            $document->title,
            self::parts($document->title, $words),
            $foundBy === FoundBy::Meaning || self::matches($document->text, $words)
                ? self::parts($document->text, $words)
                : [],
            $document->link,
            $document->date,
            [$foundBy],
            $document->about,
            null,
        );
    }

    /**
     * The text in parts, each word that starts with a query word marked.
     *
     * @param list<string> $words
     * @return list<TextPart>
     */
    private static function parts(string $text, array $words): array
    {
        $parts = [];
        foreach (preg_split('/(\w+)/u', $text, -1, PREG_SPLIT_DELIM_CAPTURE | PREG_SPLIT_NO_EMPTY) as $piece) {
            $match = false;
            foreach ($words as $word) {
                $match = $match || str_starts_with(mb_strtolower($piece), $word);
            }
            $last = array_key_last($parts);
            if ($last !== null && $parts[$last]->match === $match) {
                $parts[$last] = new TextPart($parts[$last]->text . $piece, $match);
            } else {
                $parts[] = new TextPart($piece, $match);
            }
        }

        return $parts;
    }
}
