<?php

declare(strict_types=1);

namespace App\Domain;

use Tkotosz\NoThrow\NoThrow;

/** A record of a service, named by the service and the record's id there: what a document may be about. */
final readonly class RecordRef
{
    #[NoThrow]
    public function __construct(public string $service, public string $id)
    {
    }

    /** What a document's `about` names (`{service, id}`), or why it names nothing. */
    #[NoThrow]
    public static function from(mixed $about): self|InvalidDocument
    {
        $service = is_array($about) ? $about['service'] ?? null : null;
        $id = is_array($about) ? $about['id'] ?? null : null;
        // @phpstan-ignore theCodingMachineSafe.function (a fixed, valid pattern: false never comes)
        if (!is_string($service) || preg_match('/^[a-z][a-z0-9-]{0,49}$/', $service) !== 1) {
            return new InvalidDocument('about names no service');
        }
        if (!is_string($id) || $id === '' || mb_strlen($id) > 100) {
            return new InvalidDocument('about has no id of 1 to 100 characters');
        }

        return new self($service, $id);
    }

    #[NoThrow]
    public function equals(self $other): bool
    {
        return $this->service === $other->service && $this->id === $other->id;
    }

    /** One string for the two, the same for equal records (`service/id`). */
    #[NoThrow]
    public function asString(): string
    {
        return "$this->service/$this->id";
    }
}
