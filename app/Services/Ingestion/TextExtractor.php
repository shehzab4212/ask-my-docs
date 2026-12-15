<?php

namespace App\Services\Ingestion;

use App\Exceptions\UnreadableDocument;
use Smalot\PdfParser\Parser as PdfParser;
use Throwable;

/**
 * Turns an uploaded file into plain text.
 */
class TextExtractor
{
    public function __construct(private readonly PdfParser $pdfParser) {}

    /**
     * @throws UnreadableDocument
     */
    public function extract(string $contents, string $extension): string
    {
        $text = match (strtolower($extension)) {
            'pdf' => $this->fromPdf($contents),
            'txt' => $contents,
            'md', 'markdown' => $this->fromMarkdown($contents),
            default => throw new UnreadableDocument("Files of type .{$extension} are not supported."),
        };

        $text = $this->normalize($text);

        if ($text === '') {
            throw new UnreadableDocument('No text could be read from this file. Scanned PDFs need OCR first.');
        }

        return $text;
    }

    private function fromPdf(string $contents): string
    {
        try {
            return $this->pdfParser->parseContent($contents)->getText();
        } catch (Throwable $e) {
            throw new UnreadableDocument('This PDF could not be read: '.$e->getMessage(), previous: $e);
        }
    }

    /**
     * Keeps the words of a Markdown file and drops the syntax around them.
     */
    private function fromMarkdown(string $markdown): string
    {
        $text = (string) preg_replace('/^\s{0,3}#{1,6}\s+/m', '', $markdown);           // headings
        $text = (string) preg_replace('/!?\[([^\]]*)\]\([^)]*\)/', '$1', $text);        // links and images
        $text = (string) preg_replace('/(\*\*|__|\*|_|`)(\S.*?\S|\S)\1/u', '$2', $text);  // emphasis and code

        return $text;
    }

    private function normalize(string $text): string
    {
        if (! mb_check_encoding($text, 'UTF-8')) {
            $text = mb_convert_encoding($text, 'UTF-8', 'ISO-8859-1');
        }

        $text = str_replace(["\r\n", "\r", "\t"], ["\n", "\n", ' '], $text);
        $text = (string) preg_replace('/[^\P{C}\n]/u', '', $text); // control characters
        $text = (string) preg_replace('/[ \x{00A0}]+/u', ' ', $text);
        $text = (string) preg_replace('/ *\n */', "\n", $text);
        $text = (string) preg_replace('/\n{3,}/', "\n\n", $text);

        return trim($text);
    }
}
