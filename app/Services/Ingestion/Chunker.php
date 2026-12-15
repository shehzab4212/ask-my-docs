<?php

namespace App\Services\Ingestion;

use InvalidArgumentException;

/**
 * Splits text into passages that are small enough to rank and cite precisely.
 *
 * Passages follow paragraph and sentence boundaries where possible, and each
 * one repeats the end of the previous passage so that an answer spanning a
 * boundary is still found.
 */
class Chunker
{
    public function __construct(
        private readonly int $maxChars = 800,
        private readonly int $overlapChars = 150,
    ) {
        if ($maxChars < 100) {
            throw new InvalidArgumentException('Chunks must allow at least 100 characters.');
        }
        if ($overlapChars < 0 || $overlapChars >= $maxChars / 2) {
            throw new InvalidArgumentException('Overlap must be between 0 and half the chunk size.');
        }
    }

    /**
     * @return list<string>
     */
    public function split(string $text): array
    {
        $chunks = [];
        $current = [];
        $length = 0;

        foreach ($this->units($text) as $unit) {
            $unitLength = mb_strlen($unit);

            if ($length > 0 && $length + 1 + $unitLength > $this->maxChars) {
                $chunks[] = $this->join($current);
                [$current, $length] = $this->overlapFrom($current);
            }

            $current[] = $unit;
            $length += ($length > 0 ? 1 : 0) + $unitLength;
        }

        if ($current !== []) {
            $chunks[] = $this->join($current);
        }

        return $chunks;
    }

    /**
     * Sentences, or pieces of over-long sentences, in reading order.
     *
     * @return list<string>
     */
    private function units(string $text): array
    {
        $units = [];

        foreach (preg_split('/\n\s*\n/', trim($text)) ?: [] as $paragraph) {
            $paragraph = trim((string) preg_replace('/\s+/', ' ', $paragraph));
            if ($paragraph === '') {
                continue;
            }

            foreach (preg_split('/(?<=[.!?])\s+(?=\S)/u', $paragraph) ?: [] as $sentence) {
                array_push($units, ...$this->hardWrap($sentence));
            }

            // Mark the paragraph end so that join() keeps the line break.
            $last = array_key_last($units);
            if ($last !== null) {
                $units[$last] .= "\n";
            }
        }

        return $units;
    }

    /**
     * @param  list<string>  $units
     */
    private function join(array $units): string
    {
        return rtrim(str_replace("\n ", "\n", implode(' ', $units)));
    }

    /**
     * @return list<string>
     */
    private function hardWrap(string $sentence): array
    {
        if (mb_strlen($sentence) <= $this->maxChars) {
            return [$sentence];
        }

        $pieces = [];
        $piece = '';
        foreach (explode(' ', $sentence) as $word) {
            while (mb_strlen($word) > $this->maxChars) { // a single huge "word", e.g. a URL
                if ($piece !== '') {
                    $pieces[] = $piece;
                    $piece = '';
                }
                $pieces[] = mb_substr($word, 0, $this->maxChars);
                $word = mb_substr($word, $this->maxChars);
            }
            if ($piece !== '' && mb_strlen($piece) + 1 + mb_strlen($word) > $this->maxChars) {
                $pieces[] = $piece;
                $piece = $word;
            } else {
                $piece = $piece === '' ? $word : "{$piece} {$word}";
            }
        }
        if ($piece !== '') {
            $pieces[] = $piece;
        }

        return $pieces;
    }

    /**
     * The trailing units of a finished chunk that fit in the overlap budget.
     *
     * @param  list<string>  $units
     * @return array{0: list<string>, 1: int}
     */
    private function overlapFrom(array $units): array
    {
        $kept = [];
        $length = 0;

        foreach (array_reverse($units) as $unit) {
            $added = mb_strlen($unit) + ($length > 0 ? 1 : 0);
            if ($length + $added > $this->overlapChars) {
                break;
            }
            array_unshift($kept, $unit);
            $length += $added;
        }

        return [$kept, $length];
    }
}
