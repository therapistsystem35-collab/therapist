# Online Booking: Status Audit

Date: 2026-10-03. Branch audited: `booking-appointment` (HEAD `8fa1e91a`). Spec: `docs/najdi/specs/online-booking-spec.md` v1.1. Read only audit, no code changed.

## 1. Summary

T1 to T4 are built, committed, and pushed. Local and origin are in sync, and the working tree is clean. Nothing from T5 onward exists in code: no public route, no Blade page, no request creation, no accept or reject, no notifications beyond the OTP, no manage link, no expiry or purge jobs, no strikes recording, no portal booking, no intake. T6 has no code in this tree (no commit, no uncommitted file, no stash), so the T6 prompt handoff has produced nothing here yet. The 361 booking tests pass on both runs. The one WhatsApp template wired is the new dedicated booking OTP template (English and Arabic SIDs in config), not the password reset one, but both env values are empty in `.env.example` and Meta approval is the open dependency. One branch hygiene issue: commit `8fa1e91a` (admin analytics overhaul) sits on this branch and is unrelated to booking.

| Task | Scope | Status |
|---|---|---|
| T0 | Recon | DONE, but the recon file `docs/najdi/audits/online-booking-recon.md` is not in the repo or git history |
| T1 | Data model and foundations | DONE |
| T2 | Booking tab UI | DONE, one deliberate deferral to T7 (section 5.4.2 bulk reject) |
| T3 | Availability engine | DONE |
| T4 | Phone, OTP, anti abuse | DONE for the backend. Nothing calls the OTP verify action yet; no UI |
| T5 | Public booking flow | NOT STARTED |
| T6 | Request creation | NOT STARTED |
| T7 | Pending sheet and accept | NOT STARTED (policy is a deny-by-default stub) |
| T8 | Notifications | NOT STARTED (the `LogMessageChannel` part was delivered in T4) |
| T9 | Manage link | NOT STARTED |
| T10 | Jobs | NOT STARTED |
| T11 | Strikes | NOT STARTED (read side exists, see T4) |
| T12 | Patient portal booking | NOT STARTED |
| T13 | Intake step | NOT STARTED |
| T14 | Hardening | NOT STARTED |

## 2. Git state

Branch at start and at end of the audit: `booking-appointment`.

Commits from the branch point with `dev` (merge base `442cb3a9`), oldest first:

| Commit | Tag | Subject |
|---|---|---|
| `5eb77ae6` | T1 | data model and foundations |
| `e56fda29` | T1 fix | `booking_requests.therapist_location_id` is SET NULL, not CASCADE |
| `590756b6` | T1 style | remove unused import in BookingBlockFactory |
| `e35d222a` | merge | Merge origin/dev into booking-appointment |
| `01627b63` | T2 and T3 | booking settings tab and availability engine (one commit) |
| `cd5e3b12` | T4 | phone validation, WhatsApp OTP and anti abuse |
| `8fa1e91a` | not booking | overhaul analytics page |

1. `git status`: clean, no uncommitted or untracked booking work.
2. Local vs `origin/booking-appointment`: 0 ahead, 0 behind. In sync.
3. Stash list: 20 entries, none with "booking" in the message. `stash@{2}` ("play: clinic location settings WIP, parked for analytics block A") concerns locations but is analytics related by its own message. I did not inspect stash contents, per the rules.
4. Correction to the last known state: T1 to T4 committed and pushed is confirmed. The T6 prompt handoff cannot be confirmed from code.
5. Observation: `8fa1e91a` brings admin analytics files (`app/Filament/Admin/Pages/Analytics.php`, analytics migrations `2026_10_03_000011_create_admin_analytics_daily_snapshots_table` and `..._000012_add_admin_analytics_step_one_indexes`, exports, tests) onto the booking branch. Two migrations share the number `2026_10_03_000011` (the booking `actor_type` one and the analytics one). Ordering is by full filename, so it runs, and migrate:status shows nothing pending, but it is worth knowing about.
6. A copy of the spec also exists at `.worktrees/play-analytics/docs/najdi/specs/online-booking-spec.md`, outside the branch.

