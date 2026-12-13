<?php

declare(strict_types=1);

namespace App\Application\RequestReindex\Data;

use Tkotosz\NoThrow\NoThrow;

/** Service names checked (null: every service), each listed once. */
final readonly class ServiceNames
{
    /** @param list<string>|null $names */
    #[NoThrow]
    public function __construct(public ?array $names)
    {
    }
}
