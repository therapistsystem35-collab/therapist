# Online Appointment Booking: Feature Spec

Version 1.11, 2026-12-19 (proposed times, WhatsApp send limits, therapist email merge, wrong code limit per phone, spec aligned with code; see the v1.11 changelog in section 25). Version 1.10 added one booking code per patient account, the "Who is this booking for?" step and the failed match limit across all therapists.
Location in repo: `docs/najdi/specs/online-booking-spec.md`
T0 recon findings were folded into v1.1.

This file is the single source of truth for the Online Appointment Booking feature. Every task in section 24 is built against it. If code and this file disagree, stop and update the file first.

---

## 1. Goal

A patient opens a therapist's public booking link (shared on WhatsApp, Instagram, anywhere) and picks a time. What happens next depends on who they are:

1. **Returning patient with a file at this therapist:** the patient enters their phone and the booking code of their patient account (section 7.5). If both match and the account has a file at this therapist and the slot still has a free place, the appointment is confirmed directly, with no code sent by WhatsApp and no waiting for the therapist. The therapist gets an email: "{name} booked an appointment on {day} at {time}."
2. **New patient:** the patient only leaves their name and phone. They don't create an account. The request stays pending and the therapist gets an email: "{name} wants to book an appointment on {day} at {time}." The therapist contacts the patient by phone or WhatsApp, then accepts or rejects the request from the Appointments page.

A new patient proves the phone with a WhatsApp code (section 7.4). The therapist can accept, reject, or propose another time (section 9.4). The patient gets a WhatsApp message when a request is accepted or rejected, when a new time is proposed, or when the therapist changes or cancels the appointment (section 12, behind `BOOKING_PATIENT_UPDATES`). A returning patient gets no WhatsApp from booking at all. Confirmed appointments (direct or accepted) appear in the calendar right away, marked "Online booked", and get the normal appointment reminder like any manual appointment. The therapist can turn booking emails off in settings.

The feature must:

1. Save the therapist time (no back and forth messages to find a slot, no approving patients they already know).
2. Block fake bookings and reduce no-shows.
3. Never corrupt or rewrite existing appointment or patient data.
4. Never book more patients into the same time than the therapist allows (slot capacity).

### Out of scope for v1

1. Deposits or online payment.
2. AI booking assistant.
3. (Built in v1.11, see 9.4.) Therapist suggesting an alternative time.
4. Clinic level links with several therapists on one page.
5. Moving an appointment to another therapist.
6. Overlap checks for manual appointments beyond the capacity warning in section 10.
7. New patients creating their own account or portal login during booking.
8. WhatsApp messages to the patient about a booking received, expired or voided. Messages for accepted, rejected, changed, cancelled and a proposed time are in section 12.

---

## 2. Non negotiable rules