## 3. Task by task findings

### T0 Recon
Status: DONE in practice, evidence missing. The spec header points to `docs/najdi/audits/online-booking-recon.md`. That file is not in the working tree and `git log --all` finds no history for it. Only `online-booking-t2-recon.md` exists. Decide whether to restore the T0 recon.

### T1 Data model and foundations
Status: DONE.
Evidence:
1. Migrations `2026_10_03_000001` to `000009` create `booking_settings`, `booking_slug_history`, `booking_location_settings`, `booking_working_hours`, `booking_blocks`, `booking_requests`, `booking_strikes`, `booking_blocklist`, `booking_otps`. `000010` adds `appointment_schedules.source`. `000011` adds `audit_logs.actor_type`. All match spec 16 and 16.9. The precondition migration `2026_09_29_000001` is present and run.
2. Models in `app/Domains/Booking/Models/` (nine, one per table), factories for all nine, plus `TherapistLocationFactory`.
3. Enums: `BookingRequestStatus` (with `canTransitionTo()`), `ApprovalMode`, `BookingRequestSource`, `BookingPatientType`; `AppointmentSource` in Appointments; `AuditActorType` in Core Audit.
4. `config/booking.php` with `BOOKING_ENABLED` default false, `BookingServiceProvider` registered in `bootstrap/providers.php`.
5. Tests: `BookingMigrationSafetyTest`, `BookingSchemaConstraintTest`, `BookingModelRelationsTest`, `BookingRequestEncryptionTest`, `AppointmentSourcePlumbingTest`, `AuditActorTypeTest`, `BookingRequestStatusTest`.
Gaps: none found against section 24 T1.
Deviations: `therapist_location_id` on requests is SET NULL per spec 16.5 and changelog 14. Intentional, commit `e56fda29`.

### T2 Booking tab UI
Status: DONE with one deferral.
Evidence: `app/Filament/Physio/Livewire/PhysioSettingsBookingTab.php` and its Blade view, `app/Filament/Physio/Pages/Settings.php` (tab visible only when `booking.enabled`), `public/css/filament/Physio/Pages/booking-settings.css`. Actions: `UpdateBookingSettingsAction`, `SaveLocationSettingsAction`, `SaveWorkingHoursAction`, `CreateBookingBlockAction`, `DeleteBookingBlockAction`, `ChangeBookingSlugAction`, `ResetBookingLinkAction`. Services: `BookingSetupService`, `BookingSlugService`, `BookingBlockValidator`, `BookingBlockImpactService`, `BookingLocationGuard`. Repositories for settings, location settings, hours, blocks, slugs. Tests: `BookingSettingsTabTest`, `BookingSettingsActionsTest`, `BookingHoursAndBlocksTest`, `BookingSlugActionsTest`.
Gaps:
1. Spec 5.4.2 and edge 7: block over days with pending requests should offer "Reject all with message" or "Keep them". The tab offers only "Keep them". Marked `TODO(T7)` at `PhysioSettingsBookingTab.php:250`. Intentional, needs request rejection which does not exist yet.
2. Spec 5.4.5 conflict flagging for soft deleted or un-offered locations needs the pending sheet (T7).
Deviations: none found.

### T3 Availability engine
Status: DONE.
Evidence: `app/Domains/Booking/Services/AvailabilityService.php` (514 lines) behind `IAvailabilityService`, `BookingOccupancyRepository`, `SlotData`, `SlotQueryData`, `AvailabilityContext`, `AvailabilityDiagnostics`, diagnostic command `app/Console/Commands/BookingSlotsCommand.php`. Covers all nine conditions of spec 6.1: flag and subscription lockout, offered location, horizon, minimum notice, working range with buffer, blocks, cross location busy time including private appointments and holds, capacity peak occupancy at every moment (`peakOccupancy`), daily cap. Uses `IAppointmentClock` for DST (`isNonexistentLocal`). Tests: `AvailabilityRulesTest` (30), `AvailabilityTimeTest` (7), `AvailabilityContractTest` (9).
Gaps: none against section 6. Note it counts holds from `booking_requests`, which nothing creates yet, so hold behavior is tested with factories only.

