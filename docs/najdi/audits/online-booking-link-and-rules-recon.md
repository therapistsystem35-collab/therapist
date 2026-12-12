# Online Booking: Link Redesign, Flow Rules and Fixes, Phase 1 Recon

Phase 1, read only. Nothing was changed except this file. Each item has evidence (file and line, query, or command output). Anything not confirmed is marked **Unverified** with what would confirm it.

## 0. Header and blockers

- Branch: `work/from-play` (`git rev-parse --abbrev-ref HEAD`)
- HEAD: `be0549c9aeaa012e0e478ef0a4c0721c6891ab20` (`git rev-parse HEAD`)
- `git status --short`: `?? docs/najdi/audits/online-booking-full-recon.md` (pre-existing, not touched)

| Item | Finding |
|---|---|
| Spec path in the brief | `docs/najdi/specs/online-booking-spec.md` does **not exist** on this branch. `docs/najdi/specs/` only holds `play-features-for-react-port.md`. |
| Spec copies found | `.worktrees/booking-appointment/docs/najdi/specs/online-booking-spec.md` and `.merge-play/docs/najdi/specs/online-booking-spec.md`, both at **v1.7**, not v1.2. |
| Consequence | Phase 2 step 12 (bump the spec to v1.3) has no file at the named path. Decision needed, see section 13. |

## 1. Where the booking UI lives on this branch

The root tree is **React (SPA) plus PHP**. The Filament/Livewire booking tab (`PhysioSettingsBookingTab.php`) exists only in `.merge-play/`, not on this branch.

| Area | Files on this branch |
|---|---|
| Settings card | `resources/js/spa/pages/physio/settings/booking/StatusCard.tsx` (link block lines 81-114, reset dialog line 123), `resources/js/spa/components/common/booking-settings/BookingStatus.tsx`, `BookingSaveBar.tsx`, `BookingControls.tsx`, `BookingInfo.tsx` |
| Settings API | `app/Http/Controllers/Api/Physio/PhysioBookingSettingsController.php`, `app/Domains/Booking/Presentation/BookingSettingsTab.php` |
| Public pages | `app/Http/Controllers/PublicSite/BookingPublicController.php`, `BookingFlowResolver.php`, `BookingManageController.php`, `resources/js/spa/shells/BookingLayout.tsx`, `resources/js/spa/shells/booking/*.tsx`, `app/Domains/Booking/Presentation/*Screen.php` |
| Routes | `routes/booking.php` (public `book/{slug}` group), `routes/api.php:327` (reset route) |
| Pending sheet | `app/Domains/Booking/Services/BookingRequestSheetService.php`, `app/Http/Resources/Physio/Appointments/BookingRequestSheetResource.php`, `resources/js/spa/components/common/appointments/*` |
| Therapist emails | `app/Domains/Booking/Mail/BookingRequestMail.php`, `BookingConfirmedMail.php`, `BookingCancelledByPatientMail.php`, `RendersBookingTherapistMail.php`, `resources/js/mail/BookingTherapistMail.tsx`, `lang/{en,ar}/booking_mail.php` |
| Notification dispatch | `app/Domains/Booking/Services/BookingTherapistNotifier.php`, `BookingNotificationService.php`, `app/Domains/Booking/Listeners/BookingNotificationSubscriber.php` |

Not read in depth: the React public screens and the pending sheet UI. Marked Unverified where it matters.

## 2. Slug generation, storage, resolution, link builders, host

**Generation and storage**
- `app/Domains/Booking/Services/BookingSlugService.php:17-37`: `generateCode()` makes `XXXX-XXXX` from an 8-character alphabet with no lookalikes, using `random_int`, unique across live and retired links.
- It is **not name based and not 8 digits**. The brief's `{name-part}-{code}` format does not exist.
- Stored in `booking_settings.slug` (`app/Domains/Booking/Models/BookingSettings.php:32`).
- Retired slugs live in `booking_slug_history` (`BookingSlugHistory.php:26`), modes `dead` and `redirect`.
- Existing legacy helpers: `app/Domains/Booking/Actions/MigrateBookingSlugToCodeAction.php` and `app/Console/Commands/BookingRegenerateCodesCommand.php:24-40`.

**Resolution**
- `app/Domains/Booking/Actions/ResolveBookingLinkAction.php:30` looks up the live slug. Lines 44-52 handle a redirect row. Any other value is `INACTIVE`.
- Route: `routes/booking.php`, `->prefix('book/{slug}')->where(['slug' => '[A-Za-z0-9]+(?:-[A-Za-z0-9]+)*'])`. Lookup is by the full slug. There is no name part and no trailing-code lookup, so the brief's 301-to-canonical rule is **not implemented**.