1. **Booking requests never live on `appointment_schedules`.** They live in `booking_requests`. An appointment row is created only on confirm or accept, through `AppointmentService::create()`.
2. **No new appointment status is added.** No "Unconfirmed", no "Pending", no `no_show`. No-shows use the existing `AppointmentStatus::Missed`. The auto-complete rule stays untouched.
3. **Capacity is never exceeded by online booking.** Capacity checks run inside a DB transaction holding a per therapist advisory lock, so parallel direct confirms and accepts can never push a slot over capacity. Pending requests do not take capacity (section 6.1), so several may exist for the same time; the accept re-check decides. Application level checks alone are not enough. Nothing else in the codebase protects a slot today, so this lock is a correctness requirement, not an optimisation.
4. **Practice time zone rule stays as is.** Times are stored as practice local date + time. A practice zone change never rewrites a request or appointment.
5. **Nothing is created before Turnstile and phone validation pass** (public flow): Turnstile, honeypot, libphonenumber validation and the country allowlist. For a new patient with `booking.otp_enabled` (default on), nothing is created before the WhatsApp code passes either.
6. **Real patient data is never modified by booking logic.** Booking may only (a) create a new patient, (b) create a new `patients` row linking an existing user to this therapist, or (c) create a dependent with a guardian link. Only the name and phone are copied into a `patients` row, and only into one this accept just created, never into a returning, linked existing, or restored row. Booking collects no intake or medical answers. A new patient never creates their own account: the patient record is created by the therapist's accept, from the name and phone they entered.
7. **Every state change is audited** with `actor_type` (`patient`, `therapist`, `system`) and timestamp.
8. Strict DDD: Actions, Services, Repositories, ServiceProvider bindings. Services and repositories are concrete classes; an `I*` interface exists only for a polymorphic driver (`theralink.mdc:47`), and existing ports such as `IAppointmentClock` stay. New code lives in `app/Domains/Booking/` with `Models/`, `Policies/`, `DTO/`, `Enums/`, `Actions/`, `Services/`, `Repositories/`, `Interface/`. Every cross domain import is added to the category E allowlist explicitly in the same diff.
9. **One canonical phone form inside the booking domain:** `PhoneE164Normalizer::comparable()`. See section 15.4.
10. **Only a verified returning patient is confirmed without the therapist.** Verified returning means: the phone and the booking code entered match the patient account that owns the phone, and the booking is for a `patients` row that belongs to this same therapist, is not soft deleted, and is reachable from that phone (the account's own row, or a dependent through an active guardian link), or the booking comes from the patient portal. Everything else goes to pending.

---

## 3. Glossary

| Term | Meaning |
|---|---|
| Booking link | Public URL `theralink.cloud/book/{slug}` for one therapist |
| Booking request | A patient's request for a slot, stored in `booking_requests` |
| Hold | A pending request whose phone passed OTP, taking one place of its slot's capacity. Exists only for a request whose phone passed OTP (section 7.4). With `booking.otp_enabled` off a pending request is unverified, takes no capacity and does not count toward the daily cap, so several pending requests may ask for the same time |
| File number | `patients.file_no` (for example `P-0042`), unique per patient row. Shown to the therapist and to the patient. Not used on the public page |
| Booking code | The patient account's code, on `users` (a keyed hash for lookup and an encrypted copy for display). One per patient account, the second proof a returning patient gives on the public page (7.5). Never shown to the therapist |
| Code match | Phone plus booking code matching the patient account that owns the phone, with at least one `patients` row of this therapist, not soft deleted, reachable from that phone |
| Direct confirm | A verified returning patient's (file match) booking that becomes an appointment right at submit, without therapist review |
| Online booked | Any appointment with `source = online_booking`. Shown with an "Online booked" badge in the calendar |
| Slot capacity | How many patients the therapist accepts at the same time at one location (default 1) |
| Location | One of the therapist's non deleted `therapist_locations`. Every request belongs to exactly one location chosen by the patient |
| Offered location | A location with `booking_location_settings.offered = true` and `deleted_at IS NULL` |
| Working hours | Weekly recurring ranges per location when online booking is allowed |
| Block | A date, date range or partial day when no online booking is allowed |
| Comparable phone | Output of `PhoneE164Normalizer::comparable()`. Same key as `users.phone_normalized` |
| Phone hash | HMAC SHA256 of the comparable phone with `BOOKING_PHONE_HASH_KEY`. Used on booking tables only |
| IP hash | HMAC SHA256 of the client IP with `BOOKING_IP_HASH_KEY`. Stored as `booking_requests.ip_hash` and used in the booking rate limit keys |
| Phone owner | The existing `users` row whose `phone_normalized` equals the request's comparable phone, if any. At most one exists (`users_phone_unique`) |
| Missed booking | One recorded missed online origin appointment for a phone hash with a therapist. Counted and shown, never blocks |
| Manage link | Private URL shown to the patient on the done screen to view or cancel their request or appointment |

---

## 4. Actors and entry points

| Actor | Entry point |
|---|---|
| Anonymous patient | Public booking link (plain Blade + Tailwind, outside the `{locale}` prefix) |
| Logged in patient | Patient panel, new "Book appointment" page |
| Therapist | Physio panel: new "Booking" tab on Settings (`?section=booking`), Appointments page pending sheet, booking emails |
| System | Direct confirm, queue jobs and scheduler (expiry, void sweep, notifications, cleanup) |

The whole feature sits behind `config('booking.enabled')` (env `BOOKING_ENABLED`, default false). When false: `/book` and `/booking` routes return 404, the Booking tab and pending sheet are hidden, jobs exit early.

---

## 5. Therapist setup: Booking tab (Physio Settings)

Lives as a fourth tab on `app/Filament/Physio/Pages/Settings.php`, mapped from `?section=booking`. Storage is the `booking_*` tables, not `therapist_profiles` columns. `BookingSettingsRepository` owns defaults and creates the row lazily.

### 5.1 Settings

| Setting | Default | Rules |
|---|---|---|
| Online booking enabled | Off | When off, the public page shows "not accepting online bookings" with the clinic phone |
| Booking link | Therapist name and 8 random digits | Like `rana-haddad-48213907`. The name is the first and last name in Latin letters, cut at a whole word to 32 characters; an Arabic or unusable name becomes `therapist`. Unique across live and retired links, looked up case insensitively. Created on first setup. The therapist cannot change or reset it |
| Locations offered | All non deleted locations | At least one required to enable. Each offered location needs its own working hours |
| Patients per time slot (capacity) | 1 | 1 to 10, set per location. Applies to online and manual appointments together |
| Weekly working hours | Empty | Per location, per weekday, multiple ranges allowed, ranges cannot overlap |
| New patient session length | 60 min | 15 to 180, step 5 |
| Returning patient session length | 45 min | 15 to 180, step 5 |
| Buffer after session | 0 min | 0 to 60 |
| Slot step (start time spacing), not on the tab | Automatic | 15, 30, or Automatic. Automatic offers a start every 30 minutes, every 15 when the session is under 30 minutes, so a 45 minute session gives 9:00, 9:30, 10:00 (not 9:00, 9:45, 10:30). Overlapping starts are fine: capacity still decides what fits |
| Minimum notice | 3 hours | 0 to 72 hours |
| Booking horizon | 30 days | 1 to 90 days. Today counts as day 0, so a 30 day horizon ends on today + 30 (31 dates including today) |
| Daily online limit, per location | None | Optional, 1 to 30 per day, set for each location under "Settings for each location" (empty means no limit of its own) |
| Request response window, not on the tab | 12 hours for a new row (v1.8, was 24; `config('booking.response_window_hours')`). Rows that exist keep their value | 2 to 72 hours, a pending request expires after this |
| Patient cancel cutoff | 12 hours | 0 to 72 hours before start |
| Changes by the patient (`max_patient_changes`) | 2 | 0 to 10. How often a returning patient may change one appointment |
| Upcoming bookings per patient (column `max_upcoming_per_phone`) | 2 | 1 to 10. Help: "How many future appointments a returning patient can book online at the same time." |
| Email me about online bookings | On | See section 5.5 |

**What the tab shows.** Status (accept online bookings and the link), places and hours, time off, session length, blocked numbers (read only, section 14), more options (buffer, minimum notice, horizon, cancel cutoff, upcoming bookings per patient, patient changes, capacity, per location limits, the email toggle). Slot step and response window are not on the tab and keep their values. Missed visits never block a number, so there is no strike limit setting (the unused `strike_limit` column stays in the table).

There is no approval mode setting. The rule is fixed: verified returning patients are confirmed directly, new patients always wait for the therapist (section 11).

### 5.2 Blocks

1. Full day block (single date).
2. Date range block (vacation).
3. Partial day block (date + time range).
4. Optional label shown only to the therapist.
5. A block can apply to one location or all locations.
6. A block in the past cannot be created. Past blocks are kept for history but ignored.

### 5.3 Link management

1. **One link per therapist.** There is no reset and no change by the therapist. Old `dead` history rows from earlier resets still show "link no longer active".
2. **Older links** (`XXXX-XXXX` codes or bare names) move to the name and digits format on the next save of the Booking tab, or with `php artisan booking:regenerate-links` (run once at go live; a second run changes nothing; refuses production without `--force`). The old link is kept in `booking_slug_history` as `redirect` and answers 301 to the new one with the same path and query. Visit counts are kept per therapist, so they carry over. The audit event is `booking_link.slug_changed`.
3. Copy link button and a WhatsApp share button.
4. **Your booking page status line** sits in the status card, visible only to the therapist. It says the real reason the public page is open or closed, from what is saved: "Live, patients can book", "Off, turn on Accept online bookings", "No hours set for any offered location", "No location is offered online", "Your subscription has ended", or "Changes not saved yet" (the form differs from what is saved, and the public page only follows what is saved). Each reason links to where it is fixed. Patients never see the reason, only the generic closed page.
5. **Descriptions** of settings live in a small (i) button next to the label, not under the field. Desktop: tooltip on hover and keyboard focus. Touch: a tap opens a popover, a tap outside closes it. The button has `aria-label="More info about <label>"` and the text is its `aria-describedby`. Validation errors, the status line and section titles stay inline. "Copy to all days" and "Weekdays 9 to 5" sit in one "Quick fill" menu on each location card.

### 5.4 Edge cases in setup

1. Enabling online booking with no working hours on any offered location: blocked with a validation message.
2. Creating a block over days that have pending requests: confirmation modal listing them, with "Reject all" or "Keep them". Nothing is sent to the patients (section 12).
3. Creating a block over days with accepted appointments: warning only. Appointments are never cancelled automatically.
4. Changing working hours, durations or capacity: existing requests and appointments are never moved. Conflicts are flagged in the pending sheet.
5. Soft deleting a location, or setting it to not offered, while it has pending requests: those requests are flagged as conflict. Accept is blocked, reject is allowed.
6. Every location id coming from the client is checked to belong to this therapist through the `therapistProfile` hop, same as `AppointmentService::assertLocationBelongsToTherapist()`. `therapist_locations` keys on `therapist_profile_id`, booking tables key on `users.id`, so no composite FK can enforce this.

### 5.5 Notification settings

1. A "Notifications" card on the Booking tab with one toggle: **"Email me about online bookings"**, default on. Stored as `booking_settings.notify_email`.
2. When on, the therapist gets an email for: a returning patient booked (direct confirm), a new patient booking request, and a patient cancelling or changing a confirmed appointment (section 12.1). Emails about the same patient inside `therapist_email_quiet_minutes` are merged into one (section 12.4).
3. When off, no booking emails are sent. In-app notifications still show, since that is where requests are reviewed.
4. The toggle only affects therapist emails. Patient WhatsApp messages follow `BOOKING_PATIENT_UPDATES` (section 12).
5. Emails go to the therapist's `users.email`. Changing the toggle is audited as `booking_settings.updated`.

### 5.6 Therapist photo (v1.6.1)

1. Optional. The therapist uploads one in Profile settings (JPEG, PNG or WebP, up to 10 MB; refused when a side is under 128 px or over 8000 px) and can remove it.
2. The server applies the EXIF orientation, crops to the centre square, and re-encodes from pixels to WebP at 512 and 128 px, so no EXIF or location data survives. The original is never stored.
3. Stored as `avatars/{therapist_id}/512.webp` and `128.webp` on the `avatars_disk` (`public` locally, the `r2_avatars` bucket in production). Never the private documents bucket. Served through the cached app route `therapist-photo` with a versioned URL (`therapist_photos.version`), so a new upload replaces the old one everywhere.
4. Used on the booking header (512) and the manage page, and as the panel avatar (128). Without a photo the initials circle stays.

### 5.7 Booking link extras (v1.6.1)

1. **QR code.** The Booking tab downloads the booking link as PNG or SVG.
2. **Add to calendar.** The done screen and the manage page show "Google Calendar" and ".ics" for a confirmed appointment (`/booking/{token}/calendar/{google|ics}` on the manage page). Shown only when the request is confirmed and has a calendar event.
3. **WhatsApp the clinic.** Wherever the clinic phone shows to the patient, a WhatsApp button opens `wa.me` next to Call.
4. **Next available.** The landing page shows the first free day and time from the availability engine.
5. **Link visits.** `booking_link_visits` keeps one counter row per therapist per day (no IP, no cookie id, no personal data). The Booking tab shows "This month: N visits to your link, M bookings and requests from it." **v1.8:** the counter is per source (`src`: `whatsapp`, `instagram`, `qr`, `direct`) and the unique key is (therapist, date, src). The source comes from `?src=` on the first page of a session; the WhatsApp share link adds `?src=whatsapp` and the QR code `?src=qr`, anything else is `direct`. Counting stays per session with no IP stored. Obvious bot user agents (link preview fetchers, crawlers, scripted clients, an empty agent) are not counted and do not use up the session's visit. The same `src` is stored on `booking_requests` (nullable, null for rows made before v1.8 and for portal requests). The monthly line adds "Visits by source: WhatsApp 7, Instagram 3, QR code 1, direct 1." when any visit has a source.

---

## 6. Availability engine

`AvailabilityService` computes slots for (therapist, location, date, patient type). The same service is used by the public page, the patient panel, the submit re-check, the direct confirm re-check and the accept re-check, so the rules are written once.

### 6.1 A slot is offered only if all of these are true

1. `config('booking.enabled')`, the therapist has booking enabled, and `! TherapistSubscriptionGuard::isLockedOut($therapist)` (the 3 day grace still counts as active, same as reminders).
2. The location is offered and not soft deleted.
3. The date is within the booking horizon and not in the past.
4. Slot start is at least minimum notice after now (practice time zone).
5. `[start, start + duration + buffer]` fits fully inside one working range for that weekday and location.
6. It does not overlap any block for that location or for all locations.
7. It does not overlap any `scheduled` or `completed` appointment of the therapist at a **different** location, including buffers. Unverified pending requests are ignored; active holds count only when OTP is enabled (7.4). Private (home) appointments count as a different location. The therapist cannot be in two places at once.
8. **Capacity check at the chosen location:** at every moment inside `[start, start + duration + buffer]`, the number of overlapping `scheduled` or `completed` appointments (manual and online) at that location is below the location's capacity. Unverified pending requests are not counted; active holds count only when OTP is enabled (7.4). Counted at every moment, not per slot start. This is the "visible seats" check: a returning patient is confirmed directly, and a therapist accept goes through, only when it passes under the lock.
9. The daily online cap is not reached (accepted online origin appointments for that date). Unverified pending requests do not count; active holds count only when OTP is enabled (7.4).

`cancelled` and `missed` appointments never occupy capacity. Existing data may already contain overlaps (there has never been an overlap check). The engine treats an over capacity moment as simply full and never assumes the invariant held before.

### 6.2 Duration

1. New patient: new patient session length.
2. Returning patient: returning session length.
3. The duration is snapshotted on the request. Later setting changes do not change it.
4. Start times (v1.5): every slot step from the start of each working range. With the step unset (Automatic) the step is 30 minutes, or 15 when the session is under 30 minutes, never the session length. A start is offered only if the whole session (plus buffer) fits the range and capacity.

### 6.3 Time handling

1. All computation uses the practice time zone wall clock via `IAppointmentClock`.
2. Displayed times include the zone label, for example "12:00 PM (Beirut time)". The label is always shown, whatever the visitor's browser zone is: in-app browsers report the zone unreliably, and patients booking from abroad need it. The zone name is in the page language (a `booking.zones.*` translation, with `IntlTimeZone::getDisplayName` in the page locale as the fallback).
3. DST: reuse `AppointmentClock::isNonexistentLocal()` and `isAmbiguousLocal()`. Non existent times are skipped, a repeated time is offered once. No DST logic is reimplemented in the booking domain.
4. The practice time zone is snapshotted on the request as a display label only, same as `appointment_schedules.timezone`.

### 6.4 Calendar display

1. Days with zero slots are disabled.
2. Slots grouped as Morning, Afternoon, Evening.
3. Session duration shown next to the time list.

---

## 7. Public patient flow (booking link)

### 7.1 Step order

The flow has two paths after the date and time step. A new patient also has the code step when `booking.otp_enabled` is on (section 7.4); a returning patient never does.

| Step | Screen | Returning path | New path |
|---|---|---|---|
| 1 | Landing | Header: therapist photo when one is uploaded (5.6), otherwise an initials circle, name and an "Online booking" subtitle, the location card with "Get directions" when there is one location or "Available at N locations" when there are more, and the language switch. Body: "Next available: <day> at <time>" when the engine finds a time, then "Are you a new or returning patient?" with two equal whole-card choices | Same |
| 2 | Location | Shown when more than one location is offered, as cards; choosing a card goes straight on. Skipped and auto selected when there is only one | Same |
| 3 | Date and time | One screen: a month calendar (Monday first, previous arrow off on the current month, next arrow off past the horizon, days without times greyed and not links, today marked, first day with times picked) and under it "Available times, <day>" as chips by Morning, Afternoon, Evening. Picking a day loads its times in place (`GET /book/{code}/times?date=`, refused with 422 for a day without times). Continue shows once a time is picked. Times use the returning session length | Same, with the new patient session length |
| 4 | Your details | Phone with country code and booking code, Turnstile, honeypot. "Your booking code is on your profile page in your patient portal." with a "No code? Continue as a new patient" link. No match shows one neutral message (with "Ask your therapist for an activation link"), "Try again" and "Continue as a new patient" | "Your details": who it is for, full name and phone with country code, Turnstile, honeypot |
| 4b | Who is this booking for? | Only when more than one file is reachable from the phone at this therapist (the account's own file and active dependents). First names only, one card each. Skipped with exactly one reachable file | Not shown |
| 5 | Review | Date, time, duration, therapist, location, patient name, cancellation policy line, consent checkbox, "Confirm booking" button | Same, button "Send request" |
| 6 | Done | "Your appointment is confirmed" with the manage link | "Request sent. The clinic will contact you to confirm." with the manage link |

Step count per path: 5 screens at minimum (Landing, Date and time, Your details, Review, Done) and 7 at most (plus Location when more than one location is offered, plus the code screen for a new patient when `booking.otp_enabled` is on). Both paths have the same count, except that the returning path adds the "Who is this booking for?" screen when the phone reaches more than one file at this therapist (8 at most). "Step N of M" counts the screens after Landing up to Review, so M is 3 to 6.

Submit is the Review button, not a screen. Returning: the direct confirm runs at submit (section 11.2). New: a pending request is created, with no hold (section 6.1).

### 7.2 Step rules and validation

**Step 2: location**

1. Each location is a card with name, address, "Get directions" link and the next available day at that location.
2. A location with no slots in the booking horizon is shown disabled with "No online times available".
3. Selection is required before the calendar loads.
4. Changing the location clears the selected date and time and reloads slots.
5. The selected location is validated server side on every later step (section 5.4.6).
6. The location name and address appear on the review screen, the done screen, the manage link page and the therapist's WhatsApp prefill text (section 10).

**Step 1 to 3**

1. The selected slot is not held. If it is gone by submit, the patient sees "This time was just taken" and the next 3 available slots for that day. For the new path this can only happen when the time is no longer offered at all (blocked, outside hours, full of appointments), since pending requests do not take capacity.
2. Back navigation keeps entered data. Back from Review goes to Details, not to the code step: a phone already verified in this session is not asked again, a changed phone is.
3. UTM parameters in the link are captured on first visit and stored on the request.

**Step 4: phone (both paths)**

1. Phone is parsed and validated with libphonenumber at the booking boundary only. Invalid numbers are rejected. The existing `PhoneE164Normalizer` is not changed.
2. Allowed country codes come from `config('booking.allowed_country_codes')` (env `BOOKING_ALLOWED_COUNTRIES`, default `*`). Production refuses to start booking with codes on and `*`, so set a list (for example `LB`). The details step offers only the allowed countries.
3. After validation the number is converted once: E.164 for the therapist's WhatsApp and Call buttons, comparable form for every lookup, phone hash for booking table keys.
4. Turnstile (existing `VerifyTurnstileTokenAction`) and the honeypot must pass before the details are checked or anything is stored.
5. A number the administrator blocked gets the generic message "Online booking is not available for this number. Please contact the clinic directly." with the clinic phone. No reason is revealed. On the returning path the message is shown only after a match, so it never tells a stranger that a phone exists. A new patient on a blocked number with codes on is answered like any other but is **never sent a code**, so nothing shows who is blocked; with codes off the message shows at submit.

**Step 4: returning path, booking code match**

1. The patient enters their phone and their booking code. The code is upper cased, Arabic digits are read, spaces and dashes are dropped. The file number does not work on the public page.
2. `ReturningPatientMatcher` matches by phone first. It finds the patient account that owns the phone (`users.phone_normalized`, oldest id as before), then compares the HMAC of the entered code with that account's `booking_code_hash` using a constant time check (`hash_equals`). The account is never looked up from the code. The same queries and hashing run for every input, whatever the outcome. The reachable files at this therapist are the account's own non deleted file plus the non deleted files of dependents with an active guardian link to the account. A match needs the code to be right and at least one reachable file.
3. **Match:** the patient goes on as returning. With exactly one reachable file it is used and the "Who is this booking for?" screen is skipped. With more than one, that screen follows the details and lists the reachable files by first name only (the phone and the code are already proven); the patient picks one. The name on the review screen is masked. At submit, under the lock, the match is checked again and the chosen file must be reachable from the phone. The client's patient id is never trusted.
4. **No match, for any reason** (unknown phone, a phone with no account or an account not yet activated, wrong or unknown code, a file number typed as a code, no reachable file at this therapist, soft deleted file, returning path locked): one neutral message with "Ask your therapist for an activation link", "Try again" and "Continue as a new patient". The message, the status and the timing path are identical for every reason, so the hint is never shown only for a phone that is not activated.
5. **Brute force lock:** 5 failed matches per phone hash per hour across all therapists, and 30 per IP per hour (`config/booking.php`). When either is reached, the returning path is locked for the rest of the hour: only "Continue as a new patient" stays. Successful matches do not count.
6. **Continue as a new patient:** the phone is kept, the patient adds their name, the booking becomes a new patient booking (pending, with the code step). An existing patient who does this stays pending, and at accept the therapist links the request to the existing file (no duplicate).
7. Patients of other therapists are never shown and never count as a match. Linking a second therapist's file to the same phone needs no code step and no OTP: it reuses the account and its code, as before.

**Step 4: new path, name and phone**

1. The patient enters their full name and phone. No account, password, DOB, gender or email is asked for. The booking is always pending.
2. **Phone already linked to a file at this clinic: same answer, the therapist sees the file.** At submit, inside the locked transaction, the request goes through the normal path whether or not the phone owner (the `users` row with `phone_normalized` = comparable phone) has a file with this therapist: a non deleted `patients` row of the owner, or an active guardian link from the owner to a non deleted patient of this therapist. The patient gets the same pending request and the same "Request sent" screen as any new patient, with the same limits (one pending request per phone, the upcoming limit, the link pause, the slot check). Nothing about the phone, the file or the check is visible to the patient. The audit row `booking_request.created` carries `phone_has_file: true` for such a request. The pending sheet shows the therapist "This number already has a file here: P-xxxx" on that request (this therapist's own files only), next to the existing choice of linking the request to the file or creating a dependent. This closes the enumeration surface the v1.6.2 refusal screen created: no answer to a submit depends on whether the phone has a file.
3. A phone whose owner has an account but no file at this therapist (no patients row here, files only at other therapists, or only soft deleted files here) is allowed as a new patient. The request stores the phone owner hint. The therapist resolves it at accept (section 11.1 step 4). No auto merge, and never a second user with the same phone. The therapist sees only that the number has an account, never whose (section 10, 15.4).
4. Name: 2 to 100 chars, letters, spaces, Arabic allowed. Children are allowed (parent books) with the note "Booking for a child? Enter the child's name."
5. All free text is trimmed, newline sanitized where it reaches email or the WhatsApp prefill text, and length capped.

**Step 5: review and submit**

1. Consent checkbox: agrees to the clinic's cancellation policy and to share the entered details with the therapist.
2. Submit carries an idempotency key. A double click or refresh never creates two requests or two appointments.
3. Submit checks Turnstile again and runs the limits in section 15.3 inside the locked transaction (section 11.1 step 1).
4. Returning with a match: the match and the slot are re-checked and the direct confirm runs in the same transaction (section 11.2). New: the slot is re-checked and a pending request is created; with a verified phone it holds one place (section 7.4).

### 7.3 Language and layout

1. Arabic and English, full RTL support. The booking routes sit outside the `{locale}` prefix, so the switch uses the `tl_locale` cookie and `PublicLocale`, with `dir` set from the locale like the other public pages.
2. Mobile first, checked at 360px. Most traffic comes from Instagram and WhatsApp in-app browsers.
3. `noindex` on every booking page.
4. Layout (v1.5): a white top bar with the TheraLink logo (to the public home page) and the public site's language switcher (same markup, same `tl_locale` cookie, keeps the step), a blue to green brand rule, a therapist card (the photo or initials, the therapist display name, "Online booking", the location card), one white content card up to about 960px on the public site's section tint, and a white footer bar pinned to the bottom ("© <year> TheraLink", Terms, Privacy, the logo). All colours, radii, shadows and fonts are the public site's tokens. Every step after the first shows "Step N of M" (the location step counts only when more than one location is offered, the code step only for a new patient with `booking.otp_enabled` on, the "Who is this booking for?" step only for a returning patient with more than one reachable file), a thin progress bar, a Back link, one title and one primary button, full width on a phone.
5. Date and time: see 7.1 step 3. The session length and the zone are shown once under the times title. An empty day says "No times left this day. Try another day." with the next available day as a button.
6. Your details: country code select (default +961 with its flag), number field, bot check. Returning adds the booking code field with its hint ("Your booking code is on your profile page in your patient portal") and, with more than one reachable file, the "Who is this booking for?" screen in English and Arabic; new adds who it is for and the name. The code screen keeps six digit boxes with auto advance and paste, a resend countdown and the clinic phone. A wrong code says how many tries are left ("1 try left"); asking for another code too soon says how long to wait.
7. Closed, inactive, limit and error pages, and the manage page, use the same header, footer and summary card. Clinic phones are shown in libphonenumber INTERNATIONAL format as a `tel:` button.
8. Footer: see item 4. Terms and Privacy link to the public policies page.
9. Therapist name: everywhere a patient sees the therapist it is the reminder display name (custom reminder name, otherwise the optional title and the account name). In Arabic pages and the Arabic half of messages a leading "Dr." is written "د.".

### 7.4 Phone codes (`booking.otp_enabled`)

The code lives behind `config('booking.otp_enabled')` (env `BOOKING_OTP_ENABLED`), default on.

1. **Direct confirm rule.** A booking is confirmed directly only for a returning patient whose phone and booking code matched, or one booked from the patient portal. Everything else is pending.
2. **New patients only get a code.** Name and phone, then the code, then the review. A returning patient never gets a WhatsApp code: the booking code is the second proof.
3. Codes: WhatsApp `verification_code`, 6 digits, valid 5 minutes (`otp_ttl_minutes`), stored hashed, 5 wrong attempts per code (`otp_max_attempts`), 5 wrong codes per phone per hour across all its codes (`otp_wrong_per_phone_per_hour`; past it no code is checked until the hour passes), resend cooldown 60 seconds, 3 sends per phone per hour, 6 per phone per day, 10 per IP per hour. A resend kills the old code. The code is on the urgent queue (`whatsapp-otp`) and is never counted or held by the booking send guard (12.5). A verified phone gives a 30 minute session bound to that phone hash and therapist. Turnstile passes before a code is sent. Nothing is created before the code passes.
4. A pending request whose phone passed a code holds one place of its slot's capacity and counts toward the daily limit. Unverified pending requests never hold.
5. **When off:** no code step. A new patient's request is saved unverified and holds nothing. A returning patient who matched is confirmed directly as when on.
6. One number typed in any format shares one limiter counter.

### 7.5 The booking code

1. **One code per patient account.** The code belongs to the account (the `users` row with the Patient role), not to a file. Therapist and admin users never get one. It has at least 6 characters (8 by default, `config('booking.patient_code_length')`), from an alphabet without lookalikes, generated with `random_int`.
2. **When it is created.** When the patient sets their password from the activation link (`AccountActivationService::activateAccountWithPassword`, inside its transaction). A patient whose password was set by an admin (`AdminCreatePatientAction`, `AdminResetUserPasswordAction`) gets the code at first login (`LoginResponse::claimPortalAccountOnFirstLogin`). Both paths only create a code when the account has none, under a row lock, so two simultaneous logins give one code. "Activated" means one definition everywhere: an activation token was used or the account is claimed. An account that already has a code keeps it. A second therapist adding the same phone reuses the same account, so the patient keeps the same code. Dependents have no code of their own: the guardian's code books for them (7.2 step 4). Accounts that already had a password or a claim date when v1.10 shipped get a code from the migration (16.8).
3. **How it is stored.** On `users`: a keyed hash for lookup (HMAC-SHA256 under its own key `BOOKING_CODE_HASH_KEY`, no fallback, throws when missing like the other booking keys), and an encrypted copy for display (Eloquent `encrypted` cast, never updated through the query builder). A unique index on the hash is only a collision guard.
4. **Where the patient sees it.** On the profile page of the patient portal, with a copy button and "Lost your code? Contact us" (support WhatsApp `booking.support_whatsapp`, env `BOOKING_SUPPORT_WHATSAPP`, and email `booking.support_email`, both defaulting to the `config/contact.php` values). The patient cannot regenerate it. The portal home no longer shows it.
5. **Admin.** The admin patient page shows the account's code with a copy button, next to the activation section, and a Regenerate button. Regenerate takes no typed code, the old code stops working at once, and the audit log records who and when (never the code). Limit: 5 per account per hour. On an activated account with no code yet, Regenerate creates one; a not activated account gets an error (422). A hint beside the button says to confirm the request came from the patient's registered phone.
6. **The therapist never sees it:** no screen, API response, export or PDF. It is never put in a log, a URL, a WhatsApp message, an email, an export or an audit payload. The session keeps only the match result (patient id), not the plain code.
7. File numbers (`patients.file_no`) are unchanged and are not accepted on the public page.

---

## 8. Patient panel flow (logged in patients)

1. A "Book appointment" page in the Patient panel.
2. Bookable patients come from `PatientPortalRepository::listVisiblePatientsForViewer()` (own rows plus guardian reachable rows), filtered to therapists with booking enabled. If more than one therapist, the patient picks the therapist first.
3. Skips the details step (no phone, booking code or WhatsApp code). Uses the selected patient record and the viewer's phone.
4. Portal patients already have a file with the therapist, so they are treated as verified returning: confirmed directly when the slot has room (section 11.2).
5. Same availability engine, limits, blocking and capacity rules as the public flow.
6. The patient sees their pending, accepted, rejected and expired requests, with cancel where allowed.
7. The patient's booking code is shown on the profile page, not on the portal home, and dependents have no code (section 7.5); the booking page shows the file number.
8. The patient can cancel or **change** a confirmed appointment from the account, with the same rules as the manage link (section 13): before the cancel cutoff, within the change limit, returning bookings only, not for a blocked number, capacity and no overlap for the same patient. The one appointment is moved under the lock, so the patient never holds none or two. The account change keeps the same location; the manage link can also change it.

---

## 9. Booking request lifecycle

### 9.1 Statuses

| Status | Holds slot | Meaning |
|---|---|---|
| `pending` | No (default). Yes only when OTP is enabled and the phone passed OTP (7.4) | New patient (or a returning booking that continued as new), waiting for the therapist. Several may ask for the same time |
| `accepted` | No (appointment exists) | Appointment created, `appointment_schedule_id` set. Either confirmed directly (actor `system`) or accepted by the therapist |
| `time_proposed` | Yes, the proposed slot (not the original) | The therapist offered another time to a new patient and waits for the patient (9.4). Open, not final |
| `rejected` | No | Therapist rejected |
| `declined` | No | The patient said no to the proposed time |
| `expired` | No | Response window passed or slot time passed. A proposal that nobody answered also ends here, and the patient sees it as rejected (9.4) |
| `cancelled_by_patient` | No | Patient cancelled before a decision |
| `void` | No | Closed by the system (subscription locked out) |

### 9.2 Allowed transitions

| From | To | Actor |
|---|---|---|
| (new) | `accepted` | system (direct confirm, created and accepted in one transaction, never sits in `pending`) |
| (new) | `pending` | patient |
| `pending` | `accepted` | therapist |
| `pending` | `rejected` | therapist |
| `pending` | `expired` | system |
| `pending` | `cancelled_by_patient` | patient |
| `pending` | `void` | system |
| `pending` | `time_proposed` | therapist |
| `time_proposed` | `time_proposed` | therapist (the proposed time is replaced) |
| `time_proposed` | `pending` | therapist (withdraw, or changed back to the time asked for) or system (send time re-check failed) |
| `time_proposed` | `accepted` | patient (confirms) |
| `time_proposed` | `declined` | patient |
| `time_proposed` | `rejected` | therapist |
| `time_proposed` | `expired` | system |
| `time_proposed` | `cancelled_by_patient` | patient |
| `time_proposed` | `void` | system |

All other transitions are refused. `BookingRequestStatus::canTransitionTo()` answers true or false. `assertTransitionTo()` throws `InvalidBookingTransition` for a transition not in the table, and every write goes through it. The final statuses are `accepted`, `rejected`, `declined`, `expired`, `cancelled_by_patient` and `void`. They never change again. `pending` and `time_proposed` are open. Cancelling an accepted appointment is an appointment action, not a request transition.

### 9.3 Expiry

A pending request expires at the earliest of:

1. `created_at + response window`.
2. Slot start time.

A `time_proposed` request expires at the earliest of the proposal window (`proposal_expiry_hours`, default 12, counted from the moment the proposal is sent) and the start of the proposed slot. A proposal the patient never answered ends as `expired`. The manage page shows it as rejected.

### 9.4 Proposed time (v1.11)

1. **Who and when.** Only for a new patient's `pending` or `time_proposed` request. The therapist picks a time from the public availability of the same location (the proposed slot is checked like a public one, under the therapist lock, with this request's own hold ignored). A returning patient's booking, a blocked number, or a request with no automatic patient choice at accept is refused. The proposed slot is held and the original slot is released while the request is `time_proposed`.
2. **Drafts and delay.** Saving a proposal makes a draft. The one WhatsApp goes after `proposal_send_delay_minutes` (default 3). Every change inside the delay replaces the time and moves the send, so a run of edits sends one message with the final time. The therapist can press Send now (sends at once, same checks) or cancel the draft (withdraw).
3. **Changed back.** Changing back to the time the patient asked for drops the proposal and sends nothing. Changing back to the proposal the patient already has drops the draft and sends nothing.
4. **Limit.** `max_proposals_per_request` (default 2) messages per request. Drafts replaced before they were sent do not count. After that the therapist can only accept, reject or call.
5. **Send time re-check.** When the delay ends, the job locks, checks the proposal is still the current version and not expired, and checks the slot again (and that the patient has no overlapping appointment). If the slot is gone, the request goes back to `pending`, nothing is sent and the therapist is told. A job that was lost (worker down) is picked up by the catch-up sweep (18), which resends for the current version. The send is idempotent per version, so it goes once.
6. **Withdraw.** The request goes back to `pending` with a fresh response window that never passes the original slot start. The original slot is checked again. If it was taken meanwhile, `original_slot_lost` is set, Accept is blocked and the therapist can only reject or propose another time. No WhatsApp goes out for a withdraw. A proposal the patient already received stops working, and the manage page shows a "proposal withdrawn" notice.
7. **Patient answer.** Links in the WhatsApp: `/booking/accept/{token}` and `/booking/reject/{token}`. Opening a link writes nothing (link previewers open links). The manage page shows the proposal with that choice highlighted and the patient taps once. The tap posts the proposal version the page showed. A different version (withdrawn or replaced) is refused. Confirm creates the appointment in the same transaction after a slot re-check and sends no patient WhatsApp. Decline sets `declined`. The manage page for a proposal shows both times (the new one as "New time").
8. **Patient cancel.** A patient can cancel the request while a proposal is open.
---

## 10. Therapist review: pending sheet and calendar (Appointments page)

1. A "Booking requests" button in the Appointments page toolbar with a count badge. It opens a side sheet, built as its own Livewire component so the calendar island does not re-render.
2. The sheet holds pending requests only, so mostly new patients. Directly confirmed returning bookings never appear here, they go straight to the calendar.
3. Sorted by slot start, soonest first. Shows time left before expiry.
4. Each row shows patient name, new or returning badge, requested date, time, duration and location, phone, strike count, the phone owner hint ("This number already has a TheraLink account. When you accept, choose how to add this patient.", with no name; only when the owner already has a file with this therapist, "This number belongs to your patient {name}", since the therapist already holds that file), a "This number already has a file here: P-xxxx" note on a new patient request whose phone has a file with this therapist (7.2 item 2), and a "Same time" note when other pending requests ask for an overlapping time at the same location.
5. Conflict flag when the slot now fails the availability check (manual appointment, an accepted request filling the time, block, capacity change, location not offered or deleted). Conflicts are computed live with the availability engine, not stored. Accept is disabled on conflicted rows.
6. Actions: WhatsApp, Call, Accept, Reject (with reason).
7. **WhatsApp** opens `https://wa.me/{digits}` (the request's E.164 phone without the `+`) in a new tab with a prefilled message in the request's locale (decision 16): "Hi {first name}, this is {therapist display name}'s clinic about your booking request for {day} at {time} at {location}." Arabic uses the same content in Arabic. `{first name}` is the first word of the name the requester typed, which reads more naturally in a chat than the full name. The display name is `TherapistProfilePresenter::reminderDisplayName`. Variables are newline sanitized and URL encoded. **Call** is a `tel:` link to the E.164 phone. Nothing is sent by TheraLink; both open the therapist's own apps.
8. Reject reasons: "Time no longer available", "Not taking new patients right now", "Please contact the clinic", "Other" (free text, max 200 chars, sanitized). The reason is stored for the therapist's records and audit only. It is not sent to the patient (section 12).
9. Bulk reject for selected rows with one reason.
10. Pending requests show on the calendar as faded, non draggable placeholders (extra events from `getCalendarEvents()`, a `--pending` colour block and a legend entry). They are not appointments. Clicking a placeholder opens the pending sheet. Placeholders are hidden while any status, location or patient filter is on.
11. **Confirmed online appointments appear on the calendar immediately** (direct confirm and therapist accept alike) as normal appointment events with an **"Online booked"** badge. The badge is driven by `appointment_schedules.source = online_booking`, shown on the calendar event, in the appointment detail modal, and as a legend entry. It stays for the life of the appointment, including after reschedule.
12. In-app notification for every new pending request and every direct confirm.
13. Capacity warning in the manual booking modal: `saveAppointmentFromClient()` and `submitEditAppointmentFromClient()` probe capacity (and holds, only when OTP is enabled). If saving would exceed capacity, the therapist gets a confirm step ("Save anyway"). Never a hard block. If saved, pending requests that no longer fit show as conflicts.

---

## 11. Confirm and accept flow

### 11.1 Accept transaction (same logic for direct confirm and therapist accept)

Inside one DB transaction:

1. Take the per therapist advisory lock: `SELECT pg_advisory_xact_lock(hashtext('booking_therapist:' || :therapistId))`. Key derived in SQL, never PHP, same convention as `PatientFileNoRepository`. No-op guard for non pgsql drivers. Submit uses the same lock.
2. Therapist accept: reload the request with `lockForUpdate`. If it's not `pending`, abort with "This request was already handled". (Direct confirm creates the request inside this transaction, so there is nothing to reload.)
3. Re-check the slot with the availability engine at the request's location (ignoring this request's own hold when OTP is enabled). Pending requests do not count, so this only sees appointments, blocks, hours and location state. If another request for the same time was accepted meanwhile and the time is now full, abort with "This time is now full", accept is blocked and the row shows as conflict.
4. Resolve the patient:
    1. **Returning with a matched patient id:** verify the `patients` row (the matched or chosen one, never a client supplied id on trust) belongs to this therapist, is not soft deleted, and is still reachable from the phone (own row or active guardian link). If soft deleted, the file is never restored silently: see 4.2.1 (edge 35).
    2. **Phone has a phone owner** (new, or "Continue as a new patient"): the accept modal requires a choice:
        1. "Link to existing": `PatientService::createForTherapist()` with `existingUserId` = phone owner. This creates the `patients` row for this therapist. The user row is untouched. When the matching file for this therapist is soft deleted, it is never restored silently: the accept dialog offers "Restore old file", "Create new file" or Reject, with no default selected, and the therapist must pick one (edge 35).
        2. "Create as dependent": a new patient user with no own phone, linked to the phone owner as guardian through the existing guardian mechanism. Guardian relationship picked in the modal.
    3. **No phone owner:** `PatientService::createForTherapist()` creates the user and patient from the request's name and phone only. DOB, gender and email stay empty for the therapist to complete on the patient profile. T7 confirms these columns accept null today; if one doesn't, stop and raise it, never change the column silently.
    4. `is_clinic_patient = true` for every booking created patient (online booking is clinic only).
    5. If `assertCanAddPatient()` rejects (plan patient limit), abort with "You've reached your plan's patient limit. Upgrade or reject this request." (edge 36).
5. Create the appointment through `AppointmentService::create()` with `therapistLocationId`, date, time, duration, `locationType = clinic`, and `source = online_booking`. The appointment shows in the calendar with the "Online booked" badge from this point.
6. Mark the request `accepted`, set `appointment_schedule_id`, `patient_id`, `decided_by` (null for direct confirm), `decided_at`.
7. Write the audit event.

After commit: dispatch the therapist notifications per section 12. Nothing is sent inside the transaction and nothing is sent to the patient. `create()` arms the normal reminder inside its own transaction, exactly like a manual appointment, and the reminder job dispatch is `afterCommit()`.

### 11.2 Direct confirm (returning patients with a file match)

1. Runs at submit, in the submit transaction, with actor `system`. It uses section 11.1 steps 1, 3, 4.1, 5, 7 and 8.
2. Applies only when:
    1. Public flow: the patient chose Returning and the phone and booking code matched in step 4 (section 7.2), re-checked at submit under the lock.
    2. Patient panel: always, for the selected patient (section 8).
    3. The submit limits pass (section 15.3) and the number is not blocked.
3. If the capacity re-check fails under the lock, nothing is created. The patient sees "This time was just taken" and the next 3 available slots.
4. If the match no longer resolves at submit (for example the file was soft deleted since step 4), nothing is confirmed. The patient sees the same neutral message, and it counts as a failed match.
5. New patients, "Continue as a new patient", and returning bookings with no match are never confirmed directly.
6. On success: therapist gets the "booked" email (if `notify_email` is on) and an in-app notification. No message to the patient; the done screen and the manage link show the confirmation. The appointment gets the normal reminder through `AppointmentService::create()`.

### 11.3 Reject

1. Lock the request, verify `pending`, set `rejected`, store the sanitized reason, audit.
2. A new patient is sent `booking_rejected` with a listed reason in both languages (`time_unavailable`, `not_taking_new`, `contact_clinic`, `other`), when `BOOKING_PATIENT_UPDATES` is on. The therapist's own words for "other" are never sent. A returning patient's waiting request rejected sends nothing. Reject also works on a `time_proposed` request.

---

## 12. Notifications

With `BOOKING_PATIENT_UPDATES=true` (default off until Meta approves the templates) TheraLink sends a patient who booked as **new** these WhatsApp templates, listed in `docs/whatsapp-booking-templates.md`: `booking_accepted`, `booking_rejected` (with the reason), `booking_time_proposed` (a new time is offered, 9.4), `booking_changed` (a confirmed appointment was moved) and `booking_cancelled` (the last two when the therapist changes or cancels; changes within `notice_delay_minutes` (5) are grouped, sent at once within `notice_urgent_hours` (2) of the visit, and a change that is undone sends nothing). With the flag off, an accepted new patient gets only `booking_confirmed`, and no other booking message is sent (not even a proposed time). A returning patient gets nothing, and a therapist edit of a returning booking sends nothing: the calendar lists them as "Patient not told" with a WhatsApp button for the therapist, and the appointment detail says the patient is not notified automatically. No message carries the file number or the booking code. A child's messages go to the guardian's number.

### 12.1 Messages

| Event | Recipient | Channel | Template / content |
|---|---|---|---|
| Returning patient confirmed directly | Therapist | Email + in-app | `BookingConfirmedMail`, in the therapist's own language |
| New patient request (pending) | Therapist | Email + in-app | `BookingRequestMail`: "{name} wants to book an appointment on {day} at {time} at {location}." |
| Patient cancelled a request | Therapist | In-app only | none |
| Patient cancelled or changed an appointment | Therapist | Email + in-app | Cancelled or changed mail, merged per patient (12.4) |
| Accepted, rejected, changed or cancelled by the therapist (new patient) | Patient | WhatsApp | The four templates above |
| Therapist proposes a new time (new patient) | Patient | WhatsApp | `booking_time_proposed`, after the send delay (9.4) |
| Pending, expired, voided, proposal withdrawn, patient confirmed a proposal | Patient | Nothing | The manage link page shows the status |
| Code asked (new patient) | Patient | WhatsApp | `verification_code` (Authentication), section 7.4 |

1. **Therapist emails:**
    1. Sent to `users.email` through Laravel Mail as queued Mailables, dispatched after commit.
    2. Sent only when `booking_settings.notify_email` is on (section 5.5). In-app notifications are sent either way.
    3. Content: patient name, date, time, duration, location, new or returning, and a button to the Appointments page (pending sheet for requests, the calendar day for confirmed). No phone or other identity data in the email body.
    4. Arabic or English following decision 17. The language is read from `users.locale` when the email is sent (not when the event happened), and falls back to the application locale when it is null. This covers every booking email and the link paused and confirmation failed notices.
    5. Retries, then final failure into `failed_jobs`, same as the reminder job. Never swallowed silently.
2. In-app notifications go through the existing `NotificationService` (not Filament database notifications). System notices use the therapist's id as both `from_user_id` and `to_user_id`.
3. Therapists get no WhatsApp messages about bookings. The `therapist_booking_request` and `therapist_booking_cancelled` WhatsApp templates are dropped.
4. There is no message on receive, expiry or void.
5. `WhatsAppVariableSanitizer` (already extracted, reminders use it with identical output) stays. It is used by the OTP template when enabled. The pending sheet prefill text uses the same newline sanitizing and length cap.

### 12.2 Reminders for booked appointments

1. A directly confirmed or accepted appointment is created through `AppointmentService::create()`, which arms the normal reminder exactly like a manually created appointment (relative or fixed time mode, automation and subscription rules unchanged).
2. If the reminder send time has already passed when the appointment is created, the existing reminder logic decides what happens, same as for a manual appointment made at short notice. Booking adds no special case.
3. Existing reschedule and restore rules apply unchanged.

### 12.3 Staging and template approval

1. `BOOKING_ENABLED=true` on staging only.
2. `MESSAGE_CHANNEL=log` binds `LogMessageChannel implements IMessageChannel`, which logs recipient (masked), template SID and sanitized variables instead of sending. Default stays `whatsapp`. Needed only for reminders and the optional OTP.
3. Staging uses `MAIL_MAILER=log` (or the existing staging mail setup) so booking emails can be checked without reaching real inboxes.
4. With `BOOKING_PATIENT_UPDATES` off, the booking flow sends a new patient one WhatsApp message besides the code, `booking_confirmed`, and only with `WHATSAPP_PROVIDER=meta`. With `MESSAGE_CHANNEL=log` it is written to the log like the OTP.
5. The map and contact buttons open `https://theralink.cloud/map/{code}` and `/contact/{code}`, so on staging they lead to production, where staging codes do not exist. Check buttons on production with a test appointment.

### 12.4 Therapist email merge (v1.11)

1. One email per patient inside `therapist_email_quiet_minutes` (default 5) after that patient's last change. Several bookings of the same patient changed inside the window share one email with the extra lines in it.
2. A returning patient's direct confirm joins the same window ("booked" email). Book then cancel inside the window sends no email. The in-app notice is sent at once either way.
3. The language is read at send time (12.1 item 4).

### 12.5 Anti spam and cost: `BookingSendGuard` (v1.11)

Applies to the booking templates only. The verification code is never counted or held.

1. **Per phone:** `whatsapp_template_per_phone_per_hour` (default 3) booking templates to one number in 60 minutes.
2. **Per therapist:** `whatsapp_booking_per_therapist_per_day` (default 100) booking templates for one therapist's patients per day. Reaching it alerts the administrator.
3. **Rate:** `whatsapp_booking_per_second` (default 1) booking sends per second on the `whatsapp` queue. The sync queue has no rate.
4. **Held, not dropped.** A message over a limit is held and sent when the window allows. A hold that would end after the deadline (the proposal expiry, or the appointment start) is not sent at all, and the therapist is told to call the patient.
5. **Idempotency.** One atomic claim per request, message kind and version. A second run does nothing. Sends are after commit, with 3 tries and a 10 and 30 second backoff.
6. **Permanent failure.** A refusal that a retry cannot fix (bad number, no WhatsApp, template refused) sets `booking_requests.whatsapp_blocked_at` and `whatsapp_block_code`. No further booking template goes to that request's number. The therapist hears about it at once.
7. **Log.** A held or suppressed message is written to `outbound_messages` as `failed` with the reason in `error_code`: `held_phone_cap`, `held_therapist_cap`, `held_rate`, `suppressed_duplicate`, `suppressed_permanent_failure`, `suppressed_changed_back`, `suppressed_hold_expired`.

---

## 13. Manage link (patient)

1. Shown on the done screen (step 6) only, with a "Copy link" button and the line "Save this link to check or cancel your booking." It is not sent by message. Format: `theralink.cloud/booking/{token}`.
2. Token: 40+ random chars, stored hashed, scoped to one request, no login required.
3. Valid for an accepted appointment with no end date: after the appointment it stays reachable and shows "This appointment has passed" (edge 24), with no actions. For a final non accepted status it is valid for 7 days.
4. Shows current status, date, time, location, directions and the clinic phone, in plain words:
    1. Pending: "Request sent. The clinic will contact you to confirm."
    2. Accepted: "Your appointment is confirmed."
    3. Rejected or expired: "The clinic couldn't confirm this time. Please book another time or contact the clinic." with the clinic phone (Call and WhatsApp) and a "Book another time" link.
    4. Voided: "The clinic isn't accepting online bookings right now. Please contact the clinic." with the same buttons.
    5. Cancelled by patient: "You cancelled this request."
    6. Time proposed: the new time and the old one, with Accept and Reject. Withdrawn: a notice that the proposal was withdrawn. An expired or declined proposal reads as rejected.
5. Actions:
    1. Pending: "Cancel request", which moves it to `cancelled_by_patient` (and releases the hold when OTP is enabled).
    2. Accepted and before the cancel cutoff: "Cancel appointment". A patient variant of the cancel path on `AppointmentService` reuses `cancel()`'s steps (clear `close_job_id`, transition, status event with actor patient, reminder invalidation), writes the `appointment.cancelled_by_patient` audit, and notifies the therapist (email if enabled, plus in-app).
    3. Accepted and inside the cutoff: no cancel or change button. Shows "Please contact the clinic" with the phone.
    4. **Change time:** a returning patient moves their own appointment to another day, time or location before the cutoff, at most `max_patient_changes` times (then "Please contact the clinic"). Same capacity and overlap rules as a new booking; a time that cannot be taken leaves the old one. A blocked number can cancel but not change.
6. Cancel requires a confirm step. It's idempotent.
7. The page never shows other patients. No tracking scripts, `Referrer-Policy: no-referrer`.
8. Reminder invalidation on cancel switches to `clearJobIdUnlessClaimed()`, so a cancel racing an in-flight send can't wipe the claim. This fix applies to the therapist cancel path too.

---

## 14. Missed visits and blocked numbers

1. No-shows use the existing `AppointmentStatus::Missed`. A missed online visit is counted and shown to the therapist on the request row ("Missed bookings", with Reset). **Missed visits never block a number.**
2. **Only the platform administrator blocks and unblocks** a number (Admin, Blocked numbers): for one therapist or all therapists, with a reason, who and when. The number is stored encrypted and matched by its hash. Every action is audited (`booking_blocklist.added`, `booking_blocklist.removed`), never with the phone or hash.
3. The therapist sees a read only list on the Booking tab (last three digits, date, "all clinics" for a global block) with "To block a number, contact your administrator." There are no block or unblock controls.
4. A blocked number is treated as in 7.2 step 4 item 5 (generic message after a match; a new patient gets no code). Its waiting request can only be rejected. It can still cancel, not change.
5. Blocking never affects manual booking by the therapist.

---

## 15. Security and anti abuse

### 15.1 Bots and spam

1. Cloudflare Turnstile (existing `VerifyTurnstileTokenAction` and components) before the details step is checked, before submit, and before OTP send when OTP is enabled.
2. Honeypot field on forms, same pattern as `ProtectContactForm`.
3. Laravel rate limiters (Redis backed via `CACHE_STORE=redis`), defined like `PublicIntakeServiceProvider`, keyed by hashed IP, phone hash and therapist.

### 15.2 Rate limits

| Action | Limit |
|---|---|
| Booking code match, failed | 5 per phone hash per hour across all therapists, 30 per IP per hour (spec now matches config). Then the returning path is locked for the hour (7.2 step 4 item 5) |
| Submit, created | 30 created requests or bookings per IP per day (`submit_created_per_ip_per_day`) and 5 per phone hash per day across all therapists (`submit_per_phone_per_day`). Only a request or booking that was created counts: a failed file match, a taken slot or a limit answer gives the place back |
| Submit, attempts | 90 per IP per hour (`submit_attempts_per_ip_per_hour`), every submit that gets past the form checks, whatever its outcome. A loose cap that also bounds file number guessing |
| Pending per phone | 1 pending request per phone hash per therapist (15.3) |
| Slot listing | 180 requests per IP per minute (was 60; v1.8 keeps the current value, see the note under this table) |
| Global per link | When pending requests on one link reach 30, new submissions are paused, the therapist is notified, and the page shows "not accepting new requests right now" |
| OTP send (with `booking.otp_enabled`) | 3 per phone per hour, 6 per phone per day (`otp_per_phone_per_day`), 10 per IP per hour, 60 s cooldown |
| OTP verify (with `booking.otp_enabled`) | 5 attempts per code, and 5 wrong codes per phone per hour (`otp_wrong_per_phone_per_hour`) |
| WhatsApp booking templates | 3 per phone per hour, 100 per therapist per day, 1 per second (12.5) |
| Booking code regenerate (admin) | 5 per patient account per hour |

**v1.8 decision on the per IP numbers.** The current values stay (slot listing 180 per IP per minute, submit 90 per IP per hour and 30 per IP per day). Many Lebanese phones share one carrier address, so a smaller IP limit would lock out real patients; the per phone and per code limits are what stop one person. The reason is written next to the numbers in `config/booking.php`.

All numbers live in `config/booking.php`. The created counters take their place first with an atomic increment and give it back when the submit ends in anything but a created request, so simultaneous submits cannot pass a limit that has one place left. The public booking routes also carry a generous route throttle (`route_throttle_per_minute`, default 240 per IP per minute; spec now matches config) in front of these.

Anti spam in front of the code: Turnstile and honeypot, libphonenumber validation and the country allowlist, max 1 pending request per phone hash per therapist, the created and attempts limits above, the flood pause at 30 pending per link, and the administrator's block list. Rejected or expired requests free the phone for a new request.

### 15.3 Booking limits (checked at submit, inside the transaction)

On the new patient path both phone limits below are checked only at submit, never earlier in the flow (15.4 item 1).

1. Max 1 pending request per phone hash per therapist.
2. Max N upcoming online origin appointments per phone per therapist (setting "Upcoming bookings per patient", default 2, 1 to 10). Counts accepted requests whose appointment is scheduled, online origin and still in the future, so a manual appointment, a cancelled one or a past one does not count. Direct confirmed appointments count. Public link and patient portal use the same setting.
3. Number not blocked by the administrator.
5. Upcoming bookings above the limit: the therapist may still accept, after a warning on the request row.
4. Booking enabled, subscription not locked out.

### 15.4 Privacy and phone handling

1. No phone enumeration: identical responses whether a phone exists or not. A failed file match always gives the same neutral message, never which part was wrong.
    1. A new patient submit on a phone that already has a pending request with this therapist shows the normal "Request sent" screen and creates nothing new. The therapist already has the first request from that phone.
    2. A new patient submit on a phone at the upcoming limit gets the same generic message as a blocked number: "Online booking is not available for this number. Please contact the clinic directly." with the clinic phone.
    3. Both checks run at submit, not at the details step.
    4. Some disclosure is unavoidable while OTP is off: the generic message still tells a stranger that the number is either at a limit or blocked. Turning `booking.otp_enabled` on closes it, because nothing is answered before the visitor proves the phone.
2. Masked names only: the returning review screen shows the matched file's masked name. With OTP enabled, the masked candidate list shows only after OTP.
3. Phones in `users` are plain and already indexed by `users.phone_normalized`. Patient matching uses `phone_normalized = comparable(phone)` joined to `patients.therapist_id`. No new index on existing tables.
4. Booking tables never store a plain phone. They store `phone_hash` (HMAC SHA256 of the comparable phone, key `BOOKING_PHONE_HASH_KEY`) for lookups and, on `booking_requests` only, `phone_e164` encrypted for sending and `ip_hash` (HMAC SHA256 of the client IP, key `BOOKING_IP_HASH_KEY`, no fallback). Rows written before v1.6.3 hold a plain SHA256 and are left as they are; nothing compares `ip_hash`.
5. Booking stores no intake or medical answers: a request holds a name and a phone, nothing else about the patient's health.
6. Rejected, expired, cancelled and void requests: name and phone are purged 30 days after the final status. The status row and phone hash stay for stats and strikes.
7. Manage tokens and OTPs stored hashed only. Booking codes entered on the public page are never logged, flashed back or stored on the request; only the matched `patient_id` is.
8. Booking pages send `noindex`, no referrer leakage of tokens, and no tracking scripts on the manage link page.
9. Therapist emails carry no phone or identity data beyond the patient name (section 12.1.3).
10. **No other user's name in the therapist's booking surfaces.** The pending sheet, the accept modal, the calendar placeholder, the in-app notification, the therapist email, the audit presenter and System Activity show a name only from the request itself (what the requester typed) or from a patient of this therapist. A phone owner who is not this therapist's patient is "an account", never a name, a therapist, a file number or any detail held by another therapist. The audit stores no phone owner field.
11. A new patient submit on a phone that has a file here gets the same answer as any other new patient (7.2 item 2). The file shows only on the therapist's pending sheet.

### 15.5 Integrity

1. Every write goes through Actions and Eloquent (casts respected). No query builder `update()` on encrypted columns.
2. Authorization: therapists see and act only on their own requests (Filament policies in `Booking/Policies`). Patient panel users only on their own.
3. All public endpoints validate that the slug, location and patient belong to the same therapist.
4. `AppointmentRepository::update()` strips `source`, so no edit path can rewrite provenance or remove the "Online booked" badge.

---

## 16. Data model

Precondition: migration `2026_09_29_000001_drop_appointment_confirmation_columns` is applied in every environment before any booking migration runs, so `appointment_schedules` never carries both `status_source` and `source`.

All `therapist_id` columns below are FK `users.id` ON DELETE CASCADE. All `therapist_location_id` columns are FK `therapist_locations.id` ON DELETE CASCADE, with ownership validated in Actions (section 5.4.6) — **except `booking_requests.therapist_location_id`, which is nullable and ON DELETE SET NULL** (see 16.5).

### 16.1 `booking_settings` (one per therapist)

`id`, `therapist_id` (unique), `enabled`, `slug` (unique), `new_duration_min`, `returning_duration_min`, `buffer_min`, `slot_step_min`, `min_notice_hours`, `horizon_days`, `daily_cap` (nullable), `response_window_hours`, `cancel_cutoff_hours`, `strike_limit` (unused since v1.9, kept), `max_upcoming_per_phone`, `max_patient_changes`, `notify_email`, timestamps.

### 16.2 `booking_slug_history`

`id`, `therapist_id`, `slug` (unique), `mode` (`redirect`, `dead`), `created_at`.

### 16.2b `booking_location_settings`

`id`, `therapist_id`, `therapist_location_id`, `offered` (bool), `capacity` (1 to 10, default 1), timestamps. Unique (`therapist_id`, `therapist_location_id`).

### 16.3 `booking_working_hours`

`id`, `therapist_id`, `therapist_location_id`, `weekday` (0 to 6, 0 = Sunday), `start_time`, `end_time`, timestamps. Check `start_time < end_time`. No overlap per therapist + location + weekday, validated in the Action.

### 16.4 `booking_blocks`

`id`, `therapist_id`, `therapist_location_id` (nullable means all locations), `start_date`, `end_date`, `start_time` (nullable), `end_time` (nullable), `label` (nullable), timestamps. Check `start_date <= end_date`, and both times null or both set.

### 16.5 `booking_requests`

`id`, `uuid` (unique), `therapist_id`, `therapist_location_id` (nullable, FK `therapist_locations.id` ON DELETE SET NULL), `patient_id` (nullable, FK `patients.id` ON DELETE SET NULL), `phone_owner_user_id` (nullable, FK `users.id` ON DELETE SET NULL, hint only), `source` (`public_link`, `patient_portal`), `patient_type` (`new`, `returning`), `confirmed_directly` (bool, default false), `date`, `start_time`, `duration_min`, `timezone_snapshot`, `status`, `phone_e164` (encrypted text), `phone_hash` (char 64), `full_name` (encrypted text, nullable after purge), `phone_verified` (bool, default false, true only when the phone passed a code, 6.1), `utm` (JSON, nullable), `reject_reason` (nullable, 200), `manage_token_hash` (unique), `idempotency_key` (unique), `expires_at` (nullable, null for direct confirm), `decided_by` (nullable, FK `users.id` ON DELETE SET NULL), `decided_at` (nullable), `appointment_schedule_id` (nullable, unique, FK ON DELETE SET NULL), `purged_at` (nullable), `ip_hash`, timestamps.

Indexes: (`therapist_id`, `status`, `date`), (`phone_hash`, `therapist_id`, `status`), (`expires_at`, `status`).

`therapist_location_id` is SET NULL rather than CASCADE because a hard location delete must never erase request history — strikes, stats and the audit trail all read these rows. The column is nullable only so the FK can release; **a location is required at creation**, enforced in `CreateBookingRequestAction`, not by the column. Null therefore means "the location was hard deleted", never "never set". Deactivating a location is a soft delete (decision 9), which leaves the column intact. The `booking_settings` children — `booking_location_settings`, `booking_working_hours`, `booking_blocks` — stay CASCADE: they are configuration, not history.

### 16.6 `booking_strikes`

`id`, `therapist_id`, `phone_hash`, `appointment_schedule_id` (unique, FK ON DELETE CASCADE), `created_at`. Index (`therapist_id`, `phone_hash`).

### 16.7 `booking_otps`

`id`, `therapist_id`, `phone_hash`, `code_hash`, `attempts` (default 0), `expires_at`, `verified_at` (nullable), `invalidated_at` (nullable), `created_at`. Index (`phone_hash`, `therapist_id`, `expires_at`). Rows older than 24 hours are deleted by the daily purge job. Cooldowns and send quotas live in Redis rate limiters, not here. Used only when `booking.otp_enabled` is true; the table stays.

### 16.8 Changes to existing tables

**v1.10:** `users.booking_code_hash` (nullable, unique, a collision guard only) and `users.booking_code_encrypted` (nullable text). A new migration backfills a code for every activated Patient role account (an activation token was used, `account_activation_tokens.consumed_at` set, or `users.account_claimed_at` not null; a password alone does not count, since every patient gets a random password at creation, and neither does `portal_enabled_at`, which is set when the link is sent), then drops `patients.booking_code` and its unique index with `therapist_id` (added by migration `2026_12_16_000001`). `down()` restores the empty column and drops the new ones; the old per file codes cannot come back.

1. `appointment_schedules.source varchar(20) NOT NULL DEFAULT 'manual'` (`manual`, `online_booking`). Existing rows take the default, nothing else is rewritten. This column drives the "Online booked" badge.
2. `audit_logs.actor_type varchar(20) NULL` (`patient`, `therapist`, `system`, `admin`). Existing rows stay null. `AuditLogService::log()` gets an optional `actorType` parameter; existing callers are unchanged.
3. No new appointment status.
4. `therapist_profiles.title varchar(10) NULL` (`dr`, `mr`, `ms`, `mrs`), v1.5. Existing rows stay null, so no reminder text changes.
5. v1.6 changes, all on booking tables (migrations `2026_10_05_000001` to `000004`, each reversible): `booking_requests.phone_verified boolean NOT NULL DEFAULT false`; `booking_requests.intake` and `booking_settings.intake_enabled` dropped (`down()` restores the columns empty, the answers cannot come back); new `booking_link_visits` (`therapist_id` FK users, `date`, `visits`, unique on therapist and date, no personal data); new `therapist_photos` (`therapist_id` unique FK users, `version`, timestamps). The file match reads the existing `patients.file_no` (unique). Failed match counters live in Redis rate limiters. `config/booking.php` gains `otp_enabled` (env `BOOKING_OTP_ENABLED`, default false). No migration touches a non booking table other than creating `therapist_photos`.

All migrations additive and reversible. Production migrations are run manually over SSH (known CI gap).

**v1.11 (migrations `2026_12_19_000001`, `000002` and `100001`, additive, no backfill), all on `booking_requests`:**

- Proposal: `proposed_date`, `proposed_start_time`, `proposed_at`, `proposed_by`, `proposal_sent_at`.
- Drafts: `proposal_version`, `proposal_dispatch_at`, `proposals_sent`, `sent_proposed_date`, `sent_proposed_start_time`, `original_slot_lost`.
- Send block: `whatsapp_blocked_at`, `whatsapp_block_code`.
- Statuses `time_proposed` and `declined` added to the status values.

**v1.8 (migrations `2026_11_25_000001` to `000004`, each additive and reversible, no backfill):**

- `booking_requests.src varchar(16) NULL` (`whatsapp`, `instagram`, `qr`, `direct`). Existing rows stay null.
- `booking_link_visits.src varchar(16) NOT NULL DEFAULT 'direct'`; the unique key becomes (`therapist_id`, `date`, `src`). Existing rows take `direct`.
- New table `booking_blocked_phones` (`id`, `therapist_id` FK users cascade, `phone_hash char(64)`, `phone_hint varchar(8) NULL`, `created_at`), unique (`therapist_id`, `phone_hash`) (section 14.5).
- `users.locale varchar(5) NULL`. Existing rows stay null.
- `booking_settings.response_window_hours` column default 12 (`ALTER ... SET DEFAULT` only, no UPDATE).
- New audit events `booking_blocklist.added` and `booking_blocklist.removed` (section 21).

---

## 17. Architecture mapping

| Layer | Items |
|---|---|
| Actions | `UpdateBookingSettingsAction` (includes `notify_email`), `MoveBookingLinkToNameFormatAction`, `ChangeAppointmentByPatientAction`, `SaveWorkingHoursAction`, `SaveLocationSettingsAction`, `CreateBookingBlockAction`, `DeleteBookingBlockAction`, `SendBookingOtpAction` and `VerifyBookingOtpAction` (OTP flag only), `CreateBookingRequestAction` (routes to direct confirm or pending), `AcceptBookingRequestAction` (shared accept transaction), `RejectBookingRequestAction`, `CancelBookingRequestByPatientAction`, `CancelAppointmentByPatientAction`, `ExpireBookingRequestsAction`, `VoidBookingRequestsAction`, `ProposeBookingTimeAction`, `SendBookingTimeProposalAction`, `SendTimeProposalNowAction`, `WithdrawTimeProposalAction`, `AnswerTimeProposalAction`, `CatchUpOverdueTimeProposalsAction`, `SyncStrikeForAppointmentAction`, `ResetStrikesAction`, `PurgeBookingRequestDataAction` |
| Services | `AvailabilityService`, `BookingLimitService`, `BookingOtpService` (OTP flag only), `BookingNotificationService` (therapist email with the `notify_email` check and in-app; no patient messages), `BookingPhoneService` (libphonenumber validation, allowlist, E.164, comparable, hash), `BookingTokenService`, `BookingLockService`, `BookingSendGuard` (12.5), `BookingChangeNotices` (patient notices and the therapist email window), `BookingRequestExpiry`, `ReturningPatientMatcher` (phone first, then a constant time compare of the account's code hash; reachable files at this therapist for step 4, the "Who is this booking for?" step and the re-check at submit and accept; candidate list only with OTP), `BookingRateLimits` file match keys (failed match counters and the hour lock, per phone hash across all therapists and per IP), `AccountBookingCodeService` (creates, hashes, encrypts, verifies and regenerates the account code; used by `activateAccountWithPassword` and the admin regenerate action `AdminPatientController::regenerateBookingCode`, audited and rate limited), `PatientContactLinkBuilder` (`wa.me` prefill and `tel:` links for the pending sheet and the manage page) |
| Repositories | `BookingSettingsRepository`, `LocationSettingsRepository`, `WorkingHoursRepository`, `BookingBlockRepository`, `BookingRequestRepository`, `BookingOtpRepository`, `StrikeRepository` |
| Mail | `BookingConfirmedMail`, `BookingRequestMail`, `BookingCancelledByPatientMail` (queued, after commit) |
| DTO | `SlotQueryData`, `SlotData`, `CreateBookingRequestData`, `AcceptBookingRequestData`, `RejectBookingRequestData` |
| Enums | `BookingPatientMessage`, `BookingRequestStatus` (with `InvalidBookingTransition`), `BookingRequestSource`, `BookingPatientType`, `AppointmentSource` (in Appointments), `AuditActorType` (in Core Audit) |
| Shared additions | `WhatsAppVariableSanitizer`, `LogMessageChannel`, patient variant of the cancel path, booking code with copy button on the patient profile page and on the admin patient page (account level, next to the activation section), `source` on `CreateAppointmentData`, "Online booked" badge on calendar events and the appointment modal |
| Reused | `AppointmentService`, `PatientService::createForTherapist()`, guardian link mechanism, `IAppointmentClock`, `PhoneE164Normalizer::comparable()`, `PatientSearchService::userByNormalizedPhone()`, `NotificationService`, `IMessageChannel` (OTP only), `AuditLogService`, `TherapistSubscriptionGuard`, `VerifyTurnstileTokenAction` |

Every interface that exists (polymorphic drivers only, rule 8) is bound in `BookingServiceProvider`.

---

## 18. Scheduled jobs

| Job | Schedule | Behavior |
|---|---|---|
| `ExpireBookingRequestsJob` | Every 5 min, `withoutOverlapping()->onOneServer()` | Moves `pending` and `time_proposed` past `expires_at` to `expired`. Also voids pending requests of therapists whose subscription is locked out (there is no subscription end event). Claims rows, idempotent. Sends nothing to the patient; the manage link page shows the new status |
| `CatchUpTimeProposalsJob` | Every minute | Queues the send again for a `time_proposed` request whose `proposal_dispatch_at` is overdue by more than `proposal_send_catchup_minutes` (default 2). Idempotent per version |
| `booking:expiry-heartbeat` | Every 5 min, a scheduled command (no web traffic or queue needed) | Reports `booking.expiry_job_stopped` when a request is overdue or the expiry job has not run for 15 minutes, at most once an hour |
| `PurgeBookingRequestDataJob` | Daily 03:15, `withoutOverlapping()->onOneServer()` | Purges name and phone on final non accepted requests older than 30 days, deletes `booking_otps` older than 24 hours |
| Location and settings listeners | Event driven | Booking disabled: existing pending stay actionable. Location soft deleted or set not offered: pending requests show as conflict (computed live, no write needed) |

---

## 19. Edge case catalogue

| # | Case | Expected behavior |
|---|---|---|
| 1 | Several patients submit the same slot at the same moment | Direct confirms: allowed up to the location's capacity, lock + re-check, the first N are confirmed, the next sees "This time was just taken" and the next available slots. New patients: every request is saved as pending, none takes capacity (OTP off). The therapist decides at accept (edges 52 and 53) |
| 1b | Capacity lowered while a slot already has more bookings than the new capacity | Existing bookings untouched, slot stops being offered. Pending requests over the new capacity show as conflict |
| 1c | Sessions of different lengths partially overlap at a location with capacity 2 | Counted at every moment, a third overlapping booking is refused only where three would overlap |
| 1d | Patient changes location after picking a time | Date and time cleared, slots reloaded for the new location |
| 1e | Patient tampers with the location id | Rejected server side unless it belongs to the therapist and is offered |
| 1f | Therapist booked at location A at 10:00, patient picks location B at 10:00 | Slot not offered at B, regardless of B's capacity |
| 2 | Double click or refresh on submit | Idempotency key returns the same request, no second appointment |
| 3 | Therapist adds a manual appointment that fills or exceeds a slot's capacity while requests are pending | Confirm step in the booking modal. If saved anyway, pending requests that no longer fit show as conflict and accept is disabled |
| 4 | Therapist accepts after the slot time passed | Request is already expired, accept blocked. The manage page shows the plain expired text |
| 5 | Therapist clicks accept twice or in two tabs | Second call sees non pending, shows "already handled" |
| 6 | Accept and expiry job run at the same time | Row lock: only one wins |
| 7 | Block created over pending requests | Prompt to reject them in bulk or keep them |
| 8 | Working hours changed after requests exist | Requests unchanged, shown as conflict if outside new hours |
| 9 | Location soft deleted or set not offered with pending requests | Shown as conflict, accept blocked, reject allowed |
| 10 | Subscription locked out with pending requests | Expiry job voids them. No message; the manage link page says the clinic isn't accepting online bookings right now |
| 11 | Online booking disabled with pending requests | Existing requests stay actionable, page closed to new ones |
| 12 | Practice time zone changed | Requests and appointments keep their date and time, labels unchanged |
| 13 | DST gap or overlap day | Non existent times skipped, duplicate times shown once |
| 14 | Family members share one phone | One user per phone. Each family member with a file books as returning with the shared phone and the account holder's booking code, choosing who it is for (edge 50). A member new to the clinic can send a new patient request while the shared phone's owner has a file here: it is pending and the therapist sees the owner's file number on it (7.2, edge 16). If the owner has no file at this therapist the member continues as new, pending, then accept as Link to existing or Create as dependent |
| 15 | Returning patient whose number changed | No file match, neutral message. Continues as new (pending). No phone owner hint |
| 16 | New patient whose phone already belongs to a user | If the owner has a non deleted file here, or is the active guardian of one: pending, the patient sees the normal "Request sent" screen and nothing about the file, the sheet shows "This number already has a file here: P-xxxx" (7.2). If the owner has no file at this therapist (account only, or files at other therapists only): pending. The sheet says only "This number already has a TheraLink account". Accept modal requires Link to existing or Create as dependent. Never a second user with that phone |
| 17 | Patient changes from returning to new mid flow ("Continue as a new patient") | Phone kept, name asked, duration changes, slot re-validated, back to step 3 if it no longer fits. Booking becomes pending |
| 18 | Slot fits for returning duration but not new | Only valid slots for the chosen type are listed |
| 19 | OTP not delivered (only with `booking.otp_enabled`) | Resend after cooldown, the clinic phone shown as fallback |
| 20 | OTP pumping attack (only with `booking.otp_enabled`) | Country allowlist, libphonenumber validation, Turnstile, per phone and per IP limits |
| 21 | Patient at the upcoming appointment limit | Returning path, after a file match: a clear message with the clinic phone. New patient path: checked at submit, the same generic message as a blocked number (15.4 item 1) |
| 22 | Number blocked by the administrator | Generic message, no reason revealed, no direct confirm. Missed visits never block |
| 23 | Patient cancels inside the cutoff | No button, contact clinic message |
| 24 | Manage link opened after the appointment | Shows "This appointment has passed" |
| 25 | Old name based link after it moved to a code | 301 to the code, path and query kept |
| 26 | Old slug after a link reset | "Link no longer active" page |
| 27 | Confirm or accept close to the appointment, after the reminder send time | No booking message. The normal reminder logic handles it exactly as for a manual appointment made at short notice |
| 28 | Confirm or accept well before the appointment | No booking message. Normal reminder fires later as usual |
| 29 | Reminder send fails after confirm or accept | Same as any appointment: failure goes to `failed_jobs`. The appointment stays |
| 30 | Therapist email send fails | Booking unaffected, failure goes to `failed_jobs`, in-app notification still shown |
| 31 | Daily cap and pending requests | Pending requests do not count toward the cap (OTP off), so they never hide slots. The cap counts accepted online appointments; an accept that would pass the cap is blocked and the row shows as conflict. With OTP on, holds count and slots reappear on release |
| 32 | Booking for a child | Allowed, the parent enters the child's name. For a new child the therapist completes DOB on the patient profile after accept |
| 33 | Pending request flood on one link | Link paused at 30 pending, therapist notified. Also limited by 1 pending per phone and the created and attempts limits per IP (15.2) |
| 34 | Portal patient books with a therapist who disabled online booking | Therapist not listed |
| 35 | Chosen patient soft deleted between request and accept | Never restored silently. The accept dialog offers "Restore old file", "Create new file" or Reject, with no default selected (11.1 step 4) |
| 36 | Therapist at plan patient limit when accepting a new patient | Accept aborted with a plan limit message, request stays pending |
| 37 | Existing data already has overlapping appointments | Treated as full where over capacity, no error, nothing rewritten |
| 38 | Patient cancels while the reminder is being delivered | Claim survives (`clearJobIdUnlessClaimed()`), no stuck or duplicate reminder |
| 39 | Appointment created from a booking is hard deleted | `booking_requests.appointment_schedule_id` set null, request stays `accepted` for history |
| 40 | Accepted online appointment marked missed 10 days after it ended | Status changes as today, no strike recorded |
| 41 | Returning patient with a file match picks a slot with a free place | Confirmed at submit, appears in the calendar with "Online booked", therapist emailed (if enabled) and notified in-app. No message to the patient; the done screen and manage link show the confirmation. Normal reminder armed |
| 42 | Returning patient's slot fills between listing and submit | Nothing created, "This time was just taken" with the next 3 slots |
| 43 | Returning patient's file soft deleted between step 4 and submit | Nothing created, the neutral no match message, counts as a failed match. The patient can continue as new |
| 44 | Phone belongs to a patient of a different therapist only | No file match for this therapist, neutral message, continues as new, pending. The other therapist's patient is never shown |
| 45 | Two returning patients submit the last free place at the same moment | Lock: first is confirmed, second sees "this time was just taken" |
| 46 | Therapist turned booking emails off | No booking emails, in-app notifications unchanged. Patients get no booking messages either way |
| 47 | Directly confirmed appointment rescheduled or edited by the therapist | "Online booked" badge stays, `source` can't be changed |
| 48 | Wrong booking code with a known phone (or a file number typed as a code) | Neutral no match, Try again or Continue as a new patient. Counts as a failed match |
| 49 | A patient's booking code used at a therapist where the phone has no file | Neutral no match, identical to any other miss. Counts as a failed match |
| 50 | Child booked with the parent's phone and the parent's booking code | The parent's account has more than one reachable file here, so "Who is this booking for?" lets them pick the child, a dependent linked through an active guardian link: confirmed directly. A child has no code of its own |
| 51 | Brute force on booking codes | After 5 failed matches for the phone hash (across all therapists) in an hour, or 30 from the IP, the returning path is locked for the hour |
| 52 | Two new patients request the same time | Both saved as pending, no capacity taken (OTP off). Both rows show "Same time". The therapist contacts both and accepts one; with capacity 1 the other row then shows as conflict and can only be rejected |
| 53 | Accept when the time filled meanwhile (manual appointment, a direct confirm, or another accepted request) | Re-check under the lock fails, "This time is now full", accept blocked, row shows as conflict. Reject allowed. Nothing sent to the patient |
| 54 | Rejected or expired request, patient opens the manage link | "The clinic couldn't confirm this time. Please book another time or contact the clinic." with Call and WhatsApp buttons and Book another time |
| 55 | New patient submits again while a request is pending | Checked at submit. The normal "Request sent" screen, and nothing new is created (15.4 item 1). Rejected, expired and cancelled requests do not count |

---

## 20. UI and copy notes

1. Plain, human tone. No emojis.
2. Every error has a next step (another time, the clinic phone, or retry).
3. The done page says what happens next in plain words ("Your appointment is confirmed." or "Request sent. The clinic will contact you to confirm.") and shows the manage link with a copy button. It never promises a WhatsApp or email message.
4. Times always show duration and zone label, in the page language, for every visitor (6.3 item 2).
5. The "Online booked" badge is small and quiet, same weight as other event labels. It never hides the patient name.
6. Physio panel CSS follows panel conventions (`theralink.mdc:116`): page stylesheets under `public/css/filament/` or scoped `<style>` blocks, raw `@media` and `@container`, page prefixed class names.
7. Public pages: Blade + Tailwind through `resources/css/booking-public.css`, RTL ready with logical utilities only.
8. Therapist emails: short, one action button, same plain tone, no marketing footer.

---

## 21. Audit events

`booking_request.created`, `booking_request.confirmed_direct`, `booking_request.accepted`, `booking_request.rejected`, `booking_request.expired`, `booking_request.cancelled_by_patient`, `booking_request.voided`, `booking_request.purged`, `booking_request.confirmation_whatsapp_sent` (v1.7), `booking_settings.updated`, `booking_link.slug_changed`, `booking_link.reset` (old rows only), `appointment.changed_by_patient`, `booking_block.created`, `booking_block.deleted`, `appointment.cancelled_by_patient`, `booking_strike.added`, `booking_strike.removed`, `booking_strike.reset`, `booking_blocklist.added`, `booking_blocklist.removed` (v1.8).

1. Each event sets `actor_type`, actor id (null for system and patient), entity (the request or appointment) and changed fields.
2. Each action is registered in `AuditActionCatalog::ACTIONS` with a presenter in `ActivityPresenterRegistry`, using whatever shape the System Activity refactor lands with. Re-check that API before the first task that writes audit events.
3. The presenter redacts `phone`, `phone_e164`, `phone_hash` and identity fields.
4. The System Activity actor filter shows patient actions as "Patient", not "System".

---

## 22. Testing plan

1. Pest feature tests for every row of section 19.
2. Availability engine unit tests: ranges, buffers, blocks, capacity, cross location, cap, minimum notice, horizon, DST. Unverified pending requests never reduce capacity or the cap; holds count only with `booking.otp_enabled` on.
3. Concurrency test: a second DB connection holds `pg_advisory_xact_lock(hashtext('booking_therapist:' || id))` and proves the lock is taken, same technique as `PatientFileNoGenerationTest`. Parallel direct confirms produce exactly `capacity` appointments with capacity 1 and 3. Parallel accepts of pending requests for the same time produce exactly `capacity` appointments, the rest are blocked as conflict.
4. Multi location tests: per location slots, cross location overlap, location change resets the slot, tampered location id rejected.
5. Time travel tests (`travelTo`): expiry job, response window, slot start expiry, void sweep, strike window.
6. Reminder tests: a directly confirmed or accepted appointment arms the same reminder as a manual appointment (relative and fixed modes), and no booking message is sent to the patient (`IMessageChannel` fake records nothing for booking). The old reminder window tests are dropped.
7. Security tests: enumeration (identical responses for every no match reason), booking code match limits and the hour lock, submit limits, token scope, cross therapist access denied, another therapist's patient never matched. OTP attempts tested with the flag on.
8. Encrypted columns: round trip tests on all encrypted booking fields.
9. Existing data safety: tests proving returning and linked patients are never modified, and `source` can't be changed by update.
10. Direct confirm tests: file match with free place confirms, file match with full slot creates nothing, no match never confirms and continues as new, new never confirms, portal patient confirms, a dependent's file chosen on the "Who is this booking for?" screen with the guardian's phone and code confirms only with an active guardian link.
11. Email tests (`Mail::fake()`): right Mailable per event, nothing sent when `notify_email` is off, nothing sent before commit, no phone in the body.
12. Calendar tests: confirmed online appointments returned by `getCalendarEvents()` with the badge flag, manual ones without it.
13. File number flow tests (T15): match rules (case, optional `P-` prefix, soft deleted, other therapist, dependent), neutral message identical for every reason, limits per phone hash and per IP, lock for the hour, Continue as a new patient switches duration and re-validates, OTP off hides every OTP screen and the candidate list, OTP on keeps the v1.5 flow, pending sheet WhatsApp prefill (both locales, URL encoded, sanitized) and Call links, manage page texts for every status, file number shown on the Physio patient profile and in the portal.
13a. Account booking code tests (v1.10):
    1. Activation creates exactly one code, and a second activation keeps it.
    2. A second therapist adding the same phone keeps the same code.
    3. Guardian plus dependents, with and without the "Who is this booking for?" screen (one reachable file skips it; more than one shows it, first names only; a patient id outside the reachable files is refused under the lock).
    4. The old code is rejected after the admin regenerates it, regenerate is audited (who and when, no code) and limited to 5 per account per hour.
    5. Per phone lockout across therapists (5 per hour) and the per IP limit (30 per hour).
    6. A phone with no account or not activated gets the identical no match response, with "Ask your therapist for an activation link".
    7. The backfill migration: accounts with a password or a claim date get a code, others and therapist and admin users get none, `patients.booking_code` is gone.
    8. The code is never in logs, URLs, WhatsApp messages, emails, exports or audit payloads, and the therapist never sees it (`BookingCodeNeverForTherapistTest` extended).
14. Cleanup tests (T15): intake gone from the request, the settings and the accept; the Booking tab does not show or write the hidden settings; no booking patient message class, template key or reminder window method exists; therapist photo processing (orientation, EXIF strip, square crop, both sizes, a refused file); QR download, calendar links, visits counter and the monthly line.
14. STOP gate runs: full suite excluding Browser, twice, against an isolated database (`PEST_DB_DATABASE=therapist_testing_booking`), identical counts both times. Baseline failures recorded at the start of each task are expected, not fixed.

---

## 23. Decisions (closed)

| # | Decision | Final |
|---|---|---|
| 1 | Pending requests hold the slot | No, v1.6. Unverified pending requests take no capacity and do not count toward the daily cap. Accept re-checks capacity under the lock. Only with `booking.otp_enabled` on does an OTP verified pending request hold, as in v1.5 |
| 2 | OTP channel while Meta verification is stuck | Code: `booking.otp_enabled` defaults to true since v1.8 (config wins over the earlier text). WhatsApp only, staging uses `MESSAGE_CHANNEL=log`. The env key can switch it off |
| 3 | No-show status | Reuse `AppointmentStatus::Missed`. Strike only for online origin within 7 days after end |
| 4 | Portal activation on accept | No, therapist uses the existing manual activation |
| 5 | Intake mapping | Removed in v1.6.1. There is no intake step. Accept copies only the name and phone into the patient it creates |
| 6 | OTP storage | `booking_otps` table for code, attempts, expiry. Redis rate limiters for cooldowns and quotas. Kept for the optional OTP feature |
| 7 | Reject reason to patient | v1.9: a new patient gets the listed reason by WhatsApp (when patient messages are on). The therapist's own "other" text is never sent. The manage link page shows the plain text only |
| 8 | Phone handling | Canonical form `comparable()`. Patient matching via `users.phone_normalized`. HMAC `phone_hash` on booking tables only. libphonenumber at the booking boundary |
| 9 | Location active state | Soft delete means inactive. Booking availability per location via `offered` |
| 10 | Audit actor | New nullable `audit_logs.actor_type` |
| 11 | System in-app notifications | Therapist id as sender and recipient |
| 12 | Who gets confirmed without the therapist | Returning patients whose phone and booking code match a file at this therapist, and portal patients, when the slot has room. No approval mode setting |
| 13 | What a new patient enters | Name and phone only. No account. Therapist completes the profile after accept |
| 14 | Therapist channel for booking alerts | Email + in-app. No therapist WhatsApp. Emails can be turned off, in-app can't |
| 15 | Marking online appointments | "Online booked" badge from `appointment_schedules.source` |
| 16 | Patient message language | Stored on the request: `booking_requests.locale` (varchar(5), NOT NULL, default `en`). Set at submit from the public page locale (`tl_locale`, `PublicLocale`), or from the signed in user's locale in the portal flow. Every patient message uses it. The language is never guessed from the name |
| 17 | Therapist email language | **v1.8:** the panel language switch now remembers the choice on the user: nullable `users.locale` (`en` or `ar`), written by `PUT /api/locale` when the therapist switches language. The therapist's booking emails and in-app notices use it and fall back to the application locale when it is null. Before v1.8 the switch only wrote the `tl_locale` cookie and nothing per user existed. Additive migration, no backfill: a therapist who never switched keeps the application locale |
| 18 | Purge scope | `PurgeBookingRequestDataAction` also nulls `phone_e164` (nullable column) on final, not accepted requests older than 30 days. `phone_hash` stays. An accepted request is never purged |
| 19 | Manage token | HMAC of the request uuid under its own key `BOOKING_MANAGE_TOKEN_KEY`: never `APP_KEY`, no fallback, throws when missing like `BOOKING_PHONE_HASH_KEY`. At least 40 URL safe characters (48 today), only its hash is stored, the uuid alone never opens the page, the token never appears in logs or audit payloads. Rotating the key: links already handed out keep working (their hash is stored), but a link derived later for an older request no longer matches |
| 20 | Styling of the public pages | Tailwind, built by Vite from `resources/css/booking-public.css`, on the public site's fonts (Manrope, IBM Plex Sans Arabic) and palette, with logical utilities only so right to left needs no second stylesheet. The plain stylesheet is gone. Physio panel CSS is unchanged |
| 21 | How a returning patient is verified | v1.9: phone plus booking code, no WhatsApp code. v1.10: the code is the patient account's, matched by phone first with a constant time compare, and a returning patient with more than one reachable file chooses who the booking is for |
| 22 | Booking code input | Upper cased, Arabic digits read, spaces and dashes dropped. Never stored on the request, logged or put in a URL. v1.10: stored on `users` as a keyed hash (`BOOKING_CODE_HASH_KEY`) plus an encrypted copy for display, one per patient account |
| 23 | No match message | One neutral message for every reason: "We couldn't find a file with these details. Ask your therapist for an activation link." with Try again and Continue as a new patient. Never reveals which part was wrong or whether the phone exists |
| 24 | Code match brute force limit | v1.10: 5 failed matches per phone hash per hour across all therapists, 30 per IP per hour, then locked for the hour |
| 25 | OTP | v1.9: on by default, asked from new patients only |
| 26 | Patient booking messages | v1.9: accepted, rejected, changed and cancelled for new patients, behind `BOOKING_PATIENT_UPDATES` (default off). v1.11: plus `booking_time_proposed`. Nothing for returning patients |
| 27 | How the therapist reaches a new patient | WhatsApp (`wa.me` with a prefilled message in the request locale) and Call (`tel:`) buttons on each pending row. Nothing is sent by TheraLink |
| 28 | Expiry and void | No message. The manage link page shows the status |
| 29 | Anti spam | Turnstile and honeypot, country allowlist, 1 pending per phone, rate limits, flood pause, admin block list |
| 30 | Where the booking code is shown | v1.10: the patient's profile page (copy button, "Lost your code? Contact us") and the admin patient page (copy button and Regenerate, next to the activation section). Not on the portal home, not for dependents. Never to the therapist |
| 31 | Therapist channels | Unchanged: email (toggle `notify_email`) and in-app |
| 32 | New patient on a phone that already has a file here | Saved as a normal pending request under the lock (7.2 item 2). Own non deleted file or active guardian of a non deleted dependent, this therapist only. The patient sees the normal "Request sent" screen. The audit row carries `phone_has_file: true` and the sheet shows the file number. It is limited like any new patient request (15.2, 15.3) and adds no failed file match |
| 33 | Phone owner hint on the pending sheet | No name unless the owner has a file with this therapist: then "This number belongs to your patient {name}". Otherwise "This number already has a TheraLink account. When you accept, choose how to add this patient." Link to existing still files the account holder's own identity (names live on `users`, not `patients`): open question recorded in the v1.6.2 changelog |

---

## 24. Delivery plan

Each task follows the usual workflow: scoped implementation, two identical Pest runs on the isolated test database, STOP gate, Najdi reviews the diff and commits. Work happens on `booking-appointment`, branched from `dev`, and stays there until Najdi decides to ship. `dev` is merged into it periodically with a merge, never a rebase. Never `main`, never `play` into `dev`.

| Task | Scope | Done when |
|---|---|---|
| T0 Recon (read only) | Done, findings folded into v1.1 | Closed |
| T1 Data model and foundations | Section 16 migrations (incl. `notify_email`, `confirmed_directly`), models, enums, factories (incl. `TherapistLocationFactory`), `source` plumbing, `audit_logs.actor_type`, `config/booking.php` flag, Booking domain skeleton and provider | Migrations up and down cleanly, no existing rows changed, suite baseline unchanged |
| T2 Booking tab UI | Settings, per location offered and capacity, working hours, blocks, link management, notification toggle (section 5) | All section 5.4 cases handled, toggle saves and audits |
| T3 Availability engine | `AvailabilityService` (section 6) | Unit tests green incl. DST and capacity |
| T4 Phone, OTP and anti abuse | libphonenumber, `BookingPhoneService`, OTP service, `LogMessageChannel` and channel config, Turnstile, honeypot, rate limiters (sections 7.2, 12.3, 15). v1.6: OTP moves behind `booking.otp_enabled` in T15 | Security tests green |
| T5 Public booking flow | Steps 1 to 9 (section 7), without intake. New patient form is name only, returning match via `ReturningPatientMatcher` | Full flow works on staging |
| T6 Request creation and direct confirm | Locked transaction, capacity check, limits, holds, idempotency, direct confirm for verified returning patients (sections 6.1, 11.1, 11.2, 15.3) | Concurrency and direct confirm tests green with capacity 1 and 3 |
| T7 Pending sheet, accept and calendar | Sheet, accept and reject, patient resolution incl. phone owner and dependents (name and phone only), conflict flags, pending placeholders, "Online booked" badge, booking modal capacity warning (sections 10, 11) | Edge cases 3 to 11, 14, 16, 35, 36, 41, 47 green |
| T8 Notifications | `WhatsAppVariableSanitizer` extraction, therapist Mailables with the `notify_email` check, dispatcher wiring (section 12). Out of scope since v1.6: patient templates `booking_request_received`, `booking_accepted`, `booking_rejected`, the reminder window rule and `sendNowAndMarkSent()`; T15 removes what was built | Reminder output byte identical, email tests green |
| T9 Manage link | Token, page, patient cancel paths, `clearJobIdUnlessClaimed()` fix (section 13) | Edge cases 23, 24, 38 green |
| T10 Jobs | Expiry, void sweep, purge (section 18) | Time travel tests green |
| T11 Strikes | Status changed event and strike sync (section 14) | Strike limit enforced end to end, edge 40 green |
| T12 Patient portal booking | Section 8, direct confirm for portal patients | Portal flow green |
| T13 Intake step | Built, then removed in T15 (v1.6.1): the step, the setting, the mapping on accept and the columns | Intake gone from code, views, tests and docs |
| T14 Hardening | Full section 19 sweep, audit presentation, Arabic and RTL pass (pages and emails), staging QA checklist | All edge case tests green, staging sign off |
| T15 File number flow and no-message mode | Returning path by phone and file number with `ReturningPatientMatcher` file match, neutral no match screen, `FileMatchLimiter` and the hour lock, Continue as a new patient; new path name and phone; `booking.otp_enabled` flag (default false) hiding every OTP screen and the masked candidate list; pending requests without holds in the engine, the cap and the manual booking capacity probe; accept conflict when the time filled; anti spam without OTP (3 submits per IP per day, 1 pending per phone, flood pause); no patient booking messages (remove the dispatch of `booking_request_received`, `booking_accepted`, `booking_rejected`, the reminder window rule and `sendNowAndMarkSent()`, keep `booking_otp` behind the flag); pending sheet WhatsApp and Call buttons; manage page status texts; done screen copy; file number on the Physio patient profile with copy button and in the portal; QA kit and demo seeder updated (sections 2, 6.1, 7, 8, 9.1, 10 to 13, 15, 19, 23) | Edge cases 1, 10, 14, 15, 17, 27 to 29, 31, 33, 41 to 44, 48 to 55 green, OTP tests green with the flag on, test plan item 13 green |

---

## 25. Changelog

### v1.11 (2026-12-19, proposed times and send limits, spec aligned with code)

Where this file and the code disagreed, the code won. Changed places: out of scope item 3 (a proposed time is built), 5.5 items 2 and 4, 7.4 item 3 (wrong code limit per phone), 9.1 to 9.3 (statuses `time_proposed` and `declined`, `InvalidBookingTransition`, proposal expiry), 12 and 12.1 (the fifth template, returning edit sends nothing), 12.3 item 4, 15.2, 17, 18 (catch-up job, expiry covers proposals), decisions 2 and 26 (OTP default is on).

1. New 9.4: proposed time with drafts, `proposal_send_delay_minutes`, Send now, changed back sends nothing, `max_proposals_per_request`, withdraw with `original_slot_lost`, send time slot re-check, catch-up sweep, expiry capped at the slot start and shown to the patient as rejected, `/booking/accept|reject/{token}` that write nothing on open, withdrawn notice, version check on the answer.
2. State machine table now has `time_proposed` and `declined`; `assertTransitionTo()` throws `InvalidBookingTransition`.
3. New 12.4 and 12.5: therapist email merge per patient (`therapist_email_quiet_minutes`, booked joins the window, book then cancel sends nothing, language from `users.locale` at send time) and `BookingSendGuard` (per phone, per therapist, per second, idempotency, permanent failure block, held and suppressed reasons in `outbound_messages.error_code`).
4. 7.4: 5 wrong codes per phone per hour (`otp_wrong_per_phone_per_hour`).
5. New 27: every booking config key with its default.
6. 16.8, 17 and 18 list the new columns, actions, services and the catch-up job.

### v1.10 (December 2026, account-level booking code)

1. One booking code per patient account on `users` (keyed hash `booking_code_hash` plus `booking_code_encrypted`), created when the patient sets their password from the activation link; patient accounts only; a second therapist adding the same phone keeps the same code (7.5, 16.8). The per file `patients.booking_code`, its model hook, per therapist generator check, backfill action and `patients:backfill-booking-codes` are removed.
2. Matching goes phone first, then a constant time compare of the account's code hash (7.2 step 4). Dependents have no code; the guardian's code books for them.
3. New "Who is this booking for?" step on the returning path, only when more than one file is reachable at this therapist; first names only; the chosen file is re-checked under the lock at submit (7.1, 7.2, 11.1).
4. One neutral no match message for every reason, now including "Ask your therapist for an activation link" (7.2, decision 23).
5. Failed match limit is per phone hash across all therapists: 5 per hour, plus 30 per IP per hour. Correction: spec now matches config, 30 per IP per hour (was 10) and 240 route throttle (was 120) (15.2, decision 24).
6. The patient sees the code on the profile page with a copy button and "Lost your code? Contact us" (`booking.support_whatsapp`, `booking.support_email`); it is removed from the portal home. Admin sees it next to the activation section and can regenerate it (audited, 5 per account per hour) (7.5, 8, decision 30).
7. The code is never in logs, URLs, WhatsApp, email, exports or audit payloads, and never shown to the therapist (7.5, 22).

### v1.9 (December 2026, Flow 1 finish)

1. Returning patients book with phone and booking code; no WhatsApp code; the file number no longer works on the public page (sections 2, 7, 11).
2. WhatsApp code for new patients only (7.4).
3. Patient messages: accepted, rejected with reason, changed, cancelled (11.3, 12).
4. Only the administrator blocks; missed visits never block; therapist sees a read only list; `strike_limit` unused (14).
5. Daily online limit is per location (5.1).
6. Link is the therapist name and 8 digits; old links 301; no therapist reset (5.3).
7. Patients can change an appointment from the account (8, 13).
8. The stopped expiry job is reported by a scheduled heartbeat (18).

### v1.8 (OTP on by default, direct confirm rule, blocklist, visit sources, therapist email language)

Decisions of Phase 1 of the link and rules work, all built in Phase 2. Every item of the brief that is built is listed; the two that were set aside are named at the end.

1. `booking.otp_enabled` defaults to **true** (`config/booking.php`); the env key `BOOKING_OTP_ENABLED` stays for local and staging (7.4). `.env.example` follows.
2. **Public new and returning patients both need a code** when the flag is on. A returning patient's file match runs first, then the code, then the review and a direct confirm (7.2 step 4, 7.4).
3. **New rule, whatever the flag says:** a booking is confirmed directly only when the session phone is OTP verified or the booking comes from the patient portal. A public returning booking without a verified phone goes to `pending` (7.4 item 1, 1 item 10). Both flag states are tested.
4. **Visit stats keep per session counting with no IP stored.** `src` (`whatsapp`, `instagram`, `qr`, `direct`) is counted on visits and stored on requests; obvious bot user agents are skipped; the monthly line shows the source breakdown (5.7 item 5). **Brief item 1.3.6, hashed IP counting, is dropped.**
5. **Rate limits keep their current values** (slot listing 180 per IP per minute, submit 90 per IP per hour and 30 per IP per day) with the reason, shared IPs on Lebanese mobile networks, written in `config/booking.php` and in 15.2. The OTP wrong attempt limit (5 per code) is verified and tested, and the limiter keys are shown to survive phone formatting variants (7.4 items 2 and 7).
6. **Therapist blocklist** keyed on the phone hash per therapist: Block this number on the pending sheet row, a Blocked numbers list with Unblock on the Booking tab, the same generic blocked message as the strike block, never affecting manual booking, audited (14.5).
7. **Therapist email:** subject "{name} booked an appointment on {day} at {time}", line "... at {location}. Check your calendar.", button "Open calendar", Arabic version too (12.1).
8. **Therapist language:** the physio language switch did not persist per user, so `users.locale` (nullable, `en` or `ar`) is added and written by `PUT /api/locale`; the email reads it and falls back to the application locale. Additive migration, no backfill (decision 17).
9. **Response window:** the default for a new row is 12 hours, read from `config('booking.response_window_hours')`; the column default changes with `SET DEFAULT` only and no row is rewritten (5.1).
10. This file was restored to `docs/najdi/specs/online-booking-spec.md` on `work/from-play` from the v1.7 copy in the `booking-appointment` worktree, and bumped to **v1.8** (not v1.3).

**Not built in Phase 2, still open:** the booking link redesign of the brief (`link_code`, a name part, 301 redirects by code, the admin "Issue new booking link", removing the therapist reset, the unsaved state of the copy, WhatsApp and QR controls) and the Open Graph and "Call the clinic" items. They were outside the decisions listed for this phase.

### v1.7 (Meta WhatsApp Cloud API)

WhatsApp moves from Twilio to the Meta Cloud API behind `WHATSAPP_PROVIDER` (`docs/najdi/audits/whatsapp-meta-cloud-api-migration.md`). Twilio stays the default and the rollback.

1. `booking_confirmed` goes to a new patient (`patient_type = new`) when the therapist accepts their request, Meta only (12.1).
2. The booking OTP sends Meta `verification_code`, which is approved in English only, so it is always `en`; with Meta, booking stays open without a Twilio booking SID (12.1).
3. New audit event `booking_request.confirmation_whatsapp_sent` (21).

### v1.6.4 (Phase 2 review decisions)

Settles the conflicts listed in `docs/najdi/audits/online-booking-flow-review.md`. Items 3 and 4 are decided here; their code changes come later.

1. The zone label is always shown, in the page language, whatever the visitor's browser zone is (6.3, 20.4).
2. `slot_step_min` null means Automatic, matching 5.1 and 6.2 (16.1).
3. Edge 35: a soft deleted file is never restored silently. The accept dialog offers "Restore old file", "Create new file" or Reject, with no default (11.1 step 4, edge 35).
4. Enumeration: a duplicate pending request shows the normal "Request sent" screen and creates nothing new. The upcoming limit shows the same generic message as a blocked number. Both checks move to submit. Some disclosure stays while OTP is off; turning OTP on closes it (15.3, 15.4, edges 21 and 55).
5. Horizon: today is day 0, so a 30 day horizon ends on today + 30. The code already does this (5.1).
6. The manage link stays reachable after the appointment and shows "This appointment has passed" (13.3).
7. Panel CSS may use page stylesheets, per `theralink.mdc:116` (20.6).
8. Interfaces only for polymorphic drivers, per `theralink.mdc:47` (2 rule 8, 17).
9. Allowed countries default to `'*'` while OTP is off (7.2 step 4).
10. The WhatsApp prefill greets by first name (10.7).
11. The stale "3 submits per IP per day" text is replaced by the 15.2 limits (edge 33, decision 29).
12. Placeholder click opens the sheet; placeholders hide under any calendar filter (10.10).

### v1.6.3 (file phone answer, created-booking limits, upcoming setting, IP hash)

1. A new patient on a phone that already has a file here is no longer refused (reverses v1.6.2 item 1 and 2). The request is saved as pending and the patient sees the normal "Request sent" screen. The pending sheet shows the therapist "This number already has a file here: P-xxxx", and the audit row carries `phone_has_file: true`. The "has a file" screen, its "Book as returning patient" button and the route behind it are removed (7.2).
2. Limits count created bookings, not attempts: 10 per IP per day, 5 per phone per day across therapists, plus a 30 per IP per hour attempts cap, an OTP cap of 6 per phone per day, and a route throttle on the public booking routes. Every number is in `config/booking.php` (15.2).
3. The pending limit for a new patient is unchanged (1 live pending request per phone per therapist); its message now reads "You already have a request waiting. The clinic will contact you to confirm."
4. "Upcoming bookings per patient" (1 to 10, default 2) is on the Booking tab. It uses the existing `max_upcoming_per_phone` column, so no data changed (5.1, 15.3).
5. `ip_hash` is an HMAC under `BOOKING_IP_HASH_KEY`, like `phone_hash`. Set the key before deploying: without it every booking page fails (15.4).

### v1.6.2 (new patient on a file phone, pending sheet privacy)

1. (Reversed in v1.6.3.) A new patient request on a phone that already has a non deleted file with this therapist, or whose owner is the active guardian of one, is refused at submit and creates nothing. The patient is offered "Book as returning patient" (phone, date and time kept) and the clinic WhatsApp and Call buttons for a family member who is new. Phones that only belong to other therapists' patients, or to accounts with no file here, stay allowed (7.2, edge 14 and 16, decision 32).
2. The refusal spends the existing 3 submits per IP per day limiter, adds no file match failures, logs and audits nothing.
3. The pending sheet and accept modal never show another account's name. "This number already has a TheraLink account" replaces "This number already belongs to {name}"; the name appears only when the owner is already this therapist's patient (10.4, 15.4.10, decision 33).
4. Surfaces checked for the same leak: pending sheet, accept modal, calendar placeholder and tooltip, in-app notification, therapist emails, audit presenter and System Activity. Only the sheet and the modal leaked.

### v1.6.1 (T15 cleanup: intake removed, photo, extras)

1. The optional intake step is removed: the step, `booking_settings.intake_enabled`, `booking_requests.intake`, the mapping on accept, purge logic and tests (7.1, 7.2, 11.1, 15.4, 16, decision 5). Booking stores a name and a phone and nothing about health.
2. The Booking tab no longer shows or writes the daily online cap, no-show strike limit, max upcoming per phone, response window or start time spacing. Columns, defaults and rules stay (5.1). Blocked-number controls are removed.
3. `booking_requests.phone_verified` added; only a request whose phone passed a code holds capacity (6.1, 16.5).
4. Therapist photo: Profile upload, orientation fix, EXIF strip, square crop, 512 and 128 WebP, stored under `avatars/{therapist_id}/` outside the documents bucket, used on the booking header, the manage page and the panel avatar (5.6). New table `therapist_photos`.
5. Extras: QR code download, Add to calendar (Google and .ics), WhatsApp the clinic, Next available on the landing page, monthly link visits line from `booking_link_visits` (5.7).
6. Code cleanup across the booking domain: patient message classes, jobs and templates, the reminder window code, the identity, intake and phone views, and unused translation keys removed. Section 22 item 14 added. No rule of sections 6 to 15 changed except as listed.

### v1.6 (file number flow, no booking messages)

1. Returning patients verify with phone and patient file number instead of OTP. A file match (this therapist, not soft deleted, reachable from the phone as own row or guardian linked dependent) is confirmed directly with actor `system`. Therapist gets the "booked" email (if on) and in-app notification, nothing goes to the patient (1, 2 rules 5 and 10, 7.1, 7.2, 11.2).
2. No match gives one neutral message for every reason with Try again and Continue as a new patient. Limits: 5 failed matches per phone hash per therapist per hour, 10 per IP per hour, then the file number option is locked for the hour (7.2, 15.2).
3. New patients enter name and phone only. The request is pending, the therapist is told by email (if on) and in-app and contacts the patient. Done screen: "Request sent. The clinic will contact you to confirm." (7.1, 12.1).
4. OTP kept in code behind `config('booking.otp_enabled')`, default false. Off: no OTP step anywhere. On: v1.5 OTP rules for new patients. The masked candidate list is removed from the default flow and only used with OTP on (7.4).
5. File number shown on the Physio patient profile with a copy button and in the patient portal (7.5, 8).
6. Unverified pending requests no longer hold capacity or count toward the daily cap; several may ask for the same time. Accept re-checks capacity under the lock and is blocked as conflict when the time is full (glossary Hold, 2 rule 3, 6.1 items 7 to 9, 9.1, 10, 11.1, decision 1).
7. Anti spam without OTP: Turnstile and honeypot on submit, libphonenumber and the allowlist, 1 pending per phone hash per therapist, the created and attempts limits of 15.2, flood pause at 30 pending per link and strike limit (15.1, 15.2).
8. No booking WhatsApp messages to patients. `booking_request_received`, `booking_accepted`, `booking_rejected`, the reminder window rule (old 12.2) and `sendNowAndMarkSent()` are out of scope; `booking_otp` stays only for the OTP option. Accepted appointments arm the normal reminder through `AppointmentService::create()`. Section 12 rewritten. Therapist channels unchanged.
9. Pending sheet rows get WhatsApp (`wa.me` with a prefilled message in the request locale) and Call (`tel:`) buttons. Nothing is sent by TheraLink (10).
10. Reject and expiry send nothing to the patient. The manage link page shows the status in plain words with the clinic phone, Call and WhatsApp buttons. The reject reason is no longer shown to the patient (11.3, 13, decision 7).
11. Glossary: Hold redefined, File number and File match added, reminder window terms removed (3).
12. Section 7 steps table rewritten for both paths with the step count per path, 7.4 and 7.5 added. Section 15 rate limits table updated. Sections 16.7, 16.8, 17, 18 and 20 aligned.
13. Section 19: edge cases 1, 10, 14, 15, 17, 19, 20, 27 to 29, 31, 33, 41, 43, 44 and 46 rewritten, 48 to 55 added (wrong file number, another therapist's file number, child with parent phone and child file number, brute force lock, two new patients at the same time, accept when the time filled, manage page after reject, second request while pending).
14. Section 22 updated, item 13 added for the file number flow. Section 23 decisions 1, 2, 6, 7 and 12 updated, 21 to 31 added. Section 24: T15 added, dropped work in T4 and T8 marked out of scope.

### v1.5 (brand, calendar flow, therapist title, start time spacing)

1. Start time spacing: unset now means Automatic, every 30 minutes (15 under 30 minute sessions), not the session length (5.1).
2. Date and time on one screen with a month calendar; times load without a page reload; location cards go straight on (7.1).
3. Public pages on the public site's brand tokens, top bar with logo and the public language switcher, therapist card, sticky footer (7.3).
4. Optional therapist title (`therapist_profiles.title`, nullable), shown the same way in reminders and on the booking pages (7.3 item 9).

### v1.4 (link codes, info icons, public page redesign)

1. Booking links are random `XXXX-XXXX` codes (5.1, 5.3). "Change link" and custom names are removed; Reset link stays with its confirm modal. Older name based links move to a code on the next save or with `booking:regenerate-codes` and redirect (301) from the old name.
2. The Booking tab shows a therapist only "Your booking page" status line with the real reason (5.3). Cause found for the closed page seen with the switch on: the switch is part of the form and only counts once saved.
3. Setting descriptions moved into (i) icons; "Copy to all days" and "Weekdays 9 to 5" moved into a Quick fill menu (5.3).
4. Public booking pages redesigned (7.1, 7.3): new header, grey page, progress line, week strip with time chips, six box code entry, shared summary card, international phone format, footer.
5. No rule about availability, limits, OTP or the request lifecycle changed.

### v1.3 (review decisions closed)

1. Decisions 16 to 20 added to section 23, folding in the open items of section 26: patient message language stored on the request, therapist email language, purge also removes the phone number, manage token key and rules, Tailwind for the public pages.
2. Items 1, 2, 3 and 7 of section 26 now point to those decisions. No other rule changed.

### v1.2.1 (spec text fixes)

1. Section 16 intro restored: `booking_requests.therapist_location_id` is nullable and ON DELETE SET NULL, every other `therapist_location_id` column is CASCADE.
2. Section 16.5 marks `therapist_location_id` as nullable, FK SET NULL, with the explanation paragraph restored.
3. Section 25 restores v1.1 items 14 and 15, which v1.2 had dropped.
4. Section 24, T0 row now says the findings were folded into v1.1.

### v1.2 (flow update)

1. Verified returning patients (phone passed OTP and matched a file at this same therapist) are confirmed directly when the slot has a free place. No therapist review. `approval_mode` setting removed.
2. New patients enter name and phone only, no account. DOB, gender, email and "how did you hear" removed from the public form and from `booking_requests`. The patient is created from name and phone on accept, therapist completes the profile.
3. New patient bookings always stay pending until the therapist accepts or rejects.
4. Therapist alerts moved to email + in-app: "booked" for direct confirms, "wants to book" for new requests, plus patient cancellations. Therapist WhatsApp templates dropped.
5. New "Email me about online bookings" toggle on the Booking tab (`booking_settings.notify_email`, default on). In-app notifications always on.
6. Confirmed online appointments appear in the calendar immediately with an "Online booked" badge driven by `source`.
7. `booking_requests.confirmed_directly` added, `expires_at` nullable. Audit event `booking_request.auto_accepted` replaced by `booking_request.confirmed_direct`.
8. Edge cases 30 and 32 rewritten, 41 to 47 added. Testing plan and delivery tasks updated.

### v1.1 (after T0 recon)

1. No `no_show` status. Reuse `Missed`, strikes scoped to online origin within 7 days.
2. Phone premise corrected: phones are plain, `phone_normalized` already indexes them. `phone_hash` kept only on booking tables, defined over `comparable()`. libphonenumber added at the booking boundary.
3. One user per phone: accept links the existing user or creates a dependent, never a second user. Edge cases 14 and 16 rewritten.
4. Intake copied only into a `patients` row this accept created.
5. Locations: soft delete means inactive, `offered` controls booking. Ownership validated through the profile hop.
6. `audit_logs.actor_type` added. Audit events registered in `AuditActionCatalog`. `appointment.marked_no_show` replaced by `booking_strike.added` and `booking_strike.removed`.
7. Feature flag `BOOKING_ENABLED` and `LogMessageChannel` added, since neither existed.
8. `sanitizeReminderVariables()` extracted to a shared sanitizer with a length cap.
9. Subscription void is a sweep in the expiry job, there is no subscription end event.
10. Conflicts computed live, not stored. `possible_patient_ids` replaced by `phone_owner_user_id`.
11. Plan patient limit, pre existing overlaps, cancel vs reminder race, appointment hard delete and late missed marks added as edge cases 36 to 40.
12. Precondition: `2026_09_29_000001` applied before any booking migration.
13. STOP gate runs use an isolated test database. Work branches from `dev`.
14. `booking_requests.therapist_location_id` is SET NULL, not CASCADE, so a hard location delete never erases request history.
15. Branching: work happens on `booking-appointment`. Since 2026-10-31 it is kept identical to `play`: booking work is merged into `play`, then `booking-appointment` is fast-forwarded to `play`, and new work on `play` is merged into `booking-appointment`. Neither is merged into `main` or `dev` until Najdi decides to release. Merges only, never a rebase.

---

## 26. Implementation notes (v1.2.2)

Written after the overnight build of T5 to T14. These record where the code made a choice the spec left open or chose a simpler form. None changes a rule in sections 2 to 24. Details and reasons are in the per task recon files under `docs/najdi/audits/online-booking-tN-recon.md`.

1. **Styling (section 4, 7.3).** Closed in v1.3, see decision 20.
2. **Manage token (13.2).** Closed in v1.3, see decision 19.
3. **Languages (12, 7.3).** Closed in v1.3, see decisions 16 and 17.
4. **Intake.** Closed in v1.6.1: the intake step was removed.
5. **Accept re-check (11.1.3).** `SlotQueryData::$isRecheck` skips the minimum notice and the "booking enabled" switch for a request that already waited. Without it the notice rule would refuse every request answered inside the notice window, and edge 11 could not hold.
6. **Link pause (15.2, edge 33).** The therapist is told in-app, at most once every 6 hours.
7. **Purge (15.4.6, 18).** Closed in v1.3, see decision 18.
9. **Statuses.** `appointment_status_events.source` gets the value `patient` for a patient cancel from the manage link (the column is `varchar(20)` with no constraint). No new appointment status.
10. **Patient portal (8).** The portal books with the profile phone and asks for the same consent. The patient panel page is English only because the patient panel has no Arabic yet.
11. **Events.** Booking listens to `AppointmentStatusChanged` (new, Appointments domain) for strikes (14.2). Booking events for messages are dispatched after commit by the Actions.

### Changelog

#### v1.2.2 (implementation notes)

1. Section 26 added. No rule changed.


---

## 27. Config keys (`config/booking.php`, v1.11)

Defaults are what the file ships with. `env` keys are named where one exists.

| Key | Default | Meaning |
|---|---|---|
| `enabled` | false (`BOOKING_ENABLED`) | Master switch |
| `otp_enabled` | true (`BOOKING_OTP_ENABLED`) | WhatsApp code for new patients |
| `response_window_hours` | 12 | Default wait for the therapist on a new settings row |
| `proposal_expiry_hours` | 12 | Time a patient has to answer a proposal, capped at the proposed slot start |
| `proposed_address_length` | 120 | Characters of the address kept in the `booking_time_proposed` location line |
| `proposal_send_delay_minutes` | 3 | Delay between saving a proposal and the one WhatsApp |
| `proposal_send_catchup_minutes` | 2 | An overdue send older than this is sent by the sweep |
| `recently_booked_limit` | 10 | Rows in "Recently booked" on the requests sheet |
| `recently_booked_days` | 7 | Days back for "Recently booked" |
| `max_proposals_per_request` | 2 | Proposal messages one request may send |
| `whatsapp_template_per_phone_per_hour` | 3 | Booking templates per number per hour |
| `whatsapp_booking_per_therapist_per_day` | 100 | Booking templates per therapist per day |
| `whatsapp_booking_per_second` | 1 | Booking sends per second |
| `test_otp` | false (`BOOKING_TEST_OTP`) | Code is 123456, nothing sent, local and testing only |
| `patient_code_length` | 8 | Length of new booking codes (minimum 6) |
| `expiry_watchdog.overdue_minutes` | 15 | Overdue time before the stopped job report |
| `expiry_watchdog.report_every_minutes` | 60 | At most one report per this many minutes |
| `link.digits` | 8 | Random digits in the booking link |
| `link.name_max` | 32 | Characters of the name part |
| `link.fallback_name` | `therapist` | Name part for an unusable name |
| `patient_updates` | false (`BOOKING_PATIENT_UPDATES`) | Patient WhatsApp updates |
| `notice_delay_minutes` | 5 | Wait before a changed or cancelled notice, only the final state goes |
| `notice_urgent_hours` | 2 | Inside this many hours of the visit a notice goes at once |
| `therapist_email_quiet_minutes` | 5 | Quiet window for the merged therapist email |
| `allowed_country_codes` | `*` (`BOOKING_ALLOWED_COUNTRIES`) | Country allowlist |
| `default_country` | `LB` (`BOOKING_DEFAULT_COUNTRY`) | First country on the phone step |
| `phone_hash_key` | none (`BOOKING_PHONE_HASH_KEY`) | HMAC key, no fallback |
| `ip_hash_key` | none (`BOOKING_IP_HASH_KEY`) | HMAC key, no fallback |
| `code_hash_key` | none (`BOOKING_CODE_HASH_KEY`) | HMAC key for the account booking code |
| `support_whatsapp` | none (`BOOKING_SUPPORT_WHATSAPP`) | "Lost your code?" WhatsApp, falls back to `contact.phone_e164` |
| `support_email` | none (`BOOKING_SUPPORT_EMAIL`) | "Lost your code?" email, falls back to `contact.to_email` |
| `stats.salt` | none (`BOOKING_STATS_SALT`) | Link statistics salt |
| `stats.visitor_cookie` | `tl_bv` | Visitor cookie name |
| `stats.visitor_cookie_days` | 30 | Visitor cookie life |
| `stats.min_visits_for_conversion` | 20 | Visits before a conversion rate shows |
| `stats.bot_user_agents` | list | Link preview and crawler agents not counted |
| `stats.bot_pattern` | regex | Generic bot check |
| `manage_token_key` | none (`BOOKING_MANAGE_TOKEN_KEY`) | HMAC key for the manage link |
| `manage_link_days` | 7 | Days the manage link answers after the end |
| `strike_window_days` | 7 | Days after an online visit in which a missed mark records a strike |
| `otp_ttl_minutes` | 5 | Code life |
| `otp_max_attempts` | 5 | Wrong tries per code |
| `otp_wrong_per_phone_per_hour` | 5 | Wrong codes per phone per hour |
| `verified_session_minutes` | 30 | A verified phone stays verified |
| `otp_resend_cooldown_seconds` | 60 | Wait between codes |
| `submit_created_per_ip_per_day` | 30 | Created bookings per IP per day |
| `submit_per_phone_per_day` | 5 | Created bookings per phone per day, all therapists |
| `submit_attempts_per_ip_per_hour` | 90 | Submit attempts per IP per hour |
| `otp_per_phone_per_hour` | 3 | Codes sent per phone per hour |
| `otp_per_phone_per_day` | 6 | Codes sent per phone per day |
| `otp_per_ip_per_hour` | 10 | Codes sent per IP per hour |
| `slots_per_ip_per_minute` | 180 | Slot listings per IP per minute |
| `manage_per_ip_per_minute` | 30 | Manage page requests per IP per minute |
| `file_match_fails_per_phone_per_hour` | 5 | Failed code matches per phone per hour |
| `file_match_fails_per_ip_per_hour` | 30 | Failed code matches per IP per hour |
| `route_throttle_per_minute` | 240 | Route backstop per IP per minute |
| `link_pause_at` | 30 | Waiting requests that pause new patient requests |
| `link_pause_notice_hours` | 6 | Hours between paused link notices |
| `taken_alternatives` | 3 | Other times offered on "This time was just taken" |
| `accept_files_listed` | 10 | Files the accept dialog lists |
| `sheet_owner_names_shown` | 3 | Names in the pending row's owner hint |
| `relationship_note_max_length` | 40 | Characters in a dependent's relationship note |
| `expiry_nudge_enabled` | true | In-app notice before a request expires |
| `expiry_nudge_minutes` | 120 | Minutes left that trigger it |
| `notify_expired` | true | In-app notice when a request expires unanswered |
| `sheet_poll_seconds` | 30 | Seconds between checks while the Appointments page is open (at least 10) |
| `sheet_expires_soon_minutes` | 120 | A row is highlighted with less than this left |
