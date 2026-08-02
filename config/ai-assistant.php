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

    /*
    | When true, writes a timed Copilot flow trace to storage/logs/ai-assistant.log
    | (send → router → capability → provider → tools → reply). Local debugging only.
    */
    'debug' => (bool) env('AI_ASSISTANT_DEBUG', false),

    /*
    | LLM provider for Copilot routing + Database tool loop.
    | - openrouter: OpenAI-compatible Chat Completions (default while Gemini is rate-limited)
    | - gemini: Google Interactions API (GeminiInteractionsClient)
    */
    'provider' => env('AI_ASSISTANT_PROVIDER', 'openrouter'),

    'openrouter' => [
        'api_key' => env('OPENROUTER_API_KEY'),
        'base_url' => env('OPENROUTER_BASE_URL', 'https://openrouter.ai/api/v1'),
        'model' => env('OPENROUTER_MODEL', 'openrouter/free'),
        'timeout' => (int) env('OPENROUTER_TIMEOUT', 60),
        'http_referer' => env('OPENROUTER_HTTP_REFERER', 'https://theralink.local'),
        'app_title' => env('OPENROUTER_APP_TITLE', 'TheraLink Copilot'),
    ],

    /*
    | Gemini Interactions (kept for later — set AI_ASSISTANT_PROVIDER=gemini).
    */
    'gemini' => [
        'api_key' => env('GEMINI_API_KEY'),
        'base_url' => env('GEMINI_BASE_URL', 'https://generativelanguage.googleapis.com/v1beta'),
        'model' => env('GEMINI_MODEL', 'gemini-3.6-flash'),
        'timeout' => (int) env('GEMINI_TIMEOUT', 30),
        'api_revision' => env('GEMINI_API_REVISION', '2026-05-20'),
    ],
];
