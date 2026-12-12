# Online Booking: Full Recon (Flow, Logic, Security, Performance)

Phase 1, read only. Findings only. Nothing was fixed.

## 1. Header

| Item | Value |
|---|---|
| Date | 2026-11-23 |
| Branch | `work/from-play` (all findings apply to this branch only) |
| Commit | `be0549c9aeaa012e0e478ef0a4c0721c6891ab20` |
| `git status --short` | clean (empty) at start and at end |
| Spec used | `docs/najdi/specs/online-booking-spec.md` **v1.7**, read from the `play` branch (see note) |
| Checklists used | `docs/[03] Skills/security-audit.md`, `docs/[03] Skills/performance-audit.md`, `docs/[03] Skills/ui-audit.md`, `.claude/skills/ui-ux-pro-max` |

Notes on the inputs:

- The brief names spec v1.2 at `docs/najdi/specs/online-booking-spec.md`. That file does not exist on `work/from-play`. `main` and `dev` hold v1.1. `play` and `booking-appointment` hold v1.7 (959 lines). The code was built to v1.7, so this audit uses v1.7. Where v1.2 and v1.7 differ (intake removed in v1.6.1, the reminder window rule removed in v1.6, OTP made optional in v1.6), the v1.7 rule is used and the difference is noted.
- `docs/najdi/audits/online-booking-recon.md` (T0 recon) does not exist in any branch (`git log --all -- docs/najdi/audits/online-booking-recon.md` is empty). The T-series recons and `online-booking-edge-case-matrix.md` exist on `play` only.
- The brief asks for `PEST_DB_DATABASE=therapist_testing_booking`. The guard on this branch accepts it (`tests/TestCase.php:90`), so it was used.

What was run:

| What | Command or method | Writes |
|---|---|---|
| Branch picture | `git log`, `git cherry`, `git diff --stat`, `git ls-tree`, `git show <branch>:<path>` | none |
| Code read | 8 parallel read-only agents plus direct spot checks of every High finding | none |
| Booking tests | `php artisan test <121 booking files>` in `myproject-app-1`, `PEST_DB_DATABASE=therapist_testing_booking`, twice | test DB only |
| Full suite | `php artisan test --parallel --processes=4 --exclude-testsuite=Browser`, same test DB, twice, after checking `/proc` for other runs | test DB only |
| Query counts | tinker script on the dev DB, wrapped in `DB::beginTransaction()` / `DB::rollBack()`, read calls only | none (rolled back) |
| EXPLAIN | `EXPLAIN (ANALYZE, BUFFERS)` on SELECTs in `myproject-postgres-1`, dev DB `therapist`, default and `enable_seqscan=off` | none |
| Headers | `curl -D -` against `localhost:8080` on a booking page, an unknown manage token and a built asset | none (GET only, no landing visit) |
| Screens | `MobileScreensDumpTest` (test DB) dumped 19 screens x 2 languages, Playwright served each at its real URL with every app request blocked, 375, 768 and 1280 px | screenshots deleted after review |

Not done, and why:

- No production or staging access (rule 2). Production env values are "Unverified" where they matter.
- The live landing page was not opened, because a landing GET writes a row to `booking_link_visits` on the dev DB.
- No new tests were written (rule 7.4).

## 2. Executive summary

**Verdict: No.** The booking engine works the way we want. The therapist side of the React port does not, and two abuse holes must close before launch.

1. The core is sound. One availability engine serves every path. Capacity is checked at every moment of the session plus buffer. The per therapist advisory lock is taken first in submit, direct confirm and accept, and the re-check runs under it. The status machine matches spec 9.2 and every write goes through it.
2. Data is stored correctly. All 8 booking tables match spec 16 on columns, keys, foreign keys and indexes. Phone and name are encrypted. Phone hash, IP hash and manage token use keyed HMACs, and OTPs are bcrypt hashed.
3. The therapist pending sheet in React is incomplete. It never shows the patient phone, WhatsApp or Call buttons. The accept dialog cannot create a dependent, because it never sends the relationship the server requires. There is no toolbar entry, no bulk reject and no "this number already has a file" hint.
4. With OTP off (the default), one IP can pause a therapist's whole link for new patients. It needs 30 requests a day with 30 numbers, and the per IP cap was raised to 30.
5. The decoy manage link given to a duplicate request returns 404, while a real pending link returns 200. Anyone who knows a phone number can learn whether that phone already has a pending request with that therapist. This breaks spec 15.4.1.
6. Several per IP limits are looser than the spec (3x on file match per IP). The change was deliberate (carrier NAT) but the spec was never updated.
7. Performance is fine for slot listing: 11 queries for one day and 11 for the whole 30 day horizon. The pending sheet costs 14 to 18 queries per row, so about 500 at the 30 request pause.
8. The booking test set is not green on this branch. One test is stale after the 2026-11-21 WhatsApp queue move, and one is flaky. The full suite gave identical counts twice.
9. Public pages look right at 375, 768 and 1280 px in both languages, with correct RTL, tap targets and zone labels.

Top 10 findings, ranked:

| Rank | ID | Severity | Finding |
|---|---|---|---|
| 1 | SE-01 | High | Decoy manage link (404) vs real pending link (200) reveals a pending request for a phone |
| 2 | SE-02 | High | One IP can pause a link for all new patients; the pause counts unverified pending |
| 3 | UX-01 | High | Pending sheet never shows the phone, WhatsApp or Call (server sends them) |
| 4 | UX-02 | High | Accept dialog cannot create a dependent: no relationship or name input |
| 5 | SE-03 | Medium | OTP off by default: a new patient phone is never proven (spec decision, open risk) |
| 6 | UX-04 | Medium | Sheet drops the "number already has a file here" and same-time hints: duplicate file risk |
| 7 | SE-06 | Medium | Purge of names and phones stops when `BOOKING_ENABLED=false` |
| 8 | PF-01 | Medium | Pending sheet runs 14 to 18 queries per row, about 500 per load at 30 rows |
| 9 | TS-01 | Medium | No parallel concurrency test for direct confirm or accept (spec 22.3) |
| 10 | SE-07 | Medium | Per IP limits are 3x looser than spec 15.2 and the spec was not updated |

Severity counts: Critical 0, High 4, Medium 16, Low 68. Total 88.

## 3. Branch picture

### 3.1 Where booking code exists

| Branch | `app/Domains/Booking/` | Booking migrations (`2026_10_03_*` to `2026_10_31_500001`) | Spec version |
|---|---|---|---|
| `booking-appointment` | yes | yes (24 files incl. shared ones) | v1.7 |
| `play` | yes | yes | v1.7 |
| `work/from-play` | yes | yes, same set | missing (no `docs/najdi/specs/online-booking-spec.md`) |
| `dev`, `origin/dev` | no | no | v1.1 |
| `main`, `origin/main` | no | no | v1.1 |

`dev` and `main` contain no booking code or booking migrations. They do contain five shared migrations that booking depends on but that are not booking tables: `2026_07_21_000003`, `2026_09_20_000001`, `2026_09_27_000002`, `2026_09_29_000001` (drops `appointment_schedules.status_source`) and `2026_10_11_000001`. So `2026_09_29_000001` is already on `main` and runs before the booking migrations everywhere.

### 3.2 Booking commits on `booking-appointment` not in `play` or `work/from-play`

- Not in `play`: **0** commits (`git log play..booking-appointment` is empty). The two branches are identical in history.
- Not in `work/from-play` by ancestry: 156 commits, 112 of them touching booking paths. By patch content (`git cherry work/from-play play`), 130 of `play`'s commits are already in `work/from-play`. Only 2 are not, and neither is booking code: `afb215882 soem docs` and `1d60ebbc2 Stop tracking production database dumps`.
- Conclusion: every booking code change from `booking-appointment` and `play` is on `work/from-play`. The booking docs (spec, T-series recons, edge case matrix) are not.

### 3.3 Booking files that differ between `play` and `work/from-play`

136 booking files differ (3645 insertions, 1912 deletions). They group as follows:

| Group | Change on `work/from-play` |
|---|---|
| `app/Http/Controllers/PublicSite/BookingPublicController.php` (+227/-678) | Blade rendering removed; every step now returns JSON or the React host via `BookingPageResponse` |
| `app/Domains/Booking/Presentation/**` (20 new files) | New server side screen payload builders for the React pages (`Screens/*Screen.php`, `BookingScreenData`, `BookingHeaderData`, `AppointmentCalendarFeed`, `BookingSettingsTab`, `BookingPortalCopy`) |
| `app/Domains/Booking/Requests/*` (3 new) | Validation rule sets moved out of Livewire into plain rule classes for the API controllers |
| `app/Domains/Booking/Interface/**` (13 deleted) | `I*Repository` and `I*Service` interfaces with one implementation were removed; only 3 remain (see SC-06) |
| `Support/BookingHeaderComposer.php`, `Support/BookingOtpTemplate.php` (deleted) | Blade view composer and the Twilio OTP template removed |
| `Mail/RendersBookingTherapistMail.php` (new) | Therapist mails render through React Email (`resources/js/mail/BookingTherapistMail.tsx`) |
| `routes/booking.php` (new) | Public and manage routes moved out of `routes/web.php` into their own file with `BookingJsonRedirect` |
| `app/Http/Middleware/BookingJsonRedirect.php` (new) | Turns redirects into `{redirect}` JSON for the SPA |
| `Services/BookingFlowSteps.php`, `DTO/BookingFlowContext.php`, `Enums/BookingScreen.php` (new) | Step order and screen enum for the React flow |
| `Services/ReturningPatientMatcher.php` (+41/-2) | Small additions for the portal and sheet options |
| `database/migrations` (16 files) | No booking table changes. The diff is non booking migrations added on `work/from-play` (WhatsApp, reminders, leads) and `2026_10_31_000001_create_whatsapp_messages_table.php` removed |
| `Jobs/*` (2 files) | OTP and confirmation jobs moved onto the WhatsApp send classes (`whatsapp-otp` and `whatsapp` queues) |

## 4. Flow map

### 4.1 Routes

All public and manage routes load from `routes/booking.php` inside the `web` group (`bootstrap/app.php:24-28`). CSRF applies to all of them; no booking path is exempt (`bootstrap/app.php:52-57`).

| Method and URI | Handler | Middleware |
|---|---|---|
| GET `/book/{slug}` | `BookingPublicController::landing` (`:104`) | `BookingJsonRedirect, web, BookingPublicPage, PrivatePageHeaders, throttle:booking-public` (`routes/booking.php:44`) |
| POST `/book/{slug}/type` | `chooseType` (`:121`) | same |
| GET, POST `/book/{slug}/location` | `location`, `chooseLocation` (`:156`, `:173`) | same |
| GET, POST `/book/{slug}/time` | `time`, `chooseSlot` (`:190`, `:247`) | same |
| GET `/book/{slug}/times` | `times` (JSON slots, `:202`) | same, plus `attemptSlots` in the action |
| GET, POST `/book/{slug}/details` | `details`, `saveDetails` (`:279`, `:297`) | same |
| POST `/book/{slug}/details/new` | `continueAsNew` (`:386`) | same |
| GET, POST `/book/{slug}/code` | `code`, `verifyCode` (`:413`, `:424`) | same |
| GET, POST `/book/{slug}/review` | `review`, `submit` (`:454`, `:465`) | same |
| GET `/book/{slug}/done`, `/screen` | `done`, `screen` (`:609`, `:625`) | same |
| GET `/booking/{token}` | `BookingManageController::show` (`:38`) | same stack, token regex `[A-Za-z0-9_-]{20,128}` (`routes/booking.php:70-72`) |
| GET, POST `/booking/{token}/cancel/{request\|appointment}` | `confirm`, `cancel` (`:56`, `:78`) | same |
| GET `/booking/{token}/calendar/google` | `calendar` (`:120`) | same. No `ics` route |
| GET `/patient/book-appointment` | `SpaController` | `EnsureBookingEnabled` (`routes/panels.php:128-131`) |
| `/api/physio/settings/booking*` (show, update, link reset, blocks, preview, reject-all, delete, qr) | `PhysioBookingSettingsController` | `auth:sanctum, throttle:api, EnsureUserIsPhysioTherapist, EnsureBookingEnabled` (`routes/api.php:324-333`) |
| `/api/physio/booking-requests` (list, reject, accept, reset strikes) | `PhysioCalendarController`, `PhysioBookingStrikesController` | same (`routes/api.php:441-446`) |
| GET `/api/physio/patients/{patient}/booking-strikes` | `PhysioBookingStrikesController::show` | **not** behind `EnsureBookingEnabled` (`routes/api.php:448`), see LG-19 |
| `/api/patient/booking/*` (options, days, slots, mine, store, cancel request, cancel appointment) | `PatientBookingController` | `EnsureUserIsPatient, EnsureBookingEnabled` (`routes/api.php:488-496`) |

With `config('booking.enabled')` false (default, `config/booking.php:21`): `/book/*` and `/booking/*` return 404 from `BookingPublicPage.php:28`, before the throttle counts anything (`bootstrap/app.php:61-66`). The patient page and every physio and patient booking API group return 404 from `EnsureBookingEnabled.php:18`. The one exception is the strikes GET above, which returns `available:false`. `ExpireBookingRequestsJob` and `PurgeBookingRequestDataJob` return early. Booking listeners stay registered.

### 4.2 Entry points

- Public flow: React `resources/js/spa/pages/booking/BookingFlow.tsx` (router `/book/:slug/:step?`, `router.tsx:66`), screens in `pages/booking/screens/*`, shell `shells/BookingLayout.tsx`. Server payloads from `app/Domains/Booking/Presentation/Screens/*`.
- Manage link: `pages/booking/BookingManage.tsx` (`router.tsx:84-85`).
- Physio Settings Booking tab: `pages/physio/settings/BookingTab.tsx` plus `components/common/booking-settings/*`.
- Appointments page pending sheet, accept and reject modals: `pages/physio/AppointmentsPage.tsx:460-544`. Hooks in `lib/api/physio/appointments.ts:218-324`.
- Calendar: `Presentation/AppointmentCalendarFeed.php` adds pending placeholders and the `is_online` flag; the badge is CSS in `components/common/canvas/calendar/fullcalendar.css:451-472`.
- Patient portal "Book appointment": `pages/patient/BookAppointmentPage.tsx` (`router.tsx:180`).
- There is no Livewire, Blade or Filament booking UI on this branch (`resources/views` and `app/Livewire` do not exist; no `livewire` in `composer.json`).

### 4.3 Domain classes and bindings

`app/Domains/Booking/` holds 23 Actions, 47 Services and Support classes, 12 Repositories, 3 Interfaces, 18 DTOs, 6 Enums, 7 Events, 5 Listeners, 5 Jobs, 4 Mail classes, 8 Models, 1 Policy and 19 Presentation classes (14,521 lines).

`BookingServiceProvider` (registered at `bootstrap/providers.php:20`):

| Binding | Line |
|---|---|
| `IAvailabilityService` -> `AvailabilityService` | `:47` |
| `IStrikeRepository` -> `StrikeRepository` | `:50` |
| `IBookingRequestRepository` -> `BookingRequestRepository` | `:53` |
| `Gate::policy(BookingRequest, BookingRequestPolicy)` | `:61` |
| `Event::subscribe(BookingNotificationSubscriber)` (7 events) | `:64` |
| `AppointmentStatusChanged` -> `SyncBookingStrikeListener` | `:67` |
| `AppointmentDeleting` -> `RemoveBookingStrikeOnDeleteListener` | `:70` |
| `AppointmentPatientChanged` -> `SyncBookingHolderListener` | `:73` |
| `WhatsAppMessageFailed` -> `RecordFailedBookingConfirmationListener` | `:76` |
| RateLimiter `booking-public` (hashed IP, 240 per minute) | `:80-81` |
| `BookingConfigGuard::check()` at boot | `:59` |

No interface lacks a binding. No binding lacks an interface. All other services are concrete and resolved by the container.

### 4.4 Cross domain touch points

| Touch point | Where booking uses it | Verdict |
|---|---|---|
| `AppointmentService::create()` and `source` | only `BookingConfirmationService.php:229-242`, `source: OnlineBooking` at `:241`; default `Manual` in `CreateAppointmentData.php:30` | OK |
| `AppointmentRepository::update()` strips `source` | `AppointmentRepository.php:250-258` (unset at `:257`) | OK |
| `PatientService::createForTherapist()` | `BookingPatientResolver.php:247-253`; restore at `:234` | OK |
| Guardian link | `ReturningPatientMatcher.php:45,152,205`, `BookingHolderPhone.php:48-50`, dependent create `BookingPatientResolver.php:216-228` | OK |
| `AppointmentReminderService::sendNowAndMarkSent()` | does not exist in `app/` (rule removed in spec v1.6) | Different from brief, OK vs v1.7 |
| Read only send time method | `AppointmentReminderSendInstantResolver::plannedSendAt` (`:54`), not called by booking | OK |
| `clearJobIdUnlessClaimed()` | via `invalidateKeepingClaim` (`AppointmentReminderService.php:173-176`) from both `cancel()` (`AppointmentService.php:397`) and `cancelByPatient()` (`:417`) | OK |
| `WhatsAppVariableSanitizer` | `BookingContactLinks.php:7`, `BookingRequestSheetService.php:43`; strips CR, LF, TAB (`WhatsAppVariableSanitizer.php:41`) | OK |
| `LogMessageChannel` | does not exist; no `MESSAGE_CHANNEL` switch | Gap vs spec 12.3, see SC-04 |
| `IMessageChannel` binding | `AutomationServiceProvider.php:23` -> `GuardedMessageChannel`; used by `SendBookingConfirmedWhatsAppJob.php:73` and `SendBookingOtpJob.php:64` | OK |
| `NotificationService` | `BookingTherapistNotifier.php:41,72,215` | OK |
| `AuditLogService` with `actorType` | `CreateBookingRequestAction.php:533` (Patient), `BookingConfirmationService.php:142,214`, `BookingRequestExpiry.php:67` (System), `SendBookingConfirmedWhatsAppJob.php:143` | OK |
| `AuditActionCatalog`, `ActivityPresenterRegistry` | `AuditActionCatalog.php:28,36-54`; `ActivityPresenterRegistry.php:29,53-61,141-169,316,660-662` (still lists `intake_enabled` at `:56`) | OK, one leftover (LG-17) |
| `TherapistSubscriptionGuard` | `AvailabilityService.php:239`, `BookingOpenGate.php:38`, `BookingPageStatusService.php:47`, `ExpireBookingRequestsAction.php:65` | OK |
| `VerifyTurnstileTokenAction` | `CreateBookingRequestAction.php:103`, `SubmitBookingDetailsAction.php:59` | OK |
| Category E allowlist | `tests/Unit/Architecture/Support/cross-domain-category-e-allowlist.php:33-57`, enforced by `CrossDomainImportTest.php:48-75`. All 14 tracked imports from Booking are listed 1:1; no stale entries | OK |

### 4.5 Jobs and scheduler

