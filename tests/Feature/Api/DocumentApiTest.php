<?php

namespace Tests\Feature\Api;

use App\Enums\DocumentStatus;
use App\Models\Document;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class DocumentApiTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
    }

    #[Test]
    public function an_uploaded_text_file_is_split_into_passages(): void
    {
        $file = UploadedFile::fake()->createWithContent('handbook.md', str_repeat("Remote work is allowed from Germany and Portugal.\n\n", 60));

        $response = $this->postJson('/api/documents', ['file' => $file]);

        $response->assertCreated()
            ->assertJsonPath('data.title', 'handbook')
            ->assertJsonPath('data.status', 'ready');

        $document = Document::sole();
        $this->assertGreaterThan(1, $document->chunk_count);
        $this->assertSame($document->chunk_count, $document->chunks()->count());
        Storage::disk('local')->assertExists($document->path);
    }

    #[Test]
    public function an_uploaded_pdf_is_read(): void
    {
        $file = new UploadedFile(base_path('tests/Fixtures/expense-policy.pdf'), 'expense-policy.pdf', 'application/pdf', test: true);

        $this->postJson('/api/documents', ['file' => $file, 'title' => 'Expenses'])
            ->assertCreated()
            ->assertJsonPath('data.title', 'Expenses')
            ->assertJsonPath('data.status', 'ready');

        $this->assertStringContainsString('30 EUR per day', Document::sole()->chunks()->value('content'));
    }

    #[Test]
    public function a_file_without_text_is_marked_failed_with_a_reason(): void
    {
        $file = UploadedFile::fake()->createWithContent('empty.txt', "   \n\n  ");

        $this->postJson('/api/documents', ['file' => $file])
            ->assertCreated()
            ->assertJsonPath('data.status', 'failed')
            ->assertJsonPath('data.error', 'No text could be read from this file. Scanned PDFs need OCR first.');
    }

    #[Test]
    public function unsupported_files_are_rejected(): void
    {
        $file = UploadedFile::fake()->create('virus.exe', 10, 'application/x-msdownload');

        $this->postJson('/api/documents', ['file' => $file])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['file' => 'Upload a PDF, text (.txt) or Markdown (.md) file.']);

        $this->assertDatabaseCount('documents', 0);
    }

    #[Test]
    public function files_over_the_size_limit_are_rejected(): void
    {
        config(['askdocs.uploads.max_kilobytes' => 1]);
        $file = UploadedFile::fake()->createWithContent('big.txt', str_repeat('a', 5000));

        $this->postJson('/api/documents', ['file' => $file])->assertJsonValidationErrors('file');
    }

    #[Test]
    public function documents_are_listed_newest_first(): void
    {
        $old = Document::factory()->create();
        $new = Document::factory()->create(['status' => DocumentStatus::Processing]);

        $this->getJson('/api/documents')
            ->assertOk()
            ->assertJsonPath('data.0.id', $new->id)
            ->assertJsonPath('data.0.status', 'processing')
            ->assertJsonPath('data.1.id', $old->id);
    }

    #[Test]
    public function deleting_a_document_removes_its_file_and_passages(): void
    {
        $document = Document::factory()->withChunks(['One.', 'Two.'])->create();
        Storage::disk('local')->put($document->path, 'One. Two.');

        $this->deleteJson("/api/documents/{$document->id}")->assertNoContent();

        $this->assertModelMissing($document);
        $this->assertDatabaseCount('chunks', 0);
        Storage::disk('local')->assertMissing($document->path);
    }
}
