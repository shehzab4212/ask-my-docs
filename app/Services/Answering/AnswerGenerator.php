<?php

namespace App\Services\Answering;

use App\Models\Chunk;
use Illuminate\Support\Collection;

interface AnswerGenerator
{
    /**
     * @param  Collection<int, Chunk>  $passages  Retrieved passages, best first.
     *
     * @throws AnswerUnavailable
     */
    public function generate(string $question, Collection $passages): Answer;
}
