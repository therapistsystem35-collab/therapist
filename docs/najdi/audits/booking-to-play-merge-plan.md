# Plan: bring finished booking work into play

Date: 2026-10-31. Phase 1, read only. No branch was switched, nothing was committed, stashed, merged or pushed. The only write to git was `git fetch origin play`, which updated the remote tracking ref `origin/play` from `a49659f9` to `6d553caf` (the other developer pushed today).

## 1. Summary

1. **Every finished but uncommitted change (Parts A and B) is mixed with unfinished Part C work in the same files.** Part C agents are editing right now. About 50 of the 195 uncommitted files have been touched by Part C, and they include the shared ones Parts A and B also changed (`config/booking.php`, both `lang/*/booking.php`, `BookingPublicController`, `BookingManageLinkService`, `routes/web.php`, `.env.example`, `BookingServiceProvider`, `AppointmentRepository`). There is no clean snapshot of "A and B only", so they cannot be committed apart from C.
2. **Committed history is clean and ordered:** the 42 commits play lacks are all finished, committed work, and none depends on uncommitted code. They merge with **25 content conflicts** (dry run with `git merge-tree`, section 5).
3. **Recommendation: method (a), one merge, after Part C is approved.** Najdi commits Parts A, B and C on `booking-appointment`, then that commit is merged into a temporary branch cut from play. Parts D and E stay on `booking-appointment`. A fallback that merges only the committed history today is in section 7.2.

## 2. Working tree state

Branch `booking-appointment` at `0804660c`, in sync with `origin/booking-appointment`. 195 uncommitted paths (modified and untracked), 1 deleted (`app/Domains/Booking/DTO/CreateBlockAndRejectRequestsData.php`).

| Group | Status | What | Separable? |
|---|---|---|---|
| Part A (correctness) | DONE: approved, tests green | Section 3 of `booking-changes-report.md`. 3 new migrations (`2026_10_31_100001`, `200001`, `300001`) | No: shares files with Part C |
| Part B (security) | DONE: approved, tests green | Section 4 of the report | No: shares files with Part C |
| Part B follow-ups (report 4.6) | NOT DONE: being built in Part C | Higher per-IP limits, hashed IP in public audit rows, `LogMessageChannel` masking, reject masking keeping dates, `zend.exception_ignore_args` in `Dockerfile.prod` | No |
| Part C (notifications and UI) | NOT DONE: in progress by three agents | Report section 5 plus C1 to C10. Files touched so far include the Turnstile partials and `lang/*/turnstile.php`, the booking views and CSS, `booking-public.js`, `ManageLinkScreen`, `BookingConfirmationFailureService`, `RecordFailedBookingConfirmationListener`, the Appointments calendar query classes, `NotificationRepository`, `SystemNotificationType` | n/a |
| Docs | Reports | `booking-completion-audit.md`, `booking-changes-report.md`, this file | Yes |
| Unrelated (left out) | Not part of this work | `database/migrations/2026_10_31_400001_extend_free_trial_to_fourteen_days.php`, `app/Domains/Subscriptions/Support/SubscriptionPlanFeatureCatalog.php`, `database/seeders/SubscriptionPlanSeeder.php`, `tests/Unit/Core/Seeds/RunCatalogSeederActionTest.php`, `docker/nginx/default.conf` | Yes: never staged |

## 3. Commits on `booking-appointment` that play does not have

Merge base: `442cb3a9` (2026-10-03, "Merge pull request #4 from play"). `booking-appointment` is 42 commits ahead of play, and play is 80 commits ahead of `booking-appointment`.

| Feature | Commits | Status |
|---|---|---|
| Meta WhatsApp Cloud API and appointment links | `0804660c` | DONE: committed and pushed on request, tests green |
| Online booking core: T1 to T15, UX, UX2, UX3, R1 to R3, docs, reviews | `5eb77ae6` … `b32f5499` (36 commits, including the merge of dev `e35d222a`) | DONE as committed stages. Its known blockers M1, M2 and M4 are fixed only in uncommitted Part A, and M3 only in uncommitted Part B |
| Settings and profile UI polish (title, photo, info tips, settings CSS) | `e674d5e9`, `c276a1a2` | DONE (committed). Touches non booking Physio settings files |
| Unsaved changes handling | `e98b0c05` (`panel-scripts.blade.php`), `f0e6eecc` (booking tab) | DONE (committed). `panel-scripts` is shared Physio UI |
| Part A, Part B | none (uncommitted) | DONE, not committed |
| Part C, Part B follow-ups | none (uncommitted) | NOT DONE |
| Parts D and E | not started | NOT DONE |

