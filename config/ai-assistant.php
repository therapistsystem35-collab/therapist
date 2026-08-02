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
    | Max Copilot send attempts per therapist per rolling minute.
    | Set 0 to disable. Reject turns count toward this quota.
    */
    'rate_limit_per_minute' => (int) env('AI_ASSISTANT_RATE_LIMIT_PER_MINUTE', 40),

    /*
    | When true, Reject would rephrase templates via LLM (not implemented in V1).
    | V1 always returns RefusalCopy templates regardless of this flag.
    */
    'reject_uses_llm' => (bool) env('AI_ASSISTANT_REJECT_USES_LLM', false),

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
    | Token control: prior chat turns sent into the Database tool loop.
    | Default 1 = last turn only (follow-up expand already injects context when needed).
    */
    'max_history_messages' => (int) env('AI_ASSISTANT_MAX_HISTORY_MESSAGES', 1),
    'max_history_chars_per_message' => (int) env('AI_ASSISTANT_MAX_HISTORY_CHARS', 180),

    /*
    | Truncate free-text / list tool results before echoing them to the model.
    */
    'max_tool_string_chars' => (int) env('AI_ASSISTANT_MAX_TOOL_STRING_CHARS', 240),
    'max_tool_list_items' => (int) env('AI_ASSISTANT_MAX_TOOL_LIST_ITEMS', 8),

    /*
    | Hard caps on model output and final chat bubble length.
    */
    'max_completion_tokens' => (int) env('AI_ASSISTANT_MAX_COMPLETION_TOKENS', 384),
    'max_reply_chars' => (int) env('AI_ASSISTANT_MAX_REPLY_CHARS', 600),

    /*
    | When true, continue-with-tool-results re-sends the *active domain* tool
    | schemas (debug override). Default false — continues send tool JSON only.
    */
    'tool_continue_with_tools' => (bool) env('AI_ASSISTANT_TOOL_CONTINUE_WITH_TOOLS', false),

    /*
    | LLM provider for Copilot routing + Database tool loop.
    | - failover: try providers in failover_order (default Cloudflare → OpenRouter → Gemini)
    | - cloudflare: Cloudflare Workers AI (OpenAI-compatible)
    | - openrouter: OpenRouter Chat Completions
    | - gemini: Google Interactions API
    */
    'provider' => env('AI_ASSISTANT_PROVIDER', 'failover'),

    /*
    | Comma-separated provider keys used when provider=failover.
    | Providers without credentials are skipped automatically.
    */
    'failover_order' => array_values(array_filter(array_map(
        static fn (string $value): string => trim($value),
        explode(',', (string) env('AI_ASSISTANT_FAILOVER_ORDER', 'cloudflare,openrouter,gemini')),
    ))),

    /*
    | Max providers tried per LLM phase when provider=failover (primary + backups).
    */
    'failover_max_providers' => max(1, (int) env('AI_ASSISTANT_FAILOVER_MAX_PROVIDERS', 2)),

    'cloudflare' => [
        'api_key' => env('CLOUDFLARE_AI_API_TOKEN'),
        'account_id' => env('CLOUDFLARE_AI_ACCOUNT_ID'),
        // OpenAI-compatible base is built from account_id unless overridden.
        'base_url' => env('CLOUDFLARE_AI_BASE_URL'),
        'model' => env('CLOUDFLARE_AI_MODEL', '@cf/google/gemma-4-26b-a4b-it'),
        // Extra models tried after the primary on retryable errors (empty = primary only).
        'models' => array_values(array_filter(array_map(
            static fn (string $value): string => trim($value),
            explode(',', (string) env('CLOUDFLARE_AI_MODELS', '')),
        ))),
        'timeout' => (int) env('CLOUDFLARE_AI_TIMEOUT', 60),
        'max_completion_tokens' => (int) env(
            'CLOUDFLARE_AI_MAX_TOKENS',
            (int) env('AI_ASSISTANT_MAX_COMPLETION_TOKENS', 384),
        ),
        'temperature' => (float) env('CLOUDFLARE_AI_TEMPERATURE', 0.2),
    ],

    'openrouter' => [
        'api_key' => env('OPENROUTER_API_KEY'),
        'base_url' => env('OPENROUTER_BASE_URL', 'https://openrouter.ai/api/v1'),
        'model' => env('OPENROUTER_MODEL', 'openrouter/free'),
        'timeout' => (int) env('OPENROUTER_TIMEOUT', 60),
        'http_referer' => env('OPENROUTER_HTTP_REFERER', 'https://theralink.local'),
        'app_title' => env('OPENROUTER_APP_TITLE', 'TheraLink Copilot'),
        'max_completion_tokens' => (int) env(
            'OPENROUTER_MAX_TOKENS',
            (int) env('AI_ASSISTANT_MAX_COMPLETION_TOKENS', 384),
        ),
    ],

    /*
    | Gemini Interactions (set AI_ASSISTANT_PROVIDER=gemini or include in failover).
    */
    'gemini' => [
        'api_key' => env('GEMINI_API_KEY'),
        'base_url' => env('GEMINI_BASE_URL', 'https://generativelanguage.googleapis.com/v1beta'),
        'model' => env('GEMINI_MODEL', 'gemini-3.6-flash'),
        'timeout' => (int) env('GEMINI_TIMEOUT', 30),
        'api_revision' => env('GEMINI_API_REVISION', '2026-05-20'),
    ],
];