**Every place that builds a booking link**

| Location | How |
|---|---|
| `app/Domains/Booking/Support/BookingLinkBuilder.php:13-15` | `rtrim(config('app.url'), '/').'/book/'.$slug` |
| `BookingLinkBuilder.php:21-23` | `display()` strips the scheme |
| `BookingLinkBuilder.php:26-28` | `whatsAppShareUrl()`. No callers found in app code. Unused. |
| `app/Domains/Booking/Presentation/BookingSettingsTab.php:89` | Url and display for the settings card |
| `app/Http/Controllers/Api/Physio/PhysioBookingSettingsController.php:128-132` | QR code URL |
| `resources/js/spa/pages/physio/settings/booking/StatusCard.tsx:42` | React builds its own `https://wa.me/?text=` from `server.link.url` |
| `StatusCard.tsx:95` | Copy button uses `server.link.url` |
| `app/Domains/Booking/Services/BookingManageLinkService.php:190-192` | Back link on the patient manage page via `route('booking.public.landing')` |

**Why the host is `localhost:8080`**
- `.env:12`: `APP_URL=http://localhost:8080`. `.env.example:19` has the same value.
- `config/app.php:55`: `'url' => env('APP_URL', 'http://localhost')`.
- No hardcoded host in the PHP link builders. The host is the local `APP_URL`. The React card builds its own WhatsApp URL, which is fine as long as it uses the server URL.

## 3. Every reset or slug change path

| Layer | Location |
|---|---|
| Route | `routes/api.php:327`: `POST /settings/booking/link/reset` |
| Controller | `PhysioBookingSettingsController.php:89-94` `resetLink()` |
| Action | `app/Domains/Booking/Actions/ResetBookingLinkAction.php` (68 lines): new code, history marked dead, audit `booking_link.reset` |
| React | `StatusCard.tsx:32` `useResetBookingLink()`, `:122-123` reset confirm |
| i18n | `lang-parts/{en,ar}/physio/settings.php:133-135`, `lang/{en,ar}/booking.php`, generated `resources/js/generated/i18n/*` |
| Tests | `tests/Feature/Domains/Booking/BookingSlugActionsTest.php:10,86,104,114`; `resources/js/spa/pages/physio/settings/BookingTab.test.tsx` |
| Audit labels | `app/Core/Audit/Support/ActivityLabels.php:32`, `AuditActionCatalog.php:38`, `ActivityPresenterRegistry.php:167` |
| Slug edit (ChangeBookingSlugAction) | Not found on this branch. Exists only in `.merge-play`. **Unverified** beyond grep. |

The admin panel reset ("Issue new booking link") does not exist on this branch.


## 4. Rule A: new patient, OTP then therapist approval

**A.1 No hold, request or lookup before OTP: GAP.**
- `app/Domains/Booking/Actions/CreateBookingRequestAction.php:251`: the OTP check is `if (! $portal && $data->patientType === BookingPatientType::New && (bool) config('booking.otp_enabled') && ! $session->otpVerified)`.
- `config/booking.php:34`: `'otp_enabled' => (bool) env('BOOKING_OTP_ENABLED', false)`. **OTP is off by default.**
- With OTP off, a new patient passes line 251 with an unverified session phone. Line 246 only needs a session phone, which the details step sets (`SessionPhoneResolver.php:22-33`).
- So a new patient on the public link can create a pending request with **no OTP**. This contradicts brief Rule A.1.

**A.2 New patient after OTP creates `pending` only: YES (with the OTP caveat).**
- `createPending()` at `CreateBookingRequestAction.php:465-543`: `status = Pending` (line 497), `phone_verified` from the session (line 500), `patient_id` null for new (line 488).
- Holds: `BookingOccupancyRepository.php:70-72` counts only `phone_verified = true` pending rows. An unverified pending row holds no place. The brief expects a hold after OTP, which this satisfies only when OTP is on.

**A.3 No code path confirms a new patient directly: YES for the request action.**
- Direct confirm runs only when `$patientId !== null` (`CreateBookingRequestAction.php:321`, `356`). `patientId` is set only for `Returning` (lines 257-262).
- Portal path forces `Returning` (`executeForPortal`, line 136).
- Accept path (`AcceptBookingRequestAction.php:55-89`) rechecks the slot with `isRecheck: true` (line 85) and then calls the shared confirm step.
- **Unverified:** no targeted test found that a new patient cannot reach `BookingConfirmationService` (`:60-80`). Confirm with a test.

