<?php

namespace App\Jobs;

use App\Enums\DocumentStatus;
use App\Exceptions\UnreadableDocument;
use App\Models\Document;
use App\Services\Ingestion\Chunker;
use App\Services\Ingestion\TextExtractor;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Throwable;

/**
 * Reads an uploaded document and stores it as searchable passages.
 */
class IngestDocument implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public int $timeout = 120;

    public function __construct(public Document $document) {}

    public function handle(TextExtractor $extractor, Chunker $chunker): void
    {
        $document = $this->document;
        $document->update(['status' => DocumentStatus::Processing, 'error' => null]);

        $contents = Storage::disk(config('askdocs.uploads.disk'))->get($document->path);
        if ($contents === null) {
            $this->markFailed('The uploaded file is missing.');

            return;
        }

        try {
            $text = $extractor->extract($contents, pathinfo($document->original_name, PATHINFO_EXTENSION));
        } catch (UnreadableDocument $e) {
            $this->markFailed($e->getMessage()); // retrying will not help

            return;
        }

        $passages = $chunker->split($text);

        DB::transaction(function () use ($document, $passages): void {
            $document->chunks()->delete();

            $now = now();
            foreach (array_chunk($passages, 200, preserve_keys: true) as $batch) {
                $document->chunks()->insert(array_map(fn (string $content, int $position): array => [
                    'document_id' => $document->id,
                    'position' => $position,
                    'content' => $content,
                    'created_at' => $now,
                    'updated_at' => $now,
                ], $batch, array_keys($batch)));
            }

            $document->update([
                'status' => DocumentStatus::Ready,
                'chunk_count' => count($passages),
            ]);
        });
    }

    public function failed(?Throwable $exception): void
    {
        $this->markFailed('Processing failed. Please try uploading the file again.');
    }

    private function markFailed(string $reason): void
    {
        $this->document->update(['status' => DocumentStatus::Failed, 'error' => $reason]);
    }
}
