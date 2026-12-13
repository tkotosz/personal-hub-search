<?php

declare(strict_types=1);

namespace App\Application\ApplyUpdate\Data;

use App\Domain\DocumentKey;

/** What an event did to a document: applied, or ignored because a newer event was applied already. */
final readonly class Applied
{
    public function __construct(public DocumentKey $key, public bool $applied)
    {
    }
}
