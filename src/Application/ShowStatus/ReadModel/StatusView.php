<?php

declare(strict_types=1);

namespace App\Application\ShowStatus\ReadModel;

use RuntimeException;

/** The registry as the status reads it. It can be down: that throws. */
interface StatusView
{
    /** @throws RuntimeException the store is down */
    public function status(): Status;
}
