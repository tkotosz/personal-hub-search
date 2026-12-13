<?php

declare(strict_types=1);

namespace App\Application\RequestReindex\Data;

/** The command: the owner asks these services (null: every one) to send their documents again. */
final readonly class ReindexRequest
{
    /** @param list<string>|null $services */
    public function __construct(public ?array $services)
    {
    }
}
