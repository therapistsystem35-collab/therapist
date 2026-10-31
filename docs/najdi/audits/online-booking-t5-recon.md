# Online Booking T5 Recon: Public Booking Flow

Date: 2026-10-04. Branch `booking-appointment`. Spec v1.2.1 sections 7, 7.3, 15.1 and the T5 row of section 24. T4 (phone, OTP) and T6 (`CreateBookingRequestAction`) are done and committed.

## Inputs

1. Slug in the URL: live slug (`booking_settings.slug`), retired slug (`booking_slug_history`, mode `redirect` or `dead`).
2. `AvailabilityService` for dates and slots, `SendBookingOtpAction` and `VerifyBookingOtpAction` for the phone, `BookingOtpService::isVerified()` for the verified session, `ReturningPatientMatcher` for masked names, `CreateBookingRequestAction` for the submit.
3. `tl_locale` cookie and `PublicLocale` for language. Turnstile widget components already exist (`x-turnstile-scripts`, `x-turnstile-widget`).

## Design

1. Routes live outside the `{locale}` prefix at `/book/{slug}/...`, in `routes/web.php`, behind a new middleware `BookingPublicPage`. It returns 404 when `BOOKING_ENABLED` is off, sets the locale from the cookie (a `?lang=en|ar` query switches it and rewrites the cookie), shares `locale` and `direction` with the views, and adds `X-Robots-Tag: noindex, nofollow`, `Referrer-Policy: no-referrer` and `Cache-Control: no-store, private`.
2. Plain server rendered pages, one URL per step, state in the session through `BookingFlowState` (keyed per therapist). Back navigation keeps entered data. No Livewire: the flow has no live updates, and a plain form survives in-app browsers.
3. Steps: landing (patient type), location (skipped when one), date and time, phone and code, identity, review, done. Spec step 6 (intake) is T13 and is not built.
4. Slug handling: `ResolveBookingLinkAction` returns active, redirect (301 to the current slug, path kept) or inactive (reset link, unknown slug, any other case: the same "link no longer active" page, status 404, so a retired slug cannot be told from a random one). A therapist with booking off or locked out gets the "not accepting online bookings" page with the clinic phone.
5. Returning flow: after the code is verified, `ReturningPatientMatcher::candidatesFor()` gives masked names. "Someone new" and "no candidates" both switch the patient type to new, then the slot is re-validated for the new duration (spec 7.2 step 5.3, edge 17). If it no longer fits the patient goes back to the time step with a message.
6. Submit calls `CreateBookingRequestAction`. Every result maps to a screen with a next step (table in the controller docblock and in the tests).
7. The idempotency key is made when the review screen is first shown and kept in the session, so a refresh or double click replays. The first result (including the plain manage token) is kept in the session under that key, so a replay can show the same done screen. The token is shown once on the done page. The manage page itself is T9, so the link 404s until then.
8. The honeypot field is `website`, hidden by CSS and `tabindex=-1`, same pattern as the contact form.

## Decisions

1. **Styling: a plain stylesheet, not Tailwind.** The brief says Blade plus Tailwind. Tailwind here is built by Vite (`@tailwindcss/vite`) and `public/build` is not tracked, so a Tailwind entry would make every render of the page depend on a build artifact that tests, a fresh clone and CI do not have. The existing public pages use static files under `public/css`. T5 follows that: `public/css/booking/booking.css`, mobile first, logical properties (`margin-inline`, `padding-inline`, `text-align: start`) so RTL needs no second stylesheet. Switching to Tailwind later is a CSS only change.
2. **Phone input: one field.** Local numbers (71 123 456) or international (+961...) are parsed by `BookingPhoneService` with default region LB. The allowed country list is one country today, so no country picker. The page says which numbers are accepted.
3. **No therapist photo.** `users` has no photo column. The landing page shows initials.
4. **Cancellation policy line** on the review screen uses the therapist's `cancel_cutoff_hours`.
5. **Language switch** is a link with `?lang=`, not a POST, so it works with no JavaScript.
6. Strings are in `lang/en/booking.php` and `lang/ar/booking.php`. The Arabic text is written by me and needs a native review before launch (T14 pass).

## Files

New: `ResolveBookingLinkAction`, `BookingLinkResolution`, `BookingPublicPageService`, `BookingFlowState`, `BookingPublicController`, `BookingPublicPage` middleware, views under `resources/views/booking/`, `public/css/booking/booking.css`, lang files, tests. Changed: `routes/web.php`, `IBookingSettingsRepository` (+ `findBySlug`), `BookingServiceProvider`.

## Risks

1. Turnstile script blocks nothing on the server: the server check is the real gate. The widget disables the submit button until solved, which also means a test environment without the widget cannot click through in a browser. Tests post directly.
2. No real browser here, so layout is checked by rendering tests and reading the markup, not by eye. Alpine is not used, so the jsdom harness is not needed.
3. Arabic copy quality.
