<?php

declare(strict_types=1);

return [

    /*
    |---------------------------------------------------------------------------
    | Feature flag
    |---------------------------------------------------------------------------
    |
    | Master switch for the whole online booking feature (spec 12.3.1).
    | Off everywhere by default; staging turns it on first. There is no Pennant in this project and a
    | single boolean does not justify adding it, so this follows the existing
    | env-driven pattern (WHISH_ENABLED, PULSE_ENABLED).
    |
    | Guards the public /book and /booking routes and the Booking settings tab.
    |
    */

    'enabled' => env('BOOKING_ENABLED', false),

    /*
    |---------------------------------------------------------------------------
    | Phone verification by code (spec 7.4, decision 25)
    |---------------------------------------------------------------------------
    |
    | Off by default: no code step, no code is sent, and a new patient's
    | request is saved unverified (it holds no capacity). On: a new patient
    | proves the phone with a WhatsApp code before review, and that request
    | holds its place. Returning patients use their file number either way.
    |
    */

    'otp_enabled' => (bool) env('BOOKING_OTP_ENABLED', false),

    /*
    |---------------------------------------------------------------------------
    | Allowed country codes
    |---------------------------------------------------------------------------
    |
    | ISO 3166-1 alpha-2 codes a booking phone may belong to (spec 7.2.4.2).
    | Deliberately narrow: it keeps spam and, with codes on, OTP pumping to
    | premium numbers abroad out (spec 15.1, 19.20). Validated at the booking
    | boundary by BookingPhoneService.
    |
    */

    'allowed_country_codes' => ['LB'],

    /*
    |---------------------------------------------------------------------------
    | Phone hash key
    |---------------------------------------------------------------------------
    |
    | HMAC-SHA256 secret for `phone_hash` on the booking tables (spec 15.4.3,
    | decision 8). Note the recon correction: patient phones are plain text with
    | an indexed `users.phone_normalized`, so this is NOT a workaround for
    | encrypted phone columns. It exists so booking rows for people who may never
    | become patients do not carry a reachable phone number, and it is defined
    | over PhoneE164Normalizer::comparable() so one phone yields one hash.
    |
    | Separate from APP_KEY on purpose: rotating APP_KEY must not silently
    | invalidate every strike and blocklist entry.
    |
    */

    'phone_hash_key' => env('BOOKING_PHONE_HASH_KEY'),

    /*
    |---------------------------------------------------------------------------
    | Manage link key
    |---------------------------------------------------------------------------
    |
    | HMAC-SHA256 secret the patient's manage link token is derived from
    | (spec 13.2). Its own key on purpose: never APP_KEY, and there is no
    | fallback to it, so a missing value fails loudly instead of quietly
    | weakening the links. Rotating it changes the token of every request from
    | then on; links already handed out keep working because only their hash is
    | stored, but a link derived later for an older request no longer
    | matches.
    |
    */

    'manage_token_key' => env('BOOKING_MANAGE_TOKEN_KEY'),

    /*
    |---------------------------------------------------------------------------
    | Phone verification codes (spec 7.4, 16.8), only with otp_enabled
    |---------------------------------------------------------------------------
    |
    | One-time codes are 6 digits, stored hashed, and die after the TTL or the
    | attempt limit. A verified phone stays verified for this many minutes in
    | the patient's session, bound to one therapist. The resend cooldown is per
    | phone, on top of the hourly send limits in BookingRateLimits.
    |
    */

    'otp_ttl_minutes' => 5,

    'otp_max_attempts' => 5,

    'verified_session_minutes' => 30,

    'otp_resend_cooldown_seconds' => 60,

];
