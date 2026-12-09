<?php

return [

    // reverb in Docker; null in tests; log is handy for local debugging.
    'default' => env('BROADCAST_CONNECTION', 'null'),

    'connections' => [

        // The PHP app talks to Reverb inside the Docker network (REVERB_HOST/PORT/SCHEME);
        // browsers connect through Nginx (/app, /apps) with the public key only.
        'reverb' => [
            'driver' => 'reverb',
            'key' => env('REVERB_APP_KEY'),
            'secret' => env('REVERB_APP_SECRET'),
            'app_id' => env('REVERB_APP_ID'),
            'options' => [
                'host' => env('REVERB_HOST', 'reverb'),
                'port' => env('REVERB_PORT', 8080),
                'scheme' => env('REVERB_SCHEME', 'http'),
                'useTLS' => env('REVERB_SCHEME', 'http') === 'https',
            ],
            'client_options' => [],
        ],

        'log' => [
            'driver' => 'log',
        ],

        'null' => [
            'driver' => 'null',
        ],

    ],

];
