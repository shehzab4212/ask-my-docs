<?php

namespace Tests\Unit\Ingestion;

use App\Services\Ingestion\Chunker;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

class ChunkerTest extends TestCase
{
    #[Test]
    public function short_text_stays_in_one_chunk(): void
    {
        $chunks = (new Chunker(maxChars: 200, overlapChars: 20))->split("First sentence.\n\nSecond paragraph here.");

        $this->assertSame(["First sentence.\nSecond paragraph here."], $chunks);
    }

    #[Test]
    public function chunks_respect_the_size_limit_and_sentence_boundaries(): void
    {
        $sentences = array_map(fn (int $i): string => "Sentence number {$i} talks about topic {$i}.", range(1, 40));

        $chunks = (new Chunker(maxChars: 200, overlapChars: 50))->split(implode(' ', $sentences));

        $this->assertGreaterThan(5, count($chunks));
        foreach ($chunks as $chunk) {
            $this->assertLessThanOrEqual(200, mb_strlen($chunk));
            $this->assertStringEndsWith('.', $chunk);
        }
    }

    #[Test]
    public function consecutive_chunks_overlap_and_nothing_is_lost(): void
    {
        $sentences = array_map(fn (int $i): string => "Fact {$i} is important.", range(1, 30));

        $chunks = (new Chunker(maxChars: 120, overlapChars: 40))->split(implode(' ', $sentences));

        for ($i = 1; $i < count($chunks); $i++) {
            $lastSentenceOfPrevious = substr($chunks[$i - 1], (int) strrpos(rtrim($chunks[$i - 1], '.'), '. ') + 2);
            $this->assertStringStartsWith(ltrim($lastSentenceOfPrevious), $chunks[$i], "Chunk {$i} should repeat the end of chunk ".($i - 1));
        }
        foreach ($sentences as $sentence) {
            $this->assertStringContainsString($sentence, implode(' ', $chunks));
        }
    }

    #[Test]
    public function a_sentence_longer_than_the_limit_is_wrapped_at_word_boundaries(): void
    {
        $long = trim(str_repeat('word ', 100)).'.';

        $chunks = (new Chunker(maxChars: 120, overlapChars: 0))->split($long);

        $this->assertGreaterThan(1, count($chunks));
        foreach ($chunks as $chunk) {
            $this->assertLessThanOrEqual(120, mb_strlen($chunk));
            $this->assertDoesNotMatchRegularExpression('/\bwor\b|\bord\b/', $chunk);
        }
    }

    #[Test]
    public function multibyte_text_is_measured_in_characters(): void
    {
        $text = implode(' ', array_fill(0, 30, 'Über große Straßen fährt man langsam.'));

        $chunks = (new Chunker(maxChars: 150, overlapChars: 0))->split($text);

        foreach ($chunks as $chunk) {
            $this->assertLessThanOrEqual(150, mb_strlen($chunk));
            $this->assertTrue(mb_check_encoding($chunk, 'UTF-8'));
        }
    }

    #[Test]
    public function empty_text_gives_no_chunks(): void
    {
        $this->assertSame([], (new Chunker)->split("  \n\n  "));
    }

    #[Test]
    public function overlap_must_be_smaller_than_half_the_chunk(): void
    {
        $this->expectException(InvalidArgumentException::class);

        new Chunker(maxChars: 200, overlapChars: 150);
    }
}
