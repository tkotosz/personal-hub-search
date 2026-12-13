<?php

declare(strict_types=1);

namespace App\Application\RequestReindex\Component;

use App\Application\RequestReindex\Data\ReindexRequest;
use App\Application\RequestReindex\Data\ServiceNames;
use App\Domain\InvalidServiceName;
use Tkotosz\NoThrow\NoThrow;

/** The names checked: each one a service's possible name; repeats dropped. */
final readonly class CheckServices
{
    #[NoThrow]
    public function __invoke(ReindexRequest $request): ServiceNames|InvalidServiceName
    {
        if ($request->services === null) {
            return new ServiceNames(null);
        }
        foreach ($request->services as $index => $name) {
            // @phpstan-ignore theCodingMachineSafe.function (a fixed, valid pattern: false never comes)
            if (preg_match('/^[a-z][a-z0-9-]{0,49}$/', $name) !== 1) {
                return new InvalidServiceName($index, $name);
            }
        }

        return new ServiceNames(array_values(array_unique($request->services)));
    }
}
