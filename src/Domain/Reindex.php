<?php

declare(strict_types=1);

namespace App\Domain;

use DateTimeImmutable;
use Tkotosz\NoThrow\NoThrow;

/** A reindex asked for: which services (null: every one), when, and which have answered. */
final readonly class Reindex
{
    /**
     * @param list<string>|null $services
     * @param list<string> $completed
     */
    #[NoThrow]
    public function __construct(
        public string $id,
        public DateTimeImmutable $requestedAt,
        public ?array $services,
        public array $completed = [],
    ) {
    }
}
