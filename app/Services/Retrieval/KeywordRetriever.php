<?php

namespace App\Services\Retrieval;

use App\Models\Chunk;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * Portable retrieval that works on any database, including SQLite.
 *
 * Candidates are found with LIKE and ranked in PHP with a BM25 score, the
 * same family of ranking that search engines use. Fine for thousands of
 * passages; use the full-text retriever on MySQL for more.
 */
class KeywordRetriever implements Retriever
{
    private const CANDIDATE_LIMIT = 500;

    private const K1 = 1.2;

    private const B = 0.75;

    public function search(string $question, int $limit, array $documentIds = []): Collection
    {
        $terms = QueryTerms::from($question);
        if ($terms === []) {
            return new Collection;
        }

        $scope = fn (): Builder => Chunk::query()
            ->when($documentIds !== [], fn (Builder $q) => $q->whereIn('document_id', $documentIds));

        $candidates = $scope()
            ->where(function (Builder $q) use ($terms): void {
                foreach ($terms as $term) {
                    $q->orWhereRaw('LOWER(content) LIKE ?', ['%'.$this->escapeLike($term).'%']);
                }
            })
            ->with('document:id,title')
            ->limit(self::CANDIDATE_LIMIT)
            ->get();

        if ($candidates->isEmpty()) {
            return new Collection;
        }

        $total = max($scope()->count(), $candidates->count());
        $averageLength = max(1.0, (float) $candidates->avg(fn (Chunk $c): int => mb_strlen($c->content)));
        $termCounts = $candidates->mapWithKeys(fn (Chunk $c): array => [$c->id => $this->countTerms($c->content, $terms)]);

        $documentFrequency = [];
        foreach ($terms as $term) {
            $documentFrequency[$term] = $termCounts->filter(fn (array $counts): bool => $counts[$term] > 0)->count();
        }

        return $candidates
            ->each(function (Chunk $chunk) use ($terms, $termCounts, $documentFrequency, $total, $averageLength): void {
                $lengthRatio = mb_strlen($chunk->content) / $averageLength;
                $score = 0.0;
                foreach ($terms as $term) {
                    $frequency = $termCounts[$chunk->id][$term];
                    if ($frequency === 0) {
                        continue;
                    }
                    $df = $documentFrequency[$term];
                    $idf = log(1 + ($total - $df + 0.5) / ($df + 0.5));
                    $score += $idf * ($frequency * (self::K1 + 1))
                        / ($frequency + self::K1 * (1 - self::B + self::B * $lengthRatio));
                }
                $chunk->score = round($score, 4);
            })
            ->sortByDesc('score')
            ->take($limit)
            ->values();
    }

    /**
     * @param  list<string>  $terms
     * @return array<string, int>
     */
    private function countTerms(string $content, array $terms): array
    {
        preg_match_all('/[\p{L}\p{N}]+/u', mb_strtolower($content), $matches);
        $words = array_count_values($matches[0]);

        $counts = [];
        foreach ($terms as $term) {
            $counts[$term] = $words[$term] ?? 0;
        }

        return $counts;
    }

    private function escapeLike(string $value): string
    {
        return str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $value);
    }
}
