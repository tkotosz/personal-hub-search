<?php

declare(strict_types=1);

namespace App\Application\Search\ReadModel;

use App\Domain\RecordRef;
use DateTimeImmutable;

/** A document found: what names it, its title (whole, and in parts), a snippet around the matches, its link. */
final readonly class Hit
{
    /**
     * @param list<TextPart> $titleParts
     * @param list<TextPart> $snippet empty when only the title matched; the text's beginning when only the
     *     meaning did
     * @param non-empty-list<FoundBy> $foundBy
     * @param RecordRef|null $about the record of another service the document stands for
     * @param string|null $memoryLink where the memory about it opens, when that was found too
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
        public array $foundBy,
        public ?RecordRef $about,
        public ?string $memoryLink,
    ) {
    }

    /** What the hit is a record of: itself. */
    public function record(): RecordRef
    {
        return new RecordRef($this->service, $this->documentId);
    }
}
