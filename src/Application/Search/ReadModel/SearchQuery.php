<?php

declare(strict_types=1);

namespace App\Application\Search\ReadModel;

/** The command: words to find, optional filters, the order, and the page (from `offset`, `first` hits). */
final readonly class SearchQuery
{
    /**
     * @param list<string>|null $services
     * @param list<string>|null $types
     * @param int<1, 50> $first
     * @param int<0, max> $offset
     */
    public function __construct(
        public string $words,
        public ?array $services,
        public ?array $types,
        public Order $order,
        public int $first,
        public int $offset,
    ) {
    }
}
