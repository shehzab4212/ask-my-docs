<?php

namespace App\Services\Retrieval;

/**
 * Pulls the meaningful words out of a question.
 */
final class QueryTerms
{
    private const STOP_WORDS = [
        'a', 'about', 'an', 'and', 'any', 'are', 'can', 'did', 'does', 'for', 'from', 'has', 'have',
        'how', 'into', 'its', 'the', 'their', 'them', 'there', 'these', 'this', 'those', 'was', 'what',
        'when', 'where', 'which', 'who', 'whom', 'why', 'will', 'with', 'would', 'you', 'your', 'our',
        'should', 'could', 'tell', 'please', 'is', 'of', 'to', 'in', 'on', 'or', 'do', 'be', 'it', 'me',
        'my', 'we', 'i', 'at', 'by', 'as', 'if', 'so', 'not', 'all', 'get', 'many', 'much',
    ];

    /**
     * @return list<string>
     */
    public static function from(string $question): array
    {
        preg_match_all('/[\p{L}\p{N}]+/u', mb_strtolower($question), $matches);

        $terms = array_filter(
            $matches[0],
            fn (string $word): bool => mb_strlen($word) >= 2 && ! in_array($word, self::STOP_WORDS, true),
        );

        return array_values(array_unique($terms));
    }
}
