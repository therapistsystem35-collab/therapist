# Online booking: review of the shared code changes

Review pass R2, 2026-10-04. Scope: every file outside `app/Domains/Booking` (and the booking views, lang and tests) that the overnight run (T5 to T14, commits eb17f5ae..b96b6d03) changed. For each item: what changed, why, the exact diff summary, the risk to existing behavior, and the test that proves existing behavior is unchanged. Tests named here were added or confirmed in this pass; new ones live in `tests/Feature/Domains/Booking/SharedChangesReviewTest.php`, `BookingFeatureFlagSurfacesTest.php`, `tests/Feature/Security/ApplySecurityHeadersTest.php` and `PestBookingScopeTest.php`.

Result in one line: one real problem found and fixed (item 4: a failure to build the strike listener could turn a finished status change into an error), one config problem fixed (item 9: the default run included the Concurrency suite, which only runs on the booking database), nothing had to be reverted.

## 1. Tracked and committed

- What: `git ls-files app/Domains/Booking/Services/BookingLockService.php` prints the path, so the lock service (new, untracked during T6B) is committed. Every path listed in every `docs/najdi/specs/online-booking-*manifest*.md` was checked with `git ls-files` and `git cat-file -e HEAD:path`.
- Result: everything is tracked. The only path missing from HEAD is `public/css/booking/booking.css`, which R1 deleted on purpose (the public pages moved to Tailwind). `git ls-files --others --exclude-standard` lists nothing untracked.
- Risk: none. Proof: the command output above, repeated in the final log entry.

## 2. BookingLockService still uses pg_advisory_xact_lock with the SQL derived key

`app/Domains/Booking/Services/BookingLockService.php:36`:

```php
DB::statement("SELECT pg_advisory_xact_lock(hashtext('booking_therapist:' || ?::text))", [$therapistId]);
```

- What changed since T6B: nothing in this file (R1 and R2 do not touch it). Key built in SQL, therapist id bound.
- Risk: none. Proof: `SharedChangesReviewTest` "still takes the lock with pg_advisory_xact_lock..." pins the exact statement, and `BookingLockServiceTest` plus the 12 Concurrency tests prove the behavior (re-run this pass: 12 passed with real processes, `-c phpunit.concurrency.xml`).

## 3. ApplySecurityHeaders: Referrer-Policy

- What: `app/Http/Middleware/ApplySecurityHeaders.php`, +4 -1. Before: `$response->headers->set('Referrer-Policy', 'strict-origin-when-cross-origin')` always, overwriting anything. After: the same value is set only `if (! $response->headers->has('Referrer-Policy'))`.
- Why: booking pages must send `no-referrer` (the manage link carries a secret, spec 13.7 and 15.4.8), and this middleware is appended globally so it runs after the page and used to overwrite it.
- Risk: the behavior differs only for a response that already carries a Referrer-Policy. Searching `app/` for the header name finds exactly two files: this middleware and `BookingPublicPage`. No vendor package in `vendor/` that handles responses sets it either (only `amphp/http` constants). So every other route gets the same header as before. A booking route that ends in an exception page (abort inside the controller) bypasses `BookingPublicPage`'s post step and gets the default policy, which is the previous behavior and a stricter-than-nothing value.
- Proof (all in `tests/Feature/Security/ApplySecurityHeadersTest.php`): the original test (default value on a plain response); "keeps strict-origin-when-cross-origin on every route that does not choose its own policy" requests every GET route of the application that has no parameters (more than 20) and asserts the exact old value on each; "gives error pages and flag-off booking routes the default policy, and only booking pages no-referrer" (404 page, booking routes with the flag off, and one `no-referrer` header, single value, with the flag on); "is the only code in the application that sets a Referrer-Policy before this middleware runs" pins the two files.

## 4. AppointmentRepository::updateStatus and the new event

