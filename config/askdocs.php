<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Claude
    |--------------------------------------------------------------------------
    |
    | Without an API key the app runs in "extractive" mode: it still finds the
    | most relevant passages, but returns them instead of a written answer.
    |
    */

    'anthropic' => [
        'api_key' => env('ANTHROPIC_API_KEY'),
        'model' => env('ASKDOCS_MODEL', 'claude-opus-5-5'),
        'effort' => env('ASKDOCS_EFFORT', 'medium'),
        'max_tokens' => (int) env('ASKDOCS_MAX_TOKENS', 16000),
    ],

    'retrieval' => [
        // How many passages are sent to the model for each question.
        'top_k' => (int) env('ASKDOCS_TOP_K', 6),
    ],

    'chunking' => [
        'max_chars' => (int) env('ASKDOCS_CHUNK_SIZE', 800),
        'overlap_chars' => (int) env('ASKDOCS_CHUNK_OVERLAP', 150),
    ],

    'uploads' => [
        'disk' => env('ASKDOCS_DISK', 'local'),
        'max_kilobytes' => (int) env('ASKDOCS_MAX_UPLOAD_KB', 10240),
    ],

];
