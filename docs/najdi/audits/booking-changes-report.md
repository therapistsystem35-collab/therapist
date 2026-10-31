# Online booking: change report

Branch `booking-appointment`. Covers everything done from 2026-10-31 on, in order. Nothing after commit `0804660c` is committed or staged. Najdi reviews and commits.

Companion documents:

1. `docs/najdi/audits/booking-completion-audit.md`: the audit that defined the gaps, with the Part A fix log in section 23.
2. `docs/najdi/specs/online-booking-spec.md`: the spec (v1.7 today, v1.8 comes in Part E).
3. `docs/najdi/audits/whatsapp-meta-cloud-api-migration.md`: the Meta WhatsApp design.

## Contents

1. Commit `0804660c` (Meta WhatsApp and appointment links)
2. Completion audit
3. Part A: correctness and data integrity
4. Part B: security and privacy
5. Part C: notifications and UI
6. Migrations to run by hand
7. New environment keys
8. Server checks for the owner
9. Open items
10. Files not part of this work
11. Test results

---

## 1. Commit `0804660c`

Committed and pushed to `origin/booking-appointment` on 2026-10-31. 98 files of work that was already in the tree:

1. Meta WhatsApp Cloud API channel (`MetaWhatsAppChannel`) next to the Twilio one, renamed `TwilioWhatsAppChannel`, switched by `WHATSAPP_PROVIDER`.
2. Meta webhook with signature check, inbound auto reply, status tracking in the new `whatsapp_messages` table.
3. Short appointment map and contact links (`/map/{code}`, `/contact/{code}`) with the new `appointment_link_codes` table and a prune command.
4. Reminder, booking OTP (`verification_code`) and `booking_confirmed` messages built from approved Meta templates.
5. Tests for the above and the migration audit document.

## 2. Completion audit

New file `docs/najdi/audits/booking-completion-audit.md`. A read only check of the booking flow against spec v1.7, area by area, with file references and untested edge cases. It found four code blockers and one settings blocker:

| # | Finding | Now |
|---|---|---|
| M1 | Accepting a request could restore a deleted patient file silently, and that restore skipped the plan limit | Fixed in Part A |
| M2 | The accept re-check used today's session length, not the booked one | Fixed in Part A |
| M3 | The "already have a request" screen gave away that a request exists | Fixed in Part B |
| M4 | The phone owner was read from a stale value, so a therapist could get stuck with only Reject | Fixed in Part A |
| M5 | Production settings (secrets, queue worker, scheduler, Meta keys) | Partly: Part B adds start up checks. The ship checklist comes in Part E |

It also found that `tests/Concurrency` is in no test suite, so CI never runs the double booking tests (Part E).

---

## 3. Part A: correctness and data integrity

Built by three parallel agents, approved 2026-10-31.

### 3.1 Accept dialog and pending sheet

| Item | Change |
|---|---|
| A1 Deleted patient file (edge 35) | The accept dialog offers Restore old file, Create new file or Reject, with no default. Restore goes through the plan limit (`PatientService::restoreForTherapist()`) and is audited as `patient.restored`. Booking never restores a file by accident; other callers of `PatientService::createForTherapist()` are unchanged |
| Restore guard (added on approval) | Restoring is refused while the same person already has a live file with that therapist. Test added |
| A2 No preselected choice | Accept stays disabled until the therapist picks, and the server refuses an empty choice. Relationship is a pick list (mother, father, legal guardian, grandparent, sibling, other) plus an optional note |
| A4 Phone owner worked out live | On render and again under the lock at accept. A late owner opens the dialog instead of a toast. Guardian only: book the child's file or create a dependent. Staff or admin phone: create new only |
| A16 Reject all under the lock | "Reject all" on a new block takes the lock and recounts pending requests, so ones that arrived after the preview are rejected too |
| Cleanup | Database queries moved out of the sheet and strikes Livewire components into services |

### 3.2 Availability engine and public flow

