<?php

namespace Tests\Feature;

use App\Models\Document;
use App\Services\Retrieval\FullTextRetriever;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\Concerns\CommitsForFullTextSearch;
use Tests\TestCase;

/**
 * Runs only against MySQL or MariaDB (see the "mysql" job in CI).
 */
#[Group('mysql')]
class FullTextRetrieverTest extends TestCase
{
    use CommitsForFullTextSearch;

    protected function setUp(): void
    {
        parent::setUp();

        if (! in_array(DB::getDriverName(), ['mysql', 'mariadb'], true)) {
            $this->markTestSkipped('FULLTEXT search needs MySQL or MariaDB.');
        }
    }

    #[Test]
    public function it_ranks_passages_with_the_fulltext_index(): void
    {
        Document::factory()->withChunks([
            'Our office is in Lisbon and the team meets there every September.',
            'Every new joiner receives a home office budget of 1,500 EUR for a desk and chair.',
            'Laptops must use full-disk encryption and an approved password manager.',
            'Security incidents must be reported within 24 hours.',
        ])->create();

        $results = (new FullTextRetriever)->search('home office budget', 2);

        $this->assertNotEmpty($results);
        $this->assertStringContainsString('home office budget', $results[0]->content);
        $this->assertIsFloat($results[0]->score);
    }

    #[Test]
    public function it_can_be_limited_to_some_documents(): void
    {
        Document::factory()->withChunks(['Laptops are replaced every three years.', 'Unrelated text about lunch.'])->create();
        $other = Document::factory()->withChunks(['Laptops must use full-disk encryption.', 'Unrelated text about dinner.'])->create();

        $results = (new FullTextRetriever)->search('laptops encryption', 5, [$other->id]);

        $this->assertNotEmpty($results);
        $this->assertTrue($results->every(fn ($chunk) => $chunk->document_id === $other->id));
    }
}
