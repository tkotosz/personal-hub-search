<?php

declare(strict_types=1);

namespace App\Infrastructure\InMemory;

use App\Application\Search\ReadModel\Finder;
use App\Application\Search\ReadModel\Hit;
use App\Application\Search\ReadModel\HitPage;
use App\Application\Search\ReadModel\Order;
use App\Application\Search\ReadModel\SearchQuery;
use App\Application\Search\ReadModel\TextPart;
use App\Domain\DocumentKey;
use App\Domain\Index;
use App\Domain\SearchDocument;

use function Safe\preg_match;
use function Safe\preg_split;

/**
 * The index in memory: for the application tests. It matches the way the real engine does at
 * its simplest (a word of the query found as the beginning of a word in the title, keywords or
 * text, any case), without typos or ranking beyond "matches in the title first".
 */
final class InMemoryIndex implements Index, Finder
{
    /** @var array<string, SearchDocument> by key */
    private array $documents = [];

    public bool $up = true;

    public function prepare(): void
    {
    }

    public function put(SearchDocument $document): void
    {
        $this->documents[$document->key->asString()] = $document;
    }

    public function remove(array $keys): void
    {
        foreach ($keys as $key) {
            unset($this->documents[$key->asString()]);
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

    public function find(SearchQuery $query): HitPage
    {
        $words = array_values(array_filter(
            preg_split('/\s+/u', mb_strtolower(trim($query->words))),
            static fn (string $word): bool => $word !== '',
        ));
        $found = [];
        foreach ($this->documents as $document) {
            if (
                ($query->services !== null && !in_array($document->key->service, $query->services, true))
                || ($query->types !== null && !in_array($document->key->type, $query->types, true))
            ) {
                continue;
            }
            $inTitle = self::matches($document->title, $words);
            if ($inTitle || self::matches($document->text . ' ' . implode(' ', $document->keywords), $words)) {
                $found[] = ['document' => $document, 'score' => $inTitle ? 1 : 0];
            }
        }
        usort($found, static fn (array $a, array $b): int => $query->order === Order::Date
            ? ($b['document']->date <=> $a['document']->date)
            : ($b['score'] <=> $a['score']));
        $page = array_slice($found, $query->offset, $query->first);

        return new HitPage(
            array_map(static fn (array $f): Hit => self::hit($f['document'], $words), $page),
            count($found) > $query->offset + $query->first,
            count($found),
        );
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
    private static function hit(SearchDocument $document, array $words): Hit
    {
        return new Hit(
            $document->key->service,
            $document->key->type,
            $document->key->id,
            $document->title,
            self::parts($document->title, $words),
            self::matches($document->text, $words) ? self::parts($document->text, $words) : [],
            $document->link,
            $document->date,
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
