<?php

namespace App\Providers;

use Anthropic\Client;
use App\Services\Answering\AnswerGenerator;
use App\Services\Answering\ClaudeAnswerGenerator;
use App\Services\Answering\ExtractiveAnswerGenerator;
use App\Services\Answering\QuestionAnswerer;
use App\Services\Ingestion\Chunker;
use App\Services\Retrieval\FullTextRetriever;
use App\Services\Retrieval\KeywordRetriever;
use App\Services\Retrieval\Retriever;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->bind(Chunker::class, fn (): Chunker => new Chunker(
            (int) config('askdocs.chunking.max_chars'),
            (int) config('askdocs.chunking.overlap_chars'),
        ));

        $this->app->bind(Retriever::class, fn (): Retriever => in_array(DB::getDriverName(), ['mysql', 'mariadb'], true)
            ? new FullTextRetriever
            : new KeywordRetriever);

        $this->app->bind(AnswerGenerator::class, function (): AnswerGenerator {
            $apiKey = config('askdocs.anthropic.api_key');

            if (! is_string($apiKey) || $apiKey === '') {
                return new ExtractiveAnswerGenerator;
            }

            return new ClaudeAnswerGenerator(
                new Client(apiKey: $apiKey),
                (string) config('askdocs.anthropic.model'),
                (string) config('askdocs.anthropic.effort'),
                (int) config('askdocs.anthropic.max_tokens'),
            );
        });

        $this->app->bind(QuestionAnswerer::class, fn ($app): QuestionAnswerer => new QuestionAnswerer(
            $app->make(Retriever::class),
            $app->make(AnswerGenerator::class),
            (int) config('askdocs.retrieval.top_k'),
        ));
    }

    public function boot(): void
    {
        RateLimiter::for('questions', fn (Request $request): Limit => Limit::perMinute(10)->by($request->ip()));
    }
}
