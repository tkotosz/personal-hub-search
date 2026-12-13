<?php

declare(strict_types=1);

namespace App\Application\ShowStatus\Component;

use App\Application\ShowStatus\ReadModel\Status;
use App\Application\ShowStatus\ReadModel\StatusQuery;
use App\Application\ShowStatus\ReadModel\StatusView;

/** The status, read. The store can be down: that throws. */
final readonly class ReadStatus
{
    public function __construct(private StatusView $view)
    {
    }

    public function __invoke(StatusQuery $query): Status
    {
        return $this->view->status();
    }
}