The dev commits pulled in by `e35d222a` are already on play, so only the merge commit itself is listed.

## 4. Dependencies

1. **Committed history does not need any uncommitted file.** At `0804660c` the booking suite passed (1002 passed, 3 skipped) and the architecture test was green.
2. **Parts A and B do not need Part C.** Both passed their combined runs before Part C started (Part B: 4,964 passed, 9 skipped, 0 failed, concurrency 23 passed). Part C builds on them, not the other way round.
3. **Parts A and B cannot be lifted out of the tree without Part C** (section 2). This, not code dependency, is what decides the method.
4. **Committed booking without Parts A and B is inert but known faulty.** With `BOOKING_ENABLED=false` nobody reaches it. Turning it on before Parts A and B land would bring back M1 to M4.

## 5. What play already has, and expected conflicts

### 5.1 Content conflicts in the dry run (committed history only)

`git merge-tree --write-tree origin/play booking-appointment`, 25 files:

| Area | Files | Who changed them on play | Resolution rule |
|---|---|---|---|
| Env and build | `.env.example`, `.env.staging.example`, `.gitignore`, `Dockerfile`, `vite.config.js`, `composer.lock`, `skills-lock.json` (add/add) | ali (performance, CI), Najdi | Union of both sides. `composer.lock`: take play's, then run `composer update --lock` only if booking added a package (check `composer.json`) |
| WhatsApp and reminders | `app/Domains/Automation/AutomationServiceProvider.php`, `DTO/MessageData.php`, `AppointmentReminderService.php`, `SubscriptionExpiryService.php`, `SendTherapistActivationMessageAction.php`, `appointment-reminder-preview.blade.php` | Najdi (`af89479f`, outbound message log), ali (performance) | Combine both: keep play's outbound logging and kill switch, add booking's Meta provider, template and context fields. Booking and WhatsApp are in scope, so these are merged line by line, not "take play" |
| Core wiring | `app/Providers/AppServiceProvider.php`, `bootstrap/app.php`, `routes/web.php`, `config/logging.php`, `config/filesystems.php` | ali (performance #3 to #6), Najdi (blog) | Keep play's version and add booking's registrations, routes and middleware |
| Physio settings and patients | `app/Filament/Physio/Pages/Settings.php`, `settings.blade.php`, `public/css/filament/Physio/Pages/settings.css`, `location-form-fields-alpine.blade.php`, `patients/profile.blade.php`, `public/css/filament/form-modal.css` | ali (UI consistency), Najdi (guardian phone) | Outside booking: keep play's version, then re-apply only booking's additions (Booking tab, file number with copy button, photo) by hand |
| Admin | `app/Filament/Admin/Pages/SystemActivity.php` | Najdi (analytics) | Keep play's, add booking's actor filter |

### 5.2 Overlap that merges without a conflict but needs a check

1. **Two WhatsApp message logs.** Play added `outbound_messages`, a Twilio status callback (`ApplyTwilioStatusCallbackAction`) and WhatsApp usage analytics (`TherapistWhatsAppUsageService`), built into `WhatsAppChannel`. Booking renamed that class to `TwilioWhatsAppChannel` and added `whatsapp_messages` for Meta. Git followed the rename: in the dry run, `TwilioWhatsAppChannel` keeps play's outbound logging and status callback. But `MetaWhatsAppChannel` writes only to `whatsapp_messages`, so **with `WHATSAPP_PROVIDER=meta`, play's outbound log and usage analytics would not count Meta sends.** With the default `twilio` nothing changes. Decide whether to unify the two logs before Meta is turned on (not needed for this merge).
2. **Patient booking modal.** Play changed `ManagesAppointmentBooking.php` and the booking modal views; booking added the capacity warning there. They merged cleanly in the dry run, so they only need checking in the test run.
3. **Migration numbers.** Play and booking both have a `2026_10_03_000011_*` migration with different names. Laravel orders by full filename, so both run. No identical filename exists on both sides.

### 5.3 Second wave (when Parts A to C are committed)

These uncommitted files were also changed on play, so they will conflict or need care in the same merge: `.env.example`, `env/.env.example`, `app/Core/Audit/Support/ActivityLabels.php`, `app/Domains/Notifications/Repositories/NotificationRepository.php`, `app/Providers/AppServiceProvider.php`, `bootstrap/app.php`, `routes/web.php`, `resources/views/filament/physio/livewire/appointment-booking-modal.blade.php`.

### 5.4 Migrations already run on play

Play has 21 migrations since the merge base (admin analytics, templates, session exercises, subscriptions grace, outbound messages, user activity, blog, performance indexes, patient export requests). None of them touches a booking table. Whether the booking migrations have already run on play's servers cannot be read from the repo. They will be new there unless someone ran them by hand.

## 6. Safety on play

### 6.1 Defaults that keep play's behaviour

| Switch | Default | Effect |
|---|---|---|
| `BOOKING_ENABLED` | `false` (`config/booking.php:21`) | `/book` and `/booking` return 404, the Booking tab and the pending sheet are hidden, booking jobs exit at once |
| `WHATSAPP_PROVIDER` | `twilio` (`config/services.php:58`) | Every send goes through `TwilioWhatsAppChannel`, which keeps play's outbound log and status callback. `booking_confirmed` is skipped |
| `MESSAGE_CHANNEL` | `whatsapp` | Unchanged |
| `BOOKING_OTP_ENABLED` | `false` | No OTP anywhere |

### 6.2 Changes that reach play even with booking off

These come with Parts A to C and change play's behaviour for everyone. They are approved booking or security work, but they are not hidden behind the flag:

1. **Trusted proxies** (`bootstrap/app.php`, `config/trustedproxy.php`): from "trust every proxy" to Cloudflare plus private ranges. If play's servers reach PHP through a hop outside those ranges, `request()->ip()` changes for every page (rate limits, logs, audit). Check before deploying (report section 8).
2. **`patients` unique index** counts live rows only (`2026_10_31_100001`). This affects every patient create path, not only booking.
3. **Error reporting**: stored traces drop call arguments, the log mirror is redacted, and the `Queue::failing` raw trace is gone (`LogRedactor`, `SystemErrorReporter`, `AppServiceProvider`).
4. **WhatsApp send failures** redact template values (both channels). The password reset OTP job is encrypted in the queue.
5. **Appointment calendar** changes from Part A (drag and resize warning, online badge) and Part C (online styling, placeholders, filter). The warning stays silent while booking is off and nothing is pending.
6. **Strict CSP** applies only to booking, manage, `/map` and `/contact` routes. `/map` and `/contact` are not behind the booking flag, so they get it on play.
7. **`/map/{code}`, `/contact/{code}` and the Meta webhook routes** exist on play after the merge. They do nothing until Meta sends set codes or webhooks.

### 6.3 Migrations that would land on play

Committed (20): `2026_10_03_000001` to `000011` (booking tables, `appointment_schedules.source`, `audit_logs.actor_type`), `2026_10_04_000001` to `000004` (v1.2 delta, locale, nullable phone, `therapist_profiles.title`), `2026_10_05_000001` to `000004` (phone verified, intake dropped, link visits, `therapist_photos`), `2026_10_31_000001` (`whatsapp_messages`), `2026_10_31_000002` (`appointment_link_codes`).

From Parts A to C: `2026_10_31_100001` (patients unique index), `2026_10_31_200001` (timed blocks check), `2026_10_31_300001` (holder columns), `2026_10_31_500001` (`booking_requests.nudged_at`).

Never: `2026_10_31_400001_extend_free_trial_to_fourteen_days.php`.

### 6.4 Environment keys that would land on play

Committed: `TWILIO_WHATSAPP_BOOKING_OTP_TEMPLATE_SID_EN`, `TWILIO_WHATSAPP_BOOKING_OTP_TEMPLATE_SID_AR`, `MESSAGE_CHANNEL`, `WHATSAPP_PROVIDER`, `META_WA_ACCESS_TOKEN`, `META_WA_PHONE_NUMBER_ID`, `META_WA_WABA_ID`, `META_WA_API_VERSION`, `META_WA_VERIFY_TOKEN`, `META_APP_SECRET`, `BOOKING_ENABLED`, `BOOKING_OTP_ENABLED`, `BOOKING_PHONE_HASH_KEY`, `BOOKING_MANAGE_TOKEN_KEY`, `BOOKING_IP_HASH_KEY`, `AVATARS_DISK`.

Parts A to C, after the env slimming: only `BOOKING_ALLOWED_COUNTRIES`, `TRUSTED_PROXIES` and `CSP_STRICT_REPORT_ONLY`. Every tunable number added on this branch is a plain default in `config/booking.php` or `config/appointment_links.php` (change report section 7). None needs a value on play while booking is off.

## 7. Method

### 7.1 Recommended: method (a), one merge after Part C is approved

History will be ordered DONE then NOT DONE once Parts A to C are committed: the 42 commits, then A to C, then D and E later. So one merge of `booking-appointment` at the last approved commit keeps history and needs no cherry picks.

1. Part C finishes and Najdi approves it.
2. Najdi commits Parts A, B and C on `booking-appointment`, leaving the five unrelated files unstaged (exact `git add` list given in Phase 2). One commit per part is not possible because the files are shared; one commit, "Online booking Parts A to C", or several by folder, both work.
3. A temporary branch is cut from `origin/play`, for example `merge/booking-into-play`.
4. `git merge --no-ff <that commit>` on the temporary branch. Conflicts are resolved with play's version for anything outside booking and WhatsApp, and line by line inside booking and WhatsApp (section 5.1). Each resolution is reported.
5. Tests (section 8). Najdi merges the temporary branch into play and pushes. No rebase, no force push, play history untouched.
6. Back to `booking-appointment` for Parts D and E. Later merges from `booking-appointment` into play are again plain merges. ~~Play is never merged into `booking-appointment` (rule 1).~~ Replaced 2026-10-31 (section 10.3): `booking-appointment` and play are kept identical, so play is merged into `booking-appointment` too.

Why wait for Part C: it is the only way to bring Parts A and B with no hand reconstruction. Splitting them from Part C would mean undoing Part C's edits inside shared files without a baseline, which risks losing approved work.

### 7.2 Fallback: method (a) on committed history only, today

Merge `booking-appointment` at `0804660c` into a temporary branch from play now, with the 25 conflicts in 5.1. Play gets the booking core and Meta WhatsApp, inert behind the defaults in 6.1. Parts A to C follow in a second merge when approved.

Cost: play carries booking code with M1 to M4 open until the second merge, and the second merge repeats some of the same conflicts (5.3). It suits only if play needs the Meta channel or the settings UI work before Part C is done.

### 7.3 Not recommended: cherry picks

The 42 commits are all DONE and sit before all NOT DONE work, so cherry picking gains nothing and would duplicate 42 commits with new ids on play. That makes later merges from `booking-appointment` replay them as conflicts.

## 8. Test plan on the temporary branch

1. `composer install`, `npm run build` (assets are gitignored, so the build only proves the bundle compiles).
2. Migrations on the test database through `php artisan test` (RefreshDatabase on `therapist_testing_iso`). No migrate against the dev database (`therapist`).
3. Full suite twice with identical counts, Browser excluded: `docker exec -e PEST_DB_DATABASE=therapist_testing_iso myproject-app-1 php artisan test --parallel --processes=4 --exclude-testsuite=Browser`.
4. Concurrency once: `docker exec -e PEST_DB_DATABASE=therapist_testing_booking myproject-app-1 php artisan test tests/Concurrency/BookingConcurrencyTest.php`.
5. Pint on every changed PHP file.
6. Extra checks for the overlaps: `OutboundMessageLoggingTest`, `WhatsAppKillSwitchGatedPathsTest` (play) together with `MetaWhatsAppChannelTest`, `MetaWhatsAppBookingTest` (booking); the Physio settings page and patient profile tests; the booking modal tests on both sides.
7. Report counts and every conflict resolution, then stop. Najdi merges and pushes.

## 9. Decisions (Najdi, 2026-10-31)

1. **Method 7.1.** Wait until Part C is approved. Najdi commits Parts A to C on `booking-appointment`, then one merge into a temporary branch cut from `origin/play`, exactly as in 7.1. Nothing is done for the merge before that.
2. **Unify the WhatsApp logs** as its own step right after the merge and before Meta goes live:
    1. `outbound_messages` (play) becomes the single message log, extended for Meta: provider, provider message id (wamid), template name and language, context type and id, status timeline (accepted, sent, delivered, read, failed) with error code and title, forward only status updates.
    2. `MetaWhatsAppChannel` and the Meta webhook status handling write to `outbound_messages`. The `booking_request` and `appointment` failure listeners read from it.
    3. `whatsapp_messages` is removed (model, repository, and the migration on this branch if it never ran in production; otherwise an additive migration that copies nothing and drops the table only after Najdi confirms).
    4. `TherapistWhatsAppUsageService` and the analytics cards count Meta and Twilio sends the same way, with tests for both providers.
    5. The plan goes to `docs/najdi/audits/whatsapp-log-unification-plan.md` first, then STOP for approval before building.
3. **Env slimming** applies before the merge, so the env keys that land on play are only secrets, switches and environment specific settings. Received 2026-10-31: env keys stay only for `BOOKING_PHONE_HASH_KEY`, `BOOKING_MANAGE_TOKEN_KEY`, `BOOKING_IP_HASH_KEY`, `BOOKING_ENABLED`, `BOOKING_OTP_ENABLED`, `BOOKING_ALLOWED_COUNTRIES`, `TRUSTED_PROXIES`, `CSP_STRICT_REPORT_ONLY`, `WHATSAPP_PROVIDER`, the `META_*` keys, the Turnstile keys, and any key that existed before 2026-10-31. Every other key added on this branch loses its `env()` wrapper and its `.env.example` line and keeps its default in config. Done after Part C; section 6.4 is updated.
4. **Merge report:** list every conflict resolution in a file ali changed on play, so Najdi can show him. From section 5.1 these include `.env.example`, `.env.staging.example`, `.gitignore`, `Dockerfile`, `vite.config.js`, `AutomationServiceProvider.php`, `AppointmentReminderService.php` (via the dev merge), `SubscriptionExpiryService.php`, `AppServiceProvider.php`, `bootstrap/app.php`, `routes/web.php`, `Settings.php`, `settings.blade.php`, `settings.css`, `form-modal.css`, `location-form-fields-alpine.blade.php` and `patients/profile.blade.php`; the final list comes from `git log` per file at merge time.

---

## 10. Merge result (2026-10-31)

Najdi asked to merge `booking-appointment` into play after Parts A to C were committed and pushed (`46e5e010`). The combined Part C run then found 3 failing booking tests; they were fixed in `e8e70d6a` on `booking-appointment` (Turnstile button no-JS rule moved from an inline `<style>` to `@media (scripting: none)` in `booking-public.css`, the route throttle test reads the configured 240, the calendar test expects the Levantine month name).

The merge was done in a separate worktree (`.merge-play/`, on branch `merge/booking-into-play` cut from `origin/play` at `6d553caf`), so the main working tree and its uncommitted unrelated files were never touched.

| Commit | What |
|---|---|
| `ccd3e5da` | Merge of `booking-appointment` at `46e5e010` into play, 26 conflicted files resolved |
| `f08f0495` | Merge of the test fix `e8e70d6a` |

### 10.1 Conflict resolutions

Rule: play's version outside booking and WhatsApp; inside them, both sides combined line by line.

**Files ali changed on play** (to show ali):

| File | Resolution |
|---|---|
| `.env.example` | Both kept: play's `TWILIO_STATUS_CALLBACK_ENABLED` and `BLOG_ARABIC_ENABLED`, booking's `MESSAGE_CHANNEL`, `WHATSAPP_PROVIDER`, `META_*`, the booking keys and `AVATARS_DISK` |
| `vite.config.js` | Both inputs kept: play's `public-exercise-share.css`, booking's `booking-public.css` and `booking-public.js` |
| `app/Domains/Automation/AutomationServiceProvider.php` | Play's Twilio `Client` singleton and `IOutboundMessageRepository` binding kept. Booking's provider switch (log, Meta, Twilio) kept; its Twilio branch now builds `TwilioWhatsAppChannel` with play's client and outbound repository, so play's outbound log keeps working. Booking's production boot checks kept |
| `app/Domains/Appointments/Services/AppointmentReminderService.php` | Both methods kept: play's `auditPatientOptedOut()` and booking's `invalidateKeepingClaim()`. The reminder send passes play's `therapistId` and booking's Meta `template` and `context` |
| `app/Domains/Subscriptions/Services/SubscriptionExpiryService.php` | The expiry send passes play's `therapistId` and `userId` and booking's Meta `template` and `context` |
| `app/Filament/Admin/Pages/SystemActivity.php` (2 places) | Play's cursor pagination (`resetActivityCursor()`) kept, booking's "patient" actor filter added |
| `app/Filament/Physio/Pages/Settings.php` | Both tabs: play's Categories and booking's Booking (hidden behind the booking flag) |
| `app/Providers/AppServiceProvider.php` | Both listeners: play's reminder preference listener, booking's WhatsApp failure listener |
| `bootstrap/app.php` | Both CSRF exemptions: play's `webhooks/twilio/*`, booking's `webhooks/meta/whatsapp`. The rest merged without conflict (play's performance middleware, booking's trusted proxies and middleware priority) |
| `routes/web.php` | Both import lists, sorted, one duplicate (`WhishCallbackController`) removed. Routes merged without conflict |
| `config/logging.php` | Both channels: play's `rum`, booking's `messages` |
| `public/css/filament/Physio/Pages/settings.css` | Both: play's file plus booking's profile photo styles appended at the end. Booking's earlier settings CSS rework merged without conflict into ali's changes; check the Settings page visually |
| `public/css/filament/form-modal.css` | Both: play's exercise attachment list, booking's capacity warning |
| `resources/views/filament/physio/pages/settings.blade.php` (6 places) | Both tabs and both stylesheets (play's income statement, booking's booking settings). Play's intro text, which already mentions categories |
| `resources/views/filament/physio/patients/profile.blade.php` | Combined: booking's title block with the file number and copy button, and play's "Reminders off" badge under the name |

**Files only Najdi changed on play:**

| File | Resolution |
|---|---|
| `.env.staging.example` | Both: play's `BLOG_ARABIC_ENABLED`, booking's three booking secrets |
| `.gitignore` | Both: play's audit screenshot folders, booking's mobile screenshot folders |
| `Dockerfile` | Play's package names (`libjpeg-dev`, `libfreetype-dev`); play already added `libwebp-dev` itself |
| `app/Domains/Automation/DTO/MessageData.php` | Both: play's `templateKey`, `therapistId`, `userId` and booking's `template`, `context`. Every caller uses named arguments |
| `app/Domains/Therapists/Actions/SendTherapistActivationMessageAction.php` | Both: play's ids and booking's Meta template and context |
| `app/Domains/Automation/Channels/TwilioWhatsAppChannel.php` (renamed from `WhatsAppChannel`) | Play's status callback, `logAccepted()` and `logFailedSend()` kept; booking's redaction of template values on a failure kept, and the failed send is logged with the redacted message. Play's `LogRedactor` import, dropped by the automatic merge, restored |
| `resources/views/components/appointment-reminder-preview.blade.php` | Booking's version: the approved Meta template as one bilingual bubble replaces the old preview, so play's language toggle on the old preview is not needed |
| `resources/views/filament/physio/pages/partials/location-form-fields-alpine.blade.php` | Play's placeholder ("e.g. 123 Hamra Street, Beirut") |
| `config/filesystems.php` | Both: play's `blog_disk`, booking's `avatars_disk` |
| `composer.lock` | Play's lock, plus booking's `giggsey/libphonenumber-for-php` 9.0.40 and `giggsey/locale` 2.9.0 at the versions booking used. Nothing else changed. `chillerlan/php-qrcode` 5.0.5 was already in play's lock |
| `skills-lock.json` (add/add) | JSON union of both skill lists (14 skills) |

### 10.2 Not merged

The five unrelated files stay out: they were never committed on `booking-appointment`.

### 10.3 Branch sync and new rule (2026-10-31)

Najdi asked for `booking-appointment` and play to be the same branch.

1. `merge/booking-into-play` (`bae76270`) was pushed to play as a fast-forward from `6d553caf`.
2. `booking-appointment` was fast-forwarded to `bae76270` and pushed with `--force-with-lease`. This replaced `66ae2e34` on `origin/booking-appointment`, a copy of the test fix commit that had accidentally included the five unrelated files. Its booking content is in `bae76270` as `e8e70d6a`. The five files are still staged locally and were not pushed.
3. `main` and `dev` were not touched.

**New rule, replacing rule 1:** `booking-appointment` and play are kept identical. Booking work lands on `booking-appointment` and is merged into play, then `booking-appointment` is fast-forwarded to play. Work that lands on play first (for example ali's commits) is merged into `booking-appointment`. Merges only: no rebase, and no force push on play. Nothing goes to `main` or `dev` from either branch until Najdi decides to release.
