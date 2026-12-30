<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Default Broadcaster
    |--------------------------------------------------------------------------
    |
    | This option controls the default broadcaster that will be used by the
    | framework when an event needs to be broadcast. You may set this to
    | any of the connections defined in the "connections" array below.
    |
    | Supported: "reverb", "pusher", "ably", "redis", "log", "null"
    |
    */

    'default' => env('BROADCAST_CONNECTION', 'null'),

    /*
    |--------------------------------------------------------------------------
    | Broadcast Connections
    |--------------------------------------------------------------------------
    |
    | Here you may define all of the broadcast connections that will be used
    | to broadcast events to other systems or over WebSockets. Samples of
    | each available type of connection are provided inside this array.
    |
    */

    'connections' => [

        'reverb' => [
            'driver' => 'reverb',
            'key' => env('REVERB_APP_KEY'),
            'secret' => env('REVERB_APP_SECRET'),
            'app_id' => env('REVERB_APP_ID'),
            'options' => [
                // Server-side publish target. Browser Echo uses the echo block below.
                // Local Docker: REVERB_BROADCAST_HOST=reverb, REVERB_BROADCAST_PORT=8080.
                'host' => env('REVERB_BROADCAST_HOST', env('REVERB_HOST')),
                'port' => env('REVERB_BROADCAST_PORT', env('REVERB_PORT', 443)),
                'scheme' => env('REVERB_BROADCAST_SCHEME', env('REVERB_SCHEME', 'https')),
                'useTLS' => env('REVERB_BROADCAST_SCHEME', env('REVERB_SCHEME', 'https')) === 'https',
            ],
            'client_options' => [
                // Guzzle client options: https://docs.guzzlephp.org/en/stable/request-options.html
                // Events broadcast now, inside the request: a hung Reverb may hold it a few seconds at most
                // (Laravel's defaults are 10 s connect, 30 s total). Reverb is on the same Docker network.
                'connect_timeout' => (float) env('REVERB_BROADCAST_CONNECT_TIMEOUT', 2),
                'timeout' => (float) env('REVERB_BROADCAST_TIMEOUT', 3),
            ],
        ],

        'pusher' => [
            'driver' => 'pusher',
            'key' => env('PUSHER_APP_KEY'),
            'secret' => env('PUSHER_APP_SECRET'),
            'app_id' => env('PUSHER_APP_ID'),
            'options' => [
                'cluster' => env('PUSHER_APP_CLUSTER'),
                'host' => env('PUSHER_HOST') ?: 'api-'.env('PUSHER_APP_CLUSTER', 'mt1').'.pusher.com',
                'port' => env('PUSHER_PORT', 443),
                'scheme' => env('PUSHER_SCHEME', 'https'),
                'encrypted' => true,
                'useTLS' => env('PUSHER_SCHEME', 'https') === 'https',
            ],
            'client_options' => [
                // Guzzle client options: https://docs.guzzlephp.org/en/stable/request-options.html
            ],
        ],

        'ably' => [
            'driver' => 'ably',
            'key' => env('ABLY_KEY'),
        ],

        'log' => [
            'driver' => 'log',
        ],

        'null' => [
            'driver' => 'null',
        ],

    ],

    /*
    | Browser Echo/Reverb options. The SPA reads this at request time.
    */
    'echo' => [
        'broadcaster' => 'reverb',
        'key' => env('REVERB_APP_KEY'),
        'wsHost' => env('REVERB_HOST'),
        'wsPort' => env('REVERB_PORT', 80),
        'wssPort' => env('REVERB_PORT', 443),
        'authEndpoint' => '/broadcasting/auth',
        'disableStats' => true,
        'encrypted' => env('REVERB_SCHEME', 'https') === 'https',
        'forceTLS' => env('REVERB_SCHEME', 'https') === 'https',
        'enabledTransports' => ['ws', 'wss'],
    ],

];
