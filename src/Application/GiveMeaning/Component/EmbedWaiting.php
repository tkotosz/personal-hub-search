<?php

declare(strict_types=1);

namespace App\Application\GiveMeaning\Component;

use App\Application\GiveMeaning\Data\MeaningGiven;
use App\Application\GiveMeaning\Data\MeaningTurn;
use App\Application\GiveMeaning\Error\EmbedderNotAnswering;
use App\Domain\Index;
use App\Domain\Meaning\Embedder;
use App\Domain\Meaning\EmbedderDown;
use App\Domain\Meaning\Meanings;
use App\Domain\Meaning\TextRole;
use RuntimeException;

/**
 * At most `MOST` waiting documents, one at a time: its passages embedded, the vectors given to the
 * index, then kept (in this order, so a document whose vectors are kept has them in the index too).
 * Vectors of another version of the model are forgotten first: their documents wait again. The index
 * or the store can be down: that throws.
 */
final readonly class EmbedWaiting
{
    /** Few, so the worker's events and a stop never wait long. */
    public const int MOST = 10;

    public function __construct(private Meanings $meanings, private Embedder $embedder, private Index $index)
    {
    }

    /** @throws RuntimeException the index or the store is down */
    public function __invoke(MeaningTurn $turn): MeaningGiven|EmbedderNotAnswering
    {
        $given = 0;
        try {
            if ($turn->checkModel) {
                $this->meanings->forgetOtherModels($this->embedder->embed(TextRole::Question, ['model'])->model);
            }
            for (; $given < self::MOST; ++$given) {
                $waiting = $this->meanings->next();
                if ($waiting === null) {
                    return new MeaningGiven($given, false);
                }
                $meaning = $this->embedder->embed(TextRole::Passage, $waiting->passages);
                $this->meanings->forgetOtherModels($meaning->model);
                $this->index->giveMeaning($waiting->key, $meaning);
                $this->meanings->keep($waiting, $meaning);
            }
        } catch (EmbedderDown $down) {
            return new EmbedderNotAnswering($down->getMessage());
        }

        return new MeaningGiven($given, true);
    }
}