**A.4 Therapist email and in-app copy: Unverified.**
- In-app: `BookingTherapistNotifier.php:44-46` `requestReceived()` notifies and emails.
- Email is queued: `BookingTherapistNotifier.php:210` `Mail::to(...)->queue($mailable)`.
- Exact copy in `lang/en/booking_mail.php` `request` block was not read. **Unverified** against the brief line.

**Rule A verdict: NO (gap at A.1).** Unverified new patients can submit, and their requests hold no place. Acceptance-only confirmation holds.

## 5. Rule B: returning patient, OTP then direct booking

**B.1 OTP required on the public returning path: NO, GAP.**
- `CreateBookingRequestAction.php:251` gates only `BookingPatientType::New`. A returning patient on the public path needs no OTP. Matching is by file number and phone (`matchFile`, lines 262 and 393-400).

**B.2 File ownership and reachability check: YES.**
- `app/Domains/Booking/Services/ReturningPatientMatcher.php:31-56`: `where('therapist_id', ...)` (line 39), file number match, then the phone owner's own file (`user_id`) or an active guardian link (`GuardianPatient::active()`, lines 43-52). Soft-deleted files are excluded (comment at lines 20-21).
- Portal re-check uses `isCandidate()` (line 261).
- Re-check happens under the lock: `decide()` takes `acquireForTherapist` (line 226) before the match (lines 260-262).

**B.3 Patient panel bookings skip OTP: YES.** `executeForPortal()` (lines 129-169) builds a `SessionPhone` with `otpVerified: false`, and the OTP gate at line 251 is exempt for portal.

**B.4 Therapist email after commit, exact copy: PARTLY. Copy GAP.**
- After commit: `CreateBookingRequestAction.php:455` `DB::afterCommit(fn () => BookingConfirmedDirectly::dispatch(...))`, subscribed at `BookingNotificationSubscriber.php:33`.
- Chain: `BookingNotificationService.php:31-34` → `BookingTherapistNotifier::bookedDirectly()` (lines 49-52) → `announce(... 'confirmed', email: true)`.
- Copy in `lang/en/booking_mail.php:12-16`:
  - Subject `:patient booked an appointment on :date at :time`. Brief: "{name} booked an appointment". **Different** (adds date and time).
  - Line `:patient booked an appointment on :date at :time at :location. It's in your calendar.`. Brief: "...Check your calendar." **Different.**
  - Button `Open your calendar`. Brief: `Open calendar`. **Different.**
  - Button target (`BookingTherapistNotifier.php:205-206`) is Appointments on that day (`?date=`). Matches the brief.
- No phone or intake: the Mailable gets name, date, time, location and duration only (`BookingTherapistNotifier.php:194-208`). **Confirmed.**
- Queued: `BookingTherapistNotifier.php:210`. Whether `BookingConfirmedMail` implements `ShouldQueue` on this branch is **Unverified** (the merge tree has it).
- Locale: the notifier uses the app locale (`BookingTherapistNotifier.php:160`, comment at lines 29-31: no per therapist language column). Brief wants the therapist's panel locale. **Gap.**

**B.5 `notify_email` respected: YES.** `BookingTherapistNotifier.php:178-181`. Default `true` (`BookingSettingsRepository.php:35`).

**B.6 Slot taken between listing and submit: YES.** `CreateBookingRequestAction.php:381` maps `SLOT_FULL` to `slotUnavailable()` (lines 549-557), which returns the nearest alternatives (`booking.taken_alternatives` = 3). Nothing is created. `BookingConfirmationService.php:75` re-checks under the lock.

**Rule B verdict: NO (gap at B.1).** Direct confirm, file check, post-commit queued email, `notify_email` and "slot taken" all hold. Copy differs from the brief and locale is not per therapist.


## 6. Rule C: manual appointments block online booking

**Query that counts manual appointments** (`app/Domains/Booking/Repositories/BookingOccupancyRepository.php:44-53`):
```
AppointmentSchedule where therapist_id = ?
  and status in (Scheduled, Completed)
  and date between (from - 1 day) and (to + 1 day)
```
- Included statuses: `scheduled`, `completed`. Excluded: `cancelled`, `missed`. Matches brief C.3.
- No `source` filter, so manual and online both count (`AvailabilityService.php:286-306`). Matches brief C.1.

