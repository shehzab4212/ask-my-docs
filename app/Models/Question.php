<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * A question and its stored answer, kept so the history can be shown and costs reviewed.
 *
 * @property int $id
 * @property string $question
 * @property list<array{text: string, citations: list<int>}> $answer
 * @property list<array{number: int, chunk_id: int, document_id: int, document_title: string, position: int, quote: string}> $sources
 * @property string $mode
 * @property string|null $model
 * @property int|null $input_tokens
 * @property int|null $output_tokens
 * @property int $duration_ms
 */
class Question extends Model
{
    protected $fillable = [
        'question', 'answer', 'sources', 'mode', 'model', 'input_tokens', 'output_tokens', 'duration_ms',
    ];

    protected function casts(): array
    {
        return [
            'answer' => 'array',
            'sources' => 'array',
            'input_tokens' => 'integer',
            'output_tokens' => 'integer',
            'duration_ms' => 'integer',
        ];
    }
}
