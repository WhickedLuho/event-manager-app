<?php

/*
 * The SPA and the API share one origin, so the SPA needs no CORS at all.
 * Only the local Swagger UI (another port) may call the API from a browser.
 * No credentials: the refresh cookie is never sent cross-origin.
 */
return [

    'paths' => ['api/*'],

    'allowed_methods' => ['*'],

    'allowed_origins' => array_filter(explode(',', (string) env('CORS_ALLOWED_ORIGINS', 'http://localhost:8460'))),

    'allowed_origins_patterns' => [],

    'allowed_headers' => ['Accept', 'Authorization', 'Content-Type', 'X-Requested-With'],

    'exposed_headers' => ['Retry-After'],

    'max_age' => 600,

    'supports_credentials' => false,

];