### T4 Phone, OTP and anti abuse
Status: DONE for the backend; not reachable by any user yet.
Evidence: `BookingPhoneService`, `BookingOtpService`, `SendBookingOtpAction`, `VerifyBookingOtpAction`, `SendBookingOtpJob`, `BookingOtpTemplate`, `BookingRateLimits`, `BookingOtpRepository`, `StrikeRepository`, `BlocklistRepository`, `LogMessageChannel` (`app/Domains/Automation/Channels/`), `AutomationServiceProvider` binding by `MESSAGE_CHANNEL` (refuses `log` in production), `messages` log channel. Tests: `BookingPhoneServiceTest`, `BookingOtpSendTest`, `BookingOtpVerifyTest`, `BookingOtpDeliveryTest`.
Gaps:
1. `VerifyBookingOtpAction` is not referenced anywhere outside itself (only tests exercise the service). Expected until T5.
2. `StrikeRepository` and `BlocklistRepository` are read only stubs (`countFor`, `isBlocked`). Recording and removing strikes, block and unblock actions are T11.
3. Spec 15.2 "global per link: paused at 30 pending" does not exist (belongs with T6).
4. `BookingRateLimits::attemptSlots()` and `attemptSubmit()` are defined but unused until T5 and T6.
Deviations: Lebanese mobile override. libphonenumber rejects most of the 78 range, so `BookingPhoneService` falls back to the project's own rule (`7[01689]`, `81`, `03`) with the same E.164 and hash. Documented in code comments, intentional.

### T5 Public booking flow: NOT STARTED
No route in `routes/*.php` mentions booking. No `/book/{slug}` or `/booking/{token}`. No Blade views for patients. `BookingLinkBuilder` only formats the URL and says the route arrives in T5. Slug redirect and dead-link behavior exists at the data level only.

### T6 Request creation: NOT STARTED
Missing: `CreateBookingRequestAction`, `CreateBookingRequestData`, `BookingRequestRepository`, `BookingLimitService`, `BookingLockService`, `BookingTokenService` (named in the provider docblock, not built), idempotency handling, manage token generation. There is no `pg_advisory_xact_lock` anywhere in `app/Domains/Booking`. Spec rule 2.3 (locked transaction) is therefore unimplemented, and the concurrency tests of spec 22.3 do not exist.

### T7 Pending sheet and accept: NOT STARTED
`BookingRequestPolicy` is a deny-by-default stub. No Livewire sheet, no accept or reject actions, no calendar placeholders, no capacity warning in the manual booking modal (`AppointmentService` and the Appointments page have no booking references).

### T8 Notifications: NOT STARTED
Not built: `WhatsAppVariableSanitizer` (`app/Domains/Automation/Support/` has only `ActivationWhatsAppVariables` and `PortalPasswordGenerator`), `BookingNotificationService`, templates for request received, therapist alert, accepted, rejected, `AppointmentReminderService::sendNowAndMarkSent()` and the read only send time method. Delivered early: `LogMessageChannel` (spec 12.3).

### T9 Manage link: NOT STARTED
No token service, page, patient cancel action, or `CancelAppointmentByPatientAction`. `clearJobIdUnlessClaimed()` exists in `AppointmentReminderRepository` and is used by `RearmTherapistUpcomingRemindersAction`, but the spec 13.8 change (use it in the cancel path, therapist path included) was not made.

### T10 Jobs: NOT STARTED
No `ExpireBookingRequestsJob` or `PurgeBookingRequestDataJob`. `routes/console.php` has no booking schedule entry (the one booking-branch change there is the analytics snapshot).

