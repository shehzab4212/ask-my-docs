<?php

namespace Tests\Feature;

use App\Models\Document;
use App\Services\Retrieval\KeywordRetriever;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class KeywordRetrieverTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function it_ranks_the_most_relevant_passage_first(): void
    {
        Document::factory()->withChunks([
            'Our office is in Lisbon and the team meets there every September.',
            'Every new joiner receives a home office budget of 1,500 EUR for a desk and chair.',
            'The budget for team dinners is decided by each manager.',
        ])->create();

        $results = (new KeywordRetriever)->search('How big is the home office budget?', 2);

        $this->assertCount(2, $results);
        $this->assertStringContainsString('home office budget', $results[0]->content);
        $this->assertGreaterThan($results[1]->score, $results[0]->score);
        $this->assertTrue($results[0]->relationLoaded('document'));
    }

    #[Test]
    public function rare_words_count_for_more_than_common_ones(): void
    {
        Document::factory()->withChunks([
            'Vacation requests go to your manager. Vacation is 28 days.',
            'Vacation and parental leave are both described in this handbook.',
            'Parental leave for birthing parents is 20 weeks.',
        ])->create();

        $top = (new KeywordRetriever)->search('parental leave weeks', 1)->first();

        $this->assertStringContainsString('20 weeks', $top->content);
    }

    #[Test]
    public function it_can_be_limited_to_some_documents(): void
    {
        Document::factory()->withChunks(['Laptops are replaced every three years.'])->create();
        $other = Document::factory()->withChunks(['Laptops must use full-disk encryption.'])->create();

        $results = (new KeywordRetriever)->search('laptops', 5, [$other->id]);

        $this->assertCount(1, $results);
        $this->assertSame($other->id, $results[0]->document_id);
    }

    #[Test]
    public function it_returns_nothing_when_no_word_matches(): void
    {
        Document::factory()->withChunks(['Laptops are replaced every three years.'])->create();

        $this->assertTrue((new KeywordRetriever)->search('salary negotiation', 5)->isEmpty());
        $this->assertTrue((new KeywordRetriever)->search('what is the', 5)->isEmpty(), 'Only stop words');
    }
}