| Job | Schedule | Overlap guard | tries / backoff | Failure path |
|---|---|---|---|---|
| `ExpireBookingRequestsJob` (also runs the nudge action) | every 5 min (`routes/console.php:144-148`) | `withoutOverlapping()->onOneServer()` | 1 / none, timeout 240 | batch 200 per sweep, one transaction per request |
| `PurgeBookingRequestDataJob` | daily 03:15 (`routes/console.php:151-155`) | `withoutOverlapping()->onOneServer()` | 1 / none, timeout 600 | one batch of 500 per run (PF-05) |
| `NotifyTherapistOfBookingRequestJob` | on event | n/a | 1 | catches `Throwable` and `report()`s, never fails |
| `SendBookingConfirmedWhatsAppJob` | after accept commit | n/a | 3 / [10, 30] | `failed()` records audit and in-app notice (`:160-183`) |
| `SendBookingOtpJob` (`ShouldBeEncrypted`) | after OTP issue commit | n/a | 3 / [10, 30], queue `whatsapp-otp` | `$this->fail()` |
| Strike sync | `SyncBookingStrikeListener` on `AppointmentStatusChanged` (after commit) | n/a | sync | n/a |

Failed jobs go to `failed_jobs` (`config/queue.php:140-143`, driver `database-uuids` by default; table in `0001_01_01_000002_create_jobs_table.php`). The worker script `docker/queue-workers.sh` runs workers for `default`, `exports`, `whatsapp-otp` and `whatsapp` (2 processes). Production `QUEUE_FAILED_DRIVER` and crontab: Unverified (needs server access).

### 4.6 Notifications

| Trigger | Dispatch (all `DB::afterCommit`) | Channel |
|---|---|---|
| New pending request | `BookingRequestCreated`, `CreateBookingRequestAction.php:540` -> queued `NotifyTherapistOfBookingRequestJob` | therapist in-app + `BookingRequestMail` |
| Direct confirm | `BookingConfirmedDirectly`, `CreateBookingRequestAction.php:455` | therapist in-app + `BookingConfirmedMail` |
| Link paused at 30 | `BookingLinkPaused`, `:285` | therapist in-app (once per 6 h) |
| Patient cancels appointment | `AppointmentCancelledByPatient`, `CancelAppointmentByPatientAction.php:131` | therapist in-app + `BookingCancelledByPatientMail` |
| Patient cancels request | `BookingRequestCancelledByPatient`, `CancelBookingRequestByPatientAction.php:113` | therapist in-app |
| Request about to expire | `BookingRequestExpiringSoon`, `NudgeExpiringBookingRequestsAction.php:88` | therapist in-app |
| Request expired | `BookingRequestExpired`, `BookingRequestExpiry.php:74` (if `notify_expired`) | therapist in-app |
| Accept of a new patient | `SendBookingConfirmedWhatsAppJob`, `AcceptBookingRequestAction.php:140-141` | patient WhatsApp template `booking_confirmed` (`WhatsAppTemplate.php:35`) |
| OTP (only with `otp_enabled`) | `SendBookingOtpJob`, `BookingOtpService.php:78` | patient WhatsApp template `verification_code` |
| Confirmation WhatsApp failed | `WhatsAppMessageFailed` -> `RecordFailedBookingConfirmationListener` | therapist in-app + audit |

Mail is sent only when `notify_email` is on (`BookingTherapistNotifier.php:178-183`). No booking event dispatches before commit. WhatsApp template names are enum cases, not `config/` keys. Reject, void and accept of a returning patient send nothing, as spec 12.1 says.

### 4.7 Data

All 8 booking tables match spec 16 on columns, types, nullability, foreign keys and ON DELETE, unique keys and the indexes 16.5 to 16.7 list. Check constraints exist for status, source, patient type, capacity 1 to 10, weekday 0 to 6, hours start < end, and block dates and times. Encrypted casts: `phone_e164` and `full_name` (`BookingRequest.php:98-99`). No booking table stores a plain phone. Intake columns were dropped by `2026_10_05_000002` (its `down()` restores empty columns; the data cannot come back).

`appointment_schedules.source` (`2026_10_03_000010`, `varchar(20) NOT NULL DEFAULT 'manual'`) and `audit_logs.actor_type` (`2026_10_03_000011`, nullable) are additive and have working `down()` methods. `2026_09_29_000001` sorts before them and is already on `main`.

Columns present in code but missing from spec 16.5: `locale`, `holder_phone_hash`, `holder_changed_at`, `nudged_at` and the holder index (DM-05). There is no `2026_10_03_000008` file; numbering skips it.

### 4.8 Sequence diagrams

Public new patient (pending):

```mermaid
sequenceDiagram
  participant P as Patient browser
  participant C as BookingPublicController
  participant S as SubmitBookingDetailsAction
  participant A as CreateBookingRequestAction
  participant L as BookingLockService
  participant V as AvailabilityService
  participant N as BookingNotificationSubscriber
  P->>C: POST /details (name, phone, turnstile)
  C->>S: execute: honeypot, Turnstile, phone parse, allowlist
  S-->>C: ACCEPTED (OTP off: no DB lookup)
  P->>C: POST /review (consent, idempotency key, turnstile)
  C->>A: execute: honeypot, Turnstile, validate, IP limits
  A->>L: DB::transaction + pg_advisory_xact_lock(therapist)
  A->>A: replay check, link pause, strikes, phone limits
  A->>V: isSlotAvailable (under lock)
  A->>A: insert booking_requests (pending), audit
  A-->>N: afterCommit BookingRequestCreated
  N->>N: queued job: in-app notice + BookingRequestMail
  C-->>P: done screen with manage link
```

Public returning patient, direct confirm:

```mermaid
sequenceDiagram
  participant P as Patient
  participant S as SubmitBookingDetailsAction
  participant M as ReturningPatientMatcher
  participant A as CreateBookingRequestAction
  participant B as BookingConfirmationService
  participant AS as AppointmentService
  P->>S: POST /details (phone, file number)
  S->>M: matchFile(therapist, phone, file_no) with 5/h phone and IP locks
  M-->>S: patient id (own row or active guardian link)
  S->>S: strike and upcoming checks
  P->>A: POST /review
  A->>A: transaction + advisory lock, re-match file under lock
  A->>B: confirm (asserts lock held)
  B->>B: isSlotAvailable, isCandidate
  B->>AS: create(source=online_booking)
  AS->>AS: insert appointment, arm reminder
  B->>B: request row accepted, confirmed_directly=true, audit
  A-->>P: confirmed screen; afterCommit BookingConfirmedDirectly (in-app + mail)
```

Returning fallback to pending:

```mermaid
sequenceDiagram
  participant P as Patient
  participant S as SubmitBookingDetailsAction
  participant C as BookingPublicController
  participant A as CreateBookingRequestAction
  P->>S: POST /details (phone, wrong or unknown file number)
  S-->>P: NO_MATCH (same answer for every reason), miss counted
  P->>C: POST /details/new (Continue as a new patient)
  C->>C: BookingFlowState::continueAsNew, slot re-validated for new length
  P->>A: POST /review
  A->>A: lock, checks, pending request created (as public new patient)
```

Patient portal booking:

```mermaid
sequenceDiagram
  participant U as Logged in patient
  participant PC as PatientBookingController
  participant A as CreateBookingRequestAction
  participant B as BookingConfirmationService
  U->>PC: POST /api/patient/booking (patient id, location, date, time)
  PC->>A: executeForPortal (phone from the profile)
  A->>A: limits, transaction + lock, isCandidate(patient reachable from phone)
  A->>B: confirm (source PatientPortal, verification 'portal')
  B-->>U: confirmed; afterCommit BookingConfirmedDirectly
```

Therapist accept:

```mermaid
sequenceDiagram
  participant T as Therapist (React sheet)
  participant PC as PhysioCalendarController
  participant AA as AcceptBookingRequestAction
  participant R as BookingPatientResolver
  participant B as BookingConfirmationService
  participant J as SendBookingConfirmedWhatsAppJob
  T->>PC: POST /api/physio/booking-requests/{id}/accept (choice, full_name)
  PC->>AA: execute
  AA->>AA: transaction + lock, findForUpdate, owner check, Gate decide, pending check, expireIfDue
  AA->>AA: isSlotAvailable(recheck, exclude own hold)
  AA->>R: resolve(choice): returning, link existing, dependent, new person, restore
  R->>R: PatientService::createForTherapist (plan limit aborts)
  AA->>B: confirmExisting: AppointmentService::create(online_booking), request accepted, audit
  AA-->>J: afterCommit dispatch (new patients only)
  J->>J: booking_confirmed WhatsApp, audit, failed() on final error
```

Therapist reject:

```mermaid
sequenceDiagram
  participant T as Therapist
  participant PC as PhysioCalendarController
  participant R as RejectBookingRequestAction
  T->>PC: POST /api/physio/booking-requests/reject (ids, reason)
  loop each id
    PC->>R: transaction + lock, findForUpdate, owner check, expireIfDue
    R->>R: canTransitionTo(rejected), save, audit
  end
  Note over R: no patient message, no therapist notice
```

Expiry:

```mermaid
sequenceDiagram
  participant SCH as Scheduler (every 5 min)
  participant J as ExpireBookingRequestsJob
  participant X as ExpireBookingRequestsAction
  participant E as BookingRequestExpiry
  SCH->>J: handle (exit if booking off)
  J->>X: expiredPendingIds (batch 200)
  loop each id
    X->>X: transaction + lock + findForUpdate
    X->>E: expireIfDue: status expired, decided_at = expires_at, audit
    E-->>E: afterCommit BookingRequestExpired (in-app if notify_expired)
  end
  J->>J: NudgeExpiringBookingRequestsAction (nudged_at, BookingRequestExpiringSoon)
```

Void (locked out subscription):

```mermaid
sequenceDiagram
  participant X as ExpireBookingRequestsAction
  participant G as TherapistSubscriptionGuard
  X->>X: therapistIdsWithPending
  X->>G: isLockedOut(therapist)
  G-->>X: true
  loop pending ids of that therapist
    X->>X: transaction + lock, canTransitionTo(void), save, audit voided
  end
  Note over X: no event, no notice, no patient message
```

Patient cancels a request:

```mermaid
sequenceDiagram
  participant P as Patient (manage link)
  participant MC as BookingManageController
  participant CR as CancelBookingRequestByPatientAction
  P->>MC: GET /booking/{token}/cancel/request (confirm step)
  P->>MC: POST /booking/{token}/cancel/request
  MC->>CR: attemptManage limit, execute(token hash lookup)
  CR->>CR: transaction + lock, findForUpdate, already cancelled -> idempotent
  CR->>CR: expireIfDue, canTransitionTo, cancelled_by_patient, audit
  CR-->>CR: afterCommit BookingRequestCancelledByPatient (in-app)
```

Patient cancels an appointment:

```mermaid
sequenceDiagram
  participant P as Patient (manage link)
  participant CA as CancelAppointmentByPatientAction
  participant ML as BookingManageLinkService
  participant AS as AppointmentService
  P->>CA: POST /booking/{token}/cancel/appointment
  CA->>CA: transaction + lock, request and appointment lockForUpdate
  CA->>ML: viewForRequest: now < start - cancel_cutoff_hours
  CA->>AS: cancelByPatient: guardTransition, status cancelled (source Patient)
  AS->>AS: invalidateKeepingClaim -> clearJobIdUnlessClaimed
  CA-->>CA: audit, afterCommit AppointmentCancelledByPatient (in-app + mail)
```

Strike and block:

```mermaid
sequenceDiagram
  participant AR as AppointmentRepository
  participant SL as SyncBookingStrikeListener
  participant SA as SyncStrikeForAppointmentAction
  participant CB as CreateBookingRequestAction
  AR-->>SL: afterCommit AppointmentStatusChanged
  SL->>SA: execute (exit if booking off)
  SA->>SA: online origin only; missed and now <= end + 7 days -> add strike, else remove
  Note over AR,SA: Appointments never imports Booking
  CB->>CB: at submit under lock: strikes(therapist, phone_hash) >= limit -> BLOCKED
```

## 5. Spec conformance

Every rule in spec sections 2, 5 to 16, 18 and 21 has a row. Abbreviations: `B/` = `app/Domains/Booking/`, `S/` = `resources/js/spa/`, `L/` = `lang/en/`. A Gap row whose evidence starts with "Unverified:" means the row was not confirmed, not that the code is missing.

Totals: OK 273, Gap 24, Bug 2, Different 32. Each non OK row is carried into sections 6 to 10 or 11 below.

### 5.1 Numeric check: config/booking.php and repository defaults vs spec

