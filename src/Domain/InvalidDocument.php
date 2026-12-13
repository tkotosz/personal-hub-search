<?php

declare(strict_types=1);

namespace App\Domain;

use Tkotosz\NoThrow\NoThrow;
use Turnout\Pipeline\DomainError;

/** An event's document (or document key) that breaks the contract's rules (contract/search.md), and why. */
final readonly class InvalidDocument implements DomainError
{
    #[NoThrow]
    public function __construct(public string $reason)
    {
    }
}
