<?php

declare(strict_types=1);

namespace App\Application\ApplyDeletion\Component;

use App\Application\ApplyDeletion\Data\Deletion;
use App\Application\ApplyDeletion\Data\DocumentDeleted;
use App\Domain\DocumentKey;
use App\Domain\InvalidDocument;
use Tkotosz\NoThrow\NoThrow;

/** The deleted document's key checked. */
final readonly class ReadKey
{
    #[NoThrow]
    public function __invoke(DocumentDeleted $event): Deletion|InvalidDocument
    {
        $key = DocumentKey::from($event->service, $event->data['type'] ?? null, $event->data['id'] ?? null);

        return $key instanceof InvalidDocument ? $key : new Deletion($key, $event->eventTime, $event->receivedAt);
    }
}
