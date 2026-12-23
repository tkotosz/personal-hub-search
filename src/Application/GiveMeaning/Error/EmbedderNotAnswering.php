<?php

declare(strict_types=1);

namespace App\Application\GiveMeaning\Error;

use Tkotosz\NoThrow\NoThrow;
use Turnout\Pipeline\DomainError;

/** The embedder did not answer: the documents wait on, found by their words meanwhile. */
final readonly class EmbedderNotAnswering implements DomainError
{
    #[NoThrow]
    public function __construct(public string $reason)
    {
    }
}
