<?php

declare(strict_types=1);

namespace App\Application\ApplyUpdate\Data;

use App\Domain\SearchDocument;
use DateTimeImmutable;
use Tkotosz\NoThrow\NoThrow;

/** A valid document from an event, with the event's time and when it was received. */
final readonly class NewVersion
{
    #[NoThrow]
    public function __construct(
        public SearchDocument $document,
        public DateTimeImmutable $eventTime,
        public DateTimeImmutable $receivedAt,
    ) {
    }
}
