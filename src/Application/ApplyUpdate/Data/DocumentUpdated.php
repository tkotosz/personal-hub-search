<?php

declare(strict_types=1);

namespace App\Application\ApplyUpdate\Data;

use DateTimeImmutable;

/** The command: a `<service>.searchDocument.updated` event's sender, `data` and `time`, received at `$receivedAt`. */
final readonly class DocumentUpdated
{
    /** @param array<array-key, mixed> $data */
    public function __construct(
        public string $service,
        public array $data,
        public DateTimeImmutable $eventTime,
        public DateTimeImmutable $receivedAt,
    ) {
    }
}
