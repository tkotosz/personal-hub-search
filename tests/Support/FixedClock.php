<?php

declare(strict_types=1);

namespace App\Tests\Support;

use Psr\Clock\ClockInterface;
use Safe\DateTimeImmutable;

/** A clock the tests set: it says what `$now` holds. */
final class FixedClock implements ClockInterface
{
    public function __construct(public DateTimeImmutable $now = new DateTimeImmutable('2026-12-14T08:00:00Z'))
    {
    }

    public function now(): DateTimeImmutable
    {
        return $this->now;
    }
}
