<?php

declare(strict_types=1);

namespace App\Application\AcknowledgeNote\Data;

use DateTimeImmutable;

/** The command, from the `search.note.created` event: which note, and when the event came. */
final readonly class NoteCreated
{
    public function __construct(public string $noteId, public DateTimeImmutable $receivedAt)
    {
    }
}
