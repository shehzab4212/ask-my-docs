<?php

namespace App\Services\Retrieval;

use App\Models\Chunk;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * Retrieval on MySQL or MariaDB using the FULLTEXT index on `chunks.content`.
 *
 * The database does the ranking, so this scales to large libraries without
 * loading candidates into PHP.
 */
class FullTextRetriever implements Retriever
{
    public function search(string $question, int $limit, array $documentIds = []): Collection
    {
        $terms = QueryTerms::from($question);
        if ($terms === []) {
            return new Collection;
        }

        $query = implode(' ', $terms);

        return Chunk::query()
            ->select('chunks.*')
            ->selectRaw('MATCH(content) AGAINST (? IN NATURAL LANGUAGE MODE) AS score', [$query])
            ->whereRaw('MATCH(content) AGAINST (? IN NATURAL LANGUAGE MODE)', [$query])
            ->when($documentIds !== [], fn (Builder $q) => $q->whereIn('document_id', $documentIds))
            ->with('document:id,title')
            ->orderByDesc('score')
            ->limit($limit)
            ->get()
            ->each(fn (Chunk $chunk) => $chunk->score = round((float) $chunk->score, 4));
    }
}
