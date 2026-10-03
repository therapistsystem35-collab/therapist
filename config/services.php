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
    | How app messages leave the system: "whatsapp" sends through Twilio, "log"
    | writes them to the "messages" log channel (staging only, refused in
    | production by AutomationServiceProvider). Spec 12.3.2.
    */
    'message_channel' => env('MESSAGE_CHANNEL', 'whatsapp'),

    'twilio' => [
        'sid' => env('TWILIO_ACCOUNT_SID'),
        'token' => env('TWILIO_AUTH_TOKEN'),
        'from' => env('TWILIO_FROM_NUMBER'),
        'whatsapp_from' => env('TWILIO_WHATSAPP_FROM', 'whatsapp:+14155238886'),
        'whatsapp_activation_template' => env('TWILIO_WHATSAPP_ACTIVATION_TEMPLATE_SID'),
        'whatsapp_login_ready_template' => env('TWILIO_WHATSAPP_LOGIN_READY_TEMPLATE_SID', ''),
        'whatsapp_otp_template' => env('TWILIO_WHATSAPP_OTP_TEMPLATE_SID'),
        // Online booking phone verification: WhatsApp Authentication templates,
        // {{1}} = the code (body and copy code button). One per language; never
        // the password reset template above.
        'whatsapp_booking_otp_template_en' => env('TWILIO_WHATSAPP_BOOKING_OTP_TEMPLATE_SID_EN', ''),
        'whatsapp_booking_otp_template_ar' => env('TWILIO_WHATSAPP_BOOKING_OTP_TEMPLATE_SID_AR', ''),
        // Online booking patient messages (spec 12.1). One template per message and language, env driven and
        // empty by default: nothing is sent until Meta approves the templates and the SIDs are set. With
        // MESSAGE_CHANNEL=log the messages are only logged, so staging works without them.
        'whatsapp_booking_request_received_template_en' => env('TWILIO_WHATSAPP_BOOKING_REQUEST_RECEIVED_TEMPLATE_SID_EN', ''),
        'whatsapp_booking_request_received_template_ar' => env('TWILIO_WHATSAPP_BOOKING_REQUEST_RECEIVED_TEMPLATE_SID_AR', ''),
        'whatsapp_booking_accepted_template_en' => env('TWILIO_WHATSAPP_BOOKING_ACCEPTED_TEMPLATE_SID_EN', ''),
        'whatsapp_booking_accepted_template_ar' => env('TWILIO_WHATSAPP_BOOKING_ACCEPTED_TEMPLATE_SID_AR', ''),
        'whatsapp_booking_rejected_template_en' => env('TWILIO_WHATSAPP_BOOKING_REJECTED_TEMPLATE_SID_EN', ''),
        'whatsapp_booking_rejected_template_ar' => env('TWILIO_WHATSAPP_BOOKING_REJECTED_TEMPLATE_SID_AR', ''),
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
        'social_links' => array_values(array_filter([
            env('THERALINK_LINKEDIN_URL'),
            env('THERALINK_FACEBOOK_URL'),
            env('THERALINK_INSTAGRAM_URL'),
        ], static fn (?string $url): bool => filled($url))),
    ],

];
