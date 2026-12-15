<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\StoreDocumentRequest;
use App\Http\Resources\DocumentResource;
use App\Jobs\IngestDocument;
use App\Models\Document;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

class DocumentController extends Controller
{
    public function index(): AnonymousResourceCollection
    {
        return DocumentResource::collection(Document::query()->latest('id')->get());
    }

    public function store(StoreDocumentRequest $request): DocumentResource
    {
        /** @var UploadedFile $file */
        $file = $request->file('file');
        $originalName = $file->getClientOriginalName();

        $document = Document::create([
            'title' => $request->validated('title') ?: pathinfo($originalName, PATHINFO_FILENAME),
            'original_name' => $originalName,
            'path' => $file->store('documents', config('askdocs.uploads.disk')),
            'mime_type' => (string) $file->getMimeType(),
            'size_bytes' => $file->getSize(),
        ]);

        IngestDocument::dispatch($document);

        return new DocumentResource($document->refresh());
    }

    public function show(Document $document): DocumentResource
    {
        return new DocumentResource($document);
    }

    public function destroy(Document $document): Response
    {
        Storage::disk(config('askdocs.uploads.disk'))->delete($document->path);
        $document->delete(); // passages are removed by the foreign key cascade

        return response()->noContent();
    }
}