| Item | Change |
|---|---|
| A3 Booked length honoured | Every re-check (accept, direct confirm, sheet conflict flag, submit) uses the request's own length and its exact start time. Off grid times are no longer flagged |
| A10 Appointment type | New patients get `Initial`, returning and portal bookings get `FollowUp` |
| A12 Flood pause | Threshold in config. New patients only; returning patients still book. The landing page disables the new patient card. The therapist notice uses the configured number |
| A13 Daily cap on accept | An accept that would pass the cap is refused and the row shows as a conflict |
| A14 Calendar drag and resize | Moving an appointment into a full slot shows the same "Save anyway" warning as the booking modal |
| A15 Blocks over several dates | A timed block is one stretch, for example Monday 14:00 to Wednesday 10:00 |
| A17 "This time was just taken" | Nearest free times before and after on the same day, then the next days, up to 3, with length and zone. Levantine Arabic dates |
| A18 Next available | Worked out per patient type, so each landing card shows its own next time |

### 3.3 Lifecycle and manage link

| Item | Change |
|---|---|
| A5 Expiry everywhere | Reject, patient cancel and accept treat a request past expiry as expired even before the 5 minute sweep. Expiry sets `decided_at` |
| A6 Appointment as source of truth | Manage page, done page, portal list, ICS and Google links, therapist emails and in-app notices read date, time, length, location and patient from the appointment. The ICS `SEQUENCE` grows on every change |
| A7 Patient changed on an online appointment | The original requester's link becomes view only. Upcoming counts and strikes follow the new patient. Audited as `booking_request.holder_changed`, no phone in the record |
| A8 Who cancelled | "The clinic cancelled this appointment" or "You cancelled this appointment". `revertToScheduled` restores the normal state. No more "The clinic has been told" when nothing was sent |
| A9 Link lifetime | 7 days from config, counted from the decision, the appointment end, or the later of cancel and end |
| A11 Double submit | A repeated submit keeps the real manage link |

### 3.4 Part A decisions (approved)

1. The `patients` unique index counts live files only, so a new file can sit next to a deleted one.
2. Relationship vocabulary stays the existing list; spouse goes in as other plus a note.
3. A deleted owner file offers exactly Restore, Create new or Reject.
4. A re-check ignores the minimum notice and a horizon that shrank after the request, and applies the current buffer, hours, blocks, capacity and daily cap.
5. A reassigned link shows no date, time or patient.
6. A cancelled appointment's link lives 7 days after the later of the cancel and the appointment end.
7. ICS `SEQUENCE` is the seconds between the appointment's creation and its last update.

---

## 4. Part B: security and privacy

Built by three parallel agents, plus two fixes made directly (4.5). Approved 2026-10-31 with the follow-ups in 4.6.

### 4.1 Neutral public answers (B1, B2, B8, B11)

| Item | Change |
|---|---|
| B1 Identical done screens (M3) | A second request from the same phone, a bot, and a phone at its daily created limit now get the same "Request sent" screen as a real request: manage link box, length, directions and buttons. The link holds a decoy token of the same shape that opens the normal "link not found" page. The real request's token is never shown. The new patient notice to the therapist moved to the queue so the real path does not take longer than the decoy. A test compares the three screens |
| B2 Neutral answers | Every public branch was reviewed (table in the lane report). Fixes: the flood pause comes before the strike check; a taken time reads the same for every phone; with OTP on, the code is sent to every phone and strikes and limits are told only after the code is proved |
| B8 Old name links | The 301 to the code is for GET and HEAD only. A POST to an old path gets the normal "link no longer active" page |
| B11 Tokens and link codes | Lookups are one hashed equality through a unique index. Unknown and expired links cost the same and answer the same. noindex, no-referrer and no-store on every answer, including errors and the rate limit answer. The confirm page is rate limited like the rest |

### 4.2 Platform hardening (B3 to B7, B9)