### T11 Strikes: NOT STARTED
No status changed event listener, no `SyncStrikeForAppointmentAction`, `ResetStrikesAction`, `BlockPhoneAction`, `UnblockPhoneAction`. The OTP service already reads strikes and blocklist.

### T12, T13, T14: NOT STARTED
No portal "Book appointment" page, no intake step or mapping on accept, no Arabic or RTL pass for booking pages (the booking tab has no RTL requirement).

## 4. Area checklist

| # | Area | Status | Notes |
|---|---|---|---|
| 1 | Data model | DONE | All nine tables plus `source` and `actor_type`. All migrations ran: `migrate:status` shows zero pending on both the container default DB and `therapist_testing_booking`. Casts and encryption tested (`BookingRequestEncryptionTest`). Therapist FK is `users.id`. Spec 16.1 names the settings table `booking_settings`; there is no separate "booking_location_settings" mismatch, that table exists too |
| 2 | Therapist settings | DONE | Hours, blocks, per location offered and capacity, approval mode, all in the tab. Missing: bulk reject on block (T7) |
| 3 | Availability engine | DONE | Capacity at every moment, location rules, blocks, appointments from `appointment_schedules`, practice zone via `IAppointmentClock`. Zone change test keeps wall clock times |
| 4 | Phone, OTP, anti abuse | PARTIAL | Normalization (including LB 78 and 81), HMAC hash, OTP hashed, 5 minute expiry, 5 attempts, 60 s cooldown, 3 per phone and 10 per IP per hour, Turnstile, honeypot all built and tested. Strike recording and blocklist management not built (T11). Submit limits are built (see spec 15.2; they count created bookings, plus an attempts cap) |
| 5 | WhatsApp OTP template | DONE in code, not live | Dedicated `whatsapp_booking_otp_template_en` and `_ar` in `config/services.php`, env `TWILIO_WHATSAPP_BOOKING_OTP_TEMPLATE_SID_EN` and `_AR`. Test asserts the password reset template is never used. Both env values are empty in `.env.example`. I did not read the real `.env`. If a SID is missing the OTP is not sent and a system error is reported once per hour. **Flag: until Meta approves the Authentication templates and the SIDs are set, production OTP cannot send. Staging uses `MESSAGE_CHANNEL=log`.** The old `TWILIO_WHATSAPP_OTP_TEMPLATE_SID` (password reset) still exists for its own flow and is not used by booking |
| 6 | Request creation (T6) | NOT STARTED | No Action, Service, Repository, DTO, lock, limits, idempotency |
| 7 | Public page (T5) | NOT STARTED | Nothing |
| 8 | Therapist review | NOT STARTED | Policy stub only |
| 9 | Reminders interplay | NOT STARTED | No accept path exists, so no interplay to check. `sendNowAndMarkSent()` absent |
| 10 | Auto complete, no Unconfirmed | OK so far | Booking added no appointment status. `AppointmentStatus` untouched. Auto complete untouched. Only `source` added, immutability tested in `AppointmentSourcePlumbingTest` |
| 11 | Audit and actor tracking | PARTIAL | `audit_logs.actor_type`, `AuditActorType`, `WritesBookingAudit`, catalog and presenters exist for the five settings events (`booking_settings.updated`, `booking_link.*`, `booking_block.*`). The 14 request, strike, blocklist and appointment events do not exist yet. Presenter redaction of phone fields not yet needed |
| 12 | Expiry and cleanup | NOT STARTED | No jobs, no scheduler entries |
| 13 | Edge cases | See section 5 | |

## 5. Edge case coverage

COVERED means a named test. CODE ONLY means handled but not tested. OPEN means not built. "Partial" notes say which half.