**Time range math**
- `AvailabilityService.php:288-291`: occupant `start = clock->startAt(...)`, `end = clock->endAt(...) + bufferSeconds`. Buffer applies to occupants.
- Candidate span `[start, start + duration + buffer]` at `AvailabilityService.php:413`.
- Overlap uses half-open intervals (`overlapsAny` at lines 573-582, `peakOccupancy` at lines 591-614).

**Cross location check** (`AvailabilityService.php:293-300`)
- `atThisLocation` = same `therapist_location_id` and `location_type != Private`. Everything else goes to `$elsewhere`.
- `REJECT_OTHER_LOCATION` at lines 535-537 when it overlaps any `$elsewhere` interval. So a manual appointment at location A blocks location B, and a Private visit blocks every clinic slot. Matches brief C.2.

**Capacity** (`AvailabilityService.php:539-541`): `peakOccupancy($start, $end, $here) >= capacity`, with capacity from line 346 (`max(1, locationSettings.capacity)`). The peak is taken over every moment, not only the start. Matches brief C.1.


**The three call sites the brief asks for**

| Call site | Where |
|---|---|
| Slot list for patients | `slotsForDate()` (`AvailabilityService.php:48-51`) through `diagnose()`. Which controller method serves the time step was not traced line by line: **Unverified**. |
| Submit, pending path, under lock | `CreateBookingRequestAction.php:334` `isSlotAvailable(...)` inside `decide()`, after `acquireForTherapist` (line 226) |
| Submit and direct confirm, under lock | `BookingConfirmationService.php:75` (lock asserted at line 65) |
| Accept, under lock | `AcceptBookingRequestAction.php:89` (`isRecheck: true`); `BookingConfirmationService.php:177` |

**Existing tests covering Rule C:** **Unverified.** The test run did not finish (section 12), so no result is recorded for Rule C.

**Rule C.5 (pending conflicts show, accept disabled):** the accept re-check at `AcceptBookingRequestAction.php:89` refuses the slot server side. The UI flag was **not verified** (`BookingRequestSheetService.php` not read in full).

**Rule C verdict: YES in code, behaviour tests Unverified.**

## 7. Rule D: limits table

Values are from `config/booking.php` and `BookingSettingsRepository.php:20-37`. "Test" is the name found by grep, not run.

| # | Limit | Enforced | Where | Inside lock | Test (grep) | Gap |
|---|---|---|---|---|---|---|
| 1 | Min notice 3h, horizon 30d | Yes | `AvailabilityService.php:254, 259, 345, 412, 526-528`; defaults `BookingSettingsRepository.php:28-29` | Yes (CreateBookingRequestAction:334, BookingConfirmationService:75) | "refuses a slot inside a block and a slot that does not meet the notice" | Run pending |
| 2 | Daily online cap | Yes | `AvailabilityService.php:399-401`; counts at 302-305 and 325 | Yes | None found by name | No test name found |
| 3 | One pending per phone | Yes | `BookingPhoneLimits.php:32-34` | Yes (`decide` under lock) | "allows one pending request per phone and therapist..." | Run pending |
| 4 | Max upcoming online (default 2); direct confirms count | Yes | `BookingPhoneLimits.php:36-38` | Yes | "stops at the upcoming online appointment limit and counts accepted requests only" | Name says accepted only. **Unverified** whether direct confirms count. |
| 5 | Strike limit (2) and therapist blocklist | Strike: yes (`CreateBookingRequestAction.php:292-294`, BLOCKED) | After file match, under lock | Yes | "answers BLOCKED at the strike limit" | **No separate therapist blocklist found** (grep for `blocklist` in `app/Domains/Booking` returned no matches). |
| 6 | Pause at 30 pending | Yes | `CreateBookingRequestAction.php:284-288`; `config/booking.php:230` | Yes (check under lock; notice after commit, line 285) | "pauses the link at thirty live pending requests" | None seen |
| 7a | OTP 3 per phone per hour | Config yes | `config/booking.php:189`; keys `BookingRateLimits.php:59-69` use the phone hash | Send path, outside lock | "allows 6 sends per phone per day..." (per day test) | Extra per day limit (`otp_per_phone_per_day` = 6, line 191) not in the brief |
| 7b | OTP 10 per IP per hour | Config yes | `config/booking.php:193` | Outside lock | None found by name | No test name found |
| 7c | 60 second resend cooldown | Config yes | `config/booking.php:159`; `BookingRateLimits.php:139-141` | Outside lock | None found by name | No test name found |
| 7d | 5 wrong attempts per code | **Unverified** | `BookingOtpService.php` not read | n/a | n/a | Unverified |
| 7e | Slot listing 60 per IP per minute | **Gap: value is 180** | `config/booking.php:195` | Outside lock | "counts the landing page in the slot listing limit..." | Brief 60, code 180 (comment says "was 60") |
| 7f | Submit 5 per IP per hour | **Gap: 90 attempts per IP per hour and 30 created per IP per day** | `config/booking.php:183, 187`; `BookingRateLimits.php:189-191` | Attempt check at `CreateBookingRequestAction.php:180`, before the lock | None found by name | Brief 5, code 90 and 30 |
| 7g | Keys use normalised phone hash | Yes | `BookingPhoneService.php:112` (`comparable()`), `BookingRateLimits.php:59-69` key on the phone hash | n/a | None found by name | Needs a test with formatting variants |
| 8 | Response window 24h to 12h | **Gap** | Default in `BookingSettingsRepository.php:31` (`24`) and migration `2026_10_03_000001_create_booking_settings_table.php:33` (`default(24)`). **No `response_window` key in `config/booking.php`.** | n/a | n/a | Move default to config (decision 7). Existing rows untouched. |