| Item | Change |
|---|---|
| B3 OTP codes never leak | Meta and Twilio send failures strip all template values before anything is logged or reported. The password reset OTP job is encrypted in the queue. Test forces a Meta error that echoes the code |
| B4, B5 Production start up check | With booking on in production, the app refuses to start if `BOOKING_PHONE_HASH_KEY`, `BOOKING_MANAGE_TOKEN_KEY` or `BOOKING_IP_HASH_KEY` is missing, or if OTP is on while every country is allowed. Deploy commands (`migrate`, `config:cache`, `down`, `up` and similar) still run |
| B6 Rate limits | Route limit keyed on the hashed IP. Landing and location share the slot listing limit. Refunds are atomic. A disabled booking link answers 404 before the rate limit |
| B7 Client IP | Forwarded IPs are trusted only from Cloudflare ranges and private networks (`config/trustedproxy.php`, override `TRUSTED_PROXIES`), no longer from any proxy |
| B9 Page security policy | Strict CSP on booking, manage, `/map` and `/contact` pages: scripts only from the app and Cloudflare Turnstile, with nonces. No analytics or trackers on these pages, tested. Escape hatch `CSP_STRICT_REPORT_ONLY=true` |
| Flags (owner override) | Flags stay on the existing `flag-searchable-select` component and flagcdn. Nothing self hosted; the CSP allows flagcdn images |

### 4.3 Audit, authorization and privacy (B10, B12, B13, accept choice)

| Item | Change |
|---|---|
| B10 Personal data | Error traces no longer store call arguments (names, phones, tokens). Error reports mask the manage token in the URL. The log copy of an error is redacted like the stored one. The audit copy of a free text reject reason masks phone numbers and emails. `booking_request.confirmation_whatsapp_sent` records System as actor. `booking_strike.reset` records the patient or request it was about |
| B12 Authorization | Every therapist booking action was checked against another therapist's ids: sheet accept, reject, bulk reject, reset strikes; strikes component; settings, hours, locations, blocks, link reset, QR; calendar save anyway; portal book and cancel. Fixes: Livewire fields that held ids are locked against tampering; strike reset and portal cancels now re-check ownership under the lock. 24 cross tenant tests |
| B13 Strike audits | Deleting an appointment that had a strike writes `booking_strike.removed` with the deleting therapist as actor. A no-show marked by a therapist records that therapist, not System |
| Accept choice (added on approval) | The accept audit records the therapist's choice (restore, create new, link existing, create dependent, book a file, or none needed), shown in plain words in System Activity |

### 4.4 Part B decisions (1, 2, 3, 5 and 6 approved as written; 4 replaced by 4.6 item 1)

1. OTP on: the code is sent to every phone, struck or not, and the strike answer comes after the code is proved. Every send still counts toward the OTP limits.
2. A decoy manage link opens the normal "link not found" page. Someone who opens it can still tell a duplicate from a fresh request; doing so costs them a real request or their daily limit.
3. The production start up check runs only when booking is on, and skips a fixed list of deploy commands.
4. Landing, location and times share one slot listing limit (60 per IP per minute).
5. The strict CSP keeps `unsafe-inline` for styles; scripts are strict.
6. Strike reset entity: the patient when reset from the profile, the request when reset from the sheet.

### 4.5 Made directly while merging the lanes

1. Private headers on the route rate limit answer: `PrivatePageHeaders` now runs before the throttle on the booking, manage and appointment link routes (`routes/web.php`, priority list in `bootstrap/app.php`). Tests for the booking and `/map` 429.
2. Appointment link limits moved to config: new `config/appointment_links.php` (`APPOINTMENT_LINKS_DAYS_AFTER`, `APPOINTMENT_LINKS_PER_MINUTE`). The `DAYS_AFTER_APPOINTMENT` constant and the hard coded 30 per minute are gone.

### 4.6 Follow-ups from the Part B approval (built in Part C, lane 3)

1. Carrier NAT: every per-IP booking limit configurable, with higher defaults: slot listing 180 per IP per minute, created requests 30 per IP per day, attempts 90 per IP per hour, failed file match 30 per IP per hour. Per-phone limits unchanged.
2. `audit_logs`: public booking events (unauthenticated patient actions) store the hashed IP and no user agent. Staff and authenticated events unchanged.
3. `LogMessageChannel` masks OTP codes and patient names in every environment.
4. Reject reason masking: phone-like numbers only (7 or more digits, spaces or dashes allowed). Dates such as 2026-11-04 stay readable.
5. `zend.exception_ignore_args=On` in the PHP ini of both production Dockerfiles. This closes open item 6 in section 8.

---

## 5. Part C: notifications and UI

Built by three parallel agents, plus the env slimming and Arabic date fixes made directly (5.5). Not yet approved.