| # | Case | Status | Evidence |
|---|---|---|---|
| 1 | Same slot at same moment | OPEN | No lock, no submit |
| 1b | Capacity lowered below existing | OPEN (engine half COVERED) | Engine treats over capacity as full: `treats existing overlaps as full...` (edge 37). Conflict flag in sheet is T7 |
| 1c | Partial overlaps at capacity 2 | COVERED | `counts capacity at every moment, not at the start time (edge 1c)` |
| 1d | Location change clears time | OPEN | No UI |
| 1e | Tampered location id | OPEN (settings half CODE ONLY) | `BookingLocationGuard` protects settings writes. No public endpoint |
| 1f | Booked at A, slot at B | COVERED | `blocks a time at B when the therapist is booked at A...` |
| 2 | Double submit | OPEN | |
| 3 | Manual appointment fills capacity | OPEN | |
| 4 | Accept after slot time | OPEN | |
| 5 | Accept twice | OPEN | |
| 6 | Accept vs expiry | OPEN | |
| 7 | Block over pending requests | OPEN | Only "Keep them" exists, TODO(T7) |
| 8 | Hours changed after requests | OPEN | |
| 9 | Location removed with pending | OPEN | |
| 10 | Locked out with pending | OPEN (engine half CODE ONLY) | Engine returns nothing when locked out. Void sweep absent |
| 11 | Booking disabled with pending | OPEN | Page closed half is covered by `returns empty results and never throws when booking is closed` |
| 12 | Practice zone changed | COVERED | `keeps wall clock results after a practice zone change and relabels the zone` |
| 13 | DST gap or overlap | COVERED | `AvailabilityTimeTest` (edge 13 tests) |
| 14 | Family shares a phone | OPEN | `findPhoneOwner` exists, no identity step |
| 15 | Number changed | OPEN | |
| 16 | New patient, phone has owner | OPEN | `findPhoneOwner` only |
| 17 | Returning to new mid flow | OPEN | |
| 18 | Slot fits returning only | COVERED | `shows a slot that only fits the returning length... (edge 18)` |
| 19 | OTP not delivered | CODE ONLY | Cooldown and resend limits tested; clinic phone fallback needs UI |
| 20 | OTP pumping | COVERED | Country allowlist, Turnstile, phone and IP limit tests |
| 21 | Upcoming appointment limit | OPEN | No `BookingLimitService` |
| 22 | Strike or blocklist | COVERED at OTP step only | `returns blocked for a blocklisted phone`, `returns blocked once strikes reach...`. Submit step OPEN |
| 23 | Cancel inside cutoff | OPEN | |
| 24 | Manage link after appointment | OPEN | |
| 25 | Old slug redirect | COVERED at data layer | `BookingSlugActionsTest`. No route, so no 301 yet |
| 26 | Old slug after reset | COVERED at data layer | Same. No "link no longer active" page |
| 27 | Accept inside reminder window | OPEN | |
| 28 | Accept outside window | OPEN | |
| 29 | WhatsApp fails after accept | OPEN | OTP job retry and `failed_jobs` is tested only for the OTP |
| 30 | Therapist no WhatsApp number | CODE ONLY | Tab sets `phoneMissing` warning (`PhysioSettingsBookingTab.php`). I did not confirm a test asserts it |
| 31 | Daily cap and holds released | COVERED | `closes the day at the daily cap and reopens it as soon as a hold is released (edge 31)` |
| 32 | Minor | OPEN | |
| 33 | Flood pause at 30 | OPEN | |
| 34 | Portal, booking disabled | OPEN | |
| 35 | Chosen patient soft deleted | OPEN | |
| 36 | Plan patient limit | OPEN | |
| 37 | Pre existing overlaps | COVERED | `treats existing overlaps as full without throwing or writing (edge 37)` |
| 38 | Cancel vs reminder race | OPEN | |
| 39 | Appointment hard deleted | CODE ONLY | FK `ON DELETE SET NULL` in migration. Schema tests exist but I did not confirm this case by name |
| 40 | Late missed mark, no strike | OPEN | |

Tally: 9 COVERED (1c, 1f, 12, 13, 18, 20, 31, 37, plus 22 and 25 and 26 at partial scope), 3 CODE ONLY (19, 30, 39), rest OPEN.