- What: `app/Domains/Appointments/Repositories/AppointmentRepository.php`, new event `AppointmentStatusChanged` (new file, 25 lines) dispatched from `updateStatus()` with `DB::afterCommit(...)`. Listener `SyncBookingStrikeListener` (Booking domain) registered in `BookingServiceProvider`.
- Is it inside a transaction? `updateStatus` opens `DB::transaction`, and the dispatch is registered with `DB::afterCommit`, so it runs after the outermost commit (inside a caller's bigger transaction it waits for that commit). Proven by "dispatches the status event only after the outermost transaction commits".
- Queued? No. The listener is synchronous (not `ShouldQueue`, proven in the same test), so it runs in the request or job that changed the status, after the commit. It exits first on `config('booking.enabled')`. With the flag on it loads the appointment by primary key and returns at once unless the appointment came from online booking and has an accepted request.
- Could an existing path fail or slow down? Slow down: with the flag off, zero booking table queries; with the flag on and a manual appointment, zero booking table queries (one primary key read of the appointment, which is not a booking table). Both proven on the auto complete job path with a query listener. Fail: the listener already catches everything the strike action throws and reports it. **Real gap found and fixed:** building the listener (container resolution of its dependencies) happens outside that try/catch, so a failure there would have thrown out of the commit callback after the status was already saved, turning a successful status change (calendar drag, mark no show, auto complete job, cancel) into an error for the caller. Fixed in `updateStatus`: the dispatch is wrapped in `try { ... } catch (\Throwable $e) { report($e); }`. Diff: +9 -1 in the repository.
- Risk now: none beyond the one primary key read when the flag is on.
- Proof (`SharedChangesReviewTest`): the auto close job path with the flag off and with the flag on (status Completed, source System, no booking query); "never fails or undoes a status change when the strike sync throws" runs auto complete, cancel, mark no show and revert on online appointments whose strike repository throws; "never fails a status change even when the strike listener itself cannot be built" failed before the fix (proven by running it first) and passes after. The 513 existing Appointments unit and feature tests pass.

## 5. AppointmentService::create() and AuditLogService::log() optional parameters

- `AppointmentService::create(CreateAppointmentData $data, bool $bySystem = false)`: +49 -8 across the file (also see "Other shared changes"). With the default, `$actorId` is the therapist id exactly as before, the initial status source is `Therapist`, the audit call receives the therapist id, `actorType: null`, `withoutActor: false`, and `reminderService->arm(..., $actorId)` receives the therapist id. Only the booking direct confirm passes `true`.
- `AuditLogService::log(..., ?AuditActorType $actorType = null, bool $withoutActor = false)`: +5 -1. The new parameter is last and defaulted, so every positional or named caller compiles to the same call; `resolveActorId` still runs unless `withoutActor` is true.
- Callers: a source scan test asserts the only files that use `withoutActor:` or a second `create(..., true)` argument are inside `app/Domains/Booking/` or `AppointmentService` itself.
- Proof (`SharedChangesReviewTest`): "creates an appointment exactly as before when the caller passes no second argument" (status event source therapist and actor therapist, audit user id therapist, actor type null); "records the system as the actor only when bySystem is passed"; "keeps the audit log signature for old callers" (reflection on the parameter order and default, and an old style call resolves the signed in actor); "uses the new optional parameters only from the booking code and the one service method that defines them". Existing: `SharedCreateAndAuditTest`, `AppointmentServiceTest`, `AppointmentInterfaceTest`.

## 6. Manual booking modal capacity warning

- What: `ManagesAppointmentBooking` trait, +65 (public `$capacityWarning`, protected `$capacityConfirmed`, `saveAppointmentAnyway`, `dismissCapacityWarning`, `stopForCapacityWarning`, two call sites in `saveAppointment`, resets in the two client save entry points); `appointment-booking-modal.blade.php` +18 (the warning block, rendered only when `$capacityWarning` is set); `form-modal.css` +11 (`.tm-alert--warn`).
- Never a hard block: the warning stops one save and shows "Change the time" and "Save anyway". `saveAppointmentAnyway` sets `$capacityConfirmed` so the probe is skipped and the same draft saves. `dismissCapacityWarning` clears it. Nothing else reads the warning.
- Booking off: `BookingCapacityProbeService::probe` returns null at once when the flag is off or no location is given, and after one settings read when the therapist has booking disabled or the location is not offered. So for such a therapist the property stays null, the block is never rendered, and the first save saves. Nothing visible changes.
- Risk: one settings query per save for a therapist with the flag on and booking disabled. No query at all with the flag off.
- Proof: existing `ManualBookingCapacityWarningTest` (9 tests including "never blocks", "asks again for the next save after Save anyway", "stays silent when booking is off, the flag is off, or the location is not offered"); added "shows nothing and saves at once for a therapist with online booking off, flag on or off" and "runs no booking query at all in the manual modal while the flag is off".

## 7. Appointments page, patient profile, reports page, System Activity actor filter

- **Appointments page** (`app/Filament/Physio/Pages/Appointments.php` +57 -2, `appointments.blade.php` +22, `AppointmentDetailPayload` +2, two css files). (a) `getCalendarEvents` now also returns faded, non draggable placeholders for pending booking requests, only when the flag is on and no status, location type or patient filter is active. (b) event class `appt-fc-event--online` and `online_booked` in the event props and `isOnlineBooked` in the detail payload, from `appointment_schedules.source`. (c) the stylesheet link for the requests sheet, the sheet component, the legend entries, all inside `@if (config('booking.enabled'))`. Why: spec 10, 10.9 and 10.10 (the therapist must see waiting requests and the Online booked badge in the calendar). Risk: with the flag off the page output differs from before only by the two harmless keys (`online_booked`, `isOnlineBooked`, both false) and the class list is unchanged for manual appointments. Proof: `BookingFeatureFlagSurfacesTest` "adds no pending placeholder to the calendar" and "hides the pending sheet...", existing `AppointmentsPageTest` (unchanged and passing), `BookingRequestsSheetTest`.
- **Patient profile** (`resources/views/filament/physio/patients/profile.blade.php`, +4): mounts the `PatientBookingStrikes` Livewire block inside `@if (config('booking.enabled'))`. Why: strikes and the blocklist are managed from the patient file (spec 14.5). Risk: none with the flag off. Proof: `StrikesAndBlocklistUiTest` "renders on the patient profile page only when the flag is on", `BookingFeatureFlagSurfacesTest` "hides the strikes block on the patient profile", existing `PatientProfilePageTest`.
- **Reports page** (patient panel home, `reports.blade.php`, +4): a "Book an appointment" link, shown only when the flag is on and the viewer has at least one therapist taking online bookings (`BookingPortalService::hasBookableTherapist`). **Justified, kept:** the portal page `BookAppointment` has `shouldRegisterNavigation = false`, so this link on the patient home is the only way a patient can reach portal booking (spec 8). Reverting it would make T12 unreachable. It renders nothing otherwise. Proof: `PatientPortalBookingTest` (link shown, hidden when the therapist turned booking off), `BookingFeatureFlagSurfacesTest` "hides the portal page and the link on the patient home".
- **System Activity actor filter** (`SystemActivityAdminService` +6 -1, `SystemActivity` page 3 lines, `system-activity-actor-filter.blade.php` 1 line, `AuditLog.actor_type` from T1): the filter gets a "Patient" option (booking events done through a public link have no user and actor type `patient`). The existing "System" option now means no user and not a patient actor. Existing rows have `actor_type` null, so they stay under "System" exactly as before. Proof: `AuditPresentationTest` "splits the System Activity actor filter into System and Patient" includes a legacy row with a null actor type and a null user, which stays in System; `SystemActivityPageTest` (existing, passing).

## 8. SystemNotificationType enum

- What: five cases appended after `AdminBroadcast`: `booking_request`, `booking_confirmed`, `booking_cancelled`, `booking_message_failed`, `booking_link_paused`, with labels; `NotificationRepository` severity map gets the two warning types.
- Proof: `SharedChangesReviewTest` "only appended the booking notification types": the full list of values before booking (extracted with `git show eb17f5ae:...` into `tests/Feature/Domains/Booking/Support/system-notification-types-before-booking.txt`, 20 values) must equal the first 20 values now, in order, and the last five must be the new ones.

## 9. phpunit.xml and tests/Pest.php

- Question: did the plain default test run now include the Concurrency suite? **Yes.** T6B added `<testsuite name="Concurrency">` to `phpunit.xml`, so `php artisan test` with no suite flag (and `--exclude-testsuite=Browser`) ran it, and those tests throw outside `therapist_testing_booking`. CI is not affected (it names `--testsuite=Unit` and `--testsuite=Feature`).
- Fix: the suite is removed from `phpunit.xml` (the file is now byte identical to its pre booking version) and lives in a new `phpunit.concurrency.xml`. Run it with:

  ```bash
  docker exec -e PEST_DB_DATABASE=therapist_testing_booking myproject-app-1 php artisan test -c phpunit.concurrency.xml
  ```

  Re-run this pass: 12 passed (98 assertions). Test counts: the default full run is now 12 tests smaller than the R1 runs (R1 5105 passed included the 12 Concurrency tests).
- `tests/Pest.php`: (a) `pest()->extend(Tests\Concurrency\ConcurrencyTestCase::class)->in('Concurrency')`, only affects that directory. (b) the `beforeEach` (message channel `log`, and since R1 `withoutVite()`) is attached with `->in('Feature/Domains/Booking')`, so it applies to booking tests only. (c) R1 added `BOOKING_MANAGE_TOKEN_KEY` to the test environment array, a new variable no other code reads.
- Proof that no other test changed: `PestBookingScopeTest` runs outside the booking directory and asserts `services.message_channel` equals the environment value and the container still holds the real `Vite` class; `BookingPublicTailwindTest` asserts the opposite inside booking tests; a third test pins the directory scoping in Pest.php and the absence of the suite in `phpunit.xml`. The full suite (Unit and Feature) passes twice with identical counts.

## 10. Calendar JavaScript

`resources/js/filament/appointments-calendar.js`, +11 lines, two edits:

1. In `renderAgendaEvent` (the month agenda row): `if (detail?.isOnlineBooked) row.append(element('span', 'appt-month-agenda__continuation', 'Online booked'))`. Shows the badge text in the agenda list, reusing an existing small text class.
2. In `eventClick`: `if (info.event.extendedProps.pending_request) { window.Livewire?.dispatch('open-booking-requests'); return; }` before the detail lookup. A placeholder click opens the requests sheet instead of the appointment detail (placeholders have no detail, and the old code would have shown an empty state).

Checks: `node --check` on the file (copied as .mjs, since it uses imports) passes, for both the current file and the pre booking version; `npx vite build` (into a scratch directory, not `public/build`) bundles it (16.5 kB). The project has no JS linter configured (no eslint config, no lint script). `SharedChangesReviewTest` "keeps the two calendar script edits wired to names the PHP side really uses" pins the event name (`open-booking-requests` and the Livewire `#[On]`), `pending_request` and `isOnlineBooked`. Not verified: actual clicking in a browser (none available here); the logic is two guarded early branches that do nothing for any event without those keys, so existing events behave as before.

## 11. Flaky SendMonthlyNeglectedCases test

- Ran `tests/Feature/Console/SendMonthlyNeglectedCasesReportCommandTest.php` (6 tests, the file that holds the `Log::spy()` / `shouldHaveReceived('warning')` check) 20 times in a loop on the booking test database: **20 of 20 passed.**
- `git log eb17f5ae..HEAD` over the command, job, service, the test file, `app/Domains/Patients`, `Injuries`, `Sessions`, `Therapists/Models`, `app/Core/Export`, `tests/Feature/Console` and the user and therapist factories: no booking commit touched any of them. The shared test files booking touched (`tests/Pest.php`, `phpunit.xml`) only add scoped hooks that do not apply to this test (item 9). Conclusion: not caused by booking, not fixed. The one earlier failure in the overnight log was a single Mockery expectation miss in a parallel run that did not repeat.

## 12. BOOKING_ENABLED=false

`tests/Feature/Domains/Booking/BookingFeatureFlagSurfacesTest.php`, one test per surface, each with a fully set up therapist and a pending request so "hidden" is the flag:

| Surface | Test |
|---|---|
| Every booking route | "answers 404 on every named booking route": loops over all `booking.*` named routes and methods (at least 20 requests, generated slug, token and kind) |
| Booking tab | "hides the Booking tab and refuses its component" |
| Pending sheet, its button, legends | "hides the pending sheet, its button and the legend entries" |
| Calendar placeholders | "adds no pending placeholder to the calendar" (one event with the flag on, none off) |
| Portal page and its link | "hides the portal page and the link on the patient home" |
| Strikes block on the patient file | "hides the strikes block on the patient profile" |
| Jobs | "makes both scheduled jobs exit at once, touching no booking table" (expiry and purge with 40 day old pending data, a query listener sees no `booking_` table) |
| Defaults | "is off by default in the shipped config and .env.example" |

Also covered elsewhere: the strike listener returns on the flag (item 4, zero booking queries), `BookingJobsTest` flag on/off for both jobs, `ManageLinkTest` flag off.

## Other shared changes found while reviewing (not in the list, checked anyway)

- `AppointmentService::cancel` now calls `reminderService->invalidateKeepingClaim` instead of `invalidate` (spec 13.8, edge 38: a cancel racing an in flight reminder send must not wipe that send's claim). Existing cancel tests pass; `ReminderSendNowAndWindowTest` and `BookingNotificationsTest` cover the claim. Risk: low, the only difference is that a reminder claim already taken is left in place.
- `AppointmentReminderService` +176 -18: new read only `reminderSendTime()`, new `sendNowAndMarkSent()`, and the reminder variable cleaning moved to `WhatsAppVariableSanitizer` (new, shared). The reminder output is proven byte identical to the old code in `ReminderSendNowAndWindowTest` (23 tests, all passing).
- `AppointmentStatusSource` gets the value `patient` (varchar column, no constraint, appended).
- `config/services.php` +9: empty env driven template SIDs for the booking messages. `routes/web.php` +40 and `routes/console.php` +17: booking routes and the two scheduled jobs, both flag gated.
- R1 additions touching shared files: `LogRedactor::maskManageLinkToken` (a new static method, also applied in `maskSensitiveSubstrings` and the exception context url, only matching `/booking/` followed by 40 or more URL safe characters), `LogMessageChannel` masks the same pattern in logged variables. Test: `BookingManageTokenTest` "masks the token in the message log, in error urls and in redacted messages" plus the existing redactor tests.

## Changes made in this pass (R2)

1. `AppointmentRepository::updateStatus`: dispatch wrapped in try/catch with `report()` (item 4).
2. `phpunit.xml` restored to its pre booking content, new `phpunit.concurrency.xml` (item 9).
3. New tests listed at the top. No change was reverted, because every shared change had a reason and a proof; the Reports page link was explicitly justified.
