<?php

namespace App\Services\Answering;

use Anthropic\Beta\Messages\BetaCitationSearchResultLocation;
use Anthropic\Beta\Messages\BetaMessage;
use Anthropic\Beta\Messages\BetaOutputConfig\Effort;
use Anthropic\Beta\Messages\BetaTextBlock;
use Anthropic\Client;
use Anthropic\Core\Exceptions\APIConnectionException;
use Anthropic\Core\Exceptions\APIStatusException;
use Anthropic\Core\Exceptions\AuthenticationException;
use Anthropic\Core\Exceptions\RateLimitException;
use App\Models\Chunk;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Log;

/**
 * Writes answers with Claude, grounded in the retrieved passages.
 *
 * Passages are sent as search-result blocks with citations turned on, so
 * every claim in the reply comes back linked to the passage it came from.
 * Those links become the numbered sources shown under each answer.
 */
class ClaudeAnswerGenerator implements AnswerGenerator
{
    private const SYSTEM_PROMPT = <<<'PROMPT'
        You answer questions about the user's own documents. The search results in the user's
        message are passages from those documents. Base every statement on them and cite them.
        If they do not contain the answer, say that the documents don't cover it, and mention
        what they do cover if that helps. Never fill gaps from general knowledge.
        Answer in plain prose, in a few short paragraphs at most. Do not use headings.
        PROMPT;

    private readonly Effort $effort;

    public function __construct(
        private readonly Client $client,
        private readonly string $model,
        string $effort,
        private readonly int $maxTokens,
    ) {
        $this->effort = Effort::tryFrom($effort)
            ?? throw new \InvalidArgumentException("Unknown effort level \"{$effort}\". Use low, medium, high, xhigh or max.");
    }

    public function generate(string $question, Collection $passages): Answer
    {
        $passages = $passages->values();

        try {
            $message = $this->client->beta->messages->create(
                model: $this->model,
                maxTokens: $this->maxTokens,
                system: self::SYSTEM_PROMPT,
                messages: [['role' => 'user', 'content' => [
                    ...$passages->map(fn (Chunk $chunk): array => [
                        'type' => 'search_result',
                        'source' => "document-{$chunk->document_id}/passage-{$chunk->position}",
                        'title' => $chunk->document->title,
                        'content' => [['type' => 'text', 'text' => $chunk->content]],
                        'citations' => ['enabled' => true],
                    ])->all(),
                    ['type' => 'text', 'text' => $question],
                ]]],
                outputConfig: ['effort' => $this->effort],
                // If the model declines, let the API retry on its default fallback model.
                fallbacks: 'default',
                betas: ['server-side-fallback-2026-07-01'],
            );
        } catch (AuthenticationException $e) {
            throw new AnswerUnavailable('The Anthropic API key was rejected. Check ANTHROPIC_API_KEY.', previous: $e);
        } catch (RateLimitException $e) {
            throw new AnswerUnavailable('Too many requests to Claude right now. Try again in a minute.', previous: $e);
        } catch (APIStatusException|APIConnectionException $e) {
            Log::warning('Claude request failed', ['error' => $e->getMessage()]);
            throw new AnswerUnavailable('Claude could not be reached. Try again shortly.', previous: $e);
        }

        if ($message->stopReason === 'refusal') {
            return new Answer(
                segments: [['text' => 'Claude declined to answer this question.', 'citations' => []]],
                sources: [],
                mode: 'claude',
                model: $message->model,
                inputTokens: $message->usage->inputTokens,
                outputTokens: $message->usage->outputTokens,
            );
        }

        return $this->toAnswer($message, $passages);
    }

    /**
     * @param  Collection<int, Chunk>  $passages
     */
    private function toAnswer(BetaMessage $message, Collection $passages): Answer
    {
        $segments = [];
        $sources = [];
        $numbers = []; // passage index => source number, in order of first citation

        foreach ($message->content as $block) {
            if (! $block instanceof BetaTextBlock) {
                continue; // thinking blocks
            }

            $cited = [];
            foreach ($block->citations ?? [] as $citation) {
                if (! $citation instanceof BetaCitationSearchResultLocation) {
                    continue;
                }
                $chunk = $passages->get($citation->searchResultIndex);
                if ($chunk === null) {
                    continue;
                }

                if (! isset($numbers[$citation->searchResultIndex])) {
                    $numbers[$citation->searchResultIndex] = count($sources) + 1;
                    $sources[] = [
                        'number' => count($sources) + 1,
                        'chunk_id' => $chunk->id,
                        'document_id' => $chunk->document_id,
                        'document_title' => $chunk->document->title,
                        'position' => $chunk->position,
                        'quote' => trim($citation->citedText),
                    ];
                }
                $cited[] = $numbers[$citation->searchResultIndex];
            }

            $segments[] = ['text' => $block->text, 'citations' => array_values(array_unique($cited))];
        }

        if ($segments === []) {
            $segments[] = ['text' => 'Claude returned an empty answer. Try rephrasing the question.', 'citations' => []];
        }

        return new Answer(
            segments: $segments,
            sources: $sources,
            mode: 'claude',
            model: $message->model,
            inputTokens: $message->usage->inputTokens,
            outputTokens: $message->usage->outputTokens,
        );
    }
}
