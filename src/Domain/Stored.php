<?php

declare(strict_types=1);

namespace App\Domain;

use DateTimeImmutable;
use Tkotosz\NoThrow\NoThrow;

/** What the service remembers of a document: the time of the event last applied, and whether it is deleted. */
final readonly class Stored
{
    #[NoThrow]
    public function __construct(public DateTimeImmutable $eventTime, public bool $deleted)
    {
    }

    /** Whether an event of `$time` is newer than what was applied, so it counts. */
    #[NoThrow]
    public function isOlderThan(DateTimeImmutable $time): bool
    {
        return $this->eventTime < $time;
    }
}
