<?php

namespace App\Services\Answering;

use App\Models\Chunk;
use App\Services\Retrieval\QueryTerms;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/**
 * The answer used when no API key is configured: the best passages, quoted.
 *
 * It keeps the app fully usable for a quick local try-out and in tests.
 */
class ExtractiveAnswerGenerator implements AnswerGenerator
{
    private const PASSAGES_SHOWN = 3;

    private const EXCERPT_LENGTH = 320;

    public function generate(string $question, Collection $passages): Answer
    {
        $top = $passages->take(self::PASSAGES_SHOWN)->values();
        $terms = QueryTerms::from($question);

        $sources = array_values($top->map(fn (Chunk $chunk, int $i): array => [
            'number' => $i + 1,
            'chunk_id' => $chunk->id,
            'document_id' => $chunk->document_id,
            'document_title' => $chunk->document->title,
            'position' => $chunk->position,
            'quote' => $this->bestExcerpt($chunk->content, $terms),
        ])->all());

        $segments = [[
            'text' => 'No API key is set, so here are the passages that best match your question. '
                .'Add ANTHROPIC_API_KEY to get a written answer.',
            'citations' => array_column($sources, 'number'),
        ]];

        return new Answer(segments: $segments, sources: $sources, mode: 'extractive');
    }

    /**
     * The sentence that mentions the most question words, with the sentence after it.
     *
     * @param  list<string>  $terms
     */
    private function bestExcerpt(string $content, array $terms): string
    {
        $sentences = preg_split('/(?<=[.!?])\s+|\n+/u', $content) ?: [$content];

        $best = 0;
        $bestHits = -1;
        foreach ($sentences as $i => $sentence) {
            $lower = mb_strtolower($sentence);
            $hits = count(array_filter($terms, fn (string $term): bool => str_contains($lower, $term)));
            if ($hits > $bestHits) {
                [$best, $bestHits] = [$i, $hits];
            }
        }

        $first = trim($sentences[$best]);
        $next = trim($sentences[$best + 1] ?? '');
        // A heading has no closing punctuation; a colon keeps it from running into the sentence.
        $separator = preg_match('/[.!?:;]$/u', $first) ? ' ' : ': ';
        $excerpt = $next === '' ? $first : $first.$separator.$next;

        return ($best > 0 ? '… ' : '').Str::limit($excerpt, self::EXCERPT_LENGTH);
    }
}
