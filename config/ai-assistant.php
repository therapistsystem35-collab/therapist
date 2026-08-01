<?php

declare(strict_types=1);

return [
    'enabled' => env('AI_ASSISTANT_ENABLED', false),

    /*
    | When true, the physio chat widget mounts only if the therapist has an
    | active AI add-on. Set false locally to iterate on UI without billing.
    */
    'require_addon' => env('AI_ASSISTANT_REQUIRE_ADDON', true),

    /*
    | Minimum confidence from the Gemini router before accepting a non-reject
    | capability. Below this, the orchestrator falls back to Reject.
    */
    'min_route_confidence' => (float) env('AI_ASSISTANT_MIN_ROUTE_CONFIDENCE', 0.5),

    'gemini' => [
        'api_key' => env('GEMINI_API_KEY'),
        'base_url' => env('GEMINI_BASE_URL', 'https://generativelanguage.googleapis.com/v1beta'),
        'model' => env('GEMINI_MODEL', 'gemini-3.6-flash'),
        'timeout' => (int) env('GEMINI_TIMEOUT', 30),
        'api_revision' => env('GEMINI_API_REVISION', '2026-05-20'),
    ],
];