| Key | Code | Spec | Result |
|---|---|---|---|
| enabled (BOOKING_ENABLED) | false (config/booking.php:21) | Off by default (4) | OK |
| otp_enabled | false (config:34) | false (7.4) | OK |
| allowed_country_codes | '*' (config:52-56) | '*' while OTP off (7.2.4.2) | OK |
| default_country | LB (config:58) | +961 default (7.3.6) | OK |
| otp_ttl_minutes | 5 (config:153) | 5 (7.4.2) | OK |
| otp_max_attempts | 5 (config:155) | 5 (7.4.2, 15.2) | OK |
| verified_session_minutes | 30 (config:157) | 30 (7.4.2) | OK |
| otp_resend_cooldown_seconds | 60 (config:159) | 60 (7.4.2, 15.2) | OK |
| otp_per_phone_per_hour | 3 (config:189) | 3 (15.2) | OK |
| otp_per_phone_per_day | 6 (config:191) | 6 (15.2) | OK |
| otp_per_ip_per_hour | 10 (config:193) | 10 (7.4.2, 15.2) | OK |
| submit_per_phone_per_day | 5 (config:185) | 5 (15.2) | OK |
| submit_created_per_ip_per_day | 30 (config:183) | 10 (15.2, 25 v1.6.3) | Different |
| submit_attempts_per_ip_per_hour | 90 (config:187) | 30 (15.2) | Different |
| slots_per_ip_per_minute | 180 (config:195) | 60 (15.2) | Different |
| file_match_fails_per_phone_per_hour | 5 (config:199) | 5 (7.2, 15.2) | OK |
| file_match_fails_per_ip_per_hour | 30 (config:201) | 10 (7.2, 15.2) | Different |
| route_throttle_per_minute | 240 (config:214) | default 120 (15.2) | Different |
| manage_per_ip_per_minute | 30 (config:197) | not in spec | Different |
| link_pause_at | 30 (config:230) | 30 (15.2) | OK |
| link_pause_notice_hours | 6 (config:232) | 6 (25 v1.6.4 #6) | OK |
| taken_alternatives | 3 (config:244) | 3 (7.2) | OK |
| manage_link_days | 7 (config:127) | 7 for final statuses; accepted appointments have no end date (13.3) | Different |
| strike_window_days | 7 (config:139) | 7 (14.2) | OK |
| Purge retention | 30 days (B/Actions/PurgeBookingRequestDataAction.php:25) | 30 (15.4.6, 18) | OK |
| OTP row purge | 24 h (PurgeBookingRequestDataAction.php:27) | 24 h (18) | OK |
| Repo defaults | enabled false, new 60, returning 45, buffer 0, step null, notice 3, horizon 30, daily_cap null, response 24, cutoff 12, strike 2, upcoming 2, notify true (B/Repositories/BookingSettingsRepository.php:22-35) | 5.1 | OK |
| Tab validation ranges | durations 15-180 step 5, buffer 0-60, notice 0-72, horizon 1-90, cutoff 0-72, upcoming 1-10 (B/Actions/UpdateBookingSettingsAction.php:79-85) | 5.1 | OK |
| Daily cap / response window / strike limit ranges | No writer or validation anywhere (defaults only) | 5.1 ranges 1-30, 2-72, 1-5 | Gap |

### 5.2 Conformance table

| Spec ref | Expected | Found in code | Status | Evidence |
|---|---|---|---|---|
| 2.1 | Booking tables separate; appointment only via AppointmentService::create on confirm or accept | Yes | OK | app/Domains/Booking/Services/BookingConfirmationService.php:229-242 |
| 2.2 | No new appointment status | scheduled, completed, cancelled, missed only | OK | app/Domains/Appointments/Enums/AppointmentStatus.php:11-18 |
| 2.3 | Per-therapist advisory lock, first statement, re-check under lock, pending takes no capacity | pg_advisory_xact_lock(hashtext('booking_therapist:'||id)); no-op outside pgsql; decide() locks first | OK | B/Services/BookingLockService.php:32-43; B/Actions/CreateBookingRequestAction.php:226 |
| 2.4 | Practice TZ; requests and appointments not rewritten by zone change | timezone_snapshot stored; no rewrite path | OK | B/Actions/CreateBookingRequestAction.php:478-496 |
| 2.5 | Nothing created before Turnstile, honeypot, libphonenumber, allowlist; OTP gate | Submit: honeypot, Turnstile, validate before lock; details: honeypot, Turnstile, phone parse; OTP gate | OK | B/Actions/CreateBookingRequestAction.php:98-117; B/Actions/SubmitBookingDetailsAction.php:54-82,101-103 |
| 2.6 | Booking may only create new patient, new link row for existing user, or dependent; no edits to existing rows | Also restores a soft-deleted file via restoreForTherapist (edge 35 option), which is not in the (a)(b)(c) list | Different | B/Services/BookingPatientResolver.php:231-242 |
| 2.7 | Every state change audited with actor_type and timestamp | Audit calls in every decision action | OK | B/Services/BookingConfirmationService.php:125-146,198-216; B/Actions/RejectBookingRequestAction.php:77-92 |
| 2.8 | Strict DDD: I* interface only for polymorphic drivers | IAvailabilityService, IStrikeRepository, IBookingRequestRepository are bound, each with one implementation | Bug | B/BookingServiceProvider.php:47-53 |
| 2.9 | One canonical phone form comparable(); libphonenumber only at boundary | BookingPhone built from normalizer->comparable | OK | B/Services/BookingPhoneService.php:126-134 |
| 2.10 | Only a verified returning patient is confirmed without the therapist | Direct path needs file match (or portal candidate) | OK | B/Actions/CreateBookingRequestAction.php:257-267,350-385 |
| 5.1 | Online booking enabled default Off; closed page shows clinic phone | Default false; closed copy | OK | B/Repositories/BookingSettingsRepository.php:23; L/booking.php:164 |
| 5.1 | Link code XXXX-XXXX, no lookalikes, random, unique across live and retired, case-insensitive lookup, not editable | Alphabet ABCDEFGHJKMNPQRSTUVWXYZ23456789; isTakenByAnother check; lower(slug) lookup; no edit route | OK | B/Services/BookingSlugService.php:17-35,45-49; B/Repositories/BookingSlugRepository.php:20 |
| 5.1 | Locations offered: all non-deleted at first access; at least one to enable | bootstrap creates rows; enablingProblems | OK | B/Services/BookingSetupService.php:31-44,74-80 |
| 5.1 | Capacity 1-10 per location | MIN/MAX constants; SaveLocationSettingsAction check; DB CHECK | OK | B/Models/BookingLocationSettings.php:29-31; B/Actions/SaveLocationSettingsAction.php:41-48; M/2026_10_03_000003_create_booking_location_settings_table.php:40-41 |
| 5.1 | Weekly hours per location per weekday, multiple ranges, no overlap | Overlap check in action | OK | B/Actions/SaveWorkingHoursAction.php:124-130 |
| 5.1 | (not in spec) max 6 ranges per day | Cap of 6 | Different | B/Actions/SaveWorkingHoursAction.php:22,116 |
| 5.1 | New patient session 15-180 step 5, default 60 | Validation and default | OK | B/Actions/UpdateBookingSettingsAction.php:79; B/Repositories/BookingSettingsRepository.php:24 |
| 5.1 | Returning session 15-180 step 5, default 45 | Validation and default | OK | UpdateBookingSettingsAction.php:80; BookingSettingsRepository.php:25 |
| 5.1 | Buffer 0-60, default 0 | Validation and default | OK | UpdateBookingSettingsAction.php:81; BookingSettingsRepository.php:26 |
| 5.1 | Slot step not on tab; Automatic = 30, or 15 under 30-min session | effectiveSlotStepMin | OK | B/Models/BookingSettings.php:82-100; BookingSettingsRepository.php:27 |
| 5.1 | Minimum notice 0-72, default 3 | Validation and default | OK | UpdateBookingSettingsAction.php:82; BookingSettingsRepository.php:28 |
| 5.1 | Booking horizon 1-90, default 30, today = day 0 | lastDate = today + horizon | OK | UpdateBookingSettingsAction.php:83; BookingSettingsRepository.php:29; B/Services/AvailabilityService.php:254 |
| 5.1 | Daily online cap none; optional 1-30 | Default null; no writer; no 1-30 rule | Gap | B/Repositories/BookingSettingsRepository.php:30 |
| 5.1 | Response window 24 h, 2-72 | Default 24 used at CreateBookingRequestAction.php:480; no writer or 2-72 rule | Gap | B/Repositories/BookingSettingsRepository.php:31 |
| 5.1 | Patient cancel cutoff 0-72, default 12 | Validation and default | OK | UpdateBookingSettingsAction.php:84; BookingSettingsRepository.php:32 |
| 5.1 | No-show strike limit 1-5, default 2 | Default 2 read at CreateBookingRequestAction.php:292; no writer or 1-5 rule | Gap | B/Repositories/BookingSettingsRepository.php:33 |
| 5.1 | Upcoming bookings 1-10, default 2 | Validation and default | OK | UpdateBookingSettingsAction.php:85; BookingSettingsRepository.php:34 |
| 5.1 | Email toggle default on | Default true | OK | BookingSettingsRepository.php:35; UpdateBookingSettingsAction.php:86 |
| 5.1 | Tab save never writes hidden columns | Tab DTO writes only tab fields | OK | B/DTO/UpdateBookingSettingsData.php:36-46 |
| 5.1 | No approval mode setting; no blocked-number controls | No approval_mode or blocked-number code | OK | grep of app/ (none) |
| 5.2 | Full-day, date-range and partial-day blocks | Kinds in validator | OK | B/Services/BookingBlockValidator.php:32-42,68-73 |
| 5.2 | Partial day is one day's hours (date + time range) | Cross-date timed blocks allowed; DB check relaxed | Different | B/Services/BookingBlockValidator.php:35-42; M/2026_10_31_200001_allow_timed_booking_blocks_across_dates.php:26-27 |
| 5.2 | Optional label shown only to therapist | Label stored (max 100); patient-side hiding not traced | Gap | B/Services/BookingBlockValidator.php:50,80; Unverified: confirm no patient-facing use of label |
| 5.2 | Block applies to one location or all | Nullable location id | OK | BookingBlockValidator.php:114-117; B/Repositories/BookingOccupancyRepository.php:27-35 |
| 5.2 | Past block cannot be created; past blocks kept but ignored | Past checks; from = max(today) | OK | BookingBlockValidator.php:87-111; B/Services/AvailabilityService.php:258 |
| 5.3 | Reset link: old code stops, every redirect dies, confirm copy | Old code marked dead; all history dead | OK | B/Actions/ResetBookingLinkAction.php:48-53; B/Repositories/BookingSlugRepository.php:57-63; B/Actions/ResolveBookingLinkAction.php:46; L/booking.php:556 |
| 5.3 | Name-based link becomes code on next save or via command; 301 keeps path and query | Save migrates; command refuses prod without --force; 301 | OK | app/Http/Controllers/Api/Physio/PhysioBookingSettingsController.php:60; app/Console/Commands/BookingRegenerateCodesCommand.php:26-40; app/Http/Controllers/PublicSite/BookingFlowResolver.php:68-74 |
| 5.3 | Migration audit event booking_link.slug_changed | Written | OK | B/Actions/MigrateBookingSlugToCodeAction.php:51-55 |
| 5.3 | Copy link and WhatsApp share buttons | Copy keys present; button wiring not traced | Gap | L/booking.php:443-446; Unverified: grep SPA booking tab for copy and share handlers |
| 5.3 | Status line reasons with links | Reason copy and presentation service exist; link targets not traced | OK | B/Presentation/BookingPageStatusData.php:25; L/booking.php:578-588 |
| 5.3 | Descriptions in (i) button with aria-label; Quick fill menu | InfoTip component; copy keys present | OK | S/components/common/InfoTip.tsx; L/booking.php:461-463,517 |
| 5.4 | Enable blocked with no hours on offered location | enablingProblems before save | OK | B/Services/BookingSetupService.php:74-87; B/Actions/UpdateBookingSettingsAction.php:38-44 |
| 5.4 | Block over pending: confirm listing, Reject all or Keep them; nothing sent | Reject-all action; copy | OK | B/Actions/CreateBlockAndRejectRequestsAction.php:38-53; L/booking.php:549-550 |
| 5.4 | Block over accepted: warning only, never cancels | Create action never touches appointments | OK | B/Actions/CreateBookingBlockAction.php:16-19,31-51 |
| 5.4 | Changing hours, durations or capacity never moves requests; conflicts flagged | Conflicts computed live | OK | B/Services/BookingRequestSheetService.php:138-161 |
| 5.4 | Soft-deleted or not-offered location: conflict, accept blocked, reject allowed | Conflict location; canAccept false; accept refuses via slot check (message text is the slot message) | OK | B/Services/BookingRequestSheetService.php:141-148,221; B/Actions/AcceptBookingRequestAction.php:89 |
| 5.4 | Every client location id checked through therapistProfile hop | assertOwned and findOwnedLocation | OK | B/Repositories/LocationSettingsRepository.php:40-46; B/Actions/SaveWorkingHoursAction.php:40; B/Services/BookingBlockValidator.php:116 |
| 5.5 | Notifications card, toggle "Email me about online bookings", default on, stored as notify_email | Column default true; copy | OK | B/Repositories/BookingSettingsRepository.php:35; M/2026_10_04_000001_booking_v12_schema_delta.php:30; L/booking.php:508 |
| 5.5 | Email for returning booked, new request, patient cancelled appointment | Mail selection by event | OK | B/Services/BookingTherapistNotifier.php:44-57,187-191 |
| 5.5 | Toggle off: no booking emails; in-app still shown | Email gate; in-app always | OK | B/Services/BookingTherapistNotifier.php:181,213-223 |
| 5.5 | Toggle affects therapist emails only | Only therapist mail sent by booking domain | OK | B/Services/BookingTherapistNotifier.php:210 |
| 5.5 | Emails to users.email; toggle change audited booking_settings.updated | Mail::to(therapist email); audit on change | OK | B/Services/BookingTherapistNotifier.php:210; B/Actions/UpdateBookingSettingsAction.php:62-64 |
| 5.6 | Upload JPEG/PNG/WebP up to 10 MB; refuse under 128 px or over 8000 px; remove | Rules max 10240 KB; processor limits; removal not traced | OK | app/Domains/Therapists/Requests/TherapistPhotoRules.php:18; app/Domains/Therapists/Support/TherapistPhotoProcessor.php:21-23,40-44 |
| 5.6 | EXIF orientation, centre square crop, WebP 512 and 128, original never stored | Orientation and sizes present; crop not traced | OK | TherapistPhotoProcessor.php:18,55,80-88 |
| 5.6 | Stored avatars/{id}/512.webp on avatars_disk; cached route; versioned URL | Path builder; cached route | OK | app/Domains/Therapists/Services/TherapistPhotoService.php:88; app/Http/Controllers/PublicSite/TherapistPhotoController.php:26 |
| 5.6 | Used on booking header (512) and panel avatar (128) | Header URL uses 512; panel use not traced | OK | B/Presentation/BookingHeaderData.php:71 |
| 5.7 | QR code PNG or SVG download | Format switch | OK | app/Http/Controllers/Api/Physio/PhysioBookingSettingsController.php:128-138 |
| 5.7 | Add to calendar: Google and .ics at /booking/{token}/calendar/{google|ics} | Google only at /booking/{token}/calendar/google; no .ics; SPA test asserts no .ics | Different | R/booking.php:78; S/lib/booking/mobile.test.ts:83-87 |
| 5.7 | WhatsApp the clinic button next to Call | Copy present; render not traced | OK | L/booking.php:20 |
| 5.7 | Next available on landing | BookingNextAvailable; copy | OK | B/Support/BookingNextAvailable.php; L/booking.php:41 |
| 5.7 | booking_link_visits per therapist per day; monthly line | Table, unique key, stats service, copy | OK | M/2026_10_05_000003_create_booking_link_visits_table.php:19-22; B/Services/BookingLinkStatsService.php:12-32; L/booking.php:454 |
| 6.1.1 | Booking enabled, therapist enabled, not locked out (3-day grace counts) | Closed states; grace 3 days | OK | B/Services/AvailabilityService.php:218-241; app/Domains/Subscriptions/Support/TherapistSubscriptionGuard.php:16,46-54 |
| 6.1.2 | Location offered and not soft-deleted | Owned lookup excludes trashed; offered check | OK | AvailabilityService.php:244-249; LocationSettingsRepository.php:40-46 |
| 6.1.3 | Within horizon and not in past | from = max(today); lastDate = today + horizon | OK | AvailabilityService.php:252-263 |
| 6.1.4 | Start at least minimum notice after now in practice zone | minStart check | OK | AvailabilityService.php:345,412,526 |
| 6.1.5 | [start, start+duration+buffer] fits one working range | Range check | OK | AvailabilityService.php:413,522 |
| 6.1.6 | No overlap with block for location or all | Block intervals and whole-day blocks | OK | AvailabilityService.php:328-331,530; BookingOccupancyRepository.php:27-35 |
| 6.1.7 | No overlap with scheduled or completed appointment at other location, incl buffers; private counts as other; pending ignored; holds only with OTP | Cross-location check and private handling present; holds counted without checking booking.otp_enabled | Different | AvailabilityService.php:286-300,293-294,535-537,308-326; B/Repositories/BookingOccupancyRepository.php:70-71 |
| 6.1.8 | Capacity counted at every moment, scheduled or completed, manual and online | Peak occupancy sweep | OK | AvailabilityService.php:539,591-614; BookingOccupancyRepository.php:44-53 |
| 6.1.9 | Daily cap counts accepted online appointments; pending not counted; holds only with OTP | Cap check; holds added to daily count without OTP check | Different | AvailabilityService.php:302-305,325,399-401 |
| 6.1 (closing) | Cancelled and missed never occupy; over-capacity means full | Status filter; >= check | OK | BookingOccupancyRepository.php:49; AvailabilityService.php:539 |
| 6.2.1-6.2.2 | New and returning session lengths | Per-type duration | OK | CreateBookingRequestAction.php:327-329 |
| 6.2.3 | Duration snapshotted on request | duration_min written at create | OK | CreateBookingRequestAction.php:495 |
| 6.2.4 | Start grid from range start; Automatic 30 or 15, never session length; whole session must fit | Step loop from range start | OK | AvailabilityService.php:442-446; B/Models/BookingSettings.php:91-100 |
| 6.3.1 | Computation via IAppointmentClock | No IAppointmentClock in app/; concrete AppointmentClock injected | Different | AvailabilityService.php:10,45,251 |
| 6.3.2 | Zone label always shown in page language (booking.zones.* then ICU fallback) | BookingZoneLabel | OK | B/Support/BookingZoneLabel.php:16-28; AvailabilityService.php:483 |
| 6.3.3 | DST via isNonexistentLocal and isAmbiguousLocal; non-existent skipped; repeated offered once | isNonexistentLocal used; isAmbiguousLocal not used; extra rule refuses sessions across a clock change | Different | AvailabilityService.php:507,518-520 |
| 6.3.4 | Practice zone snapshot as display label | timezone_snapshot | OK | CreateBookingRequestAction.php:496 |
| 6.4.1 | Days with zero slots disabled | availableDates | OK | AvailabilityService.php:64-87 |
| 6.4.2 | Morning, Afternoon, Evening grouping | partOfDayFor; copy | OK | AvailabilityService.php:482; L/booking.php:77-79 |
| 6.4.3 | Session duration shown next to times | durationMin in slot data | OK | AvailabilityService.php:481 |
| 7.1 step 1 | Landing: header, location card, Next available, two choices | LandingScreen; BookingPublicController::landing | OK | R/booking.php:49; B/Presentation/Screens/LandingScreen.php; S/pages/booking/screens/LandingScreen.tsx |
| 7.1 step 2 | Location cards; skipped when one | Routes and location screen | OK | R/booking.php:51-52; S/pages/booking/screens (LocationScreen) |
| 7.1 step 3 | Month calendar, times by GET /book/{code}/times, 422 for empty day | Routes and 422 | OK | R/booking.php:53-55; BookingPublicController.php:200-212 |
| 7.1 step 4 | Your details or Find your file; Turnstile, honeypot | Routes and submit path | OK | R/booking.php:56-58; B/Actions/SubmitBookingDetailsAction.php |
| 7.1 step 5 | Review with consent and button | Routes and review screen | OK | R/booking.php:61-62; B/Presentation/Screens/ReviewScreen.php |
| 7.1 step 6 | Done screen; nothing sent on WhatsApp | Done route; no patient message class | OK | R/booking.php:63; B/Actions/CreateBookingRequestAction.php:539-543 |
| 7.1 | Step N of M counts (3-5) | Not traced | Gap | Unverified: grep BookingFlowSteps for step count |
| 7.2 step 2.1 | Location card: name, address, Get directions, next available per location | Copy present; render not traced | OK | L/booking.php:21-22,38 |
| 7.2 step 2.2 | No slots: disabled with "No online times available" | Copy; availableDates | OK | L/booking.php:54; AvailabilityService.php:64 |
| 7.2 step 2.3 | Location selection required before calendar loads | Not traced | Gap | Unverified: BookingFlowSteps / LocationScreen guard |
| 7.2 step 2.4 | Changing location clears date and time | Not traced | Gap | Unverified: BookingFlowState::resetBooking usage on location change |
| 7.2 step 2.5 | Location validated server side each step | Ownership and offered check at submit | OK | B/Actions/CreateBookingRequestAction.php:235-241 |
| 7.2 step 2.6 | Location name and address on review, done, manage, prefill | Prefill builder present; location key in prefill not traced | Gap | Unverified: BookingRequestSheetService.php:315-328 location key; ReviewScreen location |
| 7.2 step 3.1 | Taken slot: "This time was just taken" plus next 3 | Result and nearestSlots | OK | CreateBookingRequestAction.php:334-336,549-557; L/booking.php:157 |
| 7.2 step 3.2 | Back navigation keeps entered data in session | Flow state in session | OK | B/Support/BookingFlowState.php:27 |
| 7.2 step 3.3 | UTM captured on first visit, stored on request | utm stored; capture point not traced | OK | app/Http/Controllers/PublicSite/BookingPublicController.php:491 |
| 7.2 step 4.1 | libphonenumber validation; invalid rejected | parse with libphonenumber | OK | B/Services/BookingPhoneService.php:44-98 |
| 7.2 step 4.1 (extra) | Not mentioned in spec: mobile numbers only | NOT_MOBILE rule | Different | B/Services/BookingPhoneService.php:93-94 |
| 7.2 step 4.2 | Allowed countries from config, default '*' | Allowlist | OK | config/booking.php:52-56; B/Services/BookingPhoneService.php:148-157 |
| 7.2 step 4.3 | E.164 for WhatsApp/Call, comparable for lookups, hash for keys | Built once | OK | B/Services/BookingPhoneService.php:126-134,163-172 |
| 7.2 step 4.4 | Turnstile and honeypot before details checked or stored | Order in submit actions | OK | B/Actions/SubmitBookingDetailsAction.php:54-62; CreateBookingRequestAction.php:98-106 |
| 7.2 step 4.5 | Strike-limit generic message; returning shows it only after file match | Yes | OK | CreateBookingRequestAction.php:289-294; SubmitBookingDetailsAction.php:142-143; L/booking.php:177 |
| 7.2 returning 4.1 | File number trimmed, case-insensitive, P- optional (42, 0042, p-0042 = P-0042) | forms() | OK | B/Support/BookingFileNumber.php:24-39 |
| 7.2 returning 4.2 | ReturningPatientMatcher: one row, this therapist, not deleted, reachable from phone | Query and reachability | OK | B/Services/ReturningPatientMatcher.php:31-56,199-208 |
| 7.2 returning 4.3 | Match goes on; name masked on review; re-check at submit | Mask helper; submit re-match | OK | ReturningPatientMatcher.php:165-170; CreateBookingRequestAction.php:257-262 |
| 7.2 returning 4.4 | One neutral message for every miss reason | Same query set; neutral copy | OK | L/booking.php:98; ReturningPatientMatcher.php:31-56; CreateBookingRequestAction.php:439-450 |
| 7.2 returning 4.5 | Lock: 5 per phone per therapist per hour; 10 per IP per hour; lock copy | Phone 5 OK; IP limit is 30 | Different | config/booking.php:199,201; B/Support/BookingRateLimits.php:117-127; L/booking.php:100 |
| 7.2 returning 4.6 | Continue as new keeps phone, asks name, re-validates slot | continueAsNew | OK | app/Http/Controllers/PublicSite/BookingPublicController.php:386-409 |
| 7.2 returning 4.7 | Other therapists' patients never matched | therapist_id filter | OK | ReturningPatientMatcher.php:38-41 |
| 7.2 new 1 | Name and phone only; pending; no account, DOB, gender, email | Create path | OK | CreateBookingRequestAction.php:579-622,465-543 |
| 7.2 new 2 | Phone with file here: same answer; audit phone_has_file; sheet shows file | Flag and sheet field | OK | CreateBookingRequestAction.php:511-530; B/Services/BookingRequestSheetService.php:186-188 |
| 7.2 new 3 | Account without file here: pending with owner hint; resolved at accept | phone_owner_user_id; options | OK | CreateBookingRequestAction.php:330,489; B/Services/BookingPatientResolver.php:111-145 |
| 7.2 new 4 | Name 2-100 letters incl. Arabic; child note | Name rule; note copy | OK | B/Support/BookingPatientName.php:20-30; L/booking.php:95 |
| 7.2 new 5 | Trim, sanitize newlines, length cap | Clean and sanitizer | OK | BookingPatientName.php:22; B/Support/BookingContactLinks.php:27 |
| 7.2 step 5.1 | Consent checkbox required | Validation | OK | CreateBookingRequestAction.php:583-585 |
| 7.2 step 5.2 | Idempotency key: replay returns same answer | storedKey lookup | OK | CreateBookingRequestAction.php:273-278 |
| 7.2 step 5.3 | Turnstile again; limits inside lock | Turnstile and lock order | OK | CreateBookingRequestAction.php:103,226,338-350 |
| 7.2 step 5.4 | Returning direct confirm in same transaction; new pending with no capacity | Yes | OK | CreateBookingRequestAction.php:356-387,465-543 |
| 7.3.1 | Arabic and English, RTL, tl_locale cookie, outside locale prefix | tl_locale and PublicLocale used by controller | OK | app/Http/Controllers/PublicSite/BookingPublicController.php (tl_locale refs); RTL not traced |
| 7.3.1 (framework) | Plain Blade + Tailwind pages, outside locale prefix | React SPA (SpaHost::Booking) | Different | app/Core/Spa/SpaHost.php:16; R/booking.php:44; router.tsx:66 |
| 7.3.2 | Mobile first, checked at 360 px | Not traced | Gap | Unverified: visual check at 360 px |
| 7.3.3 | noindex on every booking page | SpaHost noindex; PrivatePageHeaders | OK | app/Core/Spa/SpaHost.php:25-29; R/booking.php:44,70 |
| 7.3.4 | Layout: top bar, therapist card, content card, footer with Terms and Privacy; Step N of M; progress | Footer copy present; layout not traced | Gap | L/booking.php:9-12; Unverified: layout and progress bar components |
| 7.3.5 | Empty day copy; session length and zone shown once | Copy present | OK | L/booking.php:81 |
| 7.3.6 | Country select default +961; file hint text | default_country LB; hint copy not traced | Gap | config/booking.php:58; Unverified: file hint copy and country select default |
| 7.3.7 | Closed, error, manage pages share header and footer; clinic phone in INTERNATIONAL tel link | BookingPhoneFormatter exists; header sharing not traced | Gap | B/Support/BookingPhoneFormatter.php; Unverified: shared header component |
| 7.3.8 | Footer item (Terms, Privacy, logo) | Copy present | OK | L/booking.php:9-12 |
| 7.3.9 | Therapist name via TherapistProfilePresenter::reminderDisplayName | BookingTherapistName delegates | OK | B/Support/BookingTherapistName.php:17-20; app/Domains/Therapists/Presenters/TherapistProfilePresenter.php:22 |
| 7.4.1 | OTP off: no OTP step, send, template or candidate list | Gate in submit; no candidate list | OK | B/Actions/SubmitBookingDetailsAction.php:101-103; CreateBookingRequestAction.php:251 |
| 7.4.2 | 6 digits, 5 min, hashed, 5 attempts, 60 s cooldown, 3/h and 10/IP per hour, 30-min verified session, Turnstile before send | All present | OK | B/Services/BookingOtpService.php:65-73,99-115,164,175-180; B/Support/BookingRateLimits.php:147-176; SubmitBookingDetailsAction.php:59,105 |
| 7.4.3 | OTP-verified pending holds capacity when OTP on | phone_verified gate | OK | B/Repositories/BookingOccupancyRepository.php:70-71 |
| 7.4.4 | Returning "Verify by code instead" and masked candidate list (OTP on only) | No code found ("Someone new", candidate list absent) | Gap | grep of app/, S/ and L/ (none) |
| 7.4.5 | booking_otps, BookingOtpService, SendBookingOtpAction, VerifyBookingOtpAction stay | SendBookingOtpAction absent; send done by BookingOtpService via SubmitBookingDetailsAction | Different | B/Actions/SubmitBookingDetailsAction.php:105; B/Actions/VerifyBookingOtpAction.php |
| 7.5.1 | Physio patient profile shows file number with copy button | Shown; no copy control in file | Gap | S/pages/physio/patients/PatientProfilePage.tsx:426 (no copy handler in file) |
| 7.5.2 | Portal shows file number of each visible patient | fileNo in API type and booking picker; profile list not traced | OK | S/lib/api/patient/home.ts:55; S/pages/patient/BookAppointmentPage.tsx:203-205 |
| 7.5.3 | No change to file number generation; no new column | No migration on patients.file_no | OK | M/ (no file_no change) |
| 8.1 | Book appointment page in patient panel | Route | OK | S/router.tsx:180; S/pages/patient/BookAppointmentPage.tsx |
| 8.2 | Bookable patients from visible patients; therapists with booking enabled; pick therapist first | bookableTherapists; picker not traced | OK | B/Services/BookingPortalService.php:39-71 |
| 8.3 | Skips details step; uses selected patient and viewer phone | executeForPortal | OK | B/Actions/CreateBookingRequestAction.php:129-169 |
| 8.4 | Portal patients treated as verified returning; confirmed directly | Candidate check; direct path | OK | CreateBookingRequestAction.php:260-261,356-377 |
| 8.5 | Same engine, limits, strikes, capacity as public | Shared decide() | OK | CreateBookingRequestAction.php:220-297 |
| 8.6 | Patient sees pending, accepted, rejected, expired with cancel where allowed | mine endpoint and cancel endpoints | OK | app/Http/Controllers/Api/Patient/PatientBookingController.php:107-127; R/api.php:492-495 |
| 8.7 | Portal shows file number of every visible patient | See 7.5.2 | OK | S/lib/api/patient/home.ts:55 |
| 9.1 | Statuses and holds column | Enum and hold rule | OK | B/Enums/BookingRequestStatus.php:15-22; B/Repositories/BookingOccupancyRepository.php:70-71 |
| 9.2 | Transitions table | canTransitionTo | OK | B/Enums/BookingRequestStatus.php:48-72 |
| 9.2 | Final statuses never change | Empty transitions for finals | OK | BookingRequestStatus.php:66-71 |
| 9.2 | Cancelling accepted is an appointment action | CancelAppointmentByPatientAction | OK | B/Actions/CancelAppointmentByPatientAction.php:74-135 |
| 9.3 | Expiry at earliest of response window and slot start | min of both | OK | CreateBookingRequestAction.php:478-482; B/Actions/ExpireBookingRequestsAction.php:53-57 |
| 10.1 | Booking requests button with badge; own side sheet | Copy present; React not Livewire | Different | L/booking.php:351-353; R/api.php:442 |
| 10.2 | Sheet shows pending only; direct confirms excluded | pendingRequests | OK | B/Services/BookingRequestSheetService.php:53-64 |
| 10.3 | Sorted soonest first; time left before expiry | orderBy and timeLeft | OK | BookingRequestSheetService.php:55-63,211-213 |
| 10.4 | Row content: name, new or returning, date, time, duration, location, phone, strikes, owner hint, file note, same-time note | row() | OK | BookingRequestSheetService.php:166-230 |
| 10.4 | Same-time note | sameTimeCount | OK | BookingRequestSheetService.php:104-119,207-208 |
| 10.5 | Conflict flag; accept disabled on conflict | conflictFor and canAccept | OK | BookingRequestSheetService.php:138-161,216-221 |
| 10.6 | Actions WhatsApp, Call, Accept, Reject | URLs and routes | OK | BookingRequestSheetService.php:205-206; R/api.php:443-445 |
| 10.7 | WhatsApp prefill: first name, therapist display name, day, time, location; locale; encoded | prefill and encoding | OK | BookingRequestSheetService.php:315-328; L/booking.php:255; B/Support/BookingContactLinks.php:18-30 |
| 10.7 | Call is tel: link | tel() | OK | BookingContactLinks.php:32-37 |
| 10.8 | Reject reasons; Other max 200; reason not sent to patient | Enum and sanitizer | OK | B/Enums/BookingRejectReason.php:10-27; B/Actions/RejectBookingRequestAction.php:112-134 |
| 10.9 | Bulk reject with one reason | Endpoint | OK | R/api.php:443; app/Http/Controllers/Api/Physio/PhysioCalendarController.php:246 |
| 10.10 | Pending placeholders faded, not draggable, hidden under filters; click opens sheet | Placeholder payload editable false; filters hide | OK | B/Presentation/AppointmentCalendarFeed.php:88-117; click behaviour unverified |
| 10.11 | Online booked badge from source; stays after reschedule | source in event; repository strips source on update | OK | B/Presentation/AppointmentCalendarFeed.php:165; app/Domains/Appointments/Repositories/AppointmentRepository.php:244-257; S/pages/physio/AppointmentsPage.tsx:369-388 |
| 10.12 | In-app notice for each pending request and direct confirm | Subscriber | OK | B/Listeners/BookingNotificationSubscriber.php:32-33; B/Services/BookingTherapistNotifier.php:44-51 |
| 10.13 | Manual booking capacity warning with Save anyway; never a hard block | confirm_capacity 422 | OK | app/Http/Controllers/Api/Physio/PhysioCalendarController.php:133-137,170-176,273-275 |
| 11.1 step 1 | Advisory lock first in accept | lock before findForUpdate | OK | B/Actions/AcceptBookingRequestAction.php:55 |
| 11.1 step 2 | Reload with lockForUpdate; already handled message | findForUpdate | OK | AcceptBookingRequestAction.php:57-68; B/Repositories/BookingRequestRepository.php:37-40 |
| 11.1 step 3 | Re-check slot with engine; "This time is now full" | isRecheck slot check | OK | AcceptBookingRequestAction.php:79-91; B/Services/BookingConfirmationService.php:177-178 |
| 11.1 step 4.1 | Returning matched id: verify belongs, not deleted, still has entered file number, reachable | Reachability only; file number not compared | Gap | B/Services/BookingPatientResolver.php:94-96 |
| 11.1 step 4.2 | Owner choice: Link to existing or Create as dependent; removed file offers Restore or Create new | Options and choices | OK | BookingPatientResolver.php:71-84,111-145; L/booking.php:295-302 |
| 11.1 step 4.3 | No owner: create from name and phone; DOB, gender, email empty | createPerson; '' becomes null | OK | BookingPatientResolver.php:174-191; app/Domains/Patients/Services/PatientService.php:122-123 |
| 11.1 step 4.4 | is_clinic_patient = true | DTO default true | OK | app/Domains/Patients/DTO/Patient/CreatePatientData.php:22 |
| 11.1 step 4.5 | Plan limit aborts with message | PatientLimitExceededException | OK | BookingPatientResolver.php:236,254-256 |
| 11.1 step 5 | AppointmentService::create with clinic, online source | createAppointment | OK | B/Services/BookingConfirmationService.php:226-246 |
| 11.1 step 6 | Accepted; appointment id, patient id, decided_by, decided_at | forceFill | OK | BookingConfirmationService.php:187-194 |
| 11.1 step 7 | Audit event | booking_request.accepted | OK | BookingConfirmationService.php:198-216 |
| 11.1 after commit | Only new-patient WhatsApp after commit; no other patient message | Dispatch after commit | OK | B/Actions/AcceptBookingRequestAction.php:140-142 |
| 11.2 | Direct confirm uses steps 1, 3, 4.1, 5, 7, 8 | confirm() | OK | CreateBookingRequestAction.php:356-377; BookingConfirmationService.php:73-146 |
| 11.2.2.1 | Public: file match, or OTP candidate when OTP on | File match only; candidate-after-OTP path absent | Gap | CreateBookingRequestAction.php:257-267; see 7.4.4 |
| 11.2.2.2 | Portal: always for selected patient | isCandidate | OK | CreateBookingRequestAction.php:260-261 |
| 11.2.2.3 | Submit limits incl strike | Order of checks | OK | CreateBookingRequestAction.php:289-294,350 |
| 11.2.3 | Capacity fails under lock: nothing created, taken message | SLOT_FULL mapping | OK | CreateBookingRequestAction.php:381; BookingConfirmationService.php:75-77 |
| 11.2.4 | File no longer matches: neutral message, counts as failed match | fileNotFound | OK | CreateBookingRequestAction.php:383,439-450 |
| 11.2.5 | New patients, continue-as-new, no-match never confirmed directly | direct = patientId !== null | OK | CreateBookingRequestAction.php:321 |
| 11.2.6 | Therapist booked email if on, in-app; no patient message | Notifier | OK | B/Listeners/BookingNotificationSubscriber.php:33; B/Services/BookingTherapistNotifier.php:49-51 |
| 11.3 | Reject: lock, verify pending, rejected, reason, audit, nothing to patient | Action | OK | B/Actions/RejectBookingRequestAction.php:41-103 |
| 12.1 row 1 | Returning confirmed: therapist email and in-app, copy "booked ... It's in your calendar" | bookedDirectly | OK | B/Services/BookingTherapistNotifier.php:49-51; L/booking_mail.php:13-14 |
| 12.1 row 2 | New request: therapist email and in-app, copy | requestReceived | OK | BookingTherapistNotifier.php:44-47; L/booking_mail.php:18-19 |
| 12.1 row 3 | Patient cancelled request: in-app only | email false | OK | BookingTherapistNotifier.php:85-88 |
| 12.1 row 4 | Patient cancelled appointment: email and in-app | cancelled mail | OK | BookingTherapistNotifier.php:54-57 |
| 12.1 row 5 | Accepted new patient: booking_confirmed WhatsApp, Meta only; skipped with twilio, skipped if admin off | Admin switch present; no provider switch; Meta only by design | Different | B/Jobs/SendBookingConfirmedWhatsAppJob.php:91-95; app/Domains/Automation/Channels/MetaWhatsAppChannel.php:30 |
| 12.1 row 6 | Confirmed directly: patient gets nothing | No patient send | OK | CreateBookingRequestAction.php:539-543 |
| 12.1 row 7 | Pending, rejected, expired, voided: patient gets nothing | No send in those paths | OK | RejectBookingRequestAction.php:41-103; B/Actions/ExpireBookingRequestsAction.php:79-122 |
| 12.1 row 8 | OTP via verification_code, English only, Authentication category | Template and language | OK | app/Domains/Automation/DTO/WhatsAppTemplateMessage.php:33; app/Domains/Automation/Enums/WhatsAppTemplate.php:32,61,75 |
| 12.1 row 9 | Audit booking_request.confirmation_whatsapp_sent | Written after send | OK | B/Jobs/SendBookingConfirmedWhatsAppJob.php:135-148 |
| 12.1.1.1 | Therapist mail queued after commit | Mail::queue; events afterCommit | OK | BookingTherapistNotifier.php:210; CreateBookingRequestAction.php:455 |
| 12.1.1.2 | Mail only when notify_email on | Gate | OK | BookingTherapistNotifier.php:181 |
| 12.1.1.3 | Content: name, date, time, duration, location, new or returning, button; no phone | Facts passed; no phone | OK | BookingTherapistNotifier.php:194-208 |
| 12.1.1.4 | Language per decision 17 | app locale | OK | BookingTherapistNotifier.php:160 |
| 12.1.1.5 | Retries, then failed_jobs; never swallowed | Queue retries on mailable not set; subscriber reports errors | Gap | B/Listeners/BookingNotificationSubscriber.php:45-52; Unverified: Mailable tries and failed_jobs behaviour |
| 12.1.2 | In-app via NotificationService; system notices from and to therapist id | Create with same ids | OK | BookingTherapistNotifier.php:213-223 |
| 12.1.2 (extra) | In-app notices not in spec: expiring soon, expired, confirmation failed | Extra notifier methods | Different | BookingTherapistNotifier.php:95-146 |
| 12.1.3 | No therapist WhatsApp; therapist templates dropped | No therapist booking templates | OK | grep of app/ (none) |
| 12.1.4 | Patient templates removed (booking_request_received, booking_accepted, booking_rejected, reminder window, sendNowAndMarkSent) | None found | OK | grep of app/ (none) |
| 12.1.5 | WhatsAppVariableSanitizer used | Used for prefill | OK | B/Support/BookingContactLinks.php:27 |
| 12.2.1 | Confirmed or accepted appointment arms normal reminder via AppointmentService::create | create path | OK | B/Services/BookingConfirmationService.php:229-242 |
| 12.2.2 | No booking special case in reminder logic | No booking reminder code | OK | grep of app/Domains/Booking (none) |
| 12.2.3 | Reschedule and restore rules unchanged | Not traced | Gap | Unverified: AppointmentService reschedule tests |
| 12.3.1 | BOOKING_ENABLED default false | Default | OK | config/booking.php:21 |
| 12.3.2 | MESSAGE_CHANNEL=log binds LogMessageChannel | No class or config found (docs only) | Gap | grep of app/ and config/ (none); docs mention only |
| 12.3.3 | Staging uses log mail | Environment setting | Gap | Unverified: staging .env and mail config |
| 12.3.4 | Patient WhatsApp only with WHATSAPP_PROVIDER=meta; log mode writes to log | No provider switch in config | Different | config/ (no WHATSAPP_PROVIDER); B/Jobs/SendBookingConfirmedWhatsAppJob.php |
| 12.3.5 | Map and contact buttons at /map/{code} and /contact/{code} | Routes | OK | R/booking.php:29-37 |
| 13.1 | Manage link on done screen only; copy button; line; format | Copy line; route | OK | L/booking.php:141; R/booking.php:70-71 |
| 13.2 | Token 40+ chars, stored hashed, scoped to one request, no login | HMAC 48 chars; hash lookup | OK | B/Services/BookingTokenService.php:24-36; B/Services/BookingManageLinkService.php:46-52 |
| 13.3 | Accepted appointment: no end date; stays reachable with "This appointment has passed" | Reachable for 7 days after end, then GONE | Different | B/Services/BookingManageLinkService.php:138-144,169-171,271-274; C/booking.php:127 |
| 13.3 | Final non-accepted: valid 7 days from decision | Counted from decided_at | OK | BookingManageLinkService.php:102-105,271-274 |
| 13.4.1 | Pending text | Copy | OK | L/booking.php:212 |
| 13.4.2 | Accepted text | Copy | OK | L/booking.php:137 |
| 13.4.3 | Rejected or expired: copy, Call and WhatsApp, Book another time; reason hidden | Copy and bookUrlFor | OK | L/booking.php:220-222,237; BookingManageLinkService.php:111-112,188-193 |
| 13.4.4 | Voided text | Copy and state | OK | L/booking.php:224; BookingManageLinkService.php:114 |
| 13.4.5 | Cancelled by patient text | Copy and state | OK | L/booking.php:225; BookingManageLinkService.php:113 |
| 13.5.1 | Pending cancel to cancelled_by_patient, hold released | Action | OK | B/Actions/CancelBookingRequestByPatientAction.php:67-117 |
| 13.5.2 | Accepted before cutoff: cancel appointment via patient variant, audit, notify therapist | Cutoff logic; patient variant; audit; event | OK | BookingManageLinkService.php:173-180; B/Actions/CancelAppointmentByPatientAction.php:98-131; app/Domains/Appointments/Services/AppointmentService.php:405-418 |
| 13.5.3 | Inside cutoff: no button, contact text | canCancelAppointment false | OK | BookingManageLinkService.php:175,180; L/booking.php:230 |
| 13.6 | Cancel needs confirm step; idempotent | Idempotent branch; confirm UI not traced | OK | CancelBookingRequestByPatientAction.php:79-81; Unverified: confirm modal in BookingManage.tsx |
| 13.7 | Never shows other patients; no tracking; Referrer-Policy no-referrer | PrivatePageHeaders | OK | app/Http/Middleware/PrivatePageHeaders.php:24-26; Unverified: no tracking scripts in BookingManage.tsx |
| 13.8 | clearJobIdUnlessClaimed on patient cancel and therapist cancel | Used | OK | app/Domains/Appointments/Services/AppointmentReminderService.php:175; app/Domains/Appointments/Actions/CancelTherapistUpcomingRemindersAction.php:56; AppointmentService.php:417 |
| 14.1 | No-show uses Missed and markNoShow unchanged | Status and method | OK | app/Domains/Appointments/Services/AppointmentService.php:420-428 |
| 14.2 | Strike within 7 days after end; removed when leaving missed; keyed by current holder phone | Sync action | OK | B/Actions/SyncStrikeForAppointmentAction.php:57-105; config/booking.php:139 |
| 14.2 | Strike sync on AppointmentStatusChanged | Listener | OK | B/BookingServiceProvider.php:67 |
| 14.3 | At strike limit phone blocked for this therapist, incl direct confirm | Check before create | OK | CreateBookingRequestAction.php:292-294; SubmitBookingDetailsAction.php:142-143 |
| 14.4 | Therapist views and resets strikes | Routes and reset action | OK | R/api.php:445-449; B/Actions/ResetStrikesAction.php:64; S/pages/physio/patients/BookingStrikesCard.tsx |
| 14.5 | Strikes never affect manual booking | No strike reads in Appointments domain | OK | grep of app/Domains/Appointments (none) |
| 15.1.1 | Turnstile before details, submit and OTP send | Calls | OK | SubmitBookingDetailsAction.php:59,105; CreateBookingRequestAction.php:103 |
| 15.1.2 | Honeypot on forms | Checks | OK | SubmitBookingDetailsAction.php:54-56; CreateBookingRequestAction.php:98-100 |
| 15.1.3 | Rate limiters keyed by hashed IP, phone hash, therapist | Keys | OK | B/Support/BookingRateLimits.php:37-45,99-127 |
| 15.2 | File match failed: 5 per phone per therapist per hour | Limit 5 | OK | config/booking.php:199; BookingRateLimits.php:117-127 |
| 15.2 | File match failed: 10 per IP per hour | Limit 30 | Different | config/booking.php:201 |
| 15.2 | Submit created: 10 per IP per day | Limit 30 | Different | config/booking.php:183 |
| 15.2 | Submit created: 5 per phone per day across therapists | Limit 5 | OK | config/booking.php:185; BookingRateLimits.php:221-224 |
| 15.2 | Submit attempts: 30 per IP per hour | Limit 90 | Different | config/booking.php:187 |
| 15.2 | Pending per phone: 1 | Limit check | OK | B/Services/BookingPhoneLimits.php:30-34 |
| 15.2 | Slot listing: 60 per IP per minute | Limit 180 | Different | config/booking.php:195 |
| 15.2 | Global per link: 30 pending pauses new submissions | Pause | OK | B/Services/BookingLinkPause.php:22-30; config/booking.php:230 |
| 15.2 | OTP send: 3 per phone per hour, 6 per day, 10 per IP per hour, 60 s cooldown | Limits | OK | config/booking.php:189-193; BookingRateLimits.php:147-176 |
| 15.2 | OTP verify: 5 attempts per code | Max attempts | OK | config/booking.php:155; B/Services/BookingOtpService.php:175-180 |
| 15.2 (para) | Route throttle default 120 per IP per minute | 240 | Different | config/booking.php:214 |
| 15.2 (para) | Stale text: "3 submits per IP per day" in code comment | Comment still says 3 | Bug | B/Actions/CreateBookingRequestAction.php:55 |
| 15.3.1 | One pending per phone hash per therapist at submit | Limit | OK | B/Services/BookingPhoneLimits.php:32 |
| 15.3.2 | Upcoming online bookings per phone; direct confirms count; setting used by portal too | Counting query | OK | B/Services/BookingPhoneLimits.php:36; B/Repositories/BookingRequestRepository.php:59-75 |
| 15.3.3 | Phone not at strike limit | Check | OK | CreateBookingRequestAction.php:292 |
| 15.3.4 | Booking enabled and subscription not locked out | Open gate | OK | CreateBookingRequestAction.php:228-232 |
| 15.4.1 | No phone enumeration: identical answers; duplicate pending looks like Request sent; upcoming looks like blocked | disguised answers | OK | CreateBookingRequestAction.php:336-353,415-421; BookingPublicController.php:505-509 |
| 15.4.1 (checks at submit) | Both checks run at submit | Yes | OK | CreateBookingRequestAction.php:334-353 |
| 15.4.1 (disclosure while OTP off) | Accepted disclosure documented | Documented in code | OK | CreateBookingRequestAction.php:65-67 |
| 15.4.2 | Masked names only | Masker | OK | B/Services/ReturningPatientMatcher.php:165-170 |
| 15.4.3 | Use users.phone_normalized; no new index | Join on comparable; no migration | OK | B/Services/BookingPhoneService.php:197-200; ReturningPatientMatcher.php:189-191 |
| 15.4.4 | Booking tables store phone_hash; phone_e164 and full_name encrypted; ip_hash | Casts and columns | OK | B/Models/BookingRequest.php:98-99 |
| 15.4.5 | No intake or medical answers | Intake removed | OK | M/2026_10_05_000002_drop_intake_from_booking_tables.php |
| 15.4.6 | Name and phone purged 30 days after final (rejected, expired, cancelled, void); status and hash stay; accepted never purged | Purge action and candidate query | OK | B/Actions/PurgeBookingRequestDataAction.php:25,45-68; B/Repositories/BookingRequestSweepRepository.php:97-116 |
| 15.4.7 | Manage tokens and OTPs hashed; file numbers never stored on request | Token hash; Hash::make; no file column | OK | CreateBookingRequestAction.php:504; B/Services/BookingOtpService.php:73 |
| 15.4.8 | noindex, no referrer, no tracking on manage page | Headers present; tracking not traced | OK | app/Core/Spa/SpaHost.php:25-29; PrivatePageHeaders.php:24-26 |
| 15.4.9 | Therapist emails carry no phone or identity data beyond patient name | Mailable inputs | OK | B/Services/BookingTherapistNotifier.php:194-208 |
| 15.4.10 | No other user's name in booking surfaces | Names only from this therapist's files or request | OK | B/Services/BookingRequestSheetService.php:179-183,222-226; ReturningPatientMatcher.php:93-115 |
| 15.4.11 | New patient with file here gets same answer | Pending path | OK | CreateBookingRequestAction.php:250-253,511-530 |
| 15.5.1 | Writes through Actions and Eloquent (casts respected) | Purge uses save; no query-builder update on encrypted columns | OK | B/Actions/PurgeBookingRequestDataAction.php:53-55 |
| 15.5.2 | Therapists act only on own requests (policies); patients only own | Policy and gate | OK | B/BookingServiceProvider.php:61; B/Actions/AcceptBookingRequestAction.php:64 |
| 15.5.3 | Public endpoints validate slug, location and patient belong to same therapist | Checks | OK | CreateBookingRequestAction.php:235-241; ReturningPatientMatcher.php:38-41 |
| 15.5.4 | Update strips source | Repository strips source | OK | app/Domains/Appointments/Repositories/AppointmentRepository.php:244-257 |
| 16 (precondition) | Migration 2026_09_29_000001 first | Present | OK | M/2026_09_29_000001_drop_appointment_confirmation_columns.php |
| 16.1-16.8 | Tables present (settings, slug history, location settings, working hours, blocks, requests, strikes, otps, link visits, therapist photos) | Migrations present | OK | M/2026_10_03_000001..000009; M/2026_10_05_000003; M/2026_10_05_000004 |
| 16.5 | booking_requests column list | Extra columns not in spec: nudged_at, holder_changed_at, holder_phone_hash, locale | Different | M/2026_10_31_500001_add_nudged_at_to_booking_requests_table.php; M/2026_10_31_300001_add_holder_to_booking_requests_table.php; M/2026_10_04_000002_add_locale_to_booking_requests_table.php |
| 16.4 | booking_blocks: start_time < end_time CHECK | Relaxed to start_date < end_date OR start_time < end_time | Different | M/2026_10_31_200001_allow_timed_booking_blocks_across_dates.php:26-27 |
| 16.8.1-16.8.5 | source, actor_type, title, phone_verified, intake dropped, link visits, photos | All present | OK | M/2026_10_03_000010; M/2026_10_03_000011; M/2026_10_04_000004; M/2026_10_05_000001-000004 |
| 18 | ExpireBookingRequestsJob every 5 min, withoutOverlapping, onOneServer | Schedule | OK | R/console.php:144-148 |
| 18 | Expire and void behaviour, claim, sends nothing | Action; job exits when disabled | OK | B/Actions/ExpireBookingRequestsAction.php:47-77; B/Jobs/ExpireBookingRequestsJob.php:30-32 |
| 18 | PurgeBookingRequestDataJob daily 03:15, withoutOverlapping, onOneServer | Schedule | OK | R/console.php:151-155 |
| 18 | Purge names and phones after 30 days; delete OTPs after 24 h | Action | OK | B/Actions/PurgeBookingRequestDataAction.php:40-73 |
| 18 | Location and settings: event driven; disabled keeps pending actionable; conflicts live | Live conflicts; pending list has no enabled check | OK | B/Services/BookingRequestSheetService.php:53-64,138-161 |
| 21 | booking_request.created | Written; catalog and presenter | OK | B/Actions/CreateBookingRequestAction.php:517-537; app/Core/Audit/Support/AuditActionCatalog.php:45 |
| 21 | booking_request.confirmed_direct | Written | OK | B/Services/BookingConfirmationService.php:125-146; AuditActionCatalog.php:43 |
| 21 | booking_request.accepted | Written | OK | BookingConfirmationService.php:198-216; AuditActionCatalog.php:40 |
| 21 | booking_request.rejected | Written | OK | B/Actions/RejectBookingRequestAction.php:77-92; AuditActionCatalog.php:50 |
| 21 | booking_request.expired | Written | OK | B/Services/BookingRequestExpiry.php:58-69; AuditActionCatalog.php:46 |
| 21 | booking_request.cancelled_by_patient | Written | OK | B/Actions/CancelBookingRequestByPatientAction.php:97-110; AuditActionCatalog.php:44 |
| 21 | booking_request.voided | Written | OK | B/Actions/ExpireBookingRequestsAction.php:107-118; AuditActionCatalog.php:49 |
| 21 | booking_request.purged | Written | OK | B/Actions/PurgeBookingRequestDataAction.php:57-64; AuditActionCatalog.php:48 |
| 21 | booking_request.confirmation_whatsapp_sent | Written | OK | B/Jobs/SendBookingConfirmedWhatsAppJob.php:137-145; AuditActionCatalog.php:42 |
| 21 | booking_settings.updated | Written in settings, hours, location actions | OK | B/Actions/UpdateBookingSettingsAction.php:64; B/Actions/SaveWorkingHoursAction.php:55; AuditActionCatalog.php:51 |
| 21 | booking_link.slug_changed | Written | OK | B/Actions/MigrateBookingSlugToCodeAction.php:55; AuditActionCatalog.php:39 |
| 21 | booking_link.reset | Written | OK | B/Actions/ResetBookingLinkAction.php:55-63; AuditActionCatalog.php:38 |
| 21 | booking_block.created | Written | OK | B/Actions/CreateBookingBlockAction.php:39-47; AuditActionCatalog.php:36 |
| 21 | booking_block.deleted | Written | OK | B/Actions/DeleteBookingBlockAction.php:50; AuditActionCatalog.php:37 |
| 21 | appointment.cancelled_by_patient | Written | OK | B/Actions/CancelAppointmentByPatientAction.php:116-129; AuditActionCatalog.php:28 |
| 21 | booking_strike.added | Written | OK | B/Actions/SyncStrikeForAppointmentAction.php:86; AuditActionCatalog.php:52 |
| 21 | booking_strike.removed | Written | OK | SyncStrikeForAppointmentAction.php:78,94; RemoveStrikeForDeletedAppointmentAction.php:50; AuditActionCatalog.php:53 |
| 21 | booking_strike.reset | Written | OK | B/Actions/ResetStrikesAction.php:64; AuditActionCatalog.php:54 |
| 21 (extra) | Events not in spec: booking_request.confirmation_whatsapp_failed, booking_request.holder_changed | In catalog and presenter | Different | app/Core/Audit/Support/AuditActionCatalog.php:41,47; ActivityPresenterRegistry.php:151-152 |
| 21.1 | actor_type, actor id (null for system and patient), entity, changed fields | Sample callers | OK | CreateBookingRequestAction.php:517-537; ExpireBookingRequestsAction.php:107-118 |
| 21.2 | Registered in AuditActionCatalog with presenter | Catalog and presenter entries for all 18 | OK | app/Core/Audit/Support/AuditActionCatalog.php:28-54; app/Core/Audit/Presentation/ActivityPresenterRegistry.php:141-169 |
| 21.3 | Presenter redacts phone, phone_e164, phone_hash, identity | Redaction not traced; presenter allowlist still lists intake_enabled | Gap | Unverified: presenter redaction test; ActivityPresenterRegistry.php:56 |
| 21.4 | System Activity filter shows patient actions as Patient | Not traced | Gap | Unverified: actor filter label in System Activity |

## 6. Logic findings

Verdict per brief item 4:

| Item | Verdict | Evidence |
|---|---|---|
| 4.1 Availability engine | Correct. All 9 conditions of spec 6.1 in order, one service for every caller, capacity swept over `[start, end + buffer)`, cross location and private counted, cancelled and missed never occupy, own hold excluded on accept | `AvailabilityService.php:218-541,584-614`; `BookingOccupancyRepository.php:44-53,49,76`; callers listed in 4.3 |
| 4.2 Time | Correct for practice zone, notice, horizon, DST gap. `isAmbiguousLocal()` unused (LG-08). No `IAppointmentClock` port on this branch (LG-09) | `AvailabilityService.php:251,507,515-520` |
| 4.3 Locking | Correct. Key built in SQL with a bound id, no-op outside pgsql, throws outside a transaction, re-check after lock, accept uses `lockForUpdate` and stops if not pending | `BookingLockService.php:32-43`; `CreateBookingRequestAction.php:117-120,226`; `AcceptBookingRequestAction.php:54-68` |
| 4.4 Idempotency | Correct for replay (unique `idempotency_key`, replay before limits). No unique violation catch (LG-06) | `CreateBookingRequestAction.php:273-278`; migration `000006:82` |
| 4.5 Direct confirm | Correct. Only matched returning files; strikes and blocked phones stop it; other therapist files never match. A file soft deleted after the details step gives "file not found", which matches spec 11.2.4 (the brief's "falls back to pending" is a v1.2 rule) | `CreateBookingRequestAction.php:257-267,292-294,321`; `ReturningPatientMatcher.php:38-41,197-208` |
| 4.6 Patient resolution | Correct, with LG-07 (phone_normalized not unique) | `BookingPatientResolver.php:55-259` |
| 4.7 Intake | Removed in spec v1.6.1. No intake code remains; leftovers are cosmetic (LG-17) | `2026_10_05_000002`; `ActivityPresenterRegistry.php:56` |
| 4.8 Status machine | Correct and exact to 9.2. Every status write is guarded. No status write outside Booking | `BookingRequestStatus.php:48-72` |
| 4.9 Expiry and void | Correct. Earliest of response window and slot start, claim before notify, idempotent, void sweep for locked out | `CreateBookingRequestAction.php:480-482`; `BookingRequestExpiry.php:46-74`; `ExpireBookingRequestsAction.php:61-105` |
| 4.10 Reminder window rule | The rule in the brief was removed in spec v1.6 ("booking adds no special case"). Booking arms the normal reminder; no double send path found | `AcceptBookingRequestAction.php:135-145`; `AppointmentReminderSendInstantResolver.php:27-51` |
| 4.11 Manage link | Mostly correct. 48 char HMAC derived token, sha256 stored, confirm step, cutoff, idempotent cancel, `clearJobIdUnlessClaimed` on both cancels. Differences in SC-02, SC-03 | `BookingTokenService.php:24-54`; `BookingManageLinkService.php:46-175` |
| 4.12 Strikes | Correct. Online origin, missed, 7 day window, removed when moved off missed or deleted, event based, per therapist, manual booking untouched | `SyncStrikeForAppointmentAction.php:53,73,92-105` |
| 4.13 Limits at submit | Correct order, inside the lock. Values drift (SE-07) | `CreateBookingRequestAction.php:284-350`; `BookingPhoneLimits.php:30-41` |
| 4.14 Slug | Correct. 301 for changed, dead for reset, unique across live and history | `ResolveBookingLinkAction.php:44-52`; `ResetBookingLinkAction.php:51-53` |
| 4.15 Settings validation | Ranges for the tab fields match 5.1. Location ownership via `therapistProfile` on every client id. LG-15, LG-16 | `UpdateBookingSettingsAction.php:38-85`; `BookingLocationGuard.php:20-32` |
| 4.16 Provenance | Correct. Only booking sets `online_booking`; update strips `source`. Badge missing in the React detail modal (UX-06) | `AppointmentRepository.php:250-258` |
| 4.17 Feature flag | Correct except LG-19 and LG-20 | see 4.1 |

| ID | Severity | Area | Finding | Evidence (file:line or output) | Impact | Recommended fix | Effort |
|---|---|---|---|---|---|---|---|
| LG-01 | Low | Capacity | Manual appointment create and update take no booking lock, so a manual insert can commit at the same moment as an online accept and overfill a slot | `app/Domains/Appointments/Services/AppointmentService.php` (no advisory lock); `BookingLockService.php:32-43` | Rare overbook; manual overbooking is already allowed with a warning (spec 10.13) | Take the same advisory lock in manual create and update, warning only | M |
| LG-02 | Low | Patient messages | Accept that links an existing user writes a patient inbox "therapist linked" row that spec 12.1 does not list | `PatientService.php:216-221,264-269`; `NotifyPatientTherapistLinkedListener.php:20-26` | Unlisted patient notice | Amend spec 12.1 or suppress for booking links | S |
| LG-03 | Low | Transactions | Synchronous `PatientService` events fire inside the accept transaction, not after commit | `PatientService.php:228-233,257-261`; `AcceptBookingRequestAction.php:54` | Stray side effects if the accept rolls back after patient creation | Defer to `afterCommit` | S |
| LG-04 | Low | Re-check | Accept and direct re-check skip minimum notice, the horizon end and the booking enabled switch. Intended (edge 11) but only documented in code | `SlotQueryData.php:19-30`; `AvailabilityService.php:228,259,345` | Spec 6.1 and 11.1.3 read wrong | Amend spec | S |
| LG-05 | Low | Accept | Accept of a returning request does not re-compare the file number (spec 11.1 step 4.1). Branch is unreachable in the default flow | `BookingPatientResolver.php:94-97` | Dead branch differs from spec | Compare `file_no` or document | S |
| LG-06 | Low | Idempotency | No catch for a unique violation on the `booking_requests` insert; only the lock prevents the race | `CreateBookingRequestAction.php:484-509`; `BookingConfirmationService.php:94-121` | 500 instead of a replay on a non pgsql driver | Catch SQLSTATE 23505, re-read by key | S |
| LG-07 | Low | Users | `users.phone_normalized` is not unique (only raw `users.phone` is). Accepts under two different therapist locks for the same new phone can race to a 500; legacy users with NULL `phone_normalized` are invisible to the owner lookup | `2026_09_10_000001_add_phone_normalized_to_users_table.php:14-15`; `BookingPhoneService.php:193-199`; dev DB index list | Spec 3 "at most one user per phone" not enforced by the DB | Backfill, then unique index on `phone_normalized`; catch the violation | M |
| LG-08 | Low | DST | `isAmbiguousLocal()` is never called; repeated times are offered once by construction. An extra rule refuses any session that crosses a DST change | `AvailabilityService.php:507,515-520` | Spec 6.3.3 not literal; fewer slots on change days | Document the extra rule | S |
| LG-09 | Low | Ports | Spec 2.8 and 6.3.1 cite `IAppointmentClock`; it does not exist on this branch (only in `.worktrees/booking-appointment`) | `AvailabilityService.php:10,45` | Spec premise false here | Amend spec or port the interface | S |
| LG-10 | Low | Time zone | A practice zone change marks some scheduled appointments completed (pre-existing reminder code, not booking) | `RearmTherapistUpcomingRemindersAction.php:197-210,218` | Conflicts with spec rule 2.4 wording | Amend spec 2.4 or exclude | S |
| LG-11 | Low | Holds | Holds and the daily cap count `phone_verified` requests whatever `otp_enabled` says | `BookingOccupancyRepository.php:63-78`; `AvailabilityService.php:302-326` | Stale holds after OTP is turned off | Guard on `otp_enabled` | S |
| LG-12 | Low | File match | The file match miss counter keeps counting while the lock is active at submit; the details step does not | `CreateBookingRequestAction.php:393-400,439-449`; `SubmitBookingDetailsAction.php:130` | Lock window extends | Count only real misses | S |
| LG-13 | Low | Reminders | When 24 h before start equals now, the resolver sends at now + 10 min (strict `gt`) | `AppointmentReminderSendInstantResolver.php:46-50` | Reminder up to 10 min late at the boundary; no double send | Decide the boundary | S |
| LG-14 | Low | Appointments | `cancelByPatient()` repeats the steps of `cancel()` instead of sharing them | `AppointmentService.php:384-418` | Drift risk | Extract a shared method | S |
| LG-15 | Low | Settings | Slot step, daily cap, response window and strike limit have no range check anywhere (defaults only; no writer found) | `BookingSettingsRepository.php:24-34` | Unenforced spec ranges | Add a validator where written, or drop the rule text | S |
| LG-16 | Low | Settings | "Enable needs working hours" runs on every save with enabled on, not only on the off to on change | `UpdateBookingSettingsAction.php:38-44` | Other saves refused until hours are fixed | Compare with the stored flag | S |
| LG-17 | Low | Cleanup | Intake leftovers: `intake_enabled` in the presenter allowlist and "intake record" comments | `ActivityPresenterRegistry.php:56`; `SyncBookingHolderAction.php:18`; `BookingManageLinkService.php:28` | Misleading | Remove | S |
| LG-18 | Low | Slug | Link code generation does not retry on a unique collision | `BookingSlugService.php:28-35` | Negligible (32^8 space) | Retry on 23505 | S |
| LG-19 | Low | Feature flag | `GET /api/physio/patients/{patient}/booking-strikes` is outside `EnsureBookingEnabled` and returns 200 `available:false` | `routes/api.php:448`; `PhysioBookingStrikesController.php:33-34` | Spec says booking routes 404 when off | Move into the group | S |
| LG-20 | Low | Feature flag | `SendBookingConfirmedWhatsAppJob`, `NotifyTherapistOfBookingRequestJob` and `SendBookingOtpJob` have no `booking.enabled` early exit | `SendBookingConfirmedWhatsAppJob.php:72-77`; `NotifyTherapistOfBookingRequestJob.php:38`; `SendBookingOtpJob.php:64` | Jobs queued before the flag went off still send | Add early return | S |
| LG-21 | Low | WhatsApp | `booking_confirmed` does not check the patient reminder opt out. Unverified whether it should | `SendBookingConfirmedWhatsAppJob.php:83-95` | Possible message to an opted out patient | Decide (Q12) | S |
| LG-22 | Low | Manage link | Token regex is 40 to 128 in the service, 20 to 128 in the route | `BookingManageLinkService.php:48`; `routes/booking.php:72` | None (tokens are 48) | Align | S |

Data model findings:

| ID | Severity | Area | Finding | Evidence (file:line or output) | Impact | Recommended fix | Effort |
|---|---|---|---|---|---|---|---|
| DM-01 | Low | Model | `BookingRequest` has no `$hidden`; serialising it would expose decrypted phone and name and all hashes. No current leak (resources pick fields) | `BookingRequest.php:48-102`; `BookingRowsResource.php:49` | Latent PII leak | Add `$hidden` | S |
| DM-02 | Low | Model | Holder fields are in `$fillable` though only `SyncBookingHolderAction` should write them | `BookingRequest.php:65-66,79` | Any write path can change holder provenance | Remove from `$fillable`, `forceFill` in the action | S |
| DM-03 | Low | Constraints | No CHECK on `booking_slug_history.mode`, `appointment_schedules.source`, `audit_logs.actor_type` | `2026_10_03_000002:25`; `000010:30`; `000011:30` | Bad values possible via raw SQL | Additive CHECK migration | S |
| DM-04 | Low | Config | Key guard runs only in production with booking on; elsewhere a missing key is a per request 500. `ipHash` checks `=== ''` while the guard trims | `BookingConfigGuard.php:38,67-68`; `BookingRateLimits.php:41` | Late failure outside production | Trim consistently; guard whenever booking is on | S |
| DM-05 | Low | Spec drift | Spec 16.4, 16.5 and 16.8 miss `locale`, `holder_phone_hash`, `holder_changed_at`, `nudged_at`, the holder index and the cross date block CHECK | migrations `2026_10_04_000002`, `2026_10_31_200001`, `300001`, `500001` | Reviewers cannot tell intent | Update spec 16 | S |

## 7. Security findings

Summary per brief item 5:

| Item | Verdict |
|---|---|
| 5.1 Enumeration | Fail on the decoy link (SE-01). Returning path pre OTP answers identically. With OTP off, BLOCKED reveals strike or upcoming state (SE-04, spec accepted) |
| 5.2 OTP | Pass: 6 digits (`random_int`), bcrypt, 5 min, 5 attempts, `Hash::check`, 60 s cooldown, 3/h and 6/day per phone, 10/h per IP, allowlist and libphonenumber before send, Turnstile before send and submit. Counters are check then hit (SE-08). OTP is off by default (SE-03) |
| 5.3 Verified session | Pass: 30 min, keyed per therapist, phone compared with `hash_equals` (`SessionPhoneResolver.php:32`). Plain phone in session (SE-10) |
| 5.4 IDOR | Pass. No public endpoint trusts a client id: slug resolves the therapist, location must be owned and offered, file match is therapist scoped, ids are `Crypt` encrypted, manage token is looked up by hash |
| 5.5 Livewire | Not applicable: no Livewire on this branch. The React equivalents use API endpoints covered in 5.4 and 5.6 |
| 5.6 Policies | Partial: policy registered but only `decide()` is invoked; other physio actions use inline owner checks (SE-14). No bypass found |
| 5.7 Mass assignment | Pass: every booking write uses arrays built in code; no `request()->all()` reaches a model |
| 5.8 Encryption | Pass: encrypted casts, keyed HMACs, throws on missing key, OTP and token hashed |
| 5.9 Leaks | Pass for jobs, audit, emails, notices (OTP job is `ShouldBeEncrypted`, recipient masked). `LogMessageChannel` does not exist; logs go through `LogRedactionProcessor` whose phone regex needs a leading `+` (SE-12). Raw IP in Turnstile logs (SE-11) |
| 5.10 Output | Pass: no Blade, no `dangerouslySetInnerHTML` in booking, SPA JSON hex escaped, all raw SQL bound, names whitelisted and capped |
| 5.11 Headers | Pass: measured on `localhost:8080` (output below). Honeypot is checked server side but never rendered (SE-09) |
| 5.12 Rate limiters | Pass: Redis store by default, IP hashed, phone keyed on the comparable form so `+961 71...`, `0096171...` and `071...` map to one key. Values drift (SE-07) |
| 5.13 Abuse | Pending flood is real (SE-02). Slot hoarding is not possible with OTP off (unverified pending holds nothing). Cancel and rebook is capped at 5 per phone per day. Far away no-show only costs a strike |
| 5.14 Purge | Pass on logic: names and phones nulled 30 days after a final non accepted status, OTP rows deleted after 24 h. Stops while the flag is off (SE-06) |

Header check output (`curl -D -`, cookies redacted):

```
GET /book/9CPN-3T5U -> 200
Cache-Control: no-store, private
Content-Security-Policy: default-src 'self'; script-src 'self' ... 'nonce-...' https://challenges.cloudflare.com; ... frame-ancestors 'none'; form-action 'self'; base-uri 'none'; object-src 'none'
X-Robots-Tag: noindex, nofollow
Referrer-Policy: no-referrer
X-Frame-Options: SAMEORIGIN
X-Frame-Options: SAMEORIGIN      <- sent twice
GET /booking/<unknown token> -> 404, same headers
GET /build/assets/main-*.js -> Cache-Control: public, max-age=31536000, immutable
```

| ID | Severity | Area | Finding | Evidence (file:line or output) | Impact (exploit) | Recommended fix | Effort |
|---|---|---|---|---|---|---|---|
| SE-01 | High | Enumeration | A duplicate request from an unproven phone gets a decoy manage link that opens the "gone" page with 404. A real pending link opens the manage page with 200 | `CreateBookingRequestAction.php:353,416-421`; `BookingDoneScreenService.php:65-76`; `BookingTokenService.php:46-49`; `BookingManageController.php:44-50,158-161` (verified) | A stranger submits a booking with a victim's number and opens the link on the done screen. 404 means the victim already has a pending request with this therapist. That leaks a health related fact and breaks spec 15.4.1 | Make the decoy link open a page indistinguishable from a real pending one (same status and shape), or hide the manage link from unproven new patients | M |
| SE-02 | High | Abuse | The link pause counts every live pending request, verified or not. One IP may create 30 requests a day, which is exactly the pause threshold | `BookingLinkPause.php:24-26`; `config/booking.php:183,230`; `CreateBookingRequestAction.php:284-288` (verified) | One person with 30 phone numbers (or one solved Turnstile per submit) pauses a therapist's link for all new patients until requests expire (up to 72 h) or are rejected one by one | Count at most a few pending per IP hash toward the pause, add a per IP live pending cap (for example 3), ship bulk reject (UX-05) | M |
| SE-03 | Medium | Phone proof | `otp_enabled` is false by default, so a new patient phone is never proven. Spec v1.6 chose this | `config/booking.php:34`; `SubmitBookingDetailsAction.php:101-103` | Requests in anyone's name; strikes and limits land on the victim's number | Decide (Q2). Turning OTP on also closes SE-01, SE-02, SE-04 | M |
| SE-04 | Medium | Enumeration | With OTP off, BLOCKED reveals a strike limit or upcoming limit on a phone, and the strike branch returns before the slot and owner work (timing). Spec 15.4.1.4 accepts some of this | `CreateBookingRequestAction.php:292-294,334-335,350-354` | A stranger learns a number has no-shows or several upcoming bookings | Same copy and same work for every unproven answer | M |
| SE-05 | Medium | Second factor | For returning patients the file number is the only second factor. New files are sequential `P-NNNN`, and the 5 per hour miss counter is check then hit | `PatientFileNoRepository.php:27-47`; `BookingRateLimits.php:117-127`; `SubmitBookingDetailsAction.php:130-139` | With a known phone, guess file numbers upward at 5 per hour, faster with parallel bursts, then book in that patient's name | Atomic spend with refund; per phone daily miss cap | S |
| SE-06 | Medium | Retention | `PurgeBookingRequestDataJob` returns early when booking is off, so names, phones and old OTP rows are kept forever while the feature is off | `PurgeBookingRequestDataJob.php:26-30`; `PurgeBookingRequestDataAction.php:70` | Breaks spec 15.4.6 retention whenever the flag is turned off after use | Run purge whatever the flag | S |
| SE-07 | Medium | Rate limits | Per IP limits are looser than spec 15.2: created per IP per day 30 (spec 10), attempts per IP per hour 90 (30), file match misses per IP per hour 30 (10), slot listing 180 per min (60), route throttle 240 (120). Raised on purpose for carrier NAT in `e07bc33f3` | `config/booking.php:183,187,195,201,214` | File number guessing per IP at 3x the spec rate; enables SE-02 | Decide (Q3); update spec or config in the same change | S |
| SE-08 | Low | Race | OTP cooldown and send counters are check then hit | `BookingOtpService.php:57-63`; `BookingRateLimits.php:147-176` | With OTP on, a burst can send more than 3 codes per hour | Atomic increment with refund | S |
| SE-09 | Low | Bots | The honeypot is checked server side but no `website` input is rendered; the client always sends `''` | `DetailsScreen.tsx:293`; `ReviewScreen.tsx:48`; `SubmitBookingDetailsAction.php:54-56` | The trap never fires | Render a hidden `website` input on both screens | S |
| SE-10 | Low | Data at rest | Plain E.164 phone sits in the Redis session; `SESSION_ENCRYPT` defaults to false | `BookingFlowState.php:125`; `BookingOtpService.php:161-165`; `config/session.php:50` | A Redis dump exposes recent visitors' phones | Store the hash only, or enable session encryption | S |
| SE-11 | Low | Logging | Turnstile verify logs and keys on the raw client IP | `VerifyTurnstileTokenAction.php:38-45,57-60` | Personal data in logs and Redis keys | Use the hashed IP | S |
| SE-12 | Low | Logging | `LogRedactor` masks phones only with a leading `+` | `LogRedactor.php:75-79` | A local format number in a log line is written in full | Widen the pattern | S |
| SE-13 | Low | Input caps | Accept dialog allows a 100 char relationship note while config says 40; name is not capped at the WhatsApp builder (CR and LF are stripped) | `BookingRequestDecisionRules.php:21-23`; `config/booking.php:261`; `AppointmentWhatsAppMessageBuilder.php:64-69` | Long text in a patient template | Use the config caps | S |
| SE-14 | Low | Authorization | Policy has view, viewAny, create, update, delete but only `decide()` is ever called | `BookingRequestPolicy.php:17-40`; `AcceptBookingRequestAction.php:64` | Future endpoints may skip the inline check | `Gate::authorize` in controllers | S |
| SE-15 | Low | Cost | Turnstile verify (a Cloudflare call) runs before the cheap per IP limits | `CreateBookingRequestAction.php:103` vs `:180` | Extra outbound calls under a flood | Cheap pre-check first | S |
| SE-16 | Low | Portal | Portal ownership of requests is by normalized phone, not by user | `BookingPhoneService.php:179-186`; `CancelBookingRequestByPatientAction.php:57,75` | Two accounts on one phone can cancel each other's requests | Bind to `phone_owner_user_id` | M |
| SE-17 | Low | Retention | Accepted requests keep name and phone forever (spec consistent) | `PurgeBookingRequestDataAction.php:49` | Long lived personal data | Decide retention for accepted rows | S |
| SE-18 | Low | Tokens | RUM beacon posts `pathname`; booking shells do not boot RUM today | `lib/rum.ts:30`; `ShellFrame.tsx:9` | Latent manage token leak | Strip `/booking/` paths | S |
| SE-19 | Low | Headers | `X-Frame-Options` is sent twice on booking pages (nginx and app) | curl output above | Header noise; CSP `frame-ancestors 'none'` already wins | Send it once | S |

## 8. Performance findings

Measured on the local dev DB (therapist 4: 1 offered location, 370 appointments in the DB, 14 booking requests, 0 pending). All calls ran inside a transaction that was rolled back.

| Call | Queries | Time |
|---|---|---|
| `slotsForDate` (one day) | 11 | 80 ms cold, about 20 ms warm |
| `availableDates` (whole 30 day horizon, day picker) | 11 | 23 ms |
| `firstSlotByType` (new and returning) | 11 | 20 ms |
| Pending sheet `rows()` with 0 pending | 2 | 12 ms |
| One sheet row (`conflictFor` + strikes + options), measured on 5 existing requests | 14 to 18 (conflictFor 10 to 14, strikes 1, options 1 to 3) | 19 to 79 ms |

The day picker is batched: one context load for the whole range, then pure PHP per day (`AvailabilityService.php:64-87`). No N+1 in slot listing. The 11 queries are settings, user, therapist profile (twice), location, location settings, time zone, appointments, holds, blocks and working hours.

`EXPLAIN (ANALYZE, BUFFERS)`, dev DB, default planner and `enable_seqscan=off`:

| Query | Default plan | Forced plan (index usable?) | Spec 16.5 index |
|---|---|---|---|
| Slot overlap on `appointment_schedules` (therapist, status, date range) | Bitmap on `idx_appt_date_time_status`, 0.15 ms | same | `idx_appt_therapist_date` also exists |
| Holds on `booking_requests` | Seq scan (2 pages), 0.04 ms | Index scan `booking_requests_therapist_holder_phone_index`, 0.31 ms | `(therapist_id, status, date)` exists |
| Pending sheet | Seq scan + sort, 0.26 ms | Index scan `booking_requests_therapist_status_date_index`, 0.93 ms | yes |
| Expiry sweep | Seq scan, 0.10 ms | Index scan `booking_requests_expiry_sweep_index`, 0.64 ms | `(expires_at, status)` yes |
| Returning match: `users.phone_normalized` | Seq scan (86 users), 0.17 ms | Index scan `users_phone_normalized_index`, 0.56 ms | not unique (LG-07) |
| Returning match: patients by owner or guardian | Seq scan, 2.1 ms | Bitmap on therapist index + index only scan `guardian_patients_active_unique`, 0.47 ms | yes |
| File number match `upper(file_no)` | Seq scan, 0.12 ms | Bitmap on therapist index, filter on `upper(file_no)` | `patients_file_no_unique` is on raw `file_no`, unusable (PF-04) |
| Purge candidates | Seq scan, 0.13 ms | Bitmap on `expiry_sweep_index` (status as 2nd column), filter on `COALESCE` | none (PF-03) |

Tables are tiny on dev, so the default planner picks seq scans. The forced runs show every spec 16.5 index exists and is usable.

Lock hold: submit, direct confirm and accept hold the advisory lock for their whole transaction. Turnstile verification (the only network call) runs before the transaction. Mail, WhatsApp, OTP and notifications are all dispatched after commit. Inside the lock: about 11 availability queries plus matcher, limits, insert and audit. Accept also runs patient creation and its synchronous events inside the lock (LG-03). Lock duration was not timed: Unverified, confirm with a timed pgsql run on seeded data.

Public page weight (built assets, `public/build`): `main-*.js` 932 KB raw, 289 KB gzip; `booking-*.css` 381 KB raw, 56 KB gzip; `BookingFlow-*.js` chunk 58 KB raw; i18n chunk 29 KB (en) or 39 KB (ar). The booking shell paints nothing until the page chunk loads (`router.tsx:37,66`, `BlankFallback`). Assets are served with `Cache-Control: public, max-age=31536000, immutable` and gzip. Booking HTML is `no-store`. Behaviour in Instagram and WhatsApp in-app browsers on a slow link: Unverified (not throttled in this run); at 289 KB gzip of JS the first paint on a 3G link is several seconds of blank page.

Jobs: expiry handles 200 per 5 minute run (57,600 a day), each in its own short transaction. Nudge handles 200 per run. Purge handles one batch of 500 per daily run with no loop (PF-05).

Calendar: `getCalendarEvents()` cost added by placeholders and the badge was not measured: Unverified (the feed adds one pending query per range, `AppointmentCalendarFeed.php`). Sheet polling uses `pendingIds()`, one cheap query; the poll interval was not traced: Unverified.

| ID | Severity | Area | Finding | Evidence (file:line or output) | Impact | Recommended fix | Effort |
|---|---|---|---|---|---|---|---|
| PF-01 | Medium | Pending sheet | Each row runs a full availability re-check, a strike count and a patient options lookup: 14 to 18 queries and 19 to 79 ms per row | tinker measurement above; `BookingRequestSheetService.php:86-95,166-180` | About 500 queries and 1 to 2 s per sheet load at the 30 request pause | Load one availability context per (location, date) and reuse it across rows; batch strike counts and owner lookups by phone hash | M |
| PF-02 | Medium | Public page | A patient from Instagram downloads 289 KB gzip of the whole SPA main bundle plus 56 KB gzip of CSS before anything paints | `public/build/manifest.json`; `router.tsx:37,66` | Blank screen for seconds on a slow mobile link; drop off before the first step | Separate booking entry or a server rendered first paint; purge unused CSS from `booking.css` | L |
| PF-03 | Low | Purge | No index for the purge filter (`COALESCE(decided_at, updated_at)`) or for `booking_otps.created_at` | EXPLAIN above; `BookingRequestSweepRepository.php:110,124`; `2026_10_03_000009:36` | Full scans that grow with volume | Partial index on `(status, decided_at)`; index on `booking_otps(created_at)` | S |
| PF-04 | Low | File match | `upper(file_no) in (...)` cannot use `patients_file_no_unique` | `ReturningPatientMatcher.php:40`; EXPLAIN above | Scans all of one therapist's patients; bounded | Expression index on `upper(file_no)` | S |
| PF-05 | Low | Purge | Purge processes at most 500 rows per day | `PurgeBookingRequestDataAction.php:29,45` | Backlog drains slowly after a flood | Loop until empty within the time limit | S |

## 9. Tests and dynamic checks

### 9.1 Booking test files

121 PHP files mention booking. The booking specific ones: 66 test files in `tests/Feature/Domains/Booking` (about 865 test cases), plus `tests/Feature/Api/{BookingManageSpaTest, PatientBookingTest, PhysioBookingParityTest}`, `tests/Feature/Security/{BookingErrorReportPrivacyTest, BookingStrictCspTest, PestBookingScopeTest}`, `tests/Unit/Domains/Booking/{BookingPatientDateTest, BookingRequestStatusTest}` and `tests/Unit/Domains/Appointments/Support/AppointmentBookingComposerTest`. React: 17 test files with booking cases under `resources/js/spa` (112 cases), for example `lib/booking/*.test.ts`, `pages/patient/BookAppointmentPage.test.tsx`, `pages/physio/AppointmentsPage.test.tsx`.

The play branch matrix `online-booking-edge-case-matrix.md` cites `tests/Concurrency/BookingConcurrencyTest.php`, `StrikesAndBlocklistTest.php` and `PatientPortalBookingTest.php`. None of them exist (TS-05).

### 9.2 Edge case coverage (spec section 19)

Spec v1.7 section 19 has **60** edge cases, not 47: rows 1, 1b to 1f, and 2 to 55. Paths are under `tests/Feature/Domains/Booking/`.

| # | Edge case | Covered by (file :: test) |
|---|---|---|
| 1 | Several patients, same slot | Partial: `DirectConfirmTest` :: "lets two returning patients fill capacity 1 one after the other (edge 45)"; `CreateBookingRequestTest` :: "lets several new patients ask for the same time ... (edge 52)". Sequential only |
| 1b | Capacity lowered under existing bookings | Not covered |
| 1c | Partial overlaps at capacity 2 | Partial: `AvailabilityRulesTest` :: "counts capacity at every moment, not at the start time (edge 1c)" |
| 1d | Location changed clears date and time | `PublicBookingFlowTest` :: "clears the date and time when the location changes (spec 7.2 step 2.4)" |
| 1e | Tampered location id | `PublicBookingFlowTest` :: "rejects a tampered, foreign or not offered location id the same way (edge 1e)" |
| 1f | Booked at A, B not offered | `AvailabilityRulesTest` :: "blocks a time at B when the therapist is booked at A, whatever B's capacity (edge 1f)" |
| 2 | Double click or refresh | `PublicBookingFlowTest` :: "shows the same done screen on a double submit and creates nothing twice"; `CreateBookingRequestTest` :: "replays the same idempotency key and creates nothing twice" |
| 3 | Manual fills slot, accept disabled | Partial: `AcceptBookingRequestTest` :: "refuses a slot that filled since the request ... (edge 3)". Confirm modal not covered |
| 4 | Accept after slot passed | `AcceptBookingRequestTest` :: "refuses to accept once the hold ran out or the slot started (edge 4)" |
| 5 | Accept twice, two tabs | `AcceptBookingRequestTest` :: "answers \"already handled\" on a second accept in another tab (edge 5)" (sequential) |
| 6 | Accept and expiry at once | Partial: `BookingJobsTest` :: "lets only one of accept and expiry win (edge 6)" (sequential) |
| 7 | Block over pending: reject or keep | Partial: `BookingRequestsSheetTest` :: "takes the therapist lock before it reads the waiting requests for \"Reject all\"" |
| 8 | Working hours changed, conflict shown | Not covered |
| 9 | Location deleted or not offered, accept blocked | Not covered (file header names edge 9 but no test) |
| 10 | Subscription locked out, void | Partial: `BookingJobsTest` :: "voids pending requests of a locked out therapist even before they expire" |
| 11 | Booking disabled, pending stay actionable | Partial: `EdgeCaseSweepTest` :: "turning booking off does not touch the settings of existing requests (edge 11, 8 style)" |
| 12 | Practice zone change | `EdgeCaseSweepTest` :: "edge 12: a practice time zone change leaves requests and appointments on the same date and time" |
| 13 | DST gap or overlap | `AvailabilityTimeTest` :: "skips start times that do not exist on a spring forward day (edge 13)"; "offers a repeated start time once on a fall back day ... (edge 13)" |
| 14 | Family shares a phone | `AcceptBookingRequestTest` :: "creates a dependent with no phone of their own linked to the owner as guardian"; `DirectConfirmTest` :: "confirms a guardian linked dependent for the phone owner" |
| 15 | Number changed | `EdgeCaseSweepTest` :: "edge 15: a returning patient whose number changed continues as new, with no phone owner hint" |
| 16 | New patient on a phone owned by a user | Partial: `AcceptBookingRequestTest` :: "requires a choice when the phone belongs to an existing user and creates nothing without it" |
| 17 | Continue as new mid flow | `PublicBookingFlowTest` :: "continues as a new patient after a miss and re-validates the slot for the longer session (edge 17)" |
| 18 | Only valid slots for the type | `AvailabilityRulesTest` :: "shows a slot that only fits the returning length to returning patients only (edge 18)" |
| 19 | OTP not delivered | `PublicBookingRedesignTest` :: "with codes on, sends the code and shows six code boxes, a plain fallback, the resend countdown and the clinic phone"; `BookingOtpDeliveryTest` :: "retries twice with backoff, then lands in failed_jobs ..." (currently failing, TS-03) |
| 20 | OTP pumping | `BookingOtpSendTest` :: cooldown, 3 per phone per hour, 10 per IP per hour, Turnstile; `BookingPhoneServiceTest` :: "refuses invalid numbers, other countries and landlines with a reason" |
| 21 | Upcoming limit | Partial: `CreateBookingRequestTest` :: "stops at the upcoming online appointment limit and counts accepted requests only" |
| 22 | Strike limit | `StrikesTest` :: "blocks the phone for this therapist at the strike limit end to end, pending and direct, and only for them" |
| 23 | Cancel inside cutoff | `ManageLinkTest` :: "offers no cancel button inside the cutoff and refuses a forged post (edge 23)" |
| 24 | Manage link after the appointment | `ManageLinkTest` :: "shows \"This appointment has passed\" after the end (edge 24)" |
| 25 | Old slug 301 | `PublicBookingFlowTest` :: "redirects an old slug with 301 to the new one and keeps the path (edge 25)" |
| 26 | Old slug after reset | `PublicBookingFlowTest` :: "shows the same \"link no longer active\" page for a reset link and an unknown slug (edge 26)" |
| 27 | Confirm close to reminder time | `BookingNotificationsTest` :: "arms the same reminder as a manual appointment at the same time (edges 27 and 28)" |
| 28 | Confirm well before | same test |
| 29 | Reminder send fails after confirm | Not covered |
| 30 | Therapist email fails | `BookingNotificationsTest` :: "does not break the booking when the mail queue fails (edge 30)" |
| 31 | Daily cap and pending | `AvailabilityRulesTest` :: "closes the day at the daily cap and reopens it as soon as a hold is released (edge 31)" |
| 32 | Booking for a child | `EdgeCaseSweepTest` :: "edge 32: a parent books for a child ..." |
| 33 | Request flood, pause at 30 | `EdgeCaseSweepTest` :: "edge 33: the 31st request is refused, the therapist is told once, and the link reopens ..."; `CreateBookingRequestTest` :: "pauses the link at thirty live pending requests" |
| 34 | Portal patient, therapist booking disabled | Not covered |
| 35 | Chosen file soft deleted before accept | `AcceptBookingRequestTest` :: "stops a returning request whose file was removed until the therapist picks restore or a new file (edge 35)" |
| 36 | Plan limit on accept | `AcceptBookingRequestTest` :: "stops at the plan patient limit, creates nothing and leaves the request pending (edge 36)" |
| 37 | Existing overlaps | `AvailabilityRulesTest` :: "treats existing overlaps as full without throwing or writing (edge 37)" |
| 38 | Cancel during reminder delivery | `ManageLinkTest` :: "keeps an in-flight reminder claim when the patient or the therapist cancels (edge 38)" |
| 39 | Appointment hard deleted | `ManageLinkTest` :: "shows the closed state when the appointment was hard deleted (edge 39)" |
| 40 | Missed 10 days later | `StrikesTest` :: "records no strike when the appointment is marked missed more than 7 days after it ended (edge 40)" |
| 41 | Returning match confirmed at submit | `DirectConfirmTest` :: "confirms a returning patient whose phone and file number match directly when the slot has room" |
| 42 | Slot fills between listing and submit | `DirectConfirmTest` :: "creates nothing when the slot is full and offers the next three slots" (sequential) |
| 43 | File soft deleted after details | `DirectConfirmTest` :: "creates nothing and counts a failed match when the file was soft deleted after the details step (edge 43)" |
| 44 | Other therapist's phone only | `DirectConfirmTest` :: "answers the same for every reason a file does not match, and creates nothing (edges 44, 48, 49)" |
| 45 | Two returning, last place | Partial: `DirectConfirmTest` :: "lets two returning patients fill capacity 1 one after the other (edge 45)" (sequential) |
| 46 | Therapist emails off | `BookingNotificationsTest` :: "sends no therapist email when booking emails are off ... (edge 46)" |
| 47 | Confirmed appointment edited, source kept | `DirectConfirmTest` :: "keeps the online booking source when the therapist edits the appointment (edge 47)" |
| 48 | Wrong file number | `FileNumberFlowTest` :: "answers identically for a wrong number, a wrong phone, another therapist file, a deleted file and an unknown phone" |
| 49 | Another therapist's file number | same test; `ReturningPatientMatcherTest` :: "returns null for every reason a file does not match (edges 44, 48, 49)" |
| 50 | Child with parent phone and child file | `FileNumberFlowTest` :: "confirms a child booked with the parent phone and the child file number (edge 50)" |
| 51 | File number brute force | `FileNumberFlowTest` :: "locks the file number option after five misses for a phone ..."; "locks the option for an IP after ten misses across phones ..." |
| 52 | Two new patients same time | `CreateBookingRequestTest` :: "lets several new patients ask for the same time: unverified requests take no place (edge 52)" |
| 53 | Accept when slot filled meanwhile | `FileNumberFlowTest` :: "blocks the accept and shows a conflict when the time filled meanwhile (edge 53)" |
| 54 | Rejected or expired, manage page | `ManageLinkTest` :: "shows a rejected request in plain words without the reason ... (edge 54)" |
| 55 | Second request while pending | `PublicBookingFlowTest` :: "answers a second request while one is pending with the normal request sent screen and creates nothing (edge 55)" |

Totals: 45 covered, 10 partial, 5 not covered (1b, 8, 9, 29, 34).

Spec 22 testing plan: 22.2 availability, 22.4 multi location, 22.5 time travel, 22.7 security, 22.8 encryption, 22.9 data safety, 22.10 direct confirm and 22.12 calendar are covered. 22.1 (every edge case), 22.3 (concurrency), 22.6 (relative and fixed reminder modes both asserted), 22.11 (nothing sent before commit for every mailable), 22.13 (physio profile file number, WhatsApp prefill in both locales) and 22.14 (intake removal) are partial.

### 9.3 Concurrency test

`BookingLockServiceTest.php:13-37` opens a second named pgsql connection (`pgsql_booking_probe`), takes the lock through the real `BookingLockService::acquireForTherapist(42)` on the default connection and asserts `pg_try_advisory_xact_lock` fails for therapist 42 and succeeds for 43 on the probe. This proves the lock, the same technique as `PatientFileNoGenerationTest.php:31-49`, and is stronger because it calls the production method.

It is not the concurrency test spec 22.3 asks for. There is no parallel direct confirm test at capacity 1 or 3, no parallel accept test, no parallel pending submit and no mix. `AcceptBookingRequestTest.php:625-631` and `SharedChangesReviewTest.php:34-37` only check that the lock SQL string appears. Other domains have real parallel tests (`PatientUniqueConstraintConcurrencyTest`, `AppointmentReminderClaimConcurrencyTest`) that can serve as a template.

### 9.4 Suite runs

All runs in `myproject-app-1` with `PEST_DB_DATABASE=therapist_testing_booking`, after checking `/proc` for no other live run.

| Run | Scope | Passed | Failed | Skipped | Assertions | Duration |
|---|---|---|---|---|---|---|
| Booking 1 | 121 booking files, serial | 1632 | 8 | 15 | 12652 | 230 s |
| Booking 2 | same | 1631 | 9 | 15 | 12651 | about 230 s |
| Full 1 | `--parallel --processes=4 --exclude-testsuite=Browser` | 5843 | 21 | 35 | 33570 | 484 s |
| Full 2 | same | 5843 | 21 | 35 | 33570 | 427 s |

The two full runs match exactly, with the same 21 failing tests. The booking runs differ by one flaky test.

Booking related failures:

- `BookingOtpDeliveryTest` :: "retries twice with backoff, then lands in failed_jobs ..." fails every time (3 of 3 reruns). The test runs `queue:work` on the default queue, but `SendBookingOtpJob` moved to the `whatsapp-otp` queue on 2026-11-21 (`SendBookingOtpJob.php:53`, `config/whatsapp.php:54`). Production workers do listen on `whatsapp-otp` (`docker/queue-workers.sh`). So the test is stale, not the code (TS-03).
- `ManageLinkTest` :: "it offers Add to Google Calendar ..." is flaky. It asserts the Google URL does not contain `961` (no phone), and a random value in the URL sometimes contains those digits (`ManageLinkTest.php:229`). It passed 3 of 3 reruns (TS-04).

Baseline failures that are not booking related (the same in both full runs): `DesignSystemContractGuardTest` (4), `DesignSystemTokenGuardTest`, `UiDebtGuardTest`, `ComponentKitGuardTest`, `DataDisplayPrimitiveGuardTest`, `PageMarkupRatchetTest`, `TranslationSourceGuardTest`, `ErrorPagesBuildTest` (5), `LoginSpaTest`, `PhysioAssignedTemplatesTest`, `PhysioSessionExercisesTest` (2), `PhysioSettingsTest` :: "returns the WhatsApp reminder preview data" (Mockery cannot partial mock the final `FeatureAccessService`). The booking set picks up 7 of these because the guard tests and `PhysioSettingsTest` mention booking.

| ID | Severity | Area | Finding | Evidence (file:line or output) | Impact | Recommended fix | Effort |
|---|---|---|---|---|---|---|---|
| TS-01 | Medium | Concurrency | No parallel test for direct confirm or accept at capacity 1 and 3, pending and mixed (spec 22.3) | 9.3 above | A lock regression would ship unnoticed | Add a two connection test in the `PatientUniqueConstraintConcurrencyTest` style | M |
| TS-02 | Medium | Edge cases | Edge cases 1b, 8, 9, 29, 34 have no test; 10 more are partial | 9.2 above | Spec 22.1 not met | Add the 5 missing tests first | M |
| TS-03 | Low | Stale test | `BookingOtpDeliveryTest` works the default queue after the job moved to `whatsapp-otp` | `BookingOtpDeliveryTest.php:69-72`; `config/whatsapp.php:54` | Booking set is red | Pass `--queue=whatsapp-otp` in the test | S |
| TS-04 | Low | Flaky test | `ManageLinkTest` checks the URL does not contain `961`, which random data can contain | `ManageLinkTest.php:229`; run 1 vs run 2 counts | Random red runs | Assert the phone value is absent, not a digit run | S |
| TS-05 | Low | Docs | The edge case matrix on `play` cites test files that do not exist | `online-booking-edge-case-matrix.md` (play) | Misleading coverage claims | Regenerate the matrix from this audit | S |

## 10. UI, UX and language findings

Visual check: 19 public screens (landing, location, time, time with a pick, taken, details new, returning, no match, OTP, code, review, done pending, done confirmed, closed, inactive, manage pending, manage confirmed, manage cancel confirm, manage gone) in English and Arabic at 375, 768 and 1280 px, 114 renders. Each screen was served at its real URL from a test DB dump, with every other app request blocked. Results: no page errors, no horizontal overflow, no tap target under 44 px, every input at least 16 px, `dir="rtl"` on all 57 Arabic renders. One flag: on the 375 px time screen after picking a time, 3 pairs of tap targets sit closer than 8 px. Zone labels show on time, taken, review, done and manage. Screenshots were deleted after review.

Input types: phone is `type="tel"`, `inputMode="numeric"`, `autoComplete="tel-national"`, `dir="ltr"`, with a separate country select (`DetailsScreen.tsx:199-204`). OTP is `inputMode="numeric"`, `autoComplete="one-time-code"` (`CodeScreen.tsx:85-86`). File number is text, which suits `P-0042`. Translation keys match exactly between English and Arabic: `booking` 579/579, `booking_mail` 37/37, `booking_portal` 48/48. No emojis in booking copy.

Every public error state has a next step (call, WhatsApp, back to start, another day) except the two dead ends in UX-11.

| ID | Severity | Area | Finding | Evidence (file:line or output) | Impact | Recommended fix | Effort |
|---|---|---|---|---|---|---|---|
| UX-01 | High | Pending sheet | Rows never show the phone, WhatsApp or Call link. The server sends `phone`, `whatsAppUrl`, `callUrl`; the React row type keeps `phone` but never renders it and drops the URLs | `AppointmentsPage.tsx:468-491`; `lib/api/physio/appointments.ts:82-98`; `BookingRequestSheetService.php:204-206` (verified) | Therapist cannot contact a new patient before accepting (spec 10.7) | Render phone, WhatsApp and Call from the payload | S |
| UX-02 | High | Accept dialog | Choices render as buttons only. No name input when `needsName`, no relationship select or note when `needsRelationship`. The hook posts only `choice` and `full_name`. The server refuses a dependent without a relationship from its fixed list. The React test asserts the incomplete payload | `AppointmentsPage.tsx:497-516`; `appointments.ts:306-314`; `BookingPatientResolver.php:201-204`; `AppointmentsPage.test.tsx:416` (verified) | "Create as dependent" always fails from the UI (spec 11.1 step 4.2) | Add the name, relationship and note fields and send them | M |
| UX-03 | Medium | Appointments toolbar | No "Booking requests" button with a count (spec 10.1). The sheet opens only from a placeholder, an agenda row or `?booking_requests=1` | `AppointmentsPage.tsx:272-362,400-402` | Pending requests are easy to miss | Toolbar button with count | S |
| UX-04 | Medium | Pending sheet | Server sends `sameTimeText`, `ownerPatientName`, `ownerFileNo`, `ownerHasAccount`, `expiresSoon`; React drops all of them | `BookingRequestSheetService.php:207-208,224-226`; `appointments.ts:82-98` | Therapist cannot see "This number already has a file here: P-xxxx" and may create a duplicate file; same time clashes stay hidden | Render the fields; move copy into physio lang parts (en and ar) | M |
| UX-05 | Medium | Pending sheet | No row selection or bulk reject (spec 10.9); the hook already accepts `ids[]` | `AppointmentsPage.tsx:489,525-531`; `appointments.ts:316-324` | A flood (SE-02) takes 30 separate rejects | Checkboxes and "Reject selected" | M |
| UX-06 | Medium | Detail modal | "Online booked" badge missing; `is_online` is in the type but never read | `AppointmentDetailModal.tsx`; `appointments.ts:134` | Spec 10.11 not met | Render the badge | S |
| UX-07 | Medium | Language | Therapist emails and in-app notices use `config('app.locale')`, not the therapist's panel language; no stored therapist locale exists | `BookingTherapistNotifier.php:30-31,160`; `config/app.php:93` | Arabic therapists get English emails and notices | Store the panel locale (Q7) | M |
| UX-08 | Medium | Public flow | "Next available" lines on the landing and location cards show no zone label (spec 6.3.2) | `LandingScreen.php:44-69`; `BookingNextAvailable.php:21-31`; `LocationScreen.php:47` | A patient abroad misreads the time | Append the zone label | S |
| UX-09 | Medium | Physio profile | File number has no copy button (spec 7.5.1) | `PatientProfilePage.tsx:426` | Therapist cannot easily send the number to a patient | Add a copy control | S |
| UX-10 | Low | Calendar legend | No legend entry for the online badge or the pending placeholder | `AppointmentsPage.tsx:340-354` | Meaning not explained | Add legend entries | S |
| UX-11 | Low | Public flow | Inactive link page and manage "gone" page are text only, with no next step | `StatusScreen.tsx:89`; `ManageScreen.tsx:198-199` | Dead end for the patient | Add a start or back link; phone where known | S |
| UX-12 | Low | OTP screen | One text input, not six boxes with paste (spec 7.3.6); `.tlb-otp__box` CSS is unused | `CodeScreen.tsx:80-95`; `booking-public.css:1217-1230` | Only matters with OTP on | Build the six box input | M |
| UX-13 | Low | Booking tab | Info (i) button is 24 px with no larger hit area on tablets | `BookingInfo.tsx:22` | Hard to tap | Larger hit area | S |
| UX-14 | Low | Booking tab | Info trigger has no `aria-describedby` while closed | `BookingInfo.tsx:16-25` | Screen readers may miss the hint | Add a hidden description | S |
| UX-15 | Low | Conventions | Booking tab and sheet use Tailwind plus `classes.ts` constants and Filament sized values, not the page prefixed scoped CSS of spec 20.6; the guard test lists them as parity copies | `booking-settings/classes.ts:1-24`; `DesignSystemContractGuardTest.php:41-57` | Inconsistent with other pages | Decide the convention for the React port | M |
| UX-16 | Low | Portal page | Uses Filament `tm-btn` classes | `BookAppointmentPage.tsx:280,318,323` | Design debt | Move to kit `Button` | S |
| UX-17 | Low | RTL | Locale trigger uses physical padding | `booking-public.css:209` | Small RTL asymmetry | Logical padding | S |
| UX-18 | Low | Portal page | Shows the file number of the chosen patient only (spec 8.7 says each visible patient) | `BookAppointmentPage.tsx:203-207` | Families may not see each number | Show all | S |
| UX-19 | Low | Portal copy | Blocked and upcoming limit messages say "contact the clinic" with no phone or button | `lang/en/booking_portal.php:29,31`; `BookAppointmentPage.tsx:286-288` | Extra step | Add the clinic phone | S |
| UX-20 | Low | Emails | Therapist email time shows no zone label | `resources/js/mail/BookingTherapistMail.tsx:55` | Ambiguous if zones differ | Add the label | S |
| UX-21 | Low | Arabic digits | Arabic pages mix numeral systems on one screen: date and time in Latin digits, duration and footer year in Arabic-Indic (for example "2026" and "٤٥ دقيقة" on the manage page) | screenshots `ar/768p/manage-confirmed`, `ar/375p/time-selected` (deleted after review) | Looks inconsistent | Pick one numeral system for booking pages | S |
| UX-22 | Low | Time screen | At 375 px with a time picked, 3 pairs of tap targets sit closer than 8 px | Playwright layout check, `ar` and `en` `375p time-selected` | Mis-taps | Add spacing | S |

Parity with the Filament and Blade originals: the originals are not on this branch, so a side by side comparison was not done here (Unverified: compare with `play`). Every spec screen has a React version, with the gaps listed above (sheet contact, owner and same time notes, bulk reject, toolbar entry, dependent fields, detail badge, legend, `.ics`, six box OTP).

### Spec drift and conformance findings

| ID | Severity | Area | Finding | Evidence (file:line or output) | Impact | Recommended fix | Effort |
|---|---|---|---|---|---|---|---|
| SC-01 | Low | Calendar | No `.ics` download; only Google. Removed on purpose in `66aab1b0b` (2026-10-31); spec 5.7.2 and 13.5 still require it | `routes/booking.php:78`; `lib/booking/mobile.test.ts:83-88` | Apple and Outlook users add by hand | Amend the spec (Q5) | S |
| SC-02 | Low | Manage link | An accepted link closes 7 days after the appointment ends; spec 13.3 says no end date | `BookingManageLinkService.php:137-144`; `config/booking.php:127` | Patients lose the record after a week | Decide (Q6) | S |
| SC-03 | Low | Manage link | Token is derived (HMAC of the uuid), not random as spec 13.2 says. Secrecy rests on `BOOKING_MANAGE_TOKEN_KEY`; rotating it breaks sent links | `BookingTokenService.php:24-37` | Design note | Amend spec 13.2 | S |
| SC-04 | Low | Staging | No `LogMessageChannel` or `MESSAGE_CHANNEL=log` switch (spec 12.3); WhatsApp is Meta only behind `GuardedMessageChannel` | grep of `app/` and `config/`; `AutomationServiceProvider.php:23` | The spec's staging dry run path does not exist. Unverified whether the guarded channel covers staging | Amend spec or add the log channel | M |
| SC-05 | Low | Framework | Spec 4, 5, 7.3, 10.1 and 20.7 describe Blade, Livewire and Filament; the branch is a React port | `router.tsx:66`; `SpaHost.php:16` | Spec drift | Amend spec for the port | S |
| SC-06 | Low | Architecture | Three interfaces with one implementation each remain, against rule 2.8 ("I* only for polymorphic drivers") | `BookingServiceProvider.php:47-53` | Rule not followed | Drop them or record why | M |
| SC-07 | Low | Undocumented | Behaviour not in the spec: holder change feature, extra audit events (`confirmation_whatsapp_failed`, `holder_changed`), extra notices (expiring, expired, confirmation failed), max 6 working ranges a day, mobile only phones, `manage_per_ip_per_minute` | `AuditActionCatalog.php:41,47`; `BookingTherapistNotifier.php:95-146`; `SaveWorkingHoursAction.php:22`; `BookingPhoneService.php:93-94`; `config/booking.php:197` | Reviewers cannot check intent | Add to the spec | S |
| SC-08 | Low | OTP | The masked candidate list, "Verify by code instead" and "Someone new" of spec 7.4.4 are not built (OTP is off by default) | grep of `app/`, `resources/js/spa`, `lang/` | Gap when OTP is turned on | Build or defer in the spec | L |
| SC-09 | Low | Comments | A doc comment still says "3 per IP per day" | `CreateBookingRequestAction.php:55` | Misleading | Fix the comment | S |
| SC-10 | Low | Spec | Spec 2.6 lists only three accept outcomes, but 11.1 and the code offer "Restore old file" | `BookingPatientResolver.php:231-242` | Spec contradicts itself | Amend 2.6 | S |

## 11. Open questions for Najdi

Each has a recommended answer.

1. **Which spec is the source of truth?** The brief says v1.2. The code follows v1.7, which exists only on `play`. Recommendation: v1.7. Copy `docs/najdi/specs/online-booking-spec.md` and the booking audits from `play` onto `work/from-play`, then apply the spec amendments listed in this file (SC and DM rows) in one docs change.
2. **Keep OTP off by default?** With OTP off, phone ownership is never proven, which drives SE-01, SE-02 and SE-04. Recommendation: turn OTP on for new patients at launch (the Meta `verification_code` template and the production allowlist guard already exist). If cost is the worry, keep it off but ship the SE-01 and SE-02 fixes first.
3. **Per IP limits (30, 90, 30, 180, 240) vs spec (10, 30, 10, 60, 120)?** Raised for carrier NAT. Recommendation: keep the looser submit and slot limits, but put file match misses per IP back to 10, and add a per IP cap on live pending requests (3). Update spec 15.2 in the same change.
4. **How should the link pause count?** Recommendation: count only verified pending requests when OTP is on. With OTP off, count at most 3 per IP hash toward the 30.
5. **`.ics` download:** removed on 2026-10-31. Recommendation: keep it removed (Google plus "copy link" covers most patients) and amend spec 5.7.2 and 13.5.
6. **Accepted manage link lifetime:** code closes it 7 days after the end; spec says no end date. Recommendation: keep the 7 day close (less exposure for an unauthenticated link) and amend spec 13.3.
7. **Therapist email and notice language:** app locale today. Recommendation: store the therapist's panel language when they switch it, and use it for booking emails and notices.
8. **Purge while booking is off:** Recommendation: always run the purge and the OTP cleanup, whatever the flag.
9. **Manual appointments and the booking lock:** Recommendation: take the same advisory lock in manual create and update. It costs one statement and closes LG-01.
10. **Strict DDD rule 2.8:** three single implementation interfaces remain. Recommendation: keep them only if a fake is used in tests; otherwise remove them in a later cleanup.
11. **Reminder window rule:** the brief still describes `sendNowAndMarkSent()`, which spec v1.6 removed. Recommendation: confirm the v1.6 decision stands (booking arms the normal reminder) and drop the rule from future briefs.
12. **`booking_confirmed` and the patient reminder opt out:** Recommendation: respect the opt out, because the message is not required to complete the booking.
13. **Accepted requests keep name and phone forever:** Recommendation: purge them 30 days after the appointment ends, since the appointment and patient rows already hold that data.

## 12. Proposed Phase 2 plan

Small, ordered tasks. "Data risk" is the risk to existing rows.

### Must fix before launch

| # | Task | Files | Tests added | Data risk |
|---|---|---|---|---|
| M1 | Show phone, WhatsApp and Call on sheet rows (UX-01) | `resources/js/spa/pages/physio/AppointmentsPage.tsx`, `resources/js/spa/lib/api/physio/appointments.ts` | `AppointmentsPage.test.tsx` row renders phone and both links | None |
| M2 | Accept dialog name, relationship and note fields (UX-02) | same two files, physio lang parts en and ar | `AppointmentsPage.test.tsx` dependent accept payload; Pest accept as dependent through the API | None |
| M3 | Owner file hint and same time note on sheet rows (UX-04) | same files, `resources/lang-parts/{en,ar}/physio/appointments.php` | React test for both notes | None |
| M4 | Decoy manage link answers like a real pending link (SE-01) | `BookingManageController.php`, `BookingManageLinkService.php`, `BookingTokenService.php` | Pest: decoy and real pending link give the same status and screen shape | None |
| M5 | Pause flood fix: per IP live pending cap and pause counting rule (SE-02, Q4) | `BookingLinkPause.php`, `BookingRequestRepository.php`, `CreateBookingRequestAction.php`, `config/booking.php` | Pest: one IP cannot pause a link; many IPs still can | None |
| M6 | Bulk reject in the sheet (UX-05) | `AppointmentsPage.tsx`, `appointments.ts` | React test for select all and reject selected | None |
| M7 | Purge runs whatever the flag (SE-06) | `PurgeBookingRequestDataJob.php` | Pest: purge runs with `booking.enabled` false | Nulls name and phone on final requests older than 30 days, which is the intended retention |
| M8 | Make the booking test set green: fix the stale queue test and the flaky `961` check (TS-03, TS-04) | `BookingOtpDeliveryTest.php`, `ManageLinkTest.php` | n/a | None |
| M9 | Parallel concurrency tests (TS-01) | new `tests/Feature/Domains/Booking/BookingConcurrencyTest.php` | direct confirm cap 1 and 3, pending cap 1 and 3, mixed, two accepts | Test DB only |
| M10 | Decide Q2 and Q3, then set OTP and the per IP limits in config and the spec together (SE-03, SE-07) | `config/booking.php`, `.env.example`, spec 7.4 and 15.2 | existing limit tests updated to the new numbers | None |

### Should fix

| # | Task | Files | Tests added | Data risk |
|---|---|---|---|---|
| S1 | Sheet per row cost: share one availability context per location and date, batch strikes and owner lookups (PF-01) | `BookingRequestSheetService.php`, `AvailabilityService.php` | Pest query count assertion for 30 rows | None |
| S2 | Toolbar "Booking requests" button with count, detail modal badge, legend (UX-03, UX-06, UX-10) | `AppointmentsPage.tsx`, `AppointmentDetailModal.tsx` | React tests | None |
| S3 | Therapist locale for emails and notices (UX-07, Q7) | new migration adding a locale column on `users` or `therapist_profiles`, `BookingTherapistNotifier.php`, panel locale toggle | Pest: Arabic therapist gets Arabic mail | Additive nullable column |
| S4 | Zone label on next-available lines and in therapist mail (UX-08, UX-20) | `LandingScreen.php`, `LocationScreen.php`, `BookingNextAvailable.php`, `BookingTherapistMail.tsx` | Pest screen payload test | None |
| S5 | File number copy button on the physio profile (UX-09) | `PatientProfilePage.tsx` | React test | None |
| S6 | Atomic file match spend and OTP send counters (SE-05, SE-08, LG-12) | `BookingRateLimits.php`, `SubmitBookingDetailsAction.php`, `BookingOtpService.php` | Pest: parallel misses never pass the cap | None |
| S7 | Same answer and same work for every unproven limit answer (SE-04) | `CreateBookingRequestAction.php` | Pest: blocked, upcoming and pending answers identical | None |
| S8 | Render the honeypot input (SE-09) | `DetailsScreen.tsx`, `ReviewScreen.tsx` | React test that the hidden input exists | None |
| S9 | Missing edge case tests 1b, 8, 9, 29, 34 (TS-02) | `tests/Feature/Domains/Booking/*` | 5 tests | Test DB only |
| S10 | Feature flag gaps: strikes GET route and three jobs (LG-19, LG-20) | `routes/api.php`, three job files | Pest flag off tests | None |
| S11 | Manual appointments take the booking lock (LG-01, Q9) | `AppointmentService.php` | Pest: manual create waits for the lock | None |
| S12 | `$hidden` on `BookingRequest`; holder fields out of `$fillable` (DM-01, DM-02) | `BookingRequest.php`, `SyncBookingHolderAction.php` | Pest: `toArray()` hides PII | None |
| S13 | Plain phone out of the session, or session encryption on (SE-10) | `BookingFlowState.php`, `BookingOtpService.php` | Pest session content test | Existing sessions expire naturally |
| S14 | Spec update to v1.7 reality in one docs change (Q1, DM-05, SC rows) | `docs/najdi/specs/online-booking-spec.md` | n/a | None |

### Nice to have

| # | Task | Files | Tests added | Data risk |
|---|---|---|---|---|
| N1 | Lighter first paint for the booking page (PF-02) | `vite.config.js`, `resources/js/spa/main.tsx`, `booking.css` | bundle size budget check | None |
| N2 | Purge index, OTP `created_at` index, purge loop (PF-03, PF-05) | new additive migration, `PurgeBookingRequestDataAction.php` | Pest purge drains more than 500 | Additive indexes |
| N3 | `upper(file_no)` expression index (PF-04) | new additive migration | none | Additive index |
| N4 | Unique `users.phone_normalized` after a backfill (LG-07) | migration with backfill, `BookingPatientResolver.php` | Pest race test | Backfill touches `users`; run a duplicate count first |
| N5 | CHECK constraints for slug mode, source and actor type (DM-03) | additive migration | Pest constraint tests | Fails if bad values already exist; count first |
| N6 | Six box OTP input (UX-12) | `CodeScreen.tsx` | React test | None |
| N7 | Dead end pages get a next step (UX-11) | `StatusScreen.tsx`, `ManageScreen.tsx` | React test | None |
| N8 | One numeral system on Arabic booking pages (UX-21) | `lib/booking/*` formatters | React test | None |
| N9 | Small cleanups: intake leftovers, token regex, stale comment, duplicate X-Frame-Options, LogRedactor pattern, Turnstile IP hashing (LG-17, LG-22, SC-09, SE-19, SE-12, SE-11) | as listed in each row | small unit tests | None |
| N10 | Remaining Low rows (LG-02 to LG-16, LG-18, LG-21, SE-13 to SE-18, UX-13 to UX-19, UX-22, SC-02 to SC-08, SC-10) after the decisions in section 11 | as listed in each row | per row | None |