### 5.1 Therapist panel

| Item | Change |
|---|---|
| Calendar, 18 November | Root cause: the server returned the placeholder; the open calendar never fetched again. It refetched only when the sheet's 60 second poll saw the waiting **count** change, background tabs barely poll, and the request was accepted 38 seconds after it arrived. Now the sheet compares request ids, polls every 30 seconds (`booking.sheet_poll_seconds`), checks again when the tab is shown, and the calendar refetches when the tab comes back (at most every 5 seconds) |
| Calendar, online bookings | Globe icon on the chip, teal left edge (missed and cancelled keep their status colour), legend entries, and a Source filter with "Online booked". Pending requests show as dashed, hatched, non draggable placeholders in month, week and day views and stay visible under the Online booked filter |
| C5 Accept dialog | A 44 px card per choice with a heading and a one line hint, focus kept inside, Escape closes, focus returns to the button that opened it, fits 768 px in both orientations |
| C6 Pending sheet | Labelled rows (Date, Time, Length, Location, Phone, No-shows, Time left), sorted by date and time, "Expires soon" under 2 hours (`booking.sheet_expires_soon_minutes`), "Same time" for partial overlaps at the same location only, empty, loading and error states |
| Language files | Every English string in the sheet, the Booking settings tab, the capacity warning and their validation messages is in `lang/en` and `lang/ar`. Arabic dates in the sheet are Levantine |
| C9 (panel) | Labels, errors linked with `aria-describedby`, dialog roles, badge contrast 5.7:1 |
| C10 | Visits line per spec 5.7.5. The WhatsApp prefill is cleaned with `WhatsAppVariableSanitizer`; Arabic uses "د." and Levantine dates |

### 5.2 Public pages

| Item | Change |
|---|---|
| Turnstile | Root cause: the booking pages left the button enabled before a token existed, and a press without a token was dropped with "still checking". The button now waits with "Checking…", an early press is held and sent by itself when the token arrives, and the error with Try again shows only on a real failure or a timeout (`booking.turnstile_timeout_seconds`, 20). Login and password pages keep their existing gate |
| Done page phone | The number never wraps (`whitespace-nowrap`, `dir="ltr"` on the number only). Checked at 320, 360 and 390 px in English and Arabic |
| Stray check mark | Root cause: the corner tick of the choice cards also matched the consent box. The tick now applies only to chosen cards |
| C7 Public flow | Back marks the earlier location. A language switch on a screen rendered from a submit keeps the patient on that screen. UTM is captured on any first page. Every public error says what to do next. Link buttons show a loading state and ignore a second press |
| C8 Manage page | Separate states for pending, confirmed, cancelled by you, cancelled by the clinic, expired, rejected, completed, past and reassigned, each with its own actions. Add to calendar only when confirmed |
| C9 (public) | Header avatar 5.2:1, calendar keyboard navigation (arrow keys, Home, End), day cells at least 44 px wide at 320 px, focus rings, live region for times |

### 5.3 Notifications and portal

| Item | Change |
|---|---|
| C1 `booking_confirmed` failures | A send failure after retries or a failed webhook status writes `booking_request.confirmation_whatsapp_failed` and sends the therapist "We could not deliver the confirmation to {first name}. Please contact them." Permanent Meta errors fail at once without retries (code list in the lane report, kept in `MetaWhatsAppApiException::PERMANENT_CODES`) |
| C2 Nudges | In-app note when a request has under 2 hours left (once, `nudged_at` column) and when it expires unanswered. No email. `booking.expiry_nudge_enabled`, `expiry_nudge_minutes`, `notify_expired` |
| C3 Emails | Arabic dates are Levantine. Buttons open the pending sheet (`?booking_requests=1`) or the appointment's calendar day (`?date=`) |
| C4 Copy | "{name} cancelled their booking request for {day} at {time}." Names and times come from the appointment when there is one |
| Portal | "Your bookings" lists appointments of every patient the viewer can reach (own and guardian linked) plus the viewer's own pending requests. A reassigned holder sees theirs, the earlier requester no longer does. All copy in `lang/*/booking_portal.php` |

### 5.4 Part B follow-ups (report 4.6)