`CreateBookingRequestAction.php:480` uses the stored row value `response_window_hours`, so a changed default affects new rows only.

**Rule D verdict: partly enforced.** Gaps: therapist blocklist missing, slot listing 180 (not 60), submit 90 per hour and 30 per day (not 5 per hour), response window default outside config, OTP wrong-attempt limit unverified, and direct confirm counting toward the upcoming limit unverified.

## 8. Visit counting

| Item | Finding |
|---|---|
| Table | `booking_link_visits` (migration `2026_10_05_000003_create_booking_link_visits_table.php`) |
| Columns | `therapist_id`, `date`, `visits` (one row per therapist and day) |
| Repository | `app/Domains/Booking/Repositories/BookingLinkVisitRepository.php:17-25` (`ON CONFLICT ... DO UPDATE SET visits = visits + 1`) |
| Counting point | `BookingPublicController.php:113-116`, landing page only, once per browser session (`$flow->state->firstVisit()`) |
| IP | **Not used.** The repository says "No IP, no cookie, no personal data." The brief asks for hashed IP counting (item 1.3.6). **Conflict with brief.** |
| Bots | **Not handled.** No bot or user-agent filtering found in booking code (grep). |
| `src` breakdown | **None.** No `src` stored anywhere in booking code. |
| "This month" line | `BookingLinkStatsService.php:23-33`: visits and bookings for the practice calendar month. |


## 9. Intl extension and ICU transliteration

**Unverified.** The `php -m` and `Transliterator` checks in the app container returned no readable output in this session. CI lists `intl` for test jobs (`.github/workflows/tests.yml:42,72,140,194,270`), so it is expected but not confirmed in the local container.

Confirm with: `docker compose exec -T app php -m | grep -i intl` and `docker compose exec -T app php -r 'echo transliterator_transliterate("Any-Latin; Latin-ASCII", "سارة");'`.

## 10. Link preview, OTP fallback, unsaved state

- Open Graph and Twitter tags on public booking pages: **Unverified** (the grep for `og:title` and `twitter:card` returned only unrelated matches in `.merge-play`).
- OTP fallback "Call the clinic": **Unverified** on this branch. `BookingPublicController` has OTP steps (`code`, `verifyCode`, lines 411-433), but the fallback copy was not read.
- Unsaved changes: `StatusCard.tsx:42` (WhatsApp URL) and `:95` (`BookingCopyButton`) are not disabled on unsaved state. The yellow banner's save link is `StatusCard.tsx:65` (`href: '#booking-savebar'`), a second save control. Gap against brief 1.3.2 and 1.3.3.


## 11. Baseline test counts

**Not obtained.**
- The booking test run (`php artisan test --parallel=0 tests/Feature/Domains/Booking tests/Unit/Domains/Booking` with `PEST_DB_DATABASE=therapist_testing_booking`) produced no output for more than ten minutes. I stopped it with `pkill`. The `docker compose exec` wrapper (pids 11226 and 11284) was still listed right after, so its final state is **Unverified**.
- The full suite (excluding Browser) was **not run**. No pass, fail or skip counts exist.
- `tests/Browser` does not exist on this branch.

Action before Phase 2: confirm no stray test process is running, then run the booking tests with output redirected to a file and read the summary line.

## 12. Gaps summary

