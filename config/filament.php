<?php

declare(strict_types=1);

/**
 * Filament panel support config — Echo/Reverb for realtime inbox updates.
 *
 * Only the broadcasting.echo block is required for this feature; remaining
 * keys mirror Filament defaults so publishing the full file stays forward-compatible.
 */
return [

    'broadcasting' => [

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

    ],

    'default_filesystem_disk' => env('FILAMENT_FILESYSTEM_DISK', 'public'),

    'file_generation' => [
        'flags' => [],
    ],

    'assets_path' => null,

    'cache_path' => base_path('bootstrap/cache/filament'),

    'livewire_loading_delay' => 'default',

    'system_route_prefix' => 'filament',

];