1. Per-IP limits raised (plain config): slots 180 per minute, created 30 per day, attempts 90 per hour, failed file match 30 per hour. The route throttle went from 120 to 240 per minute so it stays above the slot limit. Per-phone limits unchanged.
2. Public booking audit rows store a hashed IP (`h:` plus base64url of the same HMAC, fits the existing `varchar(45)`) and no user agent. Staff and signed in events unchanged.
3. `LogMessageChannel` masks every variable in every environment.
4. Reject reason masking keeps dates readable and masks phone-like numbers and emails.
5. `zend.exception_ignore_args=On` in `Dockerfile.prod` (prod and staging). Not in the local `Dockerfile`, because three tests need argument traces to prove the redaction.

### 5.5 Made directly

1. **Env slimming** (owner's correction to ground rule 5): `env()` removed from `BOOKING_MANAGE_LINK_DAYS`, `BOOKING_STRIKE_WINDOW_DAYS`, `BOOKING_LINK_PAUSE_AT`, `BOOKING_LINK_PAUSE_NOTICE_HOURS`, `BOOKING_TAKEN_ALTERNATIVES`, `BOOKING_ACCEPT_FILES_LISTED`, `BOOKING_SHEET_OWNER_NAMES_SHOWN`, `BOOKING_RELATIONSHIP_NOTE_MAX_LENGTH`, `APPOINTMENT_LINKS_DAYS_AFTER`, `APPOINTMENT_LINKS_PER_MINUTE`. Same defaults as plain config values with a comment each, and their `.env.example` lines removed. No test set them through env.
2. **Arabic dates on the public pages**: the calendar heading, day labels, times heading, next day button, time chips and summary card used Carbon's Arabic (نوفمبر). They now use `BookingPatientDate` with the new `LevantineArabicDate::monthYear()` (تشرين الثاني). Test: `tests/Unit/Domains/Booking/BookingPatientDateTest.php`.

### 5.6 Part C decisions to confirm

1. Pending placeholders stay visible under the Online booked filter.
2. Missed and cancelled online appointments keep their red or grey edge; the globe still marks them.
3. The Turnstile waiting button uses `aria-disabled`, not `disabled`, so an early press can be held.
4. Copy and Share link are hidden in final manage states; completed and past show their day and time.
5. The confirmation failure note is sent only while the appointment is still scheduled, once per request.
6. The expired note also fires when the therapist's own late accept or reject finds the request expired.
7. In-app notices carry no link button, because the notification modal labels that button "Download".
8. The route throttle default goes from 120 to 240 per minute.

## 6. Migrations to run by hand

Each changes the schema only, rewrites no row, and has a `down()`.

| Migration | What | Note |
|---|---|---|
| `2026_10_31_100001_scope_patients_user_therapist_unique_to_live_rows` | `patients` unique index counts live rows only | Non booking table. Rolling back fails while a person has a live and a deleted file with the same therapist |
| `2026_10_31_200001_allow_timed_booking_blocks_across_dates` | Check constraint for multi day timed blocks | |
| `2026_10_31_300001_add_holder_to_booking_requests_table` | `holder_phone_hash`, `holder_changed_at`, index | For A7 |
| `2026_10_31_500001_add_nudged_at_to_booking_requests_table` | `nudged_at` | For C2 |

## 7. New environment keys

After the env slimming (5.5), only secrets, switches and environment specific settings are env keys. Tunable numbers are plain defaults in `config/booking.php` and `config/appointment_links.php`, changed in code.

| Key | Default | Why it stays an env key |
|---|---|---|
| `BOOKING_ALLOWED_COUNTRIES` | `*` | Environment setting (B4). Set a list before turning OTP on |
| `TRUSTED_PROXIES` | Cloudflare and private ranges (in config) | Environment setting (B7) |
| `CSP_STRICT_REPORT_ONLY` | false | Switch (B9) |

Keys from before 2026-10-31 and the Meta and provider keys from `0804660c` are unchanged (`BOOKING_ENABLED`, `BOOKING_OTP_ENABLED`, the three `BOOKING_*_KEY` secrets, `WHATSAPP_PROVIDER`, `META_*`, Turnstile keys).

Tunables added on this branch, as plain config: `manage_link_days` 7, `strike_window_days` 7, `link_pause_at` 30, `link_pause_notice_hours` 6, `taken_alternatives` 3, `accept_files_listed` 10, `sheet_owner_names_shown` 3, `relationship_note_max_length` 40, `sheet_poll_seconds` 30, `sheet_expires_soon_minutes` 120, `turnstile_timeout_seconds` 20, `expiry_nudge_enabled` true, `expiry_nudge_minutes` 120, `notify_expired` true, the per-IP limits in 5.4, and `appointment_links.days_after_appointment` 7, `appointment_links.per_minute` 30.

## 8. Server checks for the owner

1. If the Cloudflare proxy is on, Traefik must trust the same Cloudflare ranges (`forwardedHeaders.trustedIPs`). Otherwise every visitor looks like one IP and the limits get too tight.
2. Traefik must not use `forwardedHeaders.insecure`.
3. The server must be reachable only through Cloudflare (firewall or tunnel).
4. The app and nginx containers must not publish ports.
5. One real request should log the expected visitor IP.
6. `zend.exception_ignore_args=On` is now in `Dockerfile.prod` (5.4 item 5). Rebuild the images so `failed_jobs.exception` stops storing argument traces.

## 9. Open items

1. Settings saves (hours, locations, blocks) do not take the booking lock; they decide no request.
2. System Activity wording is English only, like the rest of that screen.
3. Shared components `x-confirm-modal` and `x-form-modal` keep English aria labels ("Close", "About this form", "Form guidance"), and `InteractsWithPhysioSettingsSupport` keeps "Please fix the invalid fields". They are used outside booking.
4. The drag "Save anyway" dialog and the new calendar styles have not been checked in a browser by an agent.
5. WhatsApp logs: `outbound_messages` and `whatsapp_messages` to be unified after the merge into play (merge plan section 9).

## 10. Files not part of this work

Changed in the same tree from another source and left untouched:

1. `database/migrations/2026_10_31_400001_extend_free_trial_to_fourteen_days.php`
2. `app/Domains/Subscriptions/Support/SubscriptionPlanFeatureCatalog.php`
3. `database/seeders/SubscriptionPlanSeeder.php`
4. `tests/Unit/Core/Seeds/RunCatalogSeederActionTest.php`
5. `docker/nginx/default.conf`

## 11. Test results

### After Part A (combined, one database)

| Path | Result |
|---|---|
| `tests/Feature/Domains/Booking` | 1110 passed, 3 skipped |
| `tests/Feature/Domains/Appointments` | 102 passed |
| `tests/Feature/Domains/Patients` | 95 passed |
| `tests/Feature/Domains/Automation` | 25 passed |
| `tests/Feature/Filament/Physio` | 523 passed |
| `tests/Feature/Filament/Patient` | 79 passed |
| `tests/Feature/Security` | 81 passed |
| `tests/Feature/Architecture` | 2 passed |
| `tests/Unit` | 2211 passed, 4 skipped |
| `tests/Concurrency/BookingConcurrencyTest.php` | 23 passed |

### After Part B (combined, one database)

All three lanes plus the two direct fixes in 4.5, on `therapist_testing_iso` with `--parallel --processes=4`, 2026-10-31:

| Path | Result |
|---|---|
| `tests/Feature/Domains/Booking` | 1205 passed, 3 skipped |
| `tests/Feature/Domains/Appointments` | 106 passed |
| `tests/Feature/Domains/Patients` | 95 passed |
| `tests/Feature/Domains/Automation` | 30 passed |
| `tests/Feature/Filament` (Physio, Patient, Admin, Shared) | 978 passed, 2 skipped |
| `tests/Feature/Security` | 97 passed |
| `tests/Feature/Architecture` | 2 passed |
| `tests/Feature/Core` | 35 passed |
| `tests/Feature/Auth` | 167 passed |
| `tests/Feature/Components` | 14 passed |
| `tests/Unit` | 2212 passed, 4 skipped |
| `tests/Concurrency/BookingConcurrencyTest.php` (`therapist_testing_booking`, no `--parallel`) | 23 passed |

Total: 4,964 passed, 9 skipped, 0 failed. Pint `--test`: 158 changed PHP files pass.
