<?php

return [

    // Markdown help pages loaded by `php artisan kb:sync` (repo ./knowledge, mounted into the container).
    'knowledge_path' => env('KNOWLEDGE_PATH', base_path('knowledge')),

    'ai' => [
        // Only the knowledge base and the last few messages leave the system (06. 6.6).
        // Empty: the default model of the provider in config/ai.php.
        'model' => env('AI_MODEL') ?: null,
        'history_limit' => 10,
        'max_output_tokens' => (int) env('AI_MAX_OUTPUT_TOKENS', 1024),
        // Below the job timeout (30 s), so a slow provider fails inside the job, not by a killed worker.
        'timeout' => (int) env('AI_TIMEOUT', 20),
    ],

];
