<?php

declare(strict_types=1);

namespace App\Domain;

use Tkotosz\NoThrow\NoThrow;

/**
 * What names a search document: the service that sent it (the event's source), the kind of thing
 * in that service's own word (`activity`), and the thing's id there.
 */
final readonly class DocumentKey
{
    #[NoThrow]
    private function __construct(public string $service, public string $type, public string $id)
    {
    }

    /** The key, or why it is not one. */
    #[NoThrow]
    public static function from(string $service, mixed $type, mixed $id): self|InvalidDocument
    {
        // @phpstan-ignore theCodingMachineSafe.function (a fixed, valid pattern: false never comes)
        if (preg_match('/^[a-z][a-z0-9-]{0,49}$/', $service) !== 1) {
            return new InvalidDocument("the source \"$service\" is no service name");
        }
        // @phpstan-ignore theCodingMachineSafe.function (a fixed, valid pattern: false never comes)
        if (!is_string($type) || preg_match('/^[a-z][a-zA-Z]{0,49}$/', $type) !== 1) {
            return new InvalidDocument('type is not [a-z][a-zA-Z]*, at most 50 characters');
        }
        if (!is_string($id) || $id === '' || mb_strlen($id) > 100) {
            return new InvalidDocument('id is not a string of 1 to 100 characters');
        }

        return new self($service, $type, $id);
    }

    #[NoThrow]
    public function equals(self $other): bool
    {
        return $this->service === $other->service && $this->type === $other->type && $this->id === $other->id;
    }

    /** One string for the three, the same for equal keys (`service/type/id`). */
    #[NoThrow]
    public function asString(): string
    {
        return "$this->service/$this->type/$this->id";
    }
}
