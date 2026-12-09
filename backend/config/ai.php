<?php

/*
 * Laravel AI SDK. Only text generation is used (helpdesk bot); the provider is
 * swappable from the environment, e.g. AI_PROVIDER=groq with GROQ_API_KEY (D-09).
 * AI_MODEL (config/helpdesk.php) overrides the provider's default model.
 * Keys not set here (default_for_images etc.) come from the package defaults.
 */
return [

    'default' => env('AI_PROVIDER', 'gemini'),

    'providers' => [
        'gemini' => [
            'driver' => 'gemini',
            'key' => env('GEMINI_API_KEY'),
            'url' => env('GEMINI_URL', 'https://generativelanguage.googleapis.com/v1beta/'),
            'models' => [
                'text' => ['default' => 'gemini-3.5-flash-lite'],
            ],
        ],

        'groq' => [
            'driver' => 'groq',
            'key' => env('GROQ_API_KEY'),
        ],
    ],

];
