<?php

namespace App\Services\Answering;

use App\Models\Question;
use App\Services\Retrieval\Retriever;

/**
 * Answers a question: find the relevant passages, write the answer, keep a record.
 */
class QuestionAnswerer
{
    public function __construct(
        private readonly Retriever $retriever,
        private readonly AnswerGenerator $generator,
        private readonly int $topK,
    ) {}

    /**
     * @param  list<int>  $documentIds
     *
     * @throws AnswerUnavailable
     */
    public function ask(string $question, array $documentIds = []): Question
    {
        $started = hrtime(true);

        $passages = $this->retriever->search($question, $this->topK, $documentIds);

        // Nothing matched, so there is nothing to ground an answer in: skip the paid call.
        $answer = $passages->isEmpty()
            ? new Answer(
                segments: [['text' => "I couldn't find anything about that in your documents.", 'citations' => []]],
                sources: [],
                mode: 'no_match',
            )
            : $this->generator->generate($question, $passages);

        return Question::create([
            'question' => $question,
            'answer' => $answer->segments,
            'sources' => $answer->sources,
            'mode' => $answer->mode,
            'model' => $answer->model,
            'input_tokens' => $answer->inputTokens,
            'output_tokens' => $answer->outputTokens,
            'duration_ms' => intdiv(hrtime(true) - $started, 1_000_000),
        ]);
    }
}
