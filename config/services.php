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
    ],

    'turnstile' => [
        'site_key' => env('TURNSTILE_SITE_KEY'),
        'secret_key' => env('TURNSTILE_SECRET_KEY'),
    ],

];
