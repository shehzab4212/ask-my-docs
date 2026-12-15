<?php

namespace Tests\Feature;

use Anthropic\Client;
use App\Models\Chunk;
use App\Models\Document;
use App\Services\Answering\AnswerUnavailable;
use App\Services\Answering\ClaudeAnswerGenerator;
use GuzzleHttp\Client as GuzzleClient;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Middleware;
use GuzzleHttp\Psr7\Response;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Collection;
use PHPUnit\Framework\Attributes\Test;
use Psr\Http\Message\RequestInterface;
use Tests\TestCase;

/**
 * Tests the real SDK request and response handling against a canned HTTP exchange.
 */
class ClaudeAnswerGeneratorTest extends TestCase
{
    use RefreshDatabase;

    /** @var list<array{request: RequestInterface}> */
    private array $sent = [];

    #[Test]
    public function it_sends_passages_as_citable_search_results(): void
    {
        $passages = $this->passages();
        $generator = $this->generator([$this->reply([['text' => 'A budget of 1,500 EUR.', 'citations' => [1]]])]);

        $generator->generate('How much is the home office budget?', $passages);

        $request = $this->sent[0]['request'];
        $body = json_decode((string) $request->getBody(), true);

        $this->assertSame('/v1/messages', $request->getUri()->getPath());
        $this->assertStringContainsString('server-side-fallback-2026-07-01', $request->getHeaderLine('anthropic-beta'));
        $this->assertSame('claude-opus-5-5', $body['model']);
        $this->assertSame('default', $body['fallbacks']);
        $this->assertSame(['effort' => 'medium'], $body['output_config']);

        $content = $body['messages'][0]['content'];
        $this->assertCount(3, $content);
        $this->assertSame('search_result', $content[0]['type']);
        $this->assertSame(['enabled' => true], $content[0]['citations']);
        $this->assertSame('Handbook', $content[1]['title']);
        $this->assertSame("document-{$passages[1]->document_id}/passage-1", $content[1]['source']);
        $this->assertSame($passages[1]->content, $content[1]['content'][0]['text']);
        $this->assertSame(['type' => 'text', 'text' => 'How much is the home office budget?'], $content[2]);
    }

    #[Test]
    public function citations_become_numbered_sources_in_order_of_first_use(): void
    {
        $passages = $this->passages();
        $generator = $this->generator([$this->reply([
            ['text' => 'New joiners get 1,500 EUR', 'citations' => [1]],
            ['text' => ' and then 400 EUR a year', 'citations' => [1, 0]],
            ['text' => '.', 'citations' => []],
        ])]);

        $answer = $generator->generate('budget?', $passages);

        $this->assertSame('New joiners get 1,500 EUR and then 400 EUR a year.', $answer->text());
        $this->assertSame([1], $answer->segments[0]['citations']);
        $this->assertSame([1, 2], $answer->segments[1]['citations']);
        $this->assertSame([], $answer->segments[2]['citations']);

        $this->assertCount(2, $answer->sources);
        $this->assertSame($passages[1]->id, $answer->sources[0]['chunk_id']);
        $this->assertSame('quoted from passage 1', $answer->sources[0]['quote']);
        $this->assertSame($passages[0]->id, $answer->sources[1]['chunk_id']);

        $this->assertSame('claude', $answer->mode);
        $this->assertSame(812, $answer->inputTokens);
        $this->assertSame(64, $answer->outputTokens);
    }

    #[Test]
    public function a_refusal_is_reported_plainly(): void
    {
        $generator = $this->generator([$this->reply([], stopReason: 'refusal')]);

        $answer = $generator->generate('something', $this->passages());

        $this->assertSame('Claude declined to answer this question.', $answer->text());
        $this->assertSame([], $answer->sources);
    }

    #[Test]
    public function a_rejected_api_key_becomes_a_helpful_error(): void
    {
        $generator = $this->generator([new Response(401, ['content-type' => 'application/json'], json_encode([
            'type' => 'error',
            'error' => ['type' => 'authentication_error', 'message' => 'invalid x-api-key'],
        ]))]);

        $this->expectException(AnswerUnavailable::class);
        $this->expectExceptionMessage('API key was rejected');

        $generator->generate('budget?', $this->passages());
    }

    /**
     * @return Collection<int, Chunk>
     */
    private function passages(): Collection
    {
        $document = Document::factory()
            ->withChunks(['Laptops are replaced every three years.', 'The home office budget is 1,500 EUR.'])
            ->create(['title' => 'Handbook']);

        return $document->chunks()->with('document')->get();
    }

    /**
     * @param  list<Response>  $responses
     */
    private function generator(array $responses): ClaudeAnswerGenerator
    {
        $stack = HandlerStack::create(new MockHandler($responses));
        $stack->push(Middleware::history($this->sent));

        $client = new Client(
            apiKey: 'test-key',
            requestOptions: ['transporter' => new GuzzleClient(['handler' => $stack]), 'maxRetries' => 0],
        );

        return new ClaudeAnswerGenerator($client, 'claude-opus-5-5', 'medium', 4096);
    }

    /**
     * A Messages API reply. Each citation number is the index of a search result.
     *
     * @param  list<array{text: string, citations: list<int>}>  $blocks
     */
    private function reply(array $blocks, string $stopReason = 'end_turn'): Response
    {
        $content = array_map(fn (array $block): array => [
            'type' => 'text',
            'text' => $block['text'],
            'citations' => $block['citations'] === [] ? null : array_map(fn (int $index): array => [
                'type' => 'search_result_location',
                'cited_text' => "quoted from passage {$index}",
                'search_result_index' => $index,
                'source' => "document-1/passage-{$index}",
                'title' => 'Handbook',
                'start_block_index' => 0,
                'end_block_index' => 0,
            ], $block['citations']),
        ], $blocks);

        return new Response(200, ['content-type' => 'application/json'], (string) json_encode([
            'id' => 'msg_test',
            'type' => 'message',
            'role' => 'assistant',
            'model' => 'claude-opus-5-5',
            'content' => $content,
            'stop_reason' => $stopReason,
            'stop_sequence' => null,
            'usage' => ['input_tokens' => 812, 'output_tokens' => 64],
        ]));
    }
}
