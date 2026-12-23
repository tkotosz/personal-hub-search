<?php

declare(strict_types=1);

namespace App\Infrastructure\InMemory;

use App\Domain\DocumentKey;
use App\Domain\Meaning\Meaning;
use App\Domain\Meaning\Meanings;
use App\Domain\Meaning\Waiting;

/** The passages and their vectors in memory: for the application tests. */
final class InMemoryMeanings implements Meanings
{
    /** @var array<string, array{waiting: Waiting, meaning: Meaning|null}> by the document's key */
    private array $documents = [];

    public function replace(DocumentKey $key, array $passages): ?Meaning
    {
        if ($passages === []) {
            unset($this->documents[$key->asString()]);

            return null;
        }
        $kept = $this->documents[$key->asString()] ?? null;
        $meaning = $kept !== null && $kept['waiting']->passages === $passages ? $kept['meaning'] : null;
        $this->documents[$key->asString()] = ['waiting' => new Waiting($key, $passages), 'meaning' => $meaning];

        return $meaning;
    }

    public function next(): ?Waiting
    {
        $waiting = array_filter($this->documents, static fn (array $d): bool => $d['meaning'] === null);
        ksort($waiting);

        return $waiting === [] ? null : $waiting[array_key_first($waiting)]['waiting'];
    }

    public function keep(Waiting $waiting, Meaning $meaning): void
    {
        $kept = $this->documents[$waiting->key->asString()] ?? null;
        if ($kept !== null && $kept['waiting']->passages === $waiting->passages) {
            $this->documents[$waiting->key->asString()]['meaning'] = $meaning;
        }
    }

    public function forgetOtherModels(string $model): int
    {
        $forgotten = 0;
        foreach ($this->documents as $key => $document) {
            if ($document['meaning'] !== null && $document['meaning']->model !== $model) {
                $this->documents[$key]['meaning'] = null;
                ++$forgotten;
            }
        }

        return $forgotten;
    }
}
