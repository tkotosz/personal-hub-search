<?php

declare(strict_types=1);

namespace App\Application\Search\Component;

use App\Application\Search\Data\Question;
use App\Application\Search\ReadModel\Order;
use App\Application\Search\ReadModel\SearchQuery;
use App\Domain\Meaning\Embedder;
use App\Domain\Meaning\EmbedderDown;
use App\Domain\Meaning\TextRole;

/**
 * The query's meaning from the embedder; when it does not answer, the search goes on by words and
 * says so. Not asked for blank words, nor for hits by date: there a poor match would come first for
 * being new.
 */
final readonly class AskMeaning
{
    public function __construct(private Embedder $embedder)
    {
    }

    public function __invoke(SearchQuery $query): Question
    {
        $words = trim($query->words);
        if ($words === '' || $query->order === Order::Date) {
            return new Question($query, null, false);
        }
        try {
            return new Question($query, $this->embedder->embed(TextRole::Question, [$words]), false);
        } catch (EmbedderDown) {
            return new Question($query, null, true);
        }
    }
}
