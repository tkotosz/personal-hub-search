<?php

declare(strict_types=1);

namespace App\Application\ApplyUpdate\Component;

use App\Application\ApplyUpdate\Data\DocumentUpdated;
use App\Application\ApplyUpdate\Data\NewVersion;
use App\Domain\InvalidDocument;
use App\Domain\SearchDocument;
use Tkotosz\NoThrow\NoThrow;

/** The event's document checked: a new version of it, or why it is not a document. */
final readonly class ReadDocument
{
    #[NoThrow]
    public function __invoke(DocumentUpdated $event): NewVersion|InvalidDocument
    {
        $document = SearchDocument::from($event->service, $event->data);

        return $document instanceof InvalidDocument
            ? $document
            : new NewVersion($document, $event->eventTime, $event->receivedAt);
    }
}
