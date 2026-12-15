<?php

namespace Tests\Unit\Ingestion;

use App\Exceptions\UnreadableDocument;
use App\Services\Ingestion\TextExtractor;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Smalot\PdfParser\Parser;

class TextExtractorTest extends TestCase
{
    private TextExtractor $extractor;

    protected function setUp(): void
    {
        $this->extractor = new TextExtractor(new Parser);
    }

    #[Test]
    public function it_reads_text_from_a_pdf(): void
    {
        $text = $this->extractor->extract((string) file_get_contents(__DIR__.'/../../Fixtures/expense-policy.pdf'), 'pdf');

        $this->assertStringContainsString('30 EUR per day for meals', $text);
    }

    #[Test]
    public function it_normalizes_whitespace_and_line_endings(): void
    {
        $text = $this->extractor->extract("Title\r\n\r\n\r\n\r\nBody\twith   spaces  \r\nnext line", 'md');

        $this->assertSame("Title\n\nBody with spaces\nnext line", $text);
    }

    #[Test]
    public function it_strips_markdown_syntax_but_keeps_the_words(): void
    {
        $text = $this->extractor->extract("## Home office\n\nSee the **budget** in [the portal](https://x.test) and `config`.", 'md');

        $this->assertSame("Home office\n\nSee the budget in the portal and config.", $text);
    }

    #[Test]
    public function it_converts_legacy_encodings_to_utf8(): void
    {
        $text = $this->extractor->extract("Caf\xE9 menu", 'txt');

        $this->assertSame('Café menu', $text);
    }

    #[Test]
    public function it_rejects_unsupported_file_types(): void
    {
        $this->expectException(UnreadableDocument::class);

        $this->extractor->extract('binary', 'exe');
    }

    #[Test]
    public function it_rejects_files_without_text(): void
    {
        $this->expectException(UnreadableDocument::class);
        $this->expectExceptionMessage('No text could be read');

        $this->extractor->extract("  \n\n ", 'txt');
    }

    #[Test]
    public function it_reports_a_broken_pdf_as_unreadable(): void
    {
        $this->expectException(UnreadableDocument::class);

        $this->extractor->extract('%PDF-1.4 this is not really a pdf', 'pdf');
    }
}
