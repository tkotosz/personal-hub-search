<?php

declare(strict_types=1);

namespace App\Application\ApplyDeletion\Data;

use App\Domain\DocumentKey;
use DateTimeImmutable;
use Tkotosz\NoThrow\NoThrow;

/** A deletion of a document named by a valid key, with the event's time and when it was received. */
final readonly class Deletion
{
    #[NoThrow]
    public function __construct(
        public DocumentKey $key,
        public DateTimeImmutable $eventTime,
        public DateTimeImmutable $receivedAt,
    ) {
    }
}
