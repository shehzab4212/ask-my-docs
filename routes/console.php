<?php

use App\Jobs\IngestDocument;
use App\Models\Document;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Storage;

Artisan::command('askdocs:demo', function (): int {
    $source = resource_path('samples/remote-work-handbook.md');
    $disk = Storage::disk(config('askdocs.uploads.disk'));
    $path = 'documents/remote-work-handbook.md';
    $disk->put($path, (string) file_get_contents($source));

    $document = Document::updateOrCreate(
        ['path' => $path],
        [
            'title' => 'Brightpath Remote Work Handbook (sample)',
            'original_name' => 'remote-work-handbook.md',
            'mime_type' => 'text/markdown',
            'size_bytes' => (int) filesize($source),
        ],
    );

    IngestDocument::dispatchSync($document);

    $this->info("Loaded the sample handbook as {$document->refresh()->chunk_count} passages.");
    $this->line('Try asking: "How much is the home office budget?"');

    return 0;
})->purpose('Load a sample document so the app can be tried right away');