## 6. Test results

Command, run twice, inside `myproject-app-1`:
`PEST_DB_DATABASE=therapist_testing_booking php artisan test tests/Feature/Domains/Booking tests/Unit/Domains/Booking --compact`

| Run | Passed | Failed | Skipped | Assertions |
|---|---|---|---|---|
| 1 | 361 | 0 | 0 | 1676 |
| 2 | 361 | 0 | 0 | 1676 |

Counts match. Tests that use the word booking elsewhere (`PatientProfileBookingTest`, `PatientSubjectiveInfoBookingTest`) belong to the older manual booking modal and were not run. `PatientProfilePageTest` line 368 was ignored as instructed.

Test files and what they cover (test counts from `it(` and `test(` calls):

| File | Tests | Covers |
|---|---|---|
| `AppointmentSourcePlumbingTest` | 8 | `source` column, default, immutability on update |
| `AuditActorTypeTest` | 6 | `actor_type` on audit logs, old callers unchanged |
| `AvailabilityContractTest` | 9 | Public API of the engine, next slots, dates, query count |
| `AvailabilityRulesTest` | 30 | Ranges, steps, notice, horizon, blocks, capacity, cross location, holds, daily cap |
| `AvailabilityTimeTest` | 7 | DST gap and overlap, zone change, notice zone |
| `BookingHoursAndBlocksTest` | 22 | Hours and block validation and actions |
| `BookingMigrationSafetyTest` | 6 | Additive migrations, existing rows untouched |
| `BookingModelRelationsTest` | 20 | Relations, scopes |
| `BookingOtpDeliveryTest` | 11 | Job send, retry, failure scrubbing, template choice |
| `BookingOtpSendTest` | 16 | Send action, honeypot, Turnstile, limits, blocked |
| `BookingOtpVerifyTest` | 9 | Verify, attempts, expiry, verified session |
| `BookingPhoneServiceTest` | 12 | Parsing, allowlist, 78 and 81, hash |
| `BookingRequestEncryptionTest` | 7 | Encrypted round trip on request columns |
| `BookingSchemaConstraintTest` | 23 | Checks, uniques, FKs |
| `BookingSettingsActionsTest` | 16 | Settings and location settings actions |
| `BookingSettingsTabTest` | 14 | Tab rendering and flag gating |
| `BookingSlugActionsTest` | 16 | Slug change, reset, history |
| `Unit/.../BookingRequestStatusTest` | 8 | Transition table |

Spec 22 required tests that do not exist yet:
1. Concurrency test with `pg_advisory_xact_lock` and parallel submits (capacity 1 and 3).
2. Multi location tests for tampered id and location change reset (public flow).
3. Time travel tests for expiry job, response window, slot start expiry, void sweep, strike window.
4. Reminder window tests (relative and fixed, inside, outside, boundary, disabled, no duplicate).
5. Security tests: enumeration identical responses on the page, token scope, cross therapist access.
6. Encrypted round trip for intake copied into `patients`.
7. Existing data safety: returning and linked patients never modified by accept.
8. A feature test for every row of section 19 not listed as COVERED above.

Note on environment: `php artisan migrate:status` was run twice, read only. The container default database is `therapist` (the dev database), so one run read its `migrations` table. Nothing was written. The second run used `therapist_testing_booking`.

## 7. Blockers and external dependencies