1. Rule A.1: a new patient can submit without OTP while `booking.otp_enabled` is false (default).
2. Rule B.1: the public returning path has no OTP.
3. Rule B.4: email subject, line and button differ from the brief. Locale follows the app, not the therapist.
4. Rule D.5: no separate therapist blocklist (strike block only).
5. Rule D.7e: slot listing limit 180 per IP per minute (brief 60).
6. Rule D.7f: submit limits 90 per IP per hour and 30 per IP per day (brief 5 per hour).
7. Rule D.7d: OTP wrong-attempt limit unverified.
8. Rule D.8: response window default lives in the repository and migration, not `config/booking.php`.
9. Link: no `link_code`, no name part, no 301 by code, no legacy slug to canonical redirect. Therapist reset path exists and must be removed. No admin reset.
10. Settings card: copy, WhatsApp and QR not disabled while unsaved. Two save controls (banner link and bottom bar).
11. Visit stats: no hashed IP, no bot filter, no `src` breakdown.
12. Spec file is missing at the named path (section 0).
13. Open Graph tags, OTP fallback and `intl`: Unverified.


## 13. Phase 2 file list, migrations and risks

**Migrations (additive, reversible)**
- `link_code char(8)` on `booking_settings` with a unique index. Backfill adds values only to rows with a null `link_code`. Never overwrite `slug`, `booking_slug_history` or any saved setting.
- `response_window_hours` default changed from 24 to 12 with `ALTER ... SET DEFAULT` only. No `UPDATE`, so existing rows keep their value.
- `src` stored on visits and requests, alongside the existing UTM capture.

**Likely files**
- Services: link code generator, name part builder (ICU once `intl` is confirmed), resolver (by code, 301 to canonical, legacy slug 301, location part).
- Actions: admin "Issue new booking link" with confirm and audit `booking_link.reset_by_admin`. Remove `ResetBookingLinkAction`, `PhysioBookingSettingsController::resetLink`, `routes/api.php:327`, and the React reset dialog and hook.
- Routes: `routes/booking.php` (`book/{handle}` and `book/{handle}/{location}`).
- Frontend: `StatusCard.tsx`, `BookingStatus.tsx`, `BookingSaveBar.tsx`, `BookingTab.test.tsx`, `lang-parts/{en,ar}/physio/settings.php`, `lang/{en,ar}/booking.php`.
- Rules: `CreateBookingRequestAction.php` (OTP gate for public returning and new), `BookingPhoneLimits.php` and a blocklist, `config/booking.php` (limits, response window, pause).
- Mail: `lang/{en,ar}/booking_mail.php`, `BookingTherapistNotifier.php`.
- Visit stats: `BookingLinkVisitRepository.php`, `BookingPublicController.php`.
- Bindings in `BookingServiceProvider`. Cross domain imports go to the category E allowlist.

**Risks to existing data**
- Existing `booking_settings.slug` values must stay live. The `link_code` backfill adds values only.
- The response window default change must not touch existing rows.
- Turning OTP on for returning patients adds a step to public bookings.
- Pending requests created with OTP off are unverified and hold no place. Changing the hold rule changes capacity math on live data.
- Tests must use `therapist_testing_booking` only. The dev DB stays read only.

## 14. Decisions needed from Najdi

1. **Spec file:** the brief's path (v1.2) does not exist. Copies are v1.7 at `.worktrees/booking-appointment/...` and `.merge-play/...`. Restore a v1.7 file to the named path and bump to v1.3, or use the worktree copy as the source?
2. **OTP:** Rules A and B require OTP. The code default is `booking.otp_enabled = false`, and v1.7 says OTP is optional. Turn OTP on for public new and returning patients by default, or keep the flag and enforce the rules when it is on?
3. **Visit stats:** the brief wants hashed IP counting. Current code counts per session with no IP. Keep session counting and add `src` only, or add hashed IP counting?
4. **Rate limits:** brief values (60 slot listing per minute, 5 submits per hour) differ from code (180, and 90 per hour plus 30 per day). Use the brief's values, or keep current values and document why?
5. **Blocklist:** is the strike block enough, or should a separate therapist blocklist be built?
6. **Email copy:** use the brief's exact subject and body (dropping date and time from the subject), and an Arabic version in the therapist's panel locale? The app does not store a per therapist language today.
7. **Baseline:** the booking and full-suite counts could not be obtained. Approve a re-run (booking tests first, then the full suite excluding Browser, twice) before Phase 2?

Phase 2 has not started.

