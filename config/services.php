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
    | Which WhatsApp provider sends: "twilio" (Content Templates by SID) or "meta" (WhatsApp
    | Cloud API, templates by name and language). Twilio stays the default until cutover and
    | stays the rollback.
    */
    'whatsapp_provider' => env('WHATSAPP_PROVIDER', 'twilio'),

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
    ],

    'twilio' => [
        'sid' => env('TWILIO_ACCOUNT_SID'),
        'token' => env('TWILIO_AUTH_TOKEN'),
        'from' => env('TWILIO_FROM_NUMBER'),
        'whatsapp_from' => env('TWILIO_WHATSAPP_FROM', 'whatsapp:+14155238886'),
        'whatsapp_activation_template' => env('TWILIO_WHATSAPP_ACTIVATION_TEMPLATE_SID'),
        'whatsapp_login_ready_template' => env('TWILIO_WHATSAPP_LOGIN_READY_TEMPLATE_SID', ''),
        'whatsapp_otp_template' => env('TWILIO_WHATSAPP_OTP_TEMPLATE_SID'),
        'whatsapp_account_locked_template' => env('TWILIO_WHATSAPP_ACCOUNT_LOCKED_TEMPLATE_SID', ''),
        'whatsapp_appointment_reminder_template' => env(
            'TWILIO_WHATSAPP_APPOINTMENT_REMINDER_TEMPLATE_SID',
            '',
        ),
        'whatsapp_appointment_reminder_private_template' => env(
            'TWILIO_WHATSAPP_APPOINTMENT_REMINDER_PRIVATE_TEMPLATE_SID',
            '',
        ),
        'whatsapp_subscription_expiry_template' => env(
            'TWILIO_WHATSAPP_SUBSCRIPTION_EXPIRY_TEMPLATE_SID',
            '',
        ),
        // Off by default: when true, sends carry a status callback URL and Twilio posts delivery receipts.
        'status_callback_enabled' => (bool) env('TWILIO_STATUS_CALLBACK_ENABLED', false),
    ],

    'turnstile' => [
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
        'facebook_url' => env('THERALINK_FACEBOOK_URL', 'https://www.facebook.com/theralink.lb'),
        'social_links' => array_values(array_filter([
            env('THERALINK_LINKEDIN_URL'),
            env('THERALINK_FACEBOOK_URL'),
            env('THERALINK_INSTAGRAM_URL'),
        ], static fn (?string $url): bool => filled($url))),
    ],

];
