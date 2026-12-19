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
    | On by default (v1.8). Every public patient, new or returning, proves the
    | phone with a WhatsApp code before review. A new patient's request then
    | holds its place; a returning patient whose file matched is confirmed
    | directly. The env key stays so local and staging can switch it off.
    |
    | Off: no code step and no code is sent. A new patient's request is saved
    | unverified (it holds no capacity) and a returning patient's matched
    | request goes to pending too. Whatever this flag says, a booking is
    | confirmed directly only when the session phone passed a code or the
    | booking comes from the patient portal (CreateBookingRequestAction).
    |
    */

    'otp_enabled' => (bool) env('BOOKING_OTP_ENABLED', true),

    /*
    |---------------------------------------------------------------------------
    | Response window
    |---------------------------------------------------------------------------
    |
    | Hours a pending request waits for the therapist's answer, the default of a
    | new booking_settings row (v1.8: 12, was 24). Rows that exist keep the
    | value they have; the therapist's own number is never rewritten.
    |
    */

    'response_window_hours' => 12,

    /*
    |---------------------------------------------------------------------------
    | Proposed time window
    |---------------------------------------------------------------------------
    |
    | Hours a patient has to answer a time the therapist proposed. The proposal
    | never lasts past the start of the proposed slot.
    |
    */

    'proposal_expiry_hours' => 12,

    // booking_time_proposed: the address in the location line is cut to this many characters so the
    // clinic phone after it survives the WhatsApp variable cap.
    'proposed_address_length' => 120,

    /*
    |---------------------------------------------------------------------------
    | Proposed time: send delay
    |---------------------------------------------------------------------------
    |
    | Minutes between the therapist saving a proposed time and the one WhatsApp
    | to the patient. Every change inside the delay moves the send and replaces
    | the time, so a run of edits sends a single message with the final time.
    |
    */

    'proposal_send_delay_minutes' => 3,

    // A saved proposal whose send time is overdue by more than this many minutes (the queued job was lost, the
    // worker was down) is sent by the catch-up sweep. The send is idempotent per draft version, so it goes once.
    'proposal_send_catchup_minutes' => 2,

    // The "Recently booked" list on the requests sheet: at most this many bookings, decided in the last this many days.
    'recently_booked_limit' => 10,
    'recently_booked_days' => 7,

    /*
    |---------------------------------------------------------------------------
    | Proposed time: messages per request
    |---------------------------------------------------------------------------
    |
    | How many proposal WhatsApp messages one request may send. Drafts replaced
    | before they were sent do not count. After that the therapist can only
    | accept, reject or call the patient.
    |
    */

    'max_proposals_per_request' => 2,

    /*
    |---------------------------------------------------------------------------
    | Booking WhatsApp: spam and cost limits
    |---------------------------------------------------------------------------
    |
    | Booking templates only; the verification code is never counted or held.
    | A message over a limit is held and sent when the window allows, never
    | dropped. A hold that would pass the proposal expiry or the appointment
    | start is not sent at all: the therapist is told to call the patient.
    |
    | whatsapp_template_per_phone_per_hour: booking templates to one number in 60 minutes.
    | whatsapp_booking_per_therapist_per_day: booking templates for one therapist per day (admin is alerted).
    | whatsapp_booking_per_second: booking sends per second on the whatsapp queue.
    |
    */

    'whatsapp_template_per_phone_per_hour' => 3,
    'whatsapp_booking_per_therapist_per_day' => 100,
    'whatsapp_booking_per_second' => 1,

    /*
    |---------------------------------------------------------------------------
    | Test code (local and testing only)
    |---------------------------------------------------------------------------
    |
    | With BOOKING_TEST_OTP=true every booking code is 123456 and nothing is
    | sent. It works only when APP_ENV is local or testing (BookingOtpService);
    | production refuses to boot with the flag on (BookingConfigGuard).
    |
    */

    'test_otp' => (bool) env('BOOKING_TEST_OTP', false),

    /*
    |---------------------------------------------------------------------------
    | Patient booking code (HUS-90)
    |---------------------------------------------------------------------------
    |
    | A returning patient books on the public link with the phone and this
    | code, never the file number. One code per patient account (shared by
    | all of that patient's therapists), random, from characters that cannot
    | be misread (no 0/O, 1/I/L, 2/Z, 5/S, 8/B).
    | Length of new codes; anything below 6 is raised to 6
    | (PatientBookingCode::length). Existing codes keep their length.
    |
    */

    'patient_code_length' => 8,

    /*
    |---------------------------------------------------------------------------
    | Public booking link (HUS-81, spec 5.3)
    |---------------------------------------------------------------------------
    |
    | The therapist's name in Latin letters, then `digits` random digits
    | (rana-haddad-48213907). A name with Arabic or other non-Latin letters, or
    | with fewer than two letters, uses `fallback_name` instead. The name part
    | is cut at a whole word to `name_max` characters. Changing `digits` makes
    | `booking:regenerate-links` move every link again, so leave it.
    |
    */

    /*
    |---------------------------------------------------------------------------
    | Stopped expiry job alert (BookingExpiryWatchdog)
    |---------------------------------------------------------------------------
    |
    | The expiry sweep runs every five minutes. A pending request still past
    | its expiry `overdue_minutes` later, or (heartbeat only) no sweep for that
    | long, is reported as booking.expiry_job_stopped, at most once every
    | `report_every_minutes`.
    |
    */

    'expiry_watchdog' => [
        'overdue_minutes' => 15,
        'report_every_minutes' => 60,
    ],

    'link' => [
        'digits' => 8,
        'name_max' => 32,
        'fallback_name' => 'therapist',
    ],

    // WhatsApp updates to the patient (accepted, rejected, expired, changed, cancelled). Turn on only
    // after the booking_* templates are approved in WhatsApp Manager (docs/whatsapp-booking-templates.md).
    'patient_updates' => (bool) env('BOOKING_PATIENT_UPDATES', false),

    // A changed or cancelled notice waits this long and sends only the final state; inside the urgent
    // hours before the appointment it goes at once.
    'notice_delay_minutes' => 5,
    'notice_urgent_hours' => 2,
    // The therapist's email about a patient's own changes waits this long after the last one; the same patient's
    // bookings changed inside it share one email.
    'therapist_email_quiet_minutes' => 5,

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
    | one selected first on the phone step. Production refuses to boot with
    | otp_enabled on and '*' here (BookingConfigGuard).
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
    | Patient booking code hash key
    |---------------------------------------------------------------------------
    |
    | HMAC-SHA256 secret for `users.booking_code_hash`, the lookup copy of the
    | account booking code. Its own key, never APP_KEY and never another
    | booking key, and there is no fallback: a missing value fails loudly.
    | Rotating it invalidates every code hash (regenerate each code after).
    |
    */

    'code_hash_key' => env('BOOKING_CODE_HASH_KEY'),

    /*
    |---------------------------------------------------------------------------
    | Support contact shown beside "Lost your code?"
    |---------------------------------------------------------------------------
    |
    | Empty means config('contact.phone_e164') / config('contact.to_email')
    | (resolved at read time by BookingSupport).
    |
    */

    'support_whatsapp' => env('BOOKING_SUPPORT_WHATSAPP'),

    'support_email' => env('BOOKING_SUPPORT_EMAIL'),

    /*
    |---------------------------------------------------------------------------
    | Link statistics
    |---------------------------------------------------------------------------
    |
    | The Booking tab counts people, not page loads: one row per visitor per
    | practice month. Only HMAC-SHA256 hashes under `salt` are stored, never an
    | IP, a user agent or the raw visitor id. `salt` is its own secret (env
    | only); when it is empty nothing is counted and the public page still works.
    |
    | `bot_user_agents` are case insensitive regex fragments. WhatsApp and
    | Instagram are anchored at the start on purpose: their link preview
    | fetchers begin with that name, while a person in Instagram's in-app
    | browser has "Instagram 312.0..." late in the string and must count.
    | `bot_pattern` is the generic crawler and script check.
    |
    */

    'stats' => [
        'salt' => env('BOOKING_STATS_SALT'),
        'visitor_cookie' => 'tl_bv',
        'visitor_cookie_days' => 30,
        'min_visits_for_conversion' => 20,
        'bot_user_agents' => [
            '^WhatsApp/',
            'facebookexternalhit',
            'Facebot',
            '^Instagram',
            'Twitterbot',
            'Slackbot',
            'TelegramBot',
            'Discordbot',
            'LinkedInBot',
            'Googlebot',
            'bingbot',
        ],
        'bot_pattern' => '/bot|crawl|spider|slurp|facebookexternalhit|whatsapp\/|preview|headless|lighthouse|pingdom|uptime|monitor|curl\/|wget|python-requests|httpclient|okhttp|go-http-client|java\/|libwww|scrapy|postman/i',
    ],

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
    | Manage link lifetime (spec 13.3)
    |---------------------------------------------------------------------------
    |
    | How many days the patient's manage link keeps answering once the booking
    | is over. A request that never became an appointment: this many days after
    | it was decided (rejected, expired, voided or cancelled). An appointment:
    | this many days after it ends, read from the appointment on the practice
    | clock. A cancelled appointment: this many days after the cancel or after
    | the end, whichever is later. A pending request lives until it is decided.
    | After that the link shows the same "not active" page as an unknown link.
    |
    */

    'manage_link_days' => 7, // days the manage link answers after a decision, an appointment's end or a cancel

    /*
    |---------------------------------------------------------------------------
    | No-show window (spec 14.2, edge 40)
    |---------------------------------------------------------------------------
    |
    | An online booked appointment marked missed within this many days after
    | its end records a strike. Marked missed later, it changes status only.
    |
    */

    'strike_window_days' => 7, // days after an online appointment's end in which a missed mark records a strike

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

    // Wrong codes per phone per hour, across all its codes; past it no code is checked until the hour passes.
    'otp_wrong_per_phone_per_hour' => 5,

    'verified_session_minutes' => 30,

    'otp_resend_cooldown_seconds' => 60,

    /*
    |---------------------------------------------------------------------------
    | Rate limits (spec 15.2)
    |---------------------------------------------------------------------------
    |
    | Enforced by the Actions through BookingRateLimits, because the patient
    | portal calls them from its own API actions, where route throttles never run.
    |
    | "Created" limits count requests and bookings that were actually made. A
    | submit takes its place in the counter first and gives it back when it
    | ends in anything but a created request, so concurrent submits cannot
    | overshoot a limit. The attempts limit counts every submit that gets past
    | the form checks, whatever its outcome.
    |
    | The hourly OTP and file-match limits count sends and failures.
    |
    | Every per IP limit is generous: in Lebanon many phones share one
    | carrier NAT address, so one IP can be a whole neighbourhood. The per phone limits stay tight and fixed; they are
    | what actually stops one person.
    |
    | Why the IP numbers are not smaller (decision of v1.8): mobile networks in
    | Lebanon put many subscribers behind a few shared IPs. 180 slot listings a
    | minute, 90 submits an hour and 30 created requests a day per IP keep a
    | whole neighbourhood booking while the per phone and per code limits below
    | stop one person. A single digit IP limit would lock out real patients.
    |
    */

    'submit_created_per_ip_per_day' => 30, // per IP per day, was 10 (carrier NAT)

    'submit_per_phone_per_day' => 5,

    'submit_attempts_per_ip_per_hour' => 90, // per IP per hour, was 30

    'otp_per_phone_per_hour' => 3,

    'otp_per_phone_per_day' => 6,

    'otp_per_ip_per_hour' => 10,

    'slots_per_ip_per_minute' => 180, // per IP per minute, was 60

    'manage_per_ip_per_minute' => 30,

    'file_match_fails_per_phone_per_hour' => 5,

    'file_match_fails_per_ip_per_hour' => 30, // per IP per hour, was 10

    /*
    | Route level backstop on every public booking page, per IP per minute. It sits
    | ahead of the Action limits and is generous on purpose: a real patient moving
    | through the flow makes a few requests a minute.
    |
    | `slots_per_ip_per_minute` above is one bucket for every page that runs the
    | availability engine: the landing page, the location step, the date and time
    | step and the times under the calendar. The backstop stays above it, so
    | the slot listing limit is the one a busy shared IP meets first.
    */

    'route_throttle_per_minute' => 240, // per IP per minute, was 120; stays above slots_per_ip_per_minute

    /*
    |---------------------------------------------------------------------------
    | Link pause (spec 15.2, edge 33)
    |---------------------------------------------------------------------------
    |
    | When this many live pending requests wait on one link, new patient
    | requests are paused: the landing page shows "not accepting new requests
    | right now" on the new patient path and a new patient submit is refused.
    | Verified returning patients and the patient portal still book directly,
    | because they add no pending request. The therapist gets one in-app notice
    | per pause, at most once every `link_pause_notice_hours`.
    |
    */

    'link_pause_at' => 30, // waiting requests on one link that pause new patient requests

    'link_pause_notice_hours' => 6, // at most one paused-link notice to the therapist per this many hours

    /*
    |---------------------------------------------------------------------------
    | "This time was just taken" (spec 7.2 step 3.1, edge 42)
    |---------------------------------------------------------------------------
    |
    | How many other times the screen offers: the free times that day nearest
    | to the one asked for, earlier or later, then the next days.
    |
    */

    'taken_alternatives' => 3, // free times offered on the "This time was just taken" screen

    /*
    |---------------------------------------------------------------------------
    | Accept dialog (spec 10.4, 11.1 step 4)
    |---------------------------------------------------------------------------
    |
    | How many of this therapist's files a request's phone reaches are offered
    | to book for, how many of their names the pending row's hint shows, and
    | how long the optional note on a dependent's relationship may be.
    |
    */

    'accept_files_listed' => 10, // files a phone reaches that the accept dialog lists

    'sheet_owner_names_shown' => 3, // patient names shown in the pending sheet's owner hint

    'relationship_note_max_length' => 40, // characters in the optional note next to a dependent's relationship

    /*
    |---------------------------------------------------------------------------
    | Pending request nudges (Part C, C2)
    |---------------------------------------------------------------------------
    |
    | In-app notices to the therapist, never an email. `expiry_nudge_enabled`:
    | once per request, when less than `expiry_nudge_minutes` are left before
    | it expires, from the 5 minute ExpireBookingRequestsJob. The request's
    | `nudged_at` records it, so the notice survives a cache flush and a
    | second run of the sweep says nothing again. `notify_expired`: when a
    | request expires unanswered, after the expiry commits, whichever path
    | closed it.
    |
    */

    'expiry_nudge_enabled' => true, // in-app notice once per request before it expires

    'expiry_nudge_minutes' => 120, // minutes left before expiry that trigger the notice

    'notify_expired' => true, // in-app notice when a request expires unanswered

    /*
    |---------------------------------------------------------------------------
    | Pending sheet and calendar placeholders (spec 10)
    |---------------------------------------------------------------------------
    |
    | Seconds between two checks for new or answered requests while the
    | Appointments page is open. A change redraws the calendar, so a new
    | request's faded placeholder shows without a reload. The page also checks
    | as soon as its tab is shown again. A row is highlighted when less than
    | `sheet_expires_soon_minutes` are left before it expires.
    |
    */

    'sheet_poll_seconds' => 30, // at least 10; a change redraws the calendar

    'sheet_expires_soon_minutes' => 120, // highlight a row with less than this left

];