1. Meta business verification and approval of WhatsApp templates. Needed: Authentication templates for OTP (English and Arabic, SIDs go into `TWILIO_WHATSAPP_BOOKING_OTP_TEMPLATE_SID_EN` and `_AR`), plus Utility templates still to be written: `booking_request_received`, `therapist_booking_request`, `booking_accepted`, `booking_rejected`, `therapist_booking_cancelled`. The OTP template category and the Arabic template are separate approvals.
2. `BOOKING_PHONE_HASH_KEY` must be set in every environment that enables booking. No fallback key exists on purpose; hashing throws without it.
3. `BOOKING_ENABLED=true` and `MESSAGE_CHANNEL=log` on staging only. `MESSAGE_CHANNEL=log` is refused in production.
4. Cloudflare Turnstile keys already exist for other flows; reuse assumed, not verified in this audit.
5. Production migrations run manually over SSH (spec 16.9). Booking migrations are not yet in production.
6. Redis-backed rate limiting (`CACHE_STORE=redis`) is required for the limits to hold across servers.
7. Missing T0 recon document, and an unrelated analytics commit on the branch, both need an owner decision before the branch is ever released.

## 8. Recommended next task and ordered remaining work

Recommendation: T6 (request creation), before T5. Reasons: it is the correctness core (advisory lock, capacity re-check, limits, idempotency, hold), the spec's own gate for it is concurrency tests, and T5 should call a finished submit rather than invent one. T4 already supplies phone, OTP, and rate limit primitives, and T3 already counts holds. Note the spec's delivery table lists T5 before T6, so this follows the user's stated order and is a deliberate reorder.

Ordered remaining work:
1. T6: `BookingLockService`, `CreateBookingRequestAction`, `CreateBookingRequestData`, `BookingRequestRepository`, `BookingLimitService`, `BookingTokenService`, idempotency, flood pause, `booking_request.created` audit, concurrency tests.
2. T5: public routes, slug 301 and dead page, landing, location, date and time, phone and OTP, identity, review, submit, request sent page; `noindex`, RTL, mobile.
3. T7: pending sheet, accept (patient resolution, plan limit, soft deleted patient), reject, bulk reject, conflict flags, calendar placeholders, manual modal capacity warning, real policy, block over pending "Reject all" option, in-app notification.
4. T8: `WhatsAppVariableSanitizer` extraction, notification service, templates, reminder window rule, `sendNowAndMarkSent()`, read only send time method.
5. T9: manage link, patient cancel paths, `clearJobIdUnlessClaimed()` in the cancel path.
6. T10: expiry and void job, purge job, schedule entries.
7. T11: status changed event, strike sync, blocklist and reset actions, strike and blocklist audit events.
8. T12: portal booking page.
9. T13: intake step and mapping.
10. T14: full section 19 sweep, audit presenter coverage for all section 21 events, Arabic and RTL pass, staging QA.
11. Housekeeping: restore or recreate the T0 recon file, decide what to do about `8fa1e91a`.

## 9. Dead code and leftovers

Nothing was removed.

1. Not yet wired (expected, waiting on T5 to T7): `VerifyBookingOtpAction`, `BookingRateLimits::attemptSlots()` and `attemptSubmit()`, the three named limiters in `BookingServiceProvider` (no routes use them), `BookingRequestPolicy` (stub, nothing calls it), `BookingLinkBuilder` URL (route does not exist, so the link shown in the tab leads to a 404).
2. `StrikeRepository` and `BlocklistRepository` are partial stubs until T11.
3. `BookingServiceProvider` docblock names `BookingLimitService`, `BookingNotificationService`, `BookingTokenService`, `BookingLockService` as bound, but they are only planned.
4. Old branch name `feature/online-booking`: `docs/najdi/specs/online-booking-t1-manifest.md` line 5 ("awaiting STOP-gate runs on `feature/online-booking`") and a mention in `docs/najdi/audits/online-booking-t2-recon.md` line 16, which describes the rename. The spec itself was already corrected. Manifests T1 to T4 also say "Nothing is committed", which is now stale.
5. `app/Console/Commands/BookingSlotsCommand.php` is a diagnostic tool, marked "not for production", refuses to run in production. Intentional, but not in the spec.
6. `TODO(T7)` at `PhysioSettingsBookingTab.php:250`.
7. Duplicate migration number `2026_10_03_000011` (booking `actor_type` and analytics snapshots), caused by the analytics commit on this branch.
8. `.worktrees/play-analytics` holds a second copy of the spec; it may drift.
