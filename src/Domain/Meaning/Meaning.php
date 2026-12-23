<?php

declare(strict_types=1);

namespace App\Domain\Meaning;

use Tkotosz\NoThrow\NoThrow;

/**
 * What texts mean, as the embedder's model gives it: a vector for each, and the version of the
 * model that made them. Only vectors of the same version can be compared.
 */
final readonly class Meaning
{
    /** @param non-empty-list<non-empty-list<float>> $vectors */
    #[NoThrow]
    public function __construct(public string $model, public array $vectors)
    {
    }
}
