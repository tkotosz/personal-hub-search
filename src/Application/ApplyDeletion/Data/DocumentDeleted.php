<?php

declare(strict_types=1);

namespace App\Application\ApplyDeletion\Data;

use DateTimeImmutable;

/** The command: a `<service>.searchDocument.deleted` event's sender, `data` (`{type, id}`) and `time`. */
final readonly class DocumentDeleted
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
