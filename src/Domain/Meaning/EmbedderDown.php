<?php

declare(strict_types=1);

namespace App\Domain\Meaning;

use RuntimeException;

/** The embedder did not answer, not in time, or not with a vector for each text. */
final class EmbedderDown extends RuntimeException
{
}
