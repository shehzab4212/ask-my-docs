<?php

namespace Tests\Feature\Api;

use App\Models\Chunk;
use App\Models\Document;
use App\Models\Question;
use App\Services\Answering\Answer;
use App\Services\Answering\AnswerGenerator;
use App\Services\Answering\AnswerUnavailable;
use Illuminate\Support\Collection;
use PHPUnit\Framework\Attributes\Test;
use Tests\Concerns\CommitsForFullTextSearch;
use Tests\TestCase;

class QuestionApiTest extends TestCase
{
    use CommitsForFullTextSearch;

    protected function setUp(): void
    {
        parent::setUp();

        Document::factory()->withChunks([
            'Every new joiner receives a home office budget of 1,500 EUR.',
            'Laptops are replaced every three years.',
        ])->create(['title' => 'Handbook']);
    }

    #[Test]
    public function without_an_api_key_the_best_passages_are_returned(): void
    {
        config(['askdocs.anthropic.api_key' => null]);

        $this->postJson('/api/questions', ['question' => 'How much is the home office budget?'])
            ->assertCreated()
            ->assertJsonPath('data.mode', 'extractive')
            ->assertJsonPath('data.sources.0.document_title', 'Handbook')
            ->assertJsonPath('data.sources.0.quote', 'Every new joiner receives a home office budget of 1,500 EUR.');

        $this->assertDatabaseHas('questions', ['question' => 'How much is the home office budget?', 'mode' => 'extractive']);
    }

    #[Test]
    public function the_passage_quote_starts_at_the_matching_sentence(): void
    {
        config(['askdocs.anthropic.api_key' => null]);
        Document::factory()->withChunks([
            'Working hours are flexible. Meetings happen between 10:00 and 16:00. Parental leave is 20 weeks for birthing parents.',
        ])->create();

        $this->postJson('/api/questions', ['question' => 'How long is parental leave?'])
            ->assertJsonPath('data.sources.0.quote', '… Parental leave is 20 weeks for birthing parents.');
    }

    #[Test]
    public function the_generator_receives_the_retrieved_passages_and_its_answer_is_stored(): void
    {
        $fake = $this->fakeGenerator(new Answer(
            segments: [['text' => 'It is 1,500 EUR.', 'citations' => [1]]],
            sources: [['number' => 1, 'chunk_id' => 1, 'document_id' => 1, 'document_title' => 'Handbook', 'position' => 0, 'quote' => '1,500 EUR']],
            mode: 'claude',
            model: 'claude-opus-5-5',
            inputTokens: 900,
            outputTokens: 40,
        ));

        $this->postJson('/api/questions', ['question' => 'home office budget'])
            ->assertCreated()
            ->assertJsonPath('data.answer.0.text', 'It is 1,500 EUR.')
            ->assertJsonPath('data.usage.input_tokens', 900)
            ->assertJsonPath('data.model', 'claude-opus-5-5');

        $this->assertStringContainsString('home office budget', $fake->received->first()->content);
        $this->assertSame(900, Question::sole()->input_tokens);
    }

    #[Test]
    public function when_nothing_matches_the_model_is_not_called(): void
    {
        $fake = $this->fakeGenerator(new Answer([], [], 'claude'));

        $this->postJson('/api/questions', ['question' => 'What is the salary range?'])
            ->assertCreated()
            ->assertJsonPath('data.mode', 'no_match')
            ->assertJsonPath('data.answer.0.text', "I couldn't find anything about that in your documents.");

        $this->assertNull($fake->received);
    }

    #[Test]
    public function questions_can_be_limited_to_chosen_documents(): void
    {
        $other = Document::factory()->withChunks(['Budget for team dinners is 50 EUR per person.'])->create();
        $fake = $this->fakeGenerator(new Answer([['text' => 'ok', 'citations' => []]], [], 'claude'));

        $this->postJson('/api/questions', ['question' => 'budget', 'document_ids' => [$other->id]])->assertCreated();

        $this->assertTrue($fake->received->every(fn (Chunk $c) => $c->document_id === $other->id));
    }

    #[Test]
    public function an_unavailable_model_returns_a_clear_error(): void
    {
        $this->app->instance(AnswerGenerator::class, new class implements AnswerGenerator
        {
            public function generate(string $question, Collection $passages): Answer
            {
                throw new AnswerUnavailable('Claude could not be reached. Try again shortly.');
            }
        });

        $this->postJson('/api/questions', ['question' => 'home office budget'])
            ->assertServiceUnavailable()
            ->assertJsonPath('message', 'Claude could not be reached. Try again shortly.');

        $this->assertDatabaseCount('questions', 0);
    }

    #[Test]
    public function questions_are_validated(): void
    {
        $this->postJson('/api/questions', ['question' => 'hi'])->assertJsonValidationErrors('question');
        $this->postJson('/api/questions', ['question' => 'valid question', 'document_ids' => [999]])
            ->assertJsonValidationErrors('document_ids.0');
    }

    #[Test]
    public function asking_is_rate_limited(): void
    {
        config(['askdocs.anthropic.api_key' => null]);

        for ($i = 0; $i < 10; $i++) {
            $this->postJson('/api/questions', ['question' => 'laptops'])->assertCreated();
        }

        $this->postJson('/api/questions', ['question' => 'laptops'])->assertTooManyRequests();
    }

    #[Test]
    public function recent_questions_are_listed_newest_first(): void
    {
        config(['askdocs.anthropic.api_key' => null]);
        $this->postJson('/api/questions', ['question' => 'laptops']);
        $this->postJson('/api/questions', ['question' => 'home office budget']);

        $this->getJson('/api/questions')
            ->assertOk()
            ->assertJsonPath('data.0.question', 'home office budget')
            ->assertJsonPath('data.1.question', 'laptops');
    }

    private function fakeGenerator(Answer $answer): object
    {
        $fake = new class($answer) implements AnswerGenerator
        {
            /** @var Collection<int, Chunk>|null */
            public ?Collection $received = null;

            public function __construct(private Answer $answer) {}

            public function generate(string $question, Collection $passages): Answer
            {
                $this->received = $passages;

                return $this->answer;
            }
        };

        $this->app->instance(AnswerGenerator::class, $fake);

        return $fake;
    }
}
