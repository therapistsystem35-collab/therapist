<?php

declare(strict_types=1);

return [
    'contact_inbox' => env('CONTACT_INBOX_ADDRESS', ''),

    /*
    |--------------------------------------------------------------------------
    | Rate limits
    |--------------------------------------------------------------------------
    |
    | Production defaults match historical throttle:60,1 / Livewire helpers.
    | phpunit.xml lowers these in testing so rate-limit Feature tests stay
    | meaningful without dozens of Livewire/HTTP round-trips.
    |
    */
    'rate_limits' => [
        'admin_patient_search_per_minute' => (int) env('THERALINK_ADMIN_PATIENT_SEARCH_RATE_LIMIT', 60),
        'exercises_api_per_minute' => (int) env('THERALINK_EXERCISE_API_RATE_LIMIT', 60),
        // When set, caps ExerciseRateLimiter::attemptLivewire() maxAttempts in any env.
        // Leave null/empty in production; phpunit.xml sets a small cap for tests.
        'livewire_per_minute_cap' => env('THERALINK_LIVEWIRE_RATE_LIMIT_CAP'),
        // React SPA JSON API (routes/api.php), per user (or IP when signed out).
        'api_per_minute' => (int) env('THERALINK_API_RATE_LIMIT', 300),
    ],

    /*
    |--------------------------------------------------------------------------
    | Real-user monitoring (Web Vitals)
    |--------------------------------------------------------------------------
    |
    | First-party beacon from Admin/Physio/Patient shells → POST /rum/web-vitals
    | → Log::channel('rum'). No SaaS vendor; CSP connect-src 'self' is enough.
    |
    */
    'rum' => [
        'enabled' => (bool) env('THERALINK_RUM_ENABLED', true),
        'sample_rate' => max(0.0, min(1.0, (float) env('THERALINK_RUM_SAMPLE_RATE', 1.0))),
    ],

];
