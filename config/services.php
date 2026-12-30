<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Third Party Services
    |--------------------------------------------------------------------------
    |
    | This file is for storing the credentials for third party services such
    | as Mailgun, Postmark, AWS and more. This file provides the de facto
    | location for this type of information, allowing packages to have
    | a conventional file to locate the various service credentials.
    |
    */

    'postmark' => [
        'key' => env('POSTMARK_API_KEY'),
    ],

    'resend' => [
        'key' => env('RESEND_API_KEY'),
    ],

    'ses' => [
        'key' => env('AWS_ACCESS_KEY_ID'),
        'secret' => env('AWS_SECRET_ACCESS_KEY'),
        'region' => env('AWS_DEFAULT_REGION', 'us-east-1'),
    ],

    'slack' => [
        'notifications' => [
            'bot_user_oauth_token' => env('SLACK_BOT_USER_OAUTH_TOKEN'),
            'channel' => env('SLACK_BOT_USER_DEFAULT_CHANNEL'),
        ],
    ],

    'maps' => [
        // Short link expansion is the application's only outbound call on a
        // location save, so it is kept tight and configurable.
        'short_link_timeout' => (int) env('MAPS_SHORT_LINK_TIMEOUT', 3),
        'short_link_redirects' => (int) env('MAPS_SHORT_LINK_REDIRECTS', 3),
    ],

    /*
    | "whatsapp" uses the existing guarded Meta delivery path. "log" writes
    | messages to the dedicated messages log and is refused in production.
    */
    'message_channel' => env('MESSAGE_CHANNEL', 'whatsapp'),

    /*
    | Comma separated numbers whatsapp:test-template may send to outside local and testing. Empty
    | (the default) means staging and production refuse every number.
    */
    'whatsapp_test_phones' => env('WHATSAPP_TEST_PHONES', ''),

    'meta_whatsapp' => [
        'access_token' => env('META_WA_ACCESS_TOKEN'),
        'phone_number_id' => env('META_WA_PHONE_NUMBER_ID'),
        'waba_id' => env('META_WA_WABA_ID'),
        'api_version' => env('META_WA_API_VERSION', 'v26.0'),
        'verify_token' => env('META_WA_VERIFY_TOKEN'),
        'app_secret' => env('META_APP_SECRET'),
        'base_url' => env('META_WA_BASE_URL', 'https://graph.facebook.com'),
        'timeout' => (int) env('META_WA_TIMEOUT', 15),
        // Seconds to open the connection, inside `timeout`: an unreachable Graph API fails fast, and a failure
        // here is one Meta never saw, so the job's retry is safe.
        'connect_timeout' => (int) env('META_WA_CONNECT_TIMEOUT', 5),
    ],

    'turnstile' => [
        // When false, auth and booking skip the widget and server verification.
        // Use filter_var so TURNSTILE_ENABLED=false is actually false (PHP "(bool) 'false'" is true).
        'enabled' => filter_var(env('TURNSTILE_ENABLED', true), FILTER_VALIDATE_BOOLEAN),
        'site_key' => env('TURNSTILE_SITE_KEY'),
        'secret_key' => env('TURNSTILE_SECRET_KEY'),
    ],

    'whish' => [
        'enabled' => (bool) env('WHISH_ENABLED', false),
        'base_url' => env('WHISH_BASE_URL', 'https://api.whish.money/itel-service/api'),
        'channel' => env('WHISH_CHANNEL'),
        'secret' => env('WHISH_SECRET'),
        'website_url' => env('WHISH_WEBSITE_URL', 'https://theralink.cloud/home'),
        'currency' => env('WHISH_CURRENCY', 'USD'),
        'public_base_url' => env('WHISH_PUBLIC_BASE_URL'),
        'user_agent' => env(
            'WHISH_USER_AGENT',
            'TheraLink/1.0 (https://theralink.cloud; info@theralink.cloud)',
        ),
    ],

    'openai' => [
        'key' => env('OPENAI_API_KEY'),
        'model' => env('OPENAI_MODEL', 'gpt-5.4-mini'),
        'base_url' => env('OPENAI_BASE_URL', 'https://api.openai.com/v1'),
        'log_enabled' => (bool) env('OPENAI_LOG_ENABLED', false),
        'brief_request_limit' => max(1, (int) env('OPENAI_BRIEF_REQUEST_LIMIT', 40)),
    ],

    'typesafe' => [
        'key' => env('TYPESAFE_API_KEY'),
        'model' => env('TYPESAFE_MODEL', 'jev-latest'),
        'base_url' => env('TYPESAFE_BASE_URL', 'https://api.typesafe.ai/v1'),
    ],

    'google' => [
        'site_verification' => env('GOOGLE_SITE_VERIFICATION'),
    ],

    'bing' => [
        'site_verification' => env('BING_SITE_VERIFICATION'),
    ],

    'theralink' => [
        'facebook_url' => filled(env('THERALINK_FACEBOOK_URL'))
            ? env('THERALINK_FACEBOOK_URL')
            : 'https://www.facebook.com/theralink.lb',
        // Empty env values must not wipe defaults (Laravel returns "" when the key exists).
        'social_links' => array_values(array_filter([
            filled(env('THERALINK_LINKEDIN_URL')) ? env('THERALINK_LINKEDIN_URL') : null,
            filled(env('THERALINK_FACEBOOK_URL')) ? env('THERALINK_FACEBOOK_URL') : 'https://www.facebook.com/theralink.lb',
            filled(env('THERALINK_INSTAGRAM_URL')) ? env('THERALINK_INSTAGRAM_URL') : 'https://www.instagram.com/theralink.lb',
        ], static fn (?string $url): bool => filled($url))),
    ],

];
