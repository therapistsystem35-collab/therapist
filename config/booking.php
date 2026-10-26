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
    | ISO 3166-1 alpha-2 codes a booking phone may belong to (spec 7.2.4.2), as
    | a comma list in BOOKING_ALLOWED_COUNTRIES, or '*' for every country
    | libphonenumber knows (the default: patients abroad can book). A narrow list
    | keeps spam and, with codes on, OTP pumping to premium numbers abroad out
    | (spec 15.1, 19.20); the code rate limits still apply with '*'. Validated
    | at the booking boundary by BookingPhoneService. `default_country` is the
    | one selected first on the phone step.
    |
    */

    'allowed_country_codes' => (static function (): array|string {
        $value = trim((string) env('BOOKING_ALLOWED_COUNTRIES', '*'));

        return $value === '*' ? '*' : array_values(array_filter(array_map('trim', explode(',', strtoupper($value)))));
    })(),

    'default_country' => strtoupper((string) env('BOOKING_DEFAULT_COUNTRY', 'LB')),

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
    | invalidate every strike entry.
    |
    */

    'phone_hash_key' => env('BOOKING_PHONE_HASH_KEY'),

    /*
    |---------------------------------------------------------------------------
    | IP hash key
    |---------------------------------------------------------------------------
    |
    | HMAC-SHA256 secret for `ip_hash` on `booking_requests` and for the IP
    | part of every booking rate limit key. A plain SHA-256 of an IPv4 address
    | can be reversed by trying all 4 billion addresses; the key stops that.
    | Its own key, never APP_KEY and never the phone key, and there is no
    | fallback: a missing value fails loudly. Rotating it resets the counters
    | once and leaves stored `ip_hash` values readable as opaque strings.
    |
    */

    'ip_hash_key' => env('BOOKING_IP_HASH_KEY'),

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

    /*
    |---------------------------------------------------------------------------
    | Rate limits (spec 15.2)
    |---------------------------------------------------------------------------
    |
    | Enforced by the Actions through BookingRateLimits, because the patient
    | portal calls them from Livewire, where route throttles never run.
    |
    | "Created" limits count requests and bookings that were actually made. A
    | submit takes its place in the counter first and gives it back when it
    | ends in anything but a created request, so concurrent submits cannot
    | overshoot a limit. The attempts limit counts every submit that gets past
    | the form checks, whatever its outcome.
    |
    | The hourly OTP and file-match limits count sends and failures.
    |
    */

    'submit_created_per_ip_per_day' => 10,

    'submit_per_phone_per_day' => 5,

    'submit_attempts_per_ip_per_hour' => 30,

    'otp_per_phone_per_hour' => 3,

    'otp_per_phone_per_day' => 6,

    'otp_per_ip_per_hour' => 10,

    'slots_per_ip_per_minute' => 60,

    'manage_per_ip_per_minute' => 30,

    'file_match_fails_per_phone_per_hour' => 5,

    'file_match_fails_per_ip_per_hour' => 10,

    /*
    | Route level backstop on every public booking page, per IP per minute. It sits
    | ahead of the Action limits and is generous on purpose: a real patient moving
    | through the flow makes a few requests a minute.
    */

    'route_throttle_per_minute' => 120,

];
