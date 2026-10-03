# Online Booking T4 manifest (phone, OTP and anti abuse)

Every file T4 created or modified. No file was deleted. Nothing is committed.
SHARED = also changed by the uncommitted Admin Analytics work. Checked against `git diff` on 2026-10-03: every diff hunk in the files below is T4's own, so nothing is marked SHARED.

## Modified (8)
- `composer.json` — one line: `"giggsey/libphonenumber-for-php": "^9.0"`
- `composer.lock` — adds `giggsey/libphonenumber-for-php` and its required dependency `giggsey/locale`, plus the content hash. No other package changed.
- `config/booking.php` — `otp_ttl_minutes`, `otp_max_attempts`, `verified_session_minutes`, `otp_resend_cooldown_seconds`
- `config/services.php` — `message_channel` from `MESSAGE_CHANNEL`, default `whatsapp`; `twilio.whatsapp_booking_otp_template_en` and `_ar`
- `config/logging.php` — new `messages` daily channel
- `.env.example` — `MESSAGE_CHANNEL=whatsapp` with a one line comment; `TWILIO_WHATSAPP_BOOKING_OTP_TEMPLATE_SID_EN` and `_AR`, empty
- `app/Domains/Automation/AutomationServiceProvider.php` — binds `IMessageChannel` by config, refuses `log` in production at boot
- `app/Domains/Booking/BookingServiceProvider.php` — binds the three T4 repositories, defines the `booking-otp-send`, `booking-slots` and `booking-submit` limiters

## Created
Booking domain, `app/Domains/Booking/`:
- `Actions/SendBookingOtpAction.php`, `Actions/VerifyBookingOtpAction.php`
- `DTO/SendBookingOtpData.php`, `DTO/SendBookingOtpResult.php`, `DTO/VerifyBookingOtpResult.php`
- `Exceptions/InvalidBookingPhoneException.php`, `Exceptions/BookingOtpDeliveryException.php`
- `Interface/IBookingOtpRepository.php`, `Interface/IStrikeRepository.php`, `Interface/IBlocklistRepository.php`
- `Jobs/SendBookingOtpJob.php`
- `Repositories/BookingOtpRepository.php`, `Repositories/StrikeRepository.php`, `Repositories/BlocklistRepository.php`
- `Services/BookingPhoneService.php`, `Services/BookingOtpService.php`, `Services/BookingOpenGate.php`
- `Support/BookingPhone.php`, `Support/VerifiedPhone.php`, `Support/BookingRateLimits.php`, `Support/BookingOtpTemplate.php`

Automation domain:
- `app/Domains/Automation/Channels/LogMessageChannel.php`

Console:
- `app/Console/Commands/BookingTestOtpCommand.php` (`booking:test-otp`, refuses production)

Tests, `tests/Feature/Domains/Booking/`:
- `BookingPhoneServiceTest.php`, `BookingOtpSendTest.php`, `BookingOtpVerifyTest.php`, `BookingOtpDeliveryTest.php`
- `Support/OtpTestHelpers.php`

Docs:
- `docs/najdi/specs/online-booking-t4-manifest.md` (this file)

## Review fixes (after approval)
- Booking never uses the password reset template. The SID comes from `services.twilio.whatsapp_booking_otp_template_{en,ar}`, chosen by the app locale during the patient's request (unsupported locales use `en`) and carried by the job. If the SID for that locale is empty and the channel is not `log`, the send returns `unavailable` and reports `booking.otp_template_missing` once per locale per hour. A missing Arabic SID does not fall back to English.
- Lebanese mobile override: for LB only, when libphonenumber rejects a number that matches the project's Lebanese mobile rules (70, 71, 76, 78, 79, 81, and 03, on the `comparable()` form), it is accepted with the same E.164, comparable and hash. Landline shapes (01, 04 to 09) are rejected as `not_mobile`.

## Not touched
No migration, model or enum. No T1 to T3 file other than `BookingServiceProvider.php`. No analytics file. No cross-domain allowlist key was needed.

## Local only
`.env` was not changed for T4 (`MESSAGE_CHANNEL` is unset there, so it defaults to `whatsapp`).
