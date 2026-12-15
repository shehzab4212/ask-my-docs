<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A passage of a document, the unit that retrieval ranks and Claude cites.
 *
 * @property int $id
 * @property int $document_id
 * @property int $position
 * @property string $content
 * @property float|null $score Set by the retrievers, not stored.
 * @property-read Document $document
 */
class Chunk extends Model
{
    protected $fillable = ['document_id', 'position', 'content'];

    protected function casts(): array
    {
        return ['position' => 'integer'];
    }

    /** @return BelongsTo<Document, $this> */
    public function document(): BelongsTo
    {
        return $this->belongsTo(Document::class);
    }
}
