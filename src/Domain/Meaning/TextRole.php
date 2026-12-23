<?php

declare(strict_types=1);

namespace App\Domain\Meaning;

/** What a text is to the model, which embeds the two differently: what is searched for, or what is kept to be found. */
enum TextRole: string
{
    case Question = 'question';
    case Passage = 'passage';
}
