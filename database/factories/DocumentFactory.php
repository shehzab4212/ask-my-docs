<?php

namespace Database\Factories;

use App\Enums\DocumentStatus;
use App\Models\Document;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Document>
 */
class DocumentFactory extends Factory
{
    public function definition(): array
    {
        $name = fake()->slug(3).'.txt';

        return [
            'title' => fake()->sentence(3),
            'original_name' => $name,
            'path' => 'documents/'.$name,
            'mime_type' => 'text/plain',
            'size_bytes' => fake()->numberBetween(100, 50_000),
            'status' => DocumentStatus::Ready,
            'chunk_count' => 0,
        ];
    }

    /**
     * Give the document passages, one per string.
     *
     * @param  list<string>  $passages
     */
    public function withChunks(array $passages): static
    {
        return $this->afterCreating(function (Document $document) use ($passages): void {
            foreach ($passages as $position => $content) {
                $document->chunks()->create(['position' => $position, 'content' => $content]);
            }
            $document->update(['chunk_count' => count($passages)]);
        });
    }
}
