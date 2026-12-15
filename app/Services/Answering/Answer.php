<?php

namespace App\Services\Answering;

/**
 * An answer split into segments, each pointing at the numbered sources it relies on.
 */
final readonly class Answer
{
    /**
     * @param  list<array{text: string, citations: list<int>}>  $segments
     * @param  list<array{number: int, chunk_id: int, document_id: int, document_title: string, position: int, quote: string}>  $sources
     */
    public function __construct(
        public array $segments,
        public array $sources,
        public string $mode,
        public ?string $model = null,
        public ?int $inputTokens = null,
        public ?int $outputTokens = null,
    ) {}

    public function text(): string
    {
        return implode('', array_column($this->segments, 'text'));
    }
}
