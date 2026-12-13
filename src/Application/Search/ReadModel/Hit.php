<?php

declare(strict_types=1);

namespace App\Application\Search\ReadModel;

use DateTimeImmutable;

/** A document found: what names it, its title (whole, and in parts), a snippet around the matches, its link. */
final readonly class Hit
{
    /**
     * @param list<TextPart> $titleParts
     * @param list<TextPart> $snippet empty when only the title matched
     */
    public function __construct(
        public string $service,
        public string $type,
        public string $documentId,
        public string $title,
        public array $titleParts,
        public array $snippet,
        public string $link,
        public ?DateTimeImmutable $date,
    ) {
    }
}
