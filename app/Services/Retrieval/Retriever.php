<?php

namespace App\Services\Retrieval;

use App\Models\Chunk;
use Illuminate\Support\Collection;

interface Retriever
{
    /**
     * The passages most relevant to the question, best first, each with a `score`.
     *
     * @param  list<int>  $documentIds  Limit the search to these documents; empty means all.
     * @return Collection<int, Chunk>
     */
    public function search(string $question, int $limit, array $documentIds = []): Collection;
}
