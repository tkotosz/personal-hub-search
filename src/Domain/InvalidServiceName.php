<?php

declare(strict_types=1);

namespace App\Domain;

use Tkotosz\NoThrow\NoThrow;
use Turnout\Pipeline\DomainError;

/** A service name asked for that no service can have (a-z, 0-9 and -, starting with a letter). */
final readonly class InvalidServiceName implements DomainError
{
    #[NoThrow]
    public function __construct(public int $index, public string $name)
    {
    }
}
