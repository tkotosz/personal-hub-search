<?php

declare(strict_types=1);

namespace App\Application\ReindexWhenEmpty\Data;

use App\Domain\Reindex;

/** The check's outcome: the reindex it asked for, or null (the index has documents, or one was asked lately). */
final readonly class Checked
{
    public function __construct(public ?Reindex $reindex)
    {
    }
}
