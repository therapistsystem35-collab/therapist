TheraLink — Project Flows Reference
> **What this file is:** a current-state reference organized by flow/domain, so that before
> building any new feature you can read one section and know the data model, architecture,
> business rules, and open issues for that area.
>
> **Verification status:** this version incorporates a full verification pass against live code
> (migrations, models, repositories, services, Filament pages, config). Full-suite baseline:
> **1689 passed, 0 failed** (9941 assertions; Jul 11, 2026).
>
> Last full review: **Jul 14, 2026** — Observability split: `system_errors` table and admin Errors
> page removed; uncaught exceptions and operational failures ship to LogBull (`logbull` channel);
> business audit trail via `audit_logs` / `AuditLogService` only (no `Log::info` in `app/`). Prior
> review (Jul 11, 2026): Cloudflare Turnstile bot protection on public auth forms
> (`POST /login`, `POST /forgot-password`, `POST /activate/{token}`). Prior review (Jul 1, 2026):
> Password recovery hardening (Flow 1 audit): anti-enumeration on forgot-password paths, submit
> rate limit on `POST /reset-password`, session revocation on successful reset. Prior review
> (Jun 29, 2026): LogBull observability, in-app notifications inbox, subscription
> expiry + storage threshold alerts, therapist quota limits (`quota_limits`), subscription plan
> billing-period flags, `max_storage`/`max_patients` on profiles, `lbp_rate` on Settings.
> Prior baseline (Jun 22): Patient report generation (on-demand case + session PDFs on Case Detail).
> Prior baseline (Jun 16): Income Statement category management + responsive layout;
> Appointments guest/walk-in booking, AM/PM time picker, flexible duration; Analytics inactive-patients
> export; Finance 69 tests, Appointments + Analytics suites green.
> Prior baseline (Jun 15): `994 passed, 0 failed`.
Status legend
✅ Complete  |  🔶 Partial / Mixed  |  ⏳ Not Started  |  ⚠️ Open issue (action needed, not just info)
Table of Contents
Cross-Cutting
1. Security & Access Control
2. Infrastructure & DevOps
Therapist Panel
3. Therapist Dashboard
4. Patient Management
5. Cases & Sessions
6. Appointments
7. Exercises
8. Storage & Documents
9. Analytics
10. Finance — Income Statement
Admin Panel
11. Admin Dashboard
12. Admin — Therapists, Billing, Settings & Logs
Automation
13. Background Jobs & Automation
Roadmap
14. Roadmap / Not Yet Started
15. Patient Portal — Phase 1
Appendices
Appendix A — Known DB Column Typos & Stale Index Names
Appendix B — Cumulative Test Results
Appendix C — Remaining Open Items
---
1. Security & Access Control
Status: ✅ Complete
Roles: Admin, Therapist (Patient/Phase 2 — N/A)
Domain path(s): `app/Core/Support/` (`EncryptedId`, `DecryptsRouteIds`); encryption casts on
individual domain models; `app/Domains/System_Loggings/Models/AuditLog.php`;
`app/Core/ExceptionHandling/UncaughtExceptionReporter.php`;
login-attempt/lockout logic (`LoginAttemptService`, wired via `FortifyServiceProvider`);
Cloudflare Turnstile (`app/Core/Security/`, `app/Core/Auth/Middleware/VerifyTurnstile.php`)
Purpose
The conventions every other flow depends on: authentication and account lockout, how a
therapist's data is isolated from another's, how IDs are hidden in URLs, and how sensitive fields
are encrypted at rest.
Data Model
No dedicated "security" tables beyond `audit_logs`, `device_fingerprints`, and
the standard Laravel `sessions` table.
Field-level encryption (`'encrypted'` Eloquent cast):
Model	Encrypted fields
`Patient`	`family_phone`, `address`
`MedicationHistory`	`medicationm_name`, `dosage`
`MedicalHistory`	`condition`, `notes`
`SurgicalHistory`	`procedure`, `notes`
`PreviousRehabilation`	`facility`, `outcome`, `notes`
`Injury`	`diagnosis`, `notes`, `cause`
`InjuryPhysicalAssessment`	`notes`, `observation`
`InjuryPsychological`	`notes`, `observation`
`InjuryLifestyle`	`notes`, `observation`
Encrypted columns were widened `VARCHAR` → `TEXT` in migrations `2026_05_16_000001`–`000007`.
`phone` — resolved. `phone` lives on `users.phone` only (`patients.phone` was dropped via
`2026_05_17_100002_drop_phone_from_patients`, added to `users` via
`2026_05_17_100001_consolidate_phone_to_users`). It is plain text, not encrypted — neither
`User::casts()` nor `Patient::casts()` includes `phone`. This is confirmed by
`UserPhoneTest` (asserts the raw DB value matches the input). Phone matching throughout the
system (patient dedup, search) is therefore plain-string normalization, not
decrypt-and-compare.
Architecture
`app/Core/Support/EncryptedId.php` — `encode(int $id): string` / `decode(string): int` via
`Crypt::encryptString()`/`decryptString()`. `decode()` calls `abort(404)` on
`DecryptException` or a non-positive-integer payload — never returns null.
`app/Core/Support/Traits/DecryptsRouteIds.php` — exists; usage across components not
re-confirmed in this pass (low-priority, Appendix C).
`@eid` Blade directive registered in `AppServiceProvider`, wraps `EncryptedId::encode()`.
`app/Console/Commands/EncryptExistingPatientData.php` — one-time re-encryption command.
Account lockout (PRD §5.6) — `LoginAttemptService`: staged lockout at 5/8/9 failed
attempts → 5-minute / 10-minute locks → eventual block + admin notification. Wired via
`FortifyServiceProvider::configureFailedLoginListener()` listening on
`Illuminate\Auth\Events\Failed`. `DeviceFingerprint`/`DeviceDetectionService` handle
known-device tracking as a separate concern from lockout. Frontend lockout countdown:
`public/js/login.js`.
Cloudflare Turnstile bot protection (Jul 11) — `VerifyTurnstileTokenAction` +
`TurnstileService` (`ITurnstileService`) verify `cf-turnstile-response` against
`https://challenges.cloudflare.com/turnstile/v0/siteverify`. Config:
`config/services.php` → `turnstile.site_key` / `turnstile.secret_key`
(`.env`: `TURNSTILE_SITE_KEY`, `TURNSTILE_SECRET_KEY`). Blade:
`<x-turnstile-scripts />` + `<x-turnstile-widget />` on `login`, `forgot-password`,
`activate`. Enforcement points:
| Form | Enforcement |
|---|---|
| `POST /login` | `VerifyTurnstile` middleware in `config/fortify.php` — runs **before**
`throttle:login` so failed Turnstile checks do not increment lockout counters |
| `POST /forgot-password` | `PasswordRecoveryController::sendRecovery()` |
| `POST /activate/{token}` | `ActivateAccountController::store()` |
Generic failure copy: `VerifyTurnstileTokenAction::GENERIC_FAILURE_MESSAGE` — no
credential or account hints. Tests mock `ITurnstileService` via `TestCase` / `withTurnstile()`.
UI / Entry Points
N/A — cross-cutting layer.
Key Business Rules & Patterns
Ownership-check pattern — every `mount()` on a patient/case/session/appointment Livewire
component runs:
```php
  abort_unless(
      Patient::where('id', $this->patientId)
          ->where('therapist_id', auth()->user()->therapistProfile->id)
          ->exists(),
      403
  );
  ```
Decryption (`EncryptedId::decode()`) is never treated as authorization by itself — this check
always follows it. Admin pages explicitly omit this check (admin sees any patient).
`#[Locked]` Livewire properties — required on any public property holding an ID, a model
reference, or anything security-sensitive (`$editingMedicationId`, `$deletingDocumentId`,
`$selectedTemplateId`, `$editingApptId`, etc.). No public Eloquent model properties.
Therapist scoping — `patients.therapist_id` (direct column, added Session 2) is the
primary scoping mechanism for the Patients flow. `patient_therapist_visits` is a legacy
pivot — see "patient_therapist_visits" note below; it is not part of the scoping
mechanism.
`patient_therapist_visits` — resolved, but not fully dead: `AdminCreatePatientAction`
still inserts into it on admin-side patient creation, and `UnlinkPatientFromTherapistAction`
deletes from it on unlink. The therapist-side `CreatePatientAction`/`PatientService` do
not write to it (an explicit code comment confirms "no longer written" — accurate for the
therapist flow only). Net effect: limited, admin-side-only write usage; not used for any
scoping decisions. Low-priority cleanup candidate (Appendix C), not a correctness issue.
Rate limiting — `upload:therapist:{id}` at 20/minute (document uploads, see §8);
`login_idempotency:{sha256(email|password|ip|csrf_token)}` with a 10s TTL (duplicate-login-submission guard);
password recovery — see table below (full flow in §15).
Password recovery rate limits (`PasswordRecoveryService`, `PasswordResetSubmitGuard`):

| Stage | Key | Limit | Window | On exceed |
|---|---|---|---|---|
| OTP send | `password-reset-otp:{user_id}` | 3 | 3600 s | `session('error')` — "Too many requests…" |
| OTP verify | `users.otp_attempts` (per OTP) | 5 | Until OTP cleared | `session('error')` — invalid/expired/too many |
| Password submit | `password-reset-submit:{sha256(email:ip)}` | 5 | 900 s | `$errors['email']` — "Too many reset attempts…" |

Broker `config/auth.php` `throttle => 60` governs **token generation** only — not repeated
`POST /reset-password` submits. Submit limiter cleared on successful reset.
Anti-enumeration — unknown/unactivated identifiers return silent back (no flash); WhatsApp
delivery failure shows a neutral inline error (no account/email hints); email-without-address
branch is silent + internal audit `password_recovery.no_email_on_file`. See Architecture doc
Part II §15 / Part III §25.
Audit trail vs observability — business events are append-only in `audit_logs` via
`AuditLogService` (no `Log::info` in `app/`). Operational failures and uncaught exceptions
ship to LogBull when `LOGBULL_PROJECT_ID` is set (`UncaughtExceptionReporter` →
`exception.uncaught`; six production failure sites plus CSP violations, slow queries, and
failed queue jobs — all `Log::channel('logbull')` only). Admin dashboard quick link opens
LogBull UI at `http://localhost:4005` (see §2, §12). Confirmed `audit_logs` events include
`patient.deleted`, `patient.identity_updated`, `therapist.deleted`, `patient.document_uploaded`,
`injury.document_uploaded`, `exercise.created`/`updated`/`deleted`, `injury.opened`/`closed`,
`user.password_reset_completed`, and `patient.portal_activated` (canonical at first login in
`LoginResponse` only).
`AdminSetting` singleton — always `id = 1`, set explicitly (`$setting->id = 1; $setting->save();`), never `firstOrCreate(['id' => 1])`.
Implemented Features Checklist
[x] URL ID encryption (`EncryptedId`, `@eid`, 404-on-decrypt-failure)
[x] Field-level encryption casts (9 models — `phone` correctly excluded, lives plain on `users`)
[x] Encrypted-column widening migrations (7 files) + one-time re-encryption command
[x] Ownership-check pattern across patient/case/session/appointment components
[x] `#[Locked]` convention (Session 4 audit, S1–S4)
[x] `patients.therapist_id` direct-column scoping as the primary mechanism
[x] Account lockout (`LoginAttemptService`, staged 5/8/9 → 5/10min → block + admin notify)
[x] Business audit trail (`audit_logs` via `AuditLogService`) + LogBull operational observability
[x] Upload rate limiting (20/min per therapist) + login dedup guard
[x] Password recovery rate limits (OTP send/verify + submit) + anti-enumeration responses (Jul 1)
[x] Session revocation on successful password reset (`RevokeUserSessionsAction` in `ResetUserPassword`)
[x] Cloudflare Turnstile on public auth forms — login, forgot-password, activate (Jul 11)
[🔶] `patient_therapist_visits` — limited admin-only write usage, not a scoping mechanism
Known Issues / Tech Debt
`Patient::injuries()` therapist scoping is resolved (see §5). Keep the distinction clear:
`patients.therapist_id` stores a `therapist_profiles.id`, while `injuries.therapist_id` stores
the therapist's `users.id`.
`DecryptsRouteIds` trait usage not re-confirmed (low priority, Appendix C)
`patient_therapist_visits` admin-side write usage — cleanup candidate, not urgent
Tests
`tests/Unit/Domains/Patients/Encryption/PatientEncryptionTest.php`,
`tests/Unit/Domains/Injuries/Encryption/InjuryEncryptionTest.php` — should reflect `phone` as
plain/on `users`, not encrypted/on `Patient`
`UserPhoneTest` — confirms raw DB value for `users.phone`
`TurnstileLoginTest` — rejects missing/invalid token before credentials; lockout not incremented
`tests/Unit/Core/Security/TurnstileServiceTest.php` — siteverify HTTP integration
Ownership-scoping test: "does not return patients belonging to another therapist"
Related Flows
Patient Management — phone normalization, `isEffectivelyActive` scoping
Cases & Sessions — therapist-scoped `Patient::injuries()`
Appointments — phone search (plain-text normalization)
Storage & Documents — upload rate limiting
Admin — Therapists, Billing, Settings & Logs —
audit trail + LogBull observability
---
2. Infrastructure & DevOps
Status: ✅ Complete for Docker/Redis/Queue/LogBull wiring and CI host alignment; full-suite baseline
green (**1689/0**, see Appendix B).
Roles: N/A (infrastructure-level)
Domain path(s): N/A
Purpose
Local dev environment, caching/queue infrastructure, and CI pipeline that every flow runs on top
of.
Data Model
N/A
Architecture
Docker Compose services: `app`, `nginx`, `postgres`, `redis`, `queue`, `logbull`. Confirmed: the
`queue` service has no `profiles:` block (only `vite`/`vite-build` are profile-gated) — it
starts automatically with `docker compose -f docker-compose.yml -f docker-compose.local.yml up` (see `docs/local-docker.md`). Profile-gated: `vite` (dev HMR),
`vite-build` (production asset build).
LogBull (`logbull/logbull:latest`, port 4005, `mem_limit: 1g`): optional observability stack.
The container is a **self-contained bundle** — three storage engines, all separate from the app
stack (`myproject-postgres-1`, `myproject-redis-1`):

| Engine | Role | Where it lives |
|---|---|---|
| **PostgreSQL 17** | LogBull metadata / index state | Embedded, internal port **5437**, data in `./logbull-data` |
| **Valkey 8** | LogBull internal cache/queue | Embedded inside the LogBull container |
| **OpenSearch** | Log search / slow-query store | Embedded, 256 MiB heap (pinned in `logbull-override/start-wrapper.sh`) |

Do not look for LogBull's data in `myproject-postgres-1` or app Redis. When
`LOGBULL_PROJECT_ID` is set, `LOG_STACK=single,logbull` ships app logs; `AppServiceProvider`
registers slow-query (> `SLOW_QUERY_MS`, default 1000) and failed-queue-job listeners to the
`logbull` channel. Inside Docker, app/queue containers use `LOGBULL_URL=http://logbull:4005`;
browser UI at `http://localhost:4005`.
Uncaught exceptions: `bootstrap/app.php` → `UncaughtExceptionReporter::report()` →
`Log::channel('logbull')->error('exception.uncaught', ...)`. Skips 404, auth, validation,
authorization, and HTTP &lt; 500.
Operational `logbull` channel sites (production `app/` only — no `Log::info`):
| Event / message | Level | Source |
|---|---|---|
| `exception.uncaught` | error | `UncaughtExceptionReporter` |
| `notification.skipped_no_phone` | warning | `NotificationDispatcher` |
| `notification.delivery_failed` | error | `NotificationDispatcher` |
| `whatsapp.send_failed` | error | `WhatsAppChannel` |
| `therapist.activation_message_failed` | error | `SendTherapistActivationMessageListener` |
| `patient.login_ready_message_failed` | error | `SendLoginReadyMessageAction` |
| `account.lockout_notification_failed` | error | `DispatchAccountLockoutNotificationJob` |
| `csp.violation` | warning | `CspViolationReportController` |
| `Slow query detected` | warning | `AppServiceProvider` DB listener |
| `Queue job failed` | error | `AppServiceProvider` queue failing listener |
Business audit events are **not** routed to LogBull — `audit_logs` only.
Redis: `REDIS_CLIENT=predis`, `CACHE_STORE=redis`, `SESSION_DRIVER=redis`,
`QUEUE_CONNECTION=redis`. DB separation: Redis DB 0 = sessions, DB 1 = cache.
Cache key inventory — full table as of this pass:
Key pattern	TTL	What it caches	Invalidated when
`therapist:{id}:active_patient_count`	60s	Therapist's active-patient count	create / deactivate / reactivate / unlink patient
`therapist:{id}:inactive_patient_count`	60s	Inactive patients (no active injury)	patient create/activate/unlink, injury changes, admin create
`system:patients_user_list`	120s	All users owning patient rows (dedup search)	patient mutations, phone-duplicate cache bust
`admin:patients:stats`	60s	Admin total/active/disabled counts	`forgetAdminPatientListCaches()`
`admin:patients:total_count`	60s	Unfiltered admin patient total	same
`admin:therapists:stats`	60s	Therapist list stats	therapist create/update/delete
`admin:storage:stats`	60s	System-wide storage overview	quota update; `ReconcileStorageUsage` when `$fixed > 0`
`therapist:{id}:storage_used_bytes`	60s	Therapist's used storage	`ReconcileStorageUsage`, upload/delete
`therapist:{id}:inactive_patients`	300s	Analytics inactive-patient list	`AppointmentScheduleAnalyticsObserver`
`therapist:{id}:appt_today_count`	30s	Today's appointment count (all statuses on date)	`Appointments::invalidateCache()` on writes + 30s TTL
`therapist:{id}:appt_remaining_week`	30s	Remaining scheduled appts this week	`Appointments::invalidateCache()` on writes + 30s TTL
`therapist:{id}:appt_missed_week`	30s	Missed appts this week	`Appointments::invalidateCache()` on writes + 30s TTL
`login_idempotency:{sha256(email|password|ip|csrf_token)}`	10s	Duplicate login-submission guard	TTL
`upload:therapist:{id}`	20/min	Upload rate limit	decay
Queue jobs (`ShouldQueue`): `CloseAppointmentAtEndTimeJob` (per-appointment dispatch, §6).
`ReconcileStorageUsage` is a scheduled console command (not confirmed as a queued job
itself), recalculates storage bytes and clears `therapist:{id}:storage_used_bytes` and
`admin:storage:stats` (when any row was reconciled) (§8).
UI / Entry Points
N/A
Key Business Rules & Patterns
PostgreSQL-only syntax — `SUBSTRING(col FROM n)`, `UPDATE ... FROM`. No SQLite anywhere.
Pest-only testing — `it()`/`expect()`, container resolution via interfaces.
CI configuration — resolved:
`phpunit.xml` hardcodes `APP_KEY`, `DB_CONNECTION=pgsql`, `DB_HOST=127.0.0.1`,
`DB_DATABASE=theralink_test`, etc.
`.github/workflows/tests.yml` has a `postgres` service and sets `DB_HOST=127.0.0.1` in the
test step — consistent with `phpunit.xml`.
`.env.testing` now sets `DB_HOST=127.0.0.1`, matching both files.
**Test isolation (queue/cache):** `.env.testing` uses `QUEUE_CONNECTION=sync`,
`CACHE_STORE=array`, and `SESSION_DRIVER=array` so the suite never pushes jobs to the
shared Redis queue that `docker compose` workers consume, and rate-limiter/cache keys stay
process-local. `tests/Pest.php` re-forces these values before Laravel boots as belt-and-
suspenders. The dev database (`therapist`) is already separate from `therapist_testing`;
do not point tests at `redis`/`database` queue drivers or shared Redis cache while queue
workers are running — that races `RefreshDatabase` and produces flaky WhatsApp/rate-limit
failures that look like application bugs.
`tests/Pest.php` still forces `DB_HOST=postgres` for Docker-local runs; this is intentional
because tests run inside Docker use the `postgres` service hostname.
Implemented Features Checklist
[x] Docker Compose (6 services incl. LogBull), queue worker auto-starts with no profile flag
[x] Redis wiring — sessions/cache DB separation
[x] LogBull optional observability (uncaught exceptions, slow queries, failed jobs, CSP, messaging failures) when `LOGBULL_PROJECT_ID` set
[x] Full cache-key inventory (14 keys, table above)
[x] `ShouldQueue` on `CloseAppointmentAtEndTimeJob`
[x] CI — `.env.testing` `DB_HOST` aligned to `127.0.0.1`
[x] Full test suite — current baseline: **1689 passed, 0 failed**
Known Issues / Tech Debt
Full-suite baseline is green (1689/0). Remaining invalidation gap: physio patient
create/unlink does not bust `admin:patients:stats` (low priority; 60s TTL safety net).
Tests
See Appendix B for the current baseline.
Related Flows
Used by every flow with cached counts or queued jobs
---
3. Therapist (Physio) Dashboard
Status: 🔶 Mostly Complete — core stat cards and schedule preview are wired; pending
tasks/follow-ups not implemented.
Roles: Therapist
Domain path(s): `app/Filament/Physio/Pages/Dashboard.php` → `/physio-dashboard/`
Purpose
PRD §4.1 — the therapist's home screen: today's appointments, active patient count, pending
follow-ups, quick-access buttons, recent activity feed.
Data Model
N/A beyond what other flows provide.
Architecture / UI / Entry Points
`app/Filament/Physio/Pages/Dashboard.php`, route `/physio-dashboard/`.
Key Business Rules & Patterns / PRD §4.1 Coverage
PRD §4.1 item	Status
Today's appointment count + upcoming appointments	✅ wired — `getTodayAppointmentCountProperty()` / `getRemainingWeekCountProperty()` → cached `appt_today_count` / `appt_remaining_week` (30s TTL, shared with Appointments page). Count uses `countForDate()` — **all statuses** on today's date (aligned with day-view header when calendar shows today + All Statuses).
Total active patients count	✅ wired — `getActivePatientCountProperty()` → `PatientRepository::countActiveForTherapist()`
Pending tasks / follow-ups	⏳ not implemented
Quick-access buttons (New Patient, New Appointment)	✅ wired — links to `PatientsList`, `Appointments`, and also a Notifications link (cross-ref §14)
Recent activity feed	✅ wired — "Recent Patients" (`recentForTherapist(5)`) + "Today's Schedule" preview (`getForDate` today, first 5 rows, "View all" links). Schedule list is uncached per request.
Implemented Features Checklist
[x] Today's appointment count (real, cached)
[x] Upcoming sessions this week (real, cached)
[x] Total active patients (real)
[ ] Pending tasks/follow-ups
[x] Quick-access buttons
[x] Recent patients + today's schedule preview (real, capped at 5)
[ ] Responsive (`.dash-` scoped styles) — not checked
Known Issues / Tech Debt
Stat card uses calendar **today** (`Carbon::now()`); day-view badge follows the **currently
displayed** calendar date — numbers differ if the therapist navigates away from today. Toolbar
status/patient filters affect the day badge only, not the stat card. 30s cache on stat counts.
Tests
`tests/Feature/DashboardTest.php` — page access smoke test.
Related Flows
Appointments — shared cached stat keys (`appt_today_count`, etc.)
Patient Management — active count, recent patients
Roadmap / Not Yet Started — Notifications link
---
4. Patient Management
Status: ✅ Complete
Roles: Admin, Therapist
Domain path(s): `app/Domains/Patients/` (`Patient`, `PatientDocument`, `MedicalHistory`,
`MedicationHistory`, `SurgicalHistory`, `PreviousRehabilation`), `app/Domains/Users/Models/User.php`
Purpose
The core record-keeping flow — patient identity, profile sections, medication/medical/surgical
history, active/inactive status, search & dedup across therapists, and admin-side oversight.
Data Model
`users` (shared identity — one row per real person): `first_name`, `last_name`,
`middle_name`, `date_of_birth` (cast `date`), `gender`, `email` (nullable), `phone` (plain text —
see §1).
`patients` (per-therapist clinical relationship): `user_id` FK, `therapist_id` FK (direct
column), unique `(user_id, therapist_id)`, `file_no`, `blood_type` (plain string),
`is_active` (boolean, default true, indexed), `address` (encrypted), `family_phone` (encrypted),
`nationality`, `profession`, `social_status`, `education_level`, `mother_name`, `father_name`,
`number_of_children`, `reffered_by` (typo — Appendix A), `referral_date`, `diagnosis`,
`clinical_note`, `first_visit_date`.
`medication_history`: `medicationm_name` (typo, encrypted), `dosage` (encrypted),
`start_date`, `end_date` (plain, nullable).
`medical_history`: `condition` (encrypted), `notes` (encrypted). `alchohol_use` was dropped in `2026_06_02_000003`. No `blood_type` (moved to `patients`).
`patient_therapist_visits`: legacy pivot — see §1. Admin-side writes only
(`AdminCreatePatientAction` inserts, `UnlinkPatientFromTherapistAction` deletes); not used for
scoping.
Phase 2 alignment — resolved for identity layer; Phase 1 portal built. The `users`/`patients`
identity split is structurally in place (one `users` row per person, one `patients` row per
therapist relationship, unique `(user_id, therapist_id)`). Phase 1 patient portal (login,
dashboard, reports-access, change password, guardian model) is implemented — see
`TheraLink-Patient-Account-and-Portal-Architecture.md` and `TheraLink-Project-Flows.md` §15.
`user_identity_log` remains unbuilt. The case layer (`injuries`) has not been migrated to the
`patients.id`-based model — it still scopes via `users.id` + `therapist_id` directly on
`injuries`. `Patient::injuries()` is therapist-scoped against that live schema; see §5 for the
ID-mapping detail.
Architecture
`PatientService` / `PatientRepository`, `AdminPatientService` / `AdminPatientRepository`,
`MedicationService` / `MedicationRepository`, `PatientSearchService`
Interfaces bound in `PatientServiceProvider`
Key actions: `CreatePatientAction`, `DeactivatePatientAction`, `ReactivatePatientAction`,
`ExportPatientRecordAction`, `AdminCreatePatientAction`
`AdminPatientFilterData` — confirmed fields include `search`, `therapistSearch`, and
`statusFilter` (a `statusFilter` field is present in the live filter data; this is a minor
update from earlier session notes which described it as removed — not a problem, just a
correction)
`App/Domains/Patients/Exceptions/PatientHasClinicalDataException`
`App/Domains/Patients/Exports/AdminPatientsExport`
`App/Console/Commands/BackfillFirstVisitDate`
UI / Entry Points
Therapist: Patients list (cursor-paginated), patient profile page (per-section
Edit/Save/Cancel), Add Patient modal (4 states + direct-create), Schedule button (→
Appointments)
Admin: `/admin-dashboard/patients` (cursor-paginated via User pivot),
`/admin-dashboard/patient-detail?patient={encryptedPatientId}` (no ownership check)
Key Business Rules & Patterns
File number generation — `generateFileNo()`: highest existing `P-XXXX` + 1 via
`ORDER BY CAST(SUBSTRING(file_no FROM 3) AS INTEGER) DESC`, inside `DB::transaction()`.
Phone uniqueness — resolved. PHP-side check against `users.phone` (plain text), normalized
via `PatientSearchService::userByNormalizedPhone()`, which scans `User::all()` and compares
normalized values. Used by `PatientsList::checkPhoneDuplicate()` and the admin equivalent.
Add Patient modal — 4 states (`idle`/`results`/`toomany`/`notfound`); minimum 2 filled
fields (phone counts only if ≥4 digits; middle name/gender don't count); partial phone
matching; `+ Create patient` direct-create button beside Search, sharing
`checkPhoneDuplicate()`.
Existing-user selection — identity fields render disabled/read-only with a notice;
`User::findOrFail($existingUserId)` reused; `(user_id, therapist_id)` duplicate guard inside
the creation transaction.
Cursor pagination (therapist list) — `->with('user')` before `->join('users', ...)`,
`select('patients.*')`, `orderBy('patients.id')`, `cursorPaginate(20)`.
Admin list — User-pivot pattern — `User::whereHas('patients', fn($q) => $q->withoutGlobalScopes())`, one row per real person, `select('patients.*')` on joins, cursor
pagination ordered by `users.id`, separate `countAllWithFilters()`.
Admin pagination "Showing X–Y of Z" — resolved, working correctly. `Z` = the filtered
count via `AdminPatientService::count()` whenever `search`, `therapistSearch`, or
`statusFilter` is set; only when all three are blank does it fall back to the cached
unfiltered `admin:patients:total_count` (60s TTL). Rendered via
`<x-ui.pagination-footer :total="$totalCount" label="patients">`. No bug here.
`is_active` vs `isEffectivelyActive` — `is_active` (DB boolean) is a manual override:
`false` always wins. Otherwise, `isEffectivelyActive` = has at least one open `injury` owned by
this patient row's therapist. The former `Patient::injuries()` scoping gap is resolved: shared
`users` rows no longer make one therapist's open case drive another therapist's patient active
status.
Delete rules — Admin: `hasClinicalData()` (checks `Injury::where('user_id', $userId)` —
correct given the §5 schema, see below) → `PatientHasClinicalDataException` if true;
otherwise `DB::transaction()` deletes `patients` then `users`, writes `audit_logs`
(`patient.deleted`). Therapist: unlink-only, warning banner if clinical data exists, never
blocked.
`first_visit_date` — auto-populated (only if null) on first case/session creation; backfill
command `theralink:backfill-first-visit-date`.
6 static Patient Records folders — fixed in UI; Documents → Storage &
Documents.
Email handling — resolved:
Role	Can set email when NULL?	Can overwrite existing email?
Therapist	✅ Yes — `PatientService::updateProfileDetails()` requires `$user->email === null` plus a uniqueness check; UI-gated via `PatientProfile::canEditEmail()`	❌ No — read-only once set
Admin	✅ Yes	✅ Yes — `AdminPatientService::updateIdentity()` includes a PHP uniqueness check (lines ~122–130)
Patient	N/A (Phase 2)	N/A
Document upload actions — minor correction. `PatientDocument` and `InjuryDocument` do
not share one literal upload action; they use parallel
`UploadPatientDocumentFileAction`/`UploadInjuryDocumentFileAction`, both built on the shared
`DocumentUploadValidator`, `UploadGuard`, `R2PathBuilder`, and `IStorageService` (§8). The "zero
`Storage::` calls in page classes" rule still holds.
Excel export — `AdminPatientsExport`, one row per `user`, filtered via
`listAllWithFilters()`.
Implemented Features Checklist
[x] Patient profile + all sections
[x] Two-step patient creation, identity consolidation
[x] File number generation (transactional)
[x] Phone uniqueness check (`users.phone`, PHP-normalized)
[x] Add Patient modal — 4-state flow + direct-create
[x] Existing-user dedup/selection flow
[x] Blood type, medication `end_date`
[x] `is_active` + Deactivate/Reactivate actions
[x] `isEffectivelyActive` — therapist-scoped through fixed `Patient::injuries()`
[x] Stat cards, cursor pagination (therapist + admin)
[x] Admin patients list, detail page, identity edit + audit log
[x] Delete rules (admin hard-delete with guard; therapist unlink with warning)
[x] Excel export, `first_visit_date` auto-populate + backfill
[x] Export patient record PDF, modal centering, responsive sweep
[x] Email edit rules (resolved table above)
Known Issues / Tech Debt
`AdminPatientFilterData.statusFilter` exists in code (minor correction to earlier notes — not
an issue)
Tests
Patient-related scoping coverage now includes
`tests/Unit/Domains/Patients/PatientInjuriesTherapistScopingTest.php`, which verifies a shared
`users` row does not leak another therapist's open case into active status. See Appendix B for
the current full-suite baseline.
Related Flows
Security & Access Control — phone, ownership checks
Cases & Sessions — `first_visit_date`, therapist-scoped active status
Storage & Documents — Documents folder, upload actions
Appointments — patient picker, Schedule button
---
5. Cases & Sessions
Status: ✅ Complete functionally; former `Patient::injuries()` therapist-scoping issue is
resolved. Read this section before building any multi-therapist-aware Cases features.
Roles: Therapist
Domain path(s): `app/Domains/Injuries/` (`Injury`, `InjuryDocument`,
`InjuryPhysicalAssessment`, `InjuryLifestyle`, `InjuryPsychological`), `app/Domains/Sessions/`
(`WorkoutSession`, `SessionDocument` — unused, `SessionExercise`)
Purpose
A "Case" (model: `Injury`, UI always says "Case") represents one injury/rehab episode. Sessions
(`WorkoutSession`) are individual treatment visits attached to a case, with exercises, pain
tracking, and notes.
Data Model — ⚠️ corrected (the previously-documented schema was stale)
`injuries` — has no `patient_id` column and never has. The create migration
(`2026_04_29_000013_create_injuries_table.php`) defines:
```php
$table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
$table->foreignId('therapist_id')->constrained('users')->cascadeOnDelete();
// ... title, body_area, severity, status, start_date, end_date,
//     diagnosis/notes/cause (encrypted)
$table->index(['user_id', 'therapist_id']);
```
Both `user_id` (the person, → `users.id`) and `therapist_id` (the therapist, → `users.id`)
cascade-delete. `TheraLink-DB-Reference.md` and the original Task 5 audit prompt both describe
`idx_injuries_patient_id`/`idx_injuries_patient_status` and a `patient_id` column — these are
stale, pre-identity-model-refactor names that do not exist in the live schema (see Appendix A).
Indexes (actual):
Composite `(user_id, therapist_id)` from the create migration
`idx_injuries_user_status` on `(user_id, status)`, added by
`2026_05_23_000004_add_performance_indexes.php` — that migration's own docblock explicitly
documents why there's no `patient_id` column: "cases are scoped via `user_id` on this
table — there never was a `patient_id` column (`Patient::injuries()` relates through users)."
Relationships:
`Patient::injuries()` → relates through the shared person identity (`user_id`) and is now
therapist-scoped. Important ID mapping: `patients.therapist_id` is a `therapist_profiles.id`,
while `injuries.therapist_id` is the therapist's `users.id`.
Loaded patient (`$this->exists`): constrains `injuries.therapist_id` to the owning therapist
profile's `user_id`.
`whereHas` / list queries: uses a correlated subquery against `patients.therapist_id` so
active/inactive filters stay scoped without adding `therapist_id` to clinical tables.
`Injury::patient()` → `belongsTo(Patient, 'user_id', 'user_id')`.
`InjuryRepository::createForPatient()` sets both `user_id` and `therapist_id`.
`InjuryRepository::listForPatient()` filters `WHERE user_id = ? AND therapist_id = ?` —
therapist scoping happens at the repository level, correctly.
`workout_sessions`: `date`, `duration`, `status` (Planned/Completed/Cancelled),
`pain_level_pre`, `pain_level_post` — not encrypted. Index: `idx_workout_sessions_injury_id`.
`session_exercise` — resolved: columns are `sets`, `reps`, `duration_seconds`, `weight`,
`eequipment` (typo, Appendix A), `notes`.
`injury_lifestyles`: `physical_activities_level`, `work_type`, `sleep_quality`,
`diet_quality`, `smoking`, `alcohol`, `notes` (encrypted), FK `injury_id` cascade-delete.
> ## ✅ RESOLVED — `Patient::injuries()` is therapist-scoped
>
> **What was fixed:** `Patient::injuries()` previously filtered only by shared `user_id`, so one
> therapist's case could affect another therapist's patient row for the same real person. The
> relationship now also constrains by the patient row's owning therapist.
>
> **Why the fix is intentionally careful:** `patients.therapist_id` points to
> `therapist_profiles.id`, but `injuries.therapist_id` points to the therapist's `users.id`. Do
> not simplify this to a direct column equality between the two fields.
>
> **Protected paths:** `getIsActiveAttribute()`/`isEffectivelyActive`, repository
> active/inactive filters using `whereHas('injuries')`, direct `$patient->injuries` access, and
> `ExportPatientRecordAction` eager-loading now use the scoped relationship.
>
> **Regression coverage:** `PatientInjuriesTherapistScopingTest` verifies that a shared `users`
> row does not leak another therapist's open case into active status.
Architecture
DDD layers under `app/Domains/Injuries/` and `app/Domains/Sessions/`. `InjuryRepository` remains
the preferred query surface for case lists, and `Patient::injuries()` is now safe for model
relationships, eager loading, and active/inactive filters.
UI / Entry Points
Case detail page — two-column (60/40): sessions table + editable case info + documents;
assessment panels (Physical/Lifestyle/Psychological).
New case — right-side slide-over.
Case timeline view — Alpine toggle alongside the sessions table.
Key Business Rules & Patterns
UI never shows "Injury" — always "Case".
Delete pattern — type `DELETE` (case-sensitive); Session delete verifies the full
session → case → person → therapist chain (now via `user_id` + `therapist_id`, per the
corrected schema).
`first_visit_date` auto-populate — fires on case creation and session creation.
Case timeline view — sessions sorted newest-first; dot color by status; pain bars
color-coded (`>=7` red, `>=4` amber, else green); pain-trend summary when ≥2 completed sessions
have pain data.
Exports — `ExportCaseReportAction` via `streamDownload()` with ownership guard; inline-CSS
PDF, `DejaVu Sans`, logo via `public_path()`.
Assessments stay at the case level.
Implemented Features Checklist
[x] Cases table + case detail page (two-column)
[x] Session creation + detail
[x] All three assessment panels
[x] Case timeline view + pain trend summary
[x] Export case report PDF
[x] `first_visit_date` auto-populate + backfill
[x] Delete patterns (type-DELETE, ownership chain via `user_id`+`therapist_id`)
[x] `session_exercise` columns confirmed (`sets`, `reps`, `duration_seconds`, `weight`,
`eequipment`, `notes`)
[ ] Session document upload — deferred to Phase 2 (`SessionDocument` unused)
[x] Therapist-scoped `isEffectivelyActive` via fixed `Patient::injuries()`
Known Issues / Tech Debt
`TheraLink-DB-Reference.md`'s `idx_injuries_patient_id`/`idx_injuries_patient_status` and
`patient_id`-based description are stale — see Appendix A. Update DB-Reference if/when it's
next revisited (low priority — this doc is now the primary reference).
Tests
Part of the cumulative totals (Appendix B). `PatientInjuriesTherapistScopingTest` covers the
former multi-therapist leakage bug.
Related Flows
Patient Management — `isEffectivelyActive`, `first_visit_date`
Security & Access Control — scoping/authorization framing
Appointments — `injury_id` link
Storage & Documents — `InjuryDocument`
Exercises — `session_exercise`
---
6. Appointments
Status: ✅ Complete functionally; full-suite baseline green (1689/0).
Roles: Therapist
Domain path(s): `app/Domains/Appointments/`
Purpose
Full calendar-based scheduling — month/week/day views, booking, editing, status management, and
PDF exports, built without an external JS calendar library.
Data Model
`appointment_schedules`: `therapist_id`, `patient_id` (**nullable** — walk-in bookings),
`guest_patient_name` (nullable, max 150 — used when `patient_id` is null), `injury_id`
(nullable, `nullOnDelete()`), `date`, `time` (separate columns), `duration`, `type`, `status`
(default `scheduled`), `notes` (not encrypted), `workout_session_id` (nullable), `close_job_id`.
Migration `2026_06_16_000002_add_guest_patient_name_to_appointment_schedules_table.php` also
relaxes `patient_id` to nullable with `nullOnDelete()` FK.
Indexes: `idx_appt_therapist_date`, `idx_appt_therapist_status`, `idx_appt_date_time_status`,
`idx_appt_patient_id`.
No unique constraint on `(therapist_id, date, time)` — multi-patient-same-slot is intentional.
Architecture
Enums: `AppointmentStatus` (`Scheduled`/`Completed`/`Cancelled`/`NoShow`; `isTerminal()`
always `false`; no color methods), `AppointmentType`
(`Initial`/`FollowUp`/`ReAssessment`/`Discharge`).
DTOs: `CreateAppointmentData` (`guestPatientName` optional; `patientId` optional — at least one
required at service layer), `UpdateAppointmentData` (no `patientId`).
Repository: `getForMonth` (lightweight dot data), `getForRange`/`getForDate` (eager-load
`patient.user`/`injury`, `select('appointment_schedules.*')`), `countForDate` (all statuses on
date — used by stat card + dashboard; aligns with day-view header when calendar shows today and
All Statuses filter), `create` (always forces `status=Scheduled`, `workout_session_id=null`).
Service guards: patient-ownership 403 when `patient_id` set; walk-in requires non-blank
`guestPatientName` (422 otherwise); injury-ownership 403 if `injury_id` provided; job
cancel+redispatch on reschedule; job cancel + clear `close_job_id` on cancel/no-show.
Exceptions: `InvalidStatusTransitionException`, `AppointmentNotEditableException` —
`\RuntimeException` subclasses, caught for error toasts.
Background Job — `CloseAppointmentAtEndTimeJob` (resolved)
Per-appointment dispatch (not polling). `handle()`: find by id → exit silently if not found or
status ≠ `Scheduled` → direct model update to `Completed`, clear `close_job_id` (no logging).
Retry/failure handling — resolved, not a gap. `$tries = 1` is set explicitly and
intentionally (documented as "no retry by design"); no `$backoff`, no `failed()`. If the job
fails (e.g. transient DB error), the appointment simply stays `Scheduled` for manual completion —
this is the intended fallback behavior, not a bug. (Minor, non-urgent observation: there's no
`failed()` hook to alert anyone if this happens — could be added later if silent failures
become a practical problem, but this is not currently flagged as needed.)
UI / Entry Points
Three booking entry points: Calendar page, Patient profile (Schedule button), Month cell "+".
Month/Week/Day views — CSS grid + Blade + Alpine; default Day view, today. Calendar cells,
tooltips, detail modal, and Day/Week PDF exports resolve display name from `guest_patient_name`
when present, else linked patient user name.
Booking modal (`appointment-form-modal.blade.php`) — unified patient field: type-ahead search
over existing patients **or** "Use as walk-in (no profile)"; patient locked on edit. Time
entry via hour + minute + **AM/PM** toggle (composed to 24h `newTime` before save). Duration
is a numeric input **1–480 minutes** (not a fixed dropdown). Pattern A `x-form-modal`.
Detail modal — primary (Complete/Missed/Cancel) vs. secondary (Mark scheduled, Edit, Delete,
Close, View Patient) actions; case-link/last-session rows absent-if-null; View Patient hidden
for walk-ins (`patient_id` null).
Day/Week PDF exports via shared `buildPdfHeader()`.
Key Business Rules & Patterns
Status transitions fully bidirectional, no terminal statuses.
Multi-patient same slot — greedy column-assignment algorithm in day view.
Walk-in / guest patients — `patient_id = null`, `guest_patient_name` stored; no patient
profile link; injury_id typically null on create.
Phone search — resolved. Lives in `PatientRepository`, and since `phone` is plain text on
`users` (§1), this is straightforward string normalization + `str_contains` matching — no
decryption involved.
Stat cards — `getTodayCount()` uses `countForDate()` (all statuses on calendar today,
cached `therapist:{id}:appt_today_count`, 30s TTL + `invalidateCache()` on writes). Day-view
header badge counts the **currently displayed** date and respects toolbar status/patient filters;
numbers match when viewing today with All Statuses.
`therapistId()` private; component reads via `IAppointmentRepository`, writes via
`app(Action::class)`; `#[Locked]` on `$isEditing`/`$editingApptId`.
"Complete & Log Session" and "Follow-up Reminder" features fully removed.
Implemented Features Checklist
[x] Enums, migration, model, DTOs, interfaces, repository, service, actions, provider, job
[x] Three calendar views, dynamic time grid, default Day view
[x] Stat cards, overdue visual, detail modal hierarchy
[x] Day/Week PDF exports, case-link/View Patient, responsive sweep
[x] Book-from-patient-profile
[x] Guest / walk-in patient booking (`guest_patient_name`, nullable `patient_id`)
[x] AM/PM time picker + flexible duration (1–480 min) on booking modal
[x] `CloseAppointmentAtEndTimeJob` retry behavior confirmed intentional (not a gap)
Known Issues / Tech Debt
Stat card is pinned to calendar **today**; day badge follows the **displayed** calendar date.
Toolbar filters affect the day badge only. Previously-flagged job retry "gap" is resolved as
intentional design.
Tests
Appointments suite green — 46 feature (`AppointmentsPageTest`) + unit coverage including walk-in
create, AM/PM compose, duration bounds, guest name on calendar/PDF. Full-suite baseline: 1689
passed, 0 failed (see Appendix B).
Related Flows
Patient Management — patient picker, phone search
Cases & Sessions — `injury_id` link
Security & Access Control — phone (plain text, confirmed)
---
7. Exercises
Status: ✅ Complete; AdminExercise historical test failures are confirmed resolved.
Roles: Admin (library), Therapist (private exercises + usage)
Domain path(s): `app/Domains/Exercises/`
Purpose
Per PRD §3.3/§4.3: an admin-maintained exercise library (read-only to therapists) plus
therapist-private "My Exercises," both usable when assigning exercises to a session.
Data Model
`exercise` table (migration `2026_04_29_000022`) — confirmed `target_munscle` and
`difficulety_klevel` typo columns (Appendix A).
`exercises_image` — `image_url` string column. Not R2-backed; documents (§8) use R2
separately, exercise images do not.
`session_exercise` — `sets`, `reps`, `duration_seconds`, `weight`, `eequipment` (typo),
`notes` (see §5).
Architecture
Models: `Exercise`, `ExerciseImage`
Actions: `CreateExerciseAction`, `UpdateExerciseAction`, `DeleteExerciseAction`
`ExerciseRepository` / `IExerciseRepository`
DTOs, Events, `ExercisePolicy`, Presenters, Support enums — all bound in `AppServiceProvider`
UI / Entry Points
Admin Exercise Library: `app/Filament/Admin/Pages/Exercises.php` → `/admin-dashboard/exercises`
Therapist "My Exercises": private CRUD via `ExercisePolicy::isOwnedByTherapist()` +
`listForPhysioTherapistOrderedByName()`, scoped to library defaults + `user_id = therapist`
Key Business Rules & Patterns
Admin library exercises are shared defaults; therapist-created exercises are private
(`user_id`-scoped) and not visible to other therapists.
`ExercisePolicy` governs edit/delete authorization for therapist-owned exercises.
Implemented Features Checklist
[x] Admin Exercise Library (CRUD, typo columns confirmed)
[x] Therapist "My Exercises" (private, policy-scoped)
[x] `session_exercise` linkage with sets/reps/duration_seconds/weight
[x] `AdminExercisesPageTest`/`AdminExerciseDetailsPageTest` — 29/29 passing; the 2
pre-existing Session 5 AdminExercise failures are no longer present
Known Issues / Tech Debt
None currently identified for AdminExercise from the latest targeted run.
Tests
AdminExercise targeted status: `AdminExercisesPageTest` 12/12 passing,
`AdminExerciseDetailsPageTest` 17/17 passing.
Related Flows
Cases & Sessions — `session_exercise` pivot
Admin — Therapists, Billing, Settings & Logs —
admin exercise library management
---
8. Storage & Documents
Status: ✅ Complete
Roles: Admin (overview), Therapist (settings widget, document uploads)
Domain path(s): `app/Domains/Storage/` (Support: `UploadGuard`, `DocumentUploadValidator`,
`R2PathBuilder`; Services: `StorageService`; Repositories, Interfaces, DTOs, Exceptions,
Commands: `ReconcileStorageUsage`). Document models/actions live in the `Patients/` and
`Injuries/` domains.
Purpose
Cloudflare R2-backed file storage for patient/case documents, with per-therapist quota
enforcement, deduplication, and admin/therapist visibility into usage.
Data Model
`patient_document`: `file_path` (renamed from `file_url`), `file_name`, `file_type`,
`file_size`, `formatted_file_size`, `file_hash`, `category`, `uploaded_by`, timestamps.
`injury_documents` — confirmed to match the same pattern: `id`, `injury_id`, `file_path`,
`file_name`, `file_type`, `file_size`, `formatted_file_size`, `file_hash`, `category`,
`uploaded_by`, timestamps.
`SessionDocument` — confirmed unused (Phase 1).
Architecture
`UploadPatientDocumentFileAction` and `UploadInjuryDocumentFileAction` — parallel actions
(not one unified action) sharing `DocumentUploadValidator`, `UploadGuard`, `R2PathBuilder`, and
`IStorageService`.
`UploadGuard` — quota enforcement before upload.
SHA-256 dedup: `hash('sha256', $contents)` in the upload file actions.
`R2PathBuilder` — path patterns:
`patients/{therapistId}/{patientId}/{uuid}.ext`
`cases/{therapistId}/{patientId}/{caseId}/{uuid}.ext`
Signed download URLs: `PatientDocumentService::getSignedDownloadUrl()`, default
`now()->addMinutes(5)`.
`ReconcileStorageUsage` — scheduled command, recalculates bytes and clears
`therapist:{id}:storage_used_bytes` and `admin:storage:stats` when `$fixed > 0` (§2).
UI / Entry Points
Admin storage overview: `app/Filament/Admin/Pages/Storage/StoragePage.php` →
`/admin-dashboard/storage`
Therapist settings storage widget: `app/Filament/Physio/Pages/Settings.php` +
`settings.blade.php` (storage section with warning/full badges)
Key Business Rules & Patterns
25 MB upload limit — resolved, fully consistent, no mismatch:
Livewire: `max:25600` (KB) in `config/livewire.php`
PHP ini: `upload_max_filesize=25M`, `post_max_size=30M` (`docker/php/uploads.ini`)
Validation: `max:25600` (Livewire) + `26_214_400` bytes (`DocumentUploadValidator`)
Blade hint text: "max 25MB"
All four layers agree — this was previously flagged as a possible inconsistency; it is
not one.
`StorageService::resolveStatus()` computes 80%/95%/100% threshold status for UI display (warning/full
badges) **and** fires in-app notifications on threshold crossing via `checkThresholds()`.
Implemented Features Checklist
[x] R2 config, `R2PathBuilder` path conventions
[x] SHA-256 dedup
[x] `UploadGuard` quota enforcement
[x] Rate limiting on uploads (20/min, §1/§2)
[x] Signed 5-minute download URLs
[x] `ReconcileStorageUsage` scheduled command
[x] Admin storage overview page + therapist settings widget
[x] 25 MB limit consistent across all 4 layers — confirmed, no fix needed
[x] `injury_documents` matches `patient_document` schema
Known Issues / Tech Debt
None open.
Tests
Not isolated in this pass; pending full-suite run.
Related Flows
Patient Management — Documents folder, upload actions
Cases & Sessions — `InjuryDocument`
Security & Access Control — rate limiting
Background Jobs & Automation — `ReconcileStorageUsage`,
Storage Alert (not wired to notifications)
---
9. Analytics
Status: ✅ Mostly Complete — Patient/Session/Case analytics implemented; Financial Analytics
remains a separate PRD §4.8.4 gap (revenue-by-month in Analytics page). Clinic ledger totals
live on the Income Statement page (§10).
Roles: Therapist
Domain path(s): `app/Filament/Physio/Pages/Analysis.php` → `/physio-dashboard/analysis`
Purpose
PRD §4.8 — therapist-scoped analytics across patients, sessions, cases, and finances, with period
filtering and export.
Data Model
No new tables — `AnalyticsRepository` queries `AppointmentSchedule`, `Patient`, `Injury`,
`WorkoutSession`.
Architecture
`AnalyticsRepository` — e.g. `getStatCards()` counts completed appointments, patients, new
patients, no-show rate; `getInactivePatients()` / `getInactivePatientsForExport()` — patients
with open cases and no completed session in 30+ days (cached `therapist:{id}:inactive_patients`,
300s TTL; busted by `AppointmentScheduleAnalyticsObserver` on appointment writes).
`resolveDateRange()` — handles weekly (Mon–Sun), monthly (1st–last), yearly (Jan–Dec), and
custom (`dateFrom`/`dateTo`) ranges.
Exports — `AnalyticsExport` (multi-sheet Excel via maatwebsite/excel, includes
`InactivePatientsSheet`); standalone `InactivePatientsExport` for the inactive-patients table
only (`Analysis::exportInactivePatients()`).
`AnalyticsTestSeeder` — requires an existing `physio@example.com` user.
UI / Entry Points
`/physio-dashboard/analysis` — period toolbar, stat cards, session/case charts, inactive-patients
table (Patient / Last session / Days inactive / Open cases) with flagged count badge and
per-section **Export** button when flagged > 0. PDF + Excel export buttons use Alpine export
lock (prevents double-click while download in flight). Styles:
`public/css/filament/Physio/Pages/analytics.css`.
Key Business Rules & Patterns / PRD §4.8 Coverage
PRD §4.8 category	Status
Patient Analytics	🔶 partially implemented — totals, new patients, **inactive-patient list**
(with dedicated Excel export) present; gender/age/nationality breakdown not confirmed
Session Analytics	✅ implemented — completed sessions, booked vs. completed, status breakdown, peak hours, busiest days
Case Analytics	✅ implemented — opened/closed, body areas, severity, completion rate
Financial Analytics	⏳ not implemented here — manual ledger on Income Statement (§10); appointment-based revenue charts still open
Implemented Features Checklist
[x] Real data via `AnalyticsRepository` (not stubbed)
[x] Period filters (weekly/monthly/yearly/custom)
[x] Multi-sheet Excel export (`AnalyticsExport`)
[x] Standalone inactive-patients Excel export (`InactivePatientsExport`)
[x] Inactive-patients table UI with flagged count + export action
[x] `AnalyticsTestSeeder`
[x] Session Analytics, Case Analytics
[🔶] Patient Analytics (partial — demographic breakdown fields unconfirmed)
[ ] Financial Analytics (PRD §4.8.4 — revenue-by-month / avg revenue per patient; distinct from §10 ledger)
Known Issues / Tech Debt
Patient Analytics breakdown completeness (gender/age/nationality) not independently confirmed —
minor.
Tests
18 Analytics tests — 3 feature (`AnalysisInactivePatientsTest`) + 15 unit
(`AnalyticsRepositoryTest`, `AnalyticsPeriodTrimTest`, `AnalysisDateRangeTest`,
`AnalyticsServiceProviderTest`) — all passing.
Related Flows
Patient Management, Cases & Sessions,
Appointments — data sources
Finance — Income Statement (§10) — manual income/expense ledger
---
10. Finance — Income Statement
Status: ✅ Complete — PRD §4.9
Roles: Therapist
Domain path(s): `app/Domains/Finance/`, `app/Filament/Physio/Pages/Finance/IncomeStatement.php`
→ `/physio-dashboard/income-statement`
Purpose
Manual income/expense ledger for clinic financial performance: categorized transactions, period
summaries, charts, printable PDF, and therapist currency preference.
Data Model
`transaction_categories` — system defaults (`therapist_id = null`) plus per-therapist custom
categories; `type` = `income` | `expense`.
`transactions` — `therapist_id` → `therapist_profiles`, `transaction_category_id`, denormalized
`type`, `description`, `amount`, `transaction_date`; indexed on `(therapist_id, transaction_date)`
and `(therapist_id, type)`.
`therapist_profiles.currency` — ISO code (default `USD`), set on Physio Settings.
Architecture
DDD under `App/Domains/Finance/`: Actions (`CreateTransactionAction`, `UpdateTransactionAction`,
`DeleteTransactionAction`, `CreateCustomCategoryAction`, `UpdateCustomCategoryAction`,
`DeleteCustomCategoryAction`, `ExportIncomeStatementAction`), Services
(`TransactionService`, `TransactionCategoryService`), Repositories, DTOs,
`CategoryHasTransactionsException`, `FinanceServiceProvider`.
`IncomeStatement` Livewire page — thin presentation; all mutations go through Actions.
Stat cards only — `TransactionRepository::cachedStatCardTotals()` (Redis, 60s TTL, version-key
bust on create/update/delete). Charts and PDF use live queries (`getChartDataForPeriod()`,
uncached `statCardTotals()`). Expense donut uses `TransactionService::rollupExpenseBreakdown()`
— top 4 categories by spend plus an **Other** slice when more than four categories have data.
Transaction table — period-scoped (same range as toolbar), cursor pagination (20/page, component
`$cursor` state, not URL-tracked — same pattern as Patients list).
UI / Entry Points
`/physio-dashboard/income-statement` — period pills (weekly / monthly / yearly), custom date
range (auto-applies via `wire:model.live`), stat grid, Quick Entry form (grid layout with
named areas; new-category row nested under Category), **Manage** link → Manage Categories modal
(`resources/views/filament/physio/pages/finance/partials/manage-categories-modal.blade.php`),
Revenue vs Expenses + Expense Breakdown charts (`wire:ignore` on canvases to prevent re-render
flash), paginated transactions table (horizontal scroll on tablet; card rows with `data-label`
on phone), Export PDF.
Styles: `public/css/filament/Physio/Pages/income-statement.css` — breakpoints at 1280 / 1199 /
1024 / 767 / 639 / 559 / 399 px plus touch-target rules.
Currency selector on `app/Filament/Physio/Pages/Settings.php`.
Key Business Rules & Patterns
Therapist scoping on every query — `therapist_id` from authenticated profile.
Category ownership — system categories shared (`therapist_id = null`, locked in UI); custom
categories scoped to therapist. Quick Entry category dropdown filters by selected transaction
`type` (income vs expense). Custom categories can be renamed anytime; delete blocked when
`CategoryHasTransactionsException` (transactions still reference the category).
System default expense categories include **Utilities** (consolidated from Water, Internet &
Phone, Generator / Fuel — see Jun 16 migration). Seeder:
`App/Domains/Finance/Database/Seeders/TransactionCategorySeeder`.
Amount must be > 0; category `type` must match transaction `type`.
Period resolution — weekly = Mon–Sun of current week; monthly = current month; yearly = current
year; custom range overrides pills.
Alpine/Livewire events — `finance-category-added`, `finance-categories-changed`,
`finance-category-delete-blocked`, `close-manage-categories-modal`, `finance-charts-updated`.
Demo data — `database/seeders/TransactionTestSeeder.php` (Jan–Jun for `physio@example.com`).
Implemented Features Checklist
[x] Migrations + models + enum + category seeder
[x] Full DDD layer (interfaces, repositories, services, actions, provider)
[x] Period filters + stat cards (revenue, expenses, net profit, margin %)
[x] Stat-card-only cache with mutation bust
[x] Charts (series + expense donut, top-4 + Other rollup) — always live; canvas `wire:ignore`
[x] Quick Entry + inline custom category (row under Category field)
[x] Manage Categories modal — rename/delete custom; system defaults read-only
[x] Transaction CRUD (Alpine draft edit modal)
[x] Period-scoped transaction table with cursor pagination + responsive card layout
[x] PDF export (`resources/views/exports/income-statement-report.blade.php`)
[x] Currency setting on Physio Settings
[x] Responsive layout — desktop / tablet / phone (toolbar, form grid, charts, table, modal)
[x] Data cleanup migrations — orphaned mis-typed categories (Jun 16)
[x] Removed legacy static `Income` stub page (slug conflict resolved)
Known Issues / Tech Debt
Quick Entry Livewire round-trips re-query transactions/categories on every field change
(stat cards remain cached; charts use `wire:ignore`). Acceptable for Phase 1; optimize later
if needed.
Tests
69 Finance tests — 29 feature (`IncomeStatementPageTest`) + 40 unit
(`CustomCategoryManagementTest`, `TransactionServiceTest`, `TransactionCategoryServiceTest`,
`TransactionListPaginationTest`) — all passing.
Related Flows
Analytics (§9) — appointment-based financial analytics still separate
Admin Billing (§12) — therapist subscription billing, not clinic ledger
Settings (§14) — currency preference overlap
---
11. Admin Dashboard
Status: 🔶 Partial — therapist, patient, and storage metrics are wired; revenue,
subscriptions, insights, and activity feed remain placeholders.
Roles: Admin
Domain path(s): `app/Filament/Admin/Pages/Dashboard.php` → `/admin-dashboard/`
Purpose
System-wide admin overview, analogous to the Therapist Dashboard.
Architecture / UI / Entry Points
`app/Filament/Admin/Pages/Dashboard.php`, route `/admin-dashboard/`. Wired via `getViewData()`:
therapist totals (`admin:therapists:stats`), patient totals (`admin:patients:stats`), system
storage (`admin:storage:stats` via `StorageService::getSystemStats()`). Revenue, subscription
MRR, insights, and activity feed are still static placeholders.
Implemented Features Checklist
[x] Page exists, route registered
[x] Therapist stats (cached)
[x] Patient stats (cached)
[x] System storage overview (cached)
[ ] Revenue / subscriptions / insights / activity feed — placeholders
Known Issues / Tech Debt
Revenue aggregate cache (`admin:revenue:*`) not implemented — deferred. Physio patient
create/unlink does not bust `admin:patients:stats` (60s TTL safety net).
Related Flows
Therapist Dashboard — same pattern for stat cards + preview lists
Infrastructure & DevOps — cache keys in §2
Storage & Documents — `admin:storage:stats`, `ReconcileStorageUsage` invalidation
---
12. Admin — Therapists, Billing, Settings & Logs
Status: 🔶 Mostly Complete — Therapist management, subscription plans, quota limits, and Settings/Logs are functional;
Billing page remains a placeholder; payment-management UI not built.
Roles: Admin
Domain path(s): `app/Domains/Therapists/Models/TherapistProfile.php`,
`app/Domains/Subscriptions/Models/{SubscriptionPlan,Subscription,Payment}.php`,
`app/Domains/Settings/Models/AdminSetting.php`,
`app/Domains/System_Loggings/Models/AuditLog.php`
Purpose
The remaining PRD §3 admin areas: therapist account lifecycle, subscription/billing, global
settings, and system/audit logs.
Data Model
`therapist_profiles` — license, type/discipline, `subscription_ends_at`, `max_patients`, `max_storage` (MB; replaces legacy `storage_quota_mb`), `storage_used_bytes`, `currency`, `lbp_rate`.
`quota_limits` — per-therapist supplemental limits (`therapist_id` → `users.id`, `number`, `type`, `note`); managed on Therapist Details via `TherapistQuotaLimitsTable`.
`add_validity_days` — admin-granted subscription extension days (`therapist_id`, `days`, `notes`).
`subscription_plans`/`subscriptions`/`payments` — plans include billing-period flags (`has_1_month` … `has_12_month`) and `max_patients`/`max_storage_mb`; `discount_subscription_plans` for promotional pricing. `Subscription` stores `duration`, `plan_json`, `discount_json`, `total_price` (status/end-date columns removed Jun 21). Active window lives on `therapist_profiles.subscription_ends_at`. `Payment` fillable unchanged — see DB Reference.
`admin_settings` — singleton, `id=1`.
`audit_logs` — append-only business audit trail (`system_errors` table dropped Jul 14, 2026).
Architecture / UI / Entry Points
Therapist Management — ✅ exists.
`app/Filament/Admin/Pages/Therapist/Therapists.php` → `/admin-dashboard/therapist/therapists`.
Creation fields: email, optional password + confirm, first/middle/last name, phone, DOB, type (discipline),
`license_nb`, `clinic_address`, `plan_id`, `duration_months`. Status toggle is a separate
action. Storage/patient caps derive from the assigned subscription plan (`max_storage`,
`max_patients` on profile); supplemental rows via **Quota Limits** table on Therapist Details.
**Onboarding WhatsApp (Jun 25):** blank password →
`TherapistAccountCreated` → activation template with `/activate/{token}`; password set →
`SendLoginReadyMessageAction` → login-ready template with `/login`. Password changes after create:
optional fields in the **Edit therapist** modal (`EditTherapist.blade.php`) — no WhatsApp.
Subscriptions & Billing — 🔶 partial.
`SubscriptionPlans` and `PlanDetails` are functional CRUD pages. The `Billing` page
(`/admin-dashboard/billing`) is a static placeholder UI. `Subscription`/`Payment` models
are used during therapist creation (assigning a plan) but there's no live payment-management
admin UI.
System Settings — ✅ exists.
`SystemSettings` page exposes editable fields: `system_name`, `time_zone`,
`session_timeout`, `maintenance_mode`, `primary_color`, `email_signature`,
`max_upload_size`, `allowed_file_types`, `payment_reminder`, `expiry_reminders`.
`brand_logo_url` is in the model's `$fillable` but not wired into the settings UI
(schema-only).
Audit trail & observability — ✅ split.
Business events: `AuditLogService` → `audit_logs` (append-only). Operational failures and
uncaught exceptions: `Log::channel('logbull')` when `LOGBULL_PROJECT_ID` is set (see §2).
Admin dashboard quick link opens LogBull UI (`http://localhost:4005`). No in-app Filament
pages for `audit_logs` or system errors in the current tree.
Key Business Rules & Patterns
`AdminSetting` — `id=1` singleton, explicit assignment.
`audit_logs` — append-only business audit trail via `AuditLogService`; ops observability in LogBull only.
**Therapist delete (mistake-account only, Jul 2026)** — Admin list/detail →
`Therapists::confirmDeleteTherapist()` → `DeleteTherapistAction` →
`CheckTherapistDeletableAction` → `TherapistDeletionGuardRepository`, then
`TherapistService::deleteTherapist()` **hard-deletes** the therapist `users` row via
`forceDelete()` so PostgreSQL `cascadeOnDelete()` constraints fire. `SoftDeletes` on `User`
remains for patient orphan cleanup and auth; therapist delete is the only admin path that
force-deletes a user.
**Deletion guard** (stricter than active-patients-only; same repository mechanism) — blocks
when **any** row exists for the therapist's `users.id` in:
| Table / column | Admin message |
|---|---|
| `patients.therapist_id` (includes soft-deleted rows; raw `DB::table`) | `This therapist has patient relationship records.` |
| `patients.user_id` (therapist also has a patient profile) | `This user has a patient profile linked.` |
| `injuries.therapist_id` | `This therapist has clinical injury records.` |
| `appointment_schedules.therapist_id` | `This therapist has appointment records.` |
| `transactions.therapist_id` | `This therapist has finance transaction records.` |
Blocked → danger toast `Cannot delete therapist` with reason from
`TherapistDeletabilityResult::message()`. Allowed → success toast + hard-delete.
**When guard passes (zero-footprint mistake account):** cascades remove therapist-owned rows
(`therapist_profiles`, `subscriptions` → `payments`, `quota_limits`, `add_validity_days`,
`transaction_categories`, `device_fingerprints`, `account_activation_tokens`, `file_usage`,
`notifications`, etc.). No clinical PHI tables are touched because the guard blocks any
patients / injuries / appointments / transactions rows first. R2 object storage is not
cleaned by FK cascade; this path does not upload clinical documents, so no R2 cleanup is
expected (see `Storage & Documents` §8 for explicit delete actions that remove blobs).
**Audit / cache:** `therapist.deleted` logged via `AuditLogService` before delete;
`admin:therapists:stats` busted in `forgetStatsCache()`.
**Tests:** `CheckTherapistDeletableActionTest`, `AdminTherapistDeleteGuardTest`.
Implemented Features Checklist
[x] Therapist account creation/management UI
[x] Therapist hard-delete with tightened deletion guard (`TherapistDeletionGuardRepository`)
[x] Welcome activation WhatsApp on therapist creation (`SendTherapistActivationMessageListener`)
[x] Subscription plan CRUD (`SubscriptionPlans`, `PlanDetails`) with billing-period flags + discounts
[x] Therapist quota limits UI (`TherapistQuotaLimitsTable` on Therapist Details)
[x] Subscription assignment + `subscription_ends_at` on profile (`TherapistSubscriptionAssignmentService`)
[ ] Billing page — currently static placeholder
[x] System Settings UI (10 editable fields)
[ ] `brand_logo_url` — schema-only, not in Settings UI
[x] Business audit trail (`audit_logs`) + LogBull ops observability (admin dashboard quick link)
Known Issues / Tech Debt
Welcome activation WhatsApp on therapist creation is implemented (PRD §3.8)
`Billing` admin page is a placeholder — real payment management UI not built
`brand_logo_url` schema-only
Tests
Not isolated in this pass.
Related Flows
Analytics / Roadmap — Income Statement (§10) and
Financial Analytics depend on Subscriptions/Payments being more fully wired
Security & Access Control — audit trail + LogBull observability
Patient Management — `therapist_id` scoping anchor created here
---
13. Background Jobs & Automation
Status: 🔶 Partial — core scheduled jobs and in-app system notifications are wired; email/SMS
delivery for most PRD §6 alerts is not implemented.
Roles: N/A (system-level)
Domain path(s): `app/Domains/Appointments/Jobs/CloseAppointmentAtEndTimeJob.php`,
`app/Domains/Storage/Commands/ReconcileStorageUsage.php`,
`app/Console/Commands/CheckSubscriptionExpiryCommand.php`,
`app/Domains/Notifications/` (in-app delivery),
`app/Domains/PatientPortal/Jobs/AutoDeclineStalePendingReportsAccessJob.php`
Purpose
One place to see every scheduled/queued automation in the system and its status.
Automation Table
Automation	Implemented	Scheduled	Notes
Appointment Reminder (24h before)	❌	—	PRD §6, Phase 2 (requires patient accounts)
No-show Detection	N/A by design	—	Manual only; `CloseAppointmentAtEndTimeJob` sets `Completed` at end time
Subscription Expiry Warning (7d/1d/past-due)	✅ in-app	`theralink:check-subscription-expiry` daily 08:00	Respects `AdminSetting.expiry_reminders`; routes to therapist + admin via `NotificationService` — no email
Storage Alert (80%/95%/100%)	✅ in-app	On upload + reconcile	`StorageService::checkThresholds()` → `StorageThresholdReached` events; 80% therapist-only, 95%/full therapist + admin
Patient Inactivity Alert	❌	—	No evidence found
Session Report Generation (weekly)	❌	—	No evidence found
`CloseAppointmentAtEndTimeJob`	✅	Per-appointment dispatch	`$tries=1` intentional, no retry — by design (§6)
`ReconcileStorageUsage`	✅	`theralink:reconcile-storage` daily 02:00	Recalculates storage usage, clears cache; triggers threshold notifications
`AutoDeclineStalePendingReportsAccessJob`	✅	Every 30 min (`routes/console.php`)	Flips `pending` reports-access rows older than 24 h to `declined` (§15)
Key Business Rules & Patterns
Per-job dispatch over polling — established pattern (`CloseAppointmentAtEndTimeJob`): one
job per entity at the exact time needed. Future automations should follow this.
`AdminSetting.payment_reminder` and `AdminSetting.expiry_reminders` (§12) exist as settings
but currently have no job/notification implementation behind them — they're configuration for
a feature that isn't built yet.
Implemented Features Checklist
[x] `CloseAppointmentAtEndTimeJob` (per-appointment, intentional no-retry)
[x] `ReconcileStorageUsage` (scheduled, recalculates usage + threshold notifications)
[x] `CheckSubscriptionExpiryCommand` (daily, in-app expiry alerts)
[x] `AutoDeclineStalePendingReportsAccessJob` (every 30 min, patient portal reports-access)
[x] In-app notification inbox — Admin, Physio, Patient panels (`BaseNotificationsPage`)
[x] Storage 80%/95%/100% in-app alerts (`StorageService::checkThresholds()`)
[x] Subscription expiry 7d/1d/past-due in-app alerts
[ ] Email/SMS delivery for system alerts
[ ] Patient inactivity alert
[ ] Weekly session report generation
Known Issues / Tech Debt
Email/SMS for system alerts not wired — in-app only (feature gap, not a bug).
`AdminSetting.payment_reminder` is unused (orphaned config).
Queued exports — `ExportPatientRecordAction`/`ExportCaseReportAction` confirmed still
synchronous (`streamDownload()`).
Tests
None specific beyond Appointments job tests (within Appendix B totals).
Related Flows
Appointments, Storage & Documents — the two
implemented jobs
Patient Portal — Phase 1 (§15) — `AutoDeclineStalePendingReportsAccessJob`
Admin — Therapists, Billing, Settings & Logs —
the orphaned reminder settings
Roadmap / Not Yet Started — overlapping unimplemented features
---
14. Roadmap / Not Yet Started
Status: mixed — several items previously listed as "not started" turned out to have partial
implementations (pages exist but are placeholders, or backend exists but isn't UI-exposed).
Roles: varies
Checklist
Templates (Clinical Forms) — PRD §4.4. 🔶 Partial. `Template`/`TemplateField`/
`FormEntry`/`FormAnswer` models all exist. The admin `Templates` page does metadata-only
CRUD (name, description, type, level, owner) — it does not manage `TemplateField` rows. A
full field-based builder exists at the domain level
(`TemplateService::createCustomTemplate()`, which accepts a fields array) for therapist custom
templates — but whether this is exposed in a therapist-facing UI is unconfirmed (Appendix
C #7).
Income Statement — moved to §10 (✅ Complete). Do not track here.
Therapist Billing (own subscription view) — PRD §4.10. ❌ Not started. The admin-side
`Billing` page is also a placeholder (§12); nothing confirmed for the therapist's own
subscription view.
Notifications (in-app) — PRD §4.11/§3.8. ✅ Implemented (Jun 25). Shared
`BaseNotificationsPage` at `/admin-dashboard/notifications`, `/physio-dashboard/notifications`,
`/patient-dashboard/notifications`. System alerts (storage, subscription expiry, account status)
delivered in-app via `NotificationService`. 12 tests in `NotificationsPageTest`. Email/SMS not wired.
Settings — PRD §4.12. 🔶 Partial. `app/Filament/Physio/Pages/Settings.php` covers Account
(profile + password), Finance prefs (currency + `lbp_rate`), and storage widget (§8). Scheduling
Preferences and Notification Preferences (PRD §4.12.4–4.12.5) not built.
- **Patient Portal — Phase 1 (limited, read-only).** ✅ Implemented (Jun 19–22, 2026).
Moved to §15. Scope: WhatsApp activation, My Files drill-down, reports-access consent,
on-demand case + session PDF reports, password change — no booking, no payment. Full file-flow reference:
`TheraLink-Patient-Account-and-Portal-Architecture.md` Part II §19–§20.
- **Patient Portal — Phase 2 (full).** ❌ Not started. No `user_identity_log`; full booking,
payment, messaging, and complete Option B isolation remain deferred. `guardian_patients` and
Phase 1 portal UI are implemented — see §15 and `TheraLink-Patient-Account-and-Portal-Architecture.md`.
Implemented Features Checklist
[🔶] Templates — metadata CRUD only (admin); field builder exists in domain, UI exposure unknown
[ ] Therapist Billing view (placeholder page exists)
[x] Notifications — in-app inbox + system alerts (see §13)
[🔶] Settings — account + currency/lbp_rate + storage; scheduling/notification prefs not built
[x] Patient Portal — Phase 1 limited account + on-demand PDF reports (see §15)
[ ] Patient Portal — Phase 2 full account (not started, as expected)
Related Flows
Therapist Dashboard — Notifications link
Analytics (§9) / Admin (§12) — Billing overlap
Patient Management — Phase 2 identity-model overlap
Storage & Documents — Settings page storage section
Finance — Income Statement (§10) — complete
Patient Portal — Phase 1 (§15) — implemented limited account
---
15. Patient Portal — Phase 1
Status: ✅ Complete for locked scope (login, My Files landing, reports-access, case + session reports, change password).
Roles: Patient (including guardian-only users with synced credentials)
Domain path(s): `app/Domains/PatientPortal/`, `app/Domains/Injuries/Repositories/InjuryRepository.php`, `app/Domains/Automation/`, `app/Domains/Patients/Services/GuardianService.php`, `app/Filament/Patient/`
Purpose
PRD §2.3 — limited read-only patient account: phone/email login, therapist relationship cards,
reports-access consent state machine, on-demand case and session PDF downloads, password change.
No booking, no payment, no messaging.
Architecture
Panel: `app/Providers/Filament/PatientPanelProvider.php` → `/patient-dashboard`.
Pages auto-discovered from `app/Filament/Patient/Pages/` plus `authenticatedRoutes()` for inline PDF viewing:
| Page | Class | Blade | CSS | Route |
|---|---|---|---|---|
| My Files (home) | `Reports.php` | `pages/reports.blade.php` | `Pages/reports.css` | `/patient-dashboard` |
| Therapist detail | `TherapistDetail.php` | `pages/therapist-detail.blade.php` | `Pages/therapist-detail.css` | `/patient-dashboard/therapist/{patientId}` |
| Case detail | `CaseDetail.php` | `pages/case-detail.blade.php` | `Pages/case-detail.css` | `/patient-dashboard/case/{injuryId}` |
| Profile | `Profile.php` | `pages/profile.blade.php` | `Pages/profile.css` | `/patient-dashboard/profile` |
| Inline case PDF view | *(Filament route)* | — | — | `/patient-dashboard/view/case/{injuryId}` |
| Inline session PDF view | *(Filament route)* | — | — | `/patient-dashboard/view/session/{sessionId}` |

Navigation: only **My Files** and **Profile** appear in the sidebar. Therapist Detail and Case Detail are drill-down pages (`shouldRegisterNavigation = false`).

Shared panel chrome: `styles.blade.php`, `sidebar-footer.blade.php`,
`public/css/filament/Patient/patient-panel.css`.

Report render actions (`app/Domains/PatientPortal/Actions/`):
- `RenderPatientCaseReportAction` → `exports/patient-case-report.blade.php` — on-demand case PDF
- `RenderPatientSessionReportAction` → `exports/patient-session-report.blade.php` — on-demand session PDF

Inline view service: `IPatientReportViewService` / `PatientReportViewService` — authorization + audit for GET view routes; returns PDF for `Content-Disposition: inline`.

Nothing written to R2 or disk — download uses `streamDownload()`; inline view uses panel GET routes.
Case report availability: `injuries.report_generated_at` set on first close via
`InjuryRepository::withReportAvailabilityFlag()` (synchronous, no queue). Portal gate:
`approved` + `status = closed` + `hasReport()`.
Domain layer (`app/Domains/PatientPortal/`):
- `PatientPortalService` / `PatientPortalRepository` — reports-access approve/decline,
`sendActivationLink()`, activation context helpers
- `PatientReportViewService` — inline PDF view authorization + audit (`patient.*_viewed`)
- `AccountActivationService` — token issue/consume, phone validation, rate limit, guardian target
user resolution, `activateAccountWithPassword()` (business logic home as of Jun 20)
- `SendPatientActivationAction` — thin orchestrator (validate → prep → event → resend audit)
- `ActivateAccountAction` — thin orchestrator (password validation → service)
- `PatientPortalAccountCreated` event → `SendActivationMessageListener`
- `AutoDeclineStalePendingReportsAccessJob` — scheduled every 30 min in `routes/console.php`
WhatsApp / activation (`app/Domains/Automation/` + portal):
- `AccountActivationService::issueActivationUrl()` — 48 h token on activation **target user**
- `NotificationDispatcher::sendActivationMessage()` (patient phone → guardian fallback),
`SendPatientActivationMessageAction`, `WhatsAppChannel` (`IMessageChannel`)
- Twilio Content Template: token as variable `1`; config `services.twilio.whatsapp_activation_template`
- Therapist onboarding: `TherapistAccountCreated` → `SendTherapistActivationMessageListener` (queued) → `IMessageChannel`
- Public activation page: `GET/POST /activate/{token}` → `ActivateAccountController`
Creation + manual resend paths call `PatientPortalService::sendActivationLink()` from:
- `PatientService::createForTherapist()` — auto-send after new user create (Jun 20 restored)
- `AdminCreatePatientAction::execute()` — same
- `ManagesPatientPortalActivation::sendActivationLink()` — admin + physio B2 section
- `ManagesPatientPortalActivation::resendActivationLinkFromMenu()` — physio 3-dot menu only
Guardian model: `GuardianService`, `GuardianPatient` pivot (`guardian_patients` table).
Login: shared `/login` via `FortifyServiceProvider` + `LoginResponse` (phone or email).
First login flips `account_claimed_at` and `not_applicable → pending` for non-first relationships.
UI / Entry Points
Patient: `/patient-dashboard` (My Files home), `/patient-dashboard/therapist/{patientId}`,
`/patient-dashboard/case/{injuryId}`, `/patient-dashboard/profile`,
`/patient-dashboard/view/case/{injuryId}` and `/patient-dashboard/view/session/{sessionId}` (inline PDF).
Public: `/activate/{token}` — set password from WhatsApp link (48 h expiry).
All three public auth forms include Cloudflare Turnstile (`<x-turnstile-widget />`); server
verification via `VerifyTurnstileTokenAction` before credentials/OTP/activation logic runs.
Public password recovery (all roles with `canRequestPasswordReset()`):
`/forgot-password` → `POST /forgot-password` → `/verify-reset-otp` → `/reset-password/{token}`.
Phone input → WhatsApp OTP; email input → `ResetPasswordNotification` email OTP. After OTP
verify, Fortify broker token issued; guest completes reset on `POST /reset-password`
(`ResetPasswordController` + `ResetUserPassword` — revokes all DB sessions + rotates
`remember_token`, audit `user.other_sessions_revoked_on_reset`).

Drill-down UX (Jun 22): **My Files** (therapist cards + consent) → **Therapist Detail** (case list) → **Case Detail** (session table + report actions).

Case report flow:
```
[Case closes] → InjuryRepository sets report_generated_at (first close only)
[Patient — Case Detail] → approved + closed + hasReport()
    → View: GET /patient-dashboard/view/case/{injuryId} (inline; audit: patient.case_report_viewed)
    → Download: CaseDetail::downloadCaseReport() → streamDownload (audit: patient.case_report_downloaded)
```

Session report flow:
```
[Patient — Case Detail] → session history table per case
    → View: GET /patient-dashboard/view/session/{sessionId} (inline; audit: patient.session_report_viewed)
    → Download: CaseDetail::downloadSessionReport() → streamDownload (audit: patient.session_report_downloaded)
```
Admin: `PatientDetail` — shared B2 activation section (`sendActivationLink()` via
`ManagesPatientPortalActivation`); optional password on create (`add-patient-modal`) and in
inline identity **Edit** form (`AdminResetUserPasswordAction`, no WhatsApp).
Therapist: `PatientProfile` — same B2 section + 3-dot overflow **Resend activation link** (only when `canReceiveActivationResend()`).
Both panels: activation section uses BEM markup (`portal-activation__*`) + panel-scoped CSS
(not Tailwind utilities in the partial).
Therapist + admin creation: auto-send onboarding WhatsApp on new `users` rows — token path or login-ready path depending on whether password was set on create.
Key Business Rules & Patterns
Dual ownership — direct (`patients.user_id = auth()->id()`) or guardian
(`guardian_patients.guardian_user_id = auth()->id()`). Canonical check:
`PatientPortalRepository::userOwnsPatient()`.
Reports-access states: `not_applicable` → `pending` → `approved` / `declined`. Auto-decline
after 24 h on `pending_since`. `declined` blocks reports only — not appointments or dashboard.
Activation WhatsApp — link-based, not plaintext password. Token stored hashed in
`account_activation_tokens`; WhatsApp template variable `1` + message body include `/activate/{token}` URL (48 h).
Guardian routing — `AccountActivationService::resolveActivationTargetUser()` issues token on
guardian-only user when child has no phone; WhatsApp goes to guardian phone via `NotificationDispatcher::resolvePhone()`.
Rate limit — **1 send per activation target user per hour** (`AccountActivationService::MAX_SENDS_PER_HOUR`);
key `portal-activation:{targetUser.id}`. Exceeded → inline error + warning toast on all resend surfaces.
Resend UI — shown only when `User::canReceiveActivationResend()` (unconsumed token, not claimed).
Admin-password users (`wasProvisionedWithAdminPassword()`) never see resend controls; detail pages show **Awaiting first login** instead.
Claimed-account guard — resend blocked when target user has `account_claimed_at` set (toast:
"This patient has already logged in."). Activation section hidden when complete or admin-password path.
`account_claimed_at` — stamped on **first successful login for all roles** (`LoginResponse`); patient-only side effects: reports-access flip and guardian link removal on child claim.
`User::canRequestPasswordReset()` — therapists require `account_claimed_at`; patients also pass with a consumed activation token. **`is_temporary_password` column removed** (Jun 25).
Password recovery — OTP + broker token flow; anti-enumeration silent failures for unknown/
unactivated identifiers; neutral WhatsApp delivery-failure copy; submit rate limit 5/15min
per email+IP (`PasswordResetSubmitGuard`). Covered by `PasswordResetTest.php` + unit guards.
Change Password wiring — profile blade must call `savePassword` (not `changePassword`).
Implemented Features Checklist
[x] Patient panel registration + auth middleware
[x] Phone/email login → `/patient-dashboard`
[x] Dashboard — multi-therapist stats strip, therapist cards, guardian banner (My Files landing)
[x] Reports page — pending/approved/declined sections, approve/decline actions, View details drill-down
[x] Therapist Detail + Case Detail — three-screen navigation (Jun 22)
[x] Profile — identity editing + `savePassword()` (patient self-service password change)
[x] Admin optional password on therapist/patient create + edit forms (`AdminResetUserPasswordAction` on edit; no WhatsApp)
[x] Unified onboarding — token path + admin-password/login-ready path (Jun 25)
[x] Guardian model + credential sync at child-patient creation
[x] WhatsApp onboarding on new-user creation (token path; login-ready when admin sets password)
[x] Token-based activation link (`/activate/{token}`) + `account_activation_tokens` table
[x] Manual resend — admin B2, physio B2, physio 3-dot, therapist `TherapistDetails` (token-path only)
[x] Rate limit 1/hour per target user + inline + toast UX on all resend entry points
[x] Resend UI hidden for admin-password users; server rejects via `canReceiveActivationResend()`
[x] Claimed-account guard on all manual resend paths
[x] Activation section styling — BEM + panel CSS (admin `patient-detail.css`, physio `patientDetails.css`)
[x] DDD refactor — activation business logic in `AccountActivationService` (Jun 20)
[x] Reports-access state machine + auto-decline job
[x] Security pass — ownership, cross-guardian isolation, no activation secrets in logs
[x] Case report — `report_generated_at` auto-flag; View + Download on Case Detail
[x] Session report — on-demand PDF per session row on Case Detail (View + Download)
[x] Inline PDF view routes — Filament `authenticatedRoutes()` + `PatientReportViewService`
[x] Report security pass — encrypted-field render, audit payload, ownership on view routes (Jun 22)
[x] Password recovery hardening — enumeration-safe responses, submit rate limit, session revocation (Jul 1)
[x] Turnstile bot protection on login, forgot-password, and activate forms (Jul 11)
[ ] Guardian-only password recovery if WhatsApp lost
Known Issues / Tech Debt
`Profile` password-change logic in Filament page (not a dedicated Action) — minor DDD drift.
Guardian-only users with no linked child patient row still lack a dedicated recovery path.
Tests
`PatientPortalSecurityPassTest`, `PatientActivationRateLimitTest`, `PatientActivationResendTest`,
`PatientActivationLinkTest`, `PatientActivationConfirmTest`, `ActivationScaffoldingTest`,
`PatientDashboardTest`, `PatientCaseReportDownloadTest`, `PatientReportViewTest`,
`PatientSessionReportDownloadTest`, `AutoDeclineReportsAccessTest`, `PhoneLoginTest`, `PatientCreationActivationMessageTest`, `TurnstileLoginTest`.
Full-suite baseline (Jun 22): **1331 passed** (superseded). Current baseline (Jul 11): **1689 passed, 0 failed** (9941 assertions).
Related Flows
Patient Management (§4) — creation paths, guardian linking, case close → report flag
Security & Access Control (§1) — phone normalization, `is_active` gate
Background Jobs & Automation (§13) — `AutoDeclineStalePendingReportsAccessJob`
Admin — Therapists, Billing, Settings & Logs (§12) — `PatientDetail` portal actions
Roadmap (§14) — Phase 2 full portal deferred
Detailed reference: `TheraLink-Patient-Account-and-Portal-Architecture.md` (Part II §19.1 report generation, §20 file flows, Part III security audit).
> **Follow-up:** `TheraLink-DB-Reference.md` documents `injuries.report_generated_at` (Jun 22).
---
Appendix A — Known DB Column Typos & Stale Index Names
> ⚠️ These typos exist in the live schema. **Do NOT correct via migration.** Use these exact
> names in all code, tests, and queries.
Table	Column (as-is)	Intended meaning
`patients`	`reffered_by`	`referred_by`
`medication_history`	`medicationm_name`	`medication_name`
`session_exercise`	`eequipment`	`equipment`
`exercise`	`target_munscle`	`target_muscle`
`exercise`	`difficulety_klevel`	`difficulty_level`
Also: `PreviousRehabilation` (one `l`) — intentional, do not rename. `medical_history.alchohol_use` was dropped in `2026_06_02_000003` — do not reintroduce. Migration numbering gap
`2026_04_29_000014`/`000015` — do not reuse.
Stale index/column names — do not use these, they don't exist:
Stale name (from old docs)	Reality
`injuries.patient_id`	Does not exist. `injuries` has `user_id` + `therapist_id` (both → `users`, both `cascadeOnDelete()`). See §5.
`idx_injuries_patient_id`	Does not exist. Real index: composite `(user_id, therapist_id)` from the create migration.
`idx_injuries_patient_status`	Does not exist. Real index: `idx_injuries_user_status` on `(user_id, status)`, added by `2026_05_23_000004_add_performance_indexes.php`.
These stale names originated in `TheraLink-DB-Reference.md` (pre-identity-model-refactor) and
were copied into the original Task 5 audit prompt. This document (`TheraLink-Project-Flows.md`)
is now the corrected reference.
---
Appendix B — Cumulative Test Results
Checkpoint	Result
Session 1 (May 17)	350 passed (185 unit + 165 feature), 0 failed
Session 2 (May 23)	392 passed, 0 failed
Session 5 (May 29)	738 passed, 2 failed (pre-existing `AdminExercise`, unrelated); Appointments 270/270
Session 8 (Jun 1)	+6 admin-pagination tests, all passing
Jun 14 follow-up	909 passed, 9 failed (2146 assertions); all failures in `AppointmentsPageTest`
Jun 15 follow-up	974 passed, 9 failed (2377 assertions); +65 Finance tests; `ErrorsPageTest` pre-existing failure fixed; all 9 remaining failures in `AppointmentsPageTest`
Jun 15 follow-up 2	988 passed, 9 failed (2419 assertions); Income Statement hardening — cursor pagination, stat-card-only cache, responsive CSS; 42 Finance tests total
Jun 15 follow-up 3	994 passed, 0 failed — Physio/Admin dashboard cache wiring; `countForDate` all-status alignment; `AppointmentsPageTest` drift fixed; `admin:storage:stats` reconcile invalidation
Jun 16 follow-up	Income Statement — custom category rename/delete (Manage modal), expense breakdown top-4 + Other rollup, Utilities category consolidation, responsive CSS overhaul, chart `wire:ignore`; 69 Finance tests (29 feature + 40 unit), all passing. Appointments — guest/walk-in booking (`guest_patient_name`), nullable `patient_id`, AM/PM time picker, flexible duration 1–480 min. Analytics — inactive-patients table export (`InactivePatientsExport`), export-lock UX on PDF/Excel; 18 Analytics tests, all passing.
Jun 23 follow-up	WhatsApp activation channel — `SmsChannel`/`ISmsChannel` replaced by `WhatsAppChannel`/`IMessageChannel` (Twilio Content Template). Patient: `SendActivationMessageListener` → `SendPatientActivationMessageAction` → `NotificationDispatcher::sendActivationMessage()`. Therapist: `SendTherapistActivationMessageListener` on `TherapistAccountCreated`. Test rename: `PatientCreationActivationMessageTest`. See `TheraLink-Patient-Account-and-Portal-Architecture.md` §15 / §20.1.
Jun 20 follow-up	Portal activation hardening — token WhatsApp flow, auto-send on create restored, physio 3-dot resend, claimed-account guard, rate limit tightened to 1/hour (target-user key), resend UX (inline + toast), activation card BEM/CSS styling, DDD refactor (`AccountActivationService`). Full suite: **1316 passed, 0 failed** (8365 assertions). See §15 and Architecture doc Part II §15 / §20.1.
Jun 19 follow-up	Phase 1 Patient Portal — login, dashboard, reports-access, change password, guardian model, activation messaging, security pass. Full suite: **1219 passed, 0 failed** (7987 assertions). See `TheraLink-Patient-Account-and-Portal-Architecture.md` Part II §20 and `TheraLink-Project-Flows.md` §15.
Jun 25 follow-up	In-app notifications — shared inbox (`BaseNotificationsPage`), system alert routing (`NotificationService`), storage threshold + subscription expiry commands; `notifications` table columns (`user_id`, `body`, `read_at`, `severity`). 12 `NotificationsPageTest` tests passing.
Jun 29 follow-up	LogBull Docker service + optional slow-query/failed-job logging; therapist `quota_limits` + `add_validity_days`; subscription restructure (`subscription_ends_at`, plan billing-period flags, discounts); `max_storage`/`max_patients` replace `storage_quota_mb`; `lbp_rate` on Settings. Full suite: **1417 passed, 0 failed** (8706 assertions).
Jul 1 follow-up	Flow 1 password-recovery audit — anti-enumeration on forgot-password (email silent path + neutral WhatsApp failure copy); `POST /reset-password` submit rate limit (`PasswordResetSubmitGuard`, 5/15min per email+IP); session revocation on reset (`RevokeUserSessionsAction`). Full suite: **1441 passed, 0 failed** (8849 assertions). See §1 / §15 and Architecture doc Part II §15 / Part III §25.
Jul 11 follow-up	Cloudflare Turnstile bot protection — `VerifyTurnstile` middleware on `POST /login` (before lockout throttle); `VerifyTurnstileTokenAction` on `POST /forgot-password` and `POST /activate/{token}`; Blade components `turnstile-scripts` / `turnstile-widget`; config `services.turnstile`. Full suite: **1689 passed, 0 failed** (9941 assertions). See §1 / §15 and Architecture doc Part II §15 / Part III §25.
Jul 14 follow-up	Observability split — `system_errors` table + `SystemError` model + admin Errors page removed (`2026_07_14_000001_drop_system_errors_table`); `UncaughtExceptionReporter` → LogBull `exception.uncaught`; six production failure sites + CSP/slow-query/failed-job on `logbull` channel only; business audit via `audit_logs` / `AuditLogService` (no `Log::info` in `app/`). New audit events: `therapist.deleted`, `patient.document_uploaded`, `injury.document_uploaded`, `exercise.created`/`updated`/`deleted`, `injury.opened`/`closed`, `user.password_reset_completed`; `patient.portal_activated` canonical at first login (`LoginResponse`). See §1 / §2 / §12.
Jul 19 follow-up	Therapist hard-delete — `TherapistService::deleteTherapist()` uses `User::forceDelete()` (DB cascades). `TherapistDeletionGuardRepository` blocks when any `patients` row (incl. soft-deleted), `injuries`, `appointment_schedules`, or `transactions` exists for the therapist; only zero-footprint mistake accounts may delete. Tests: `CheckTherapistDeletableActionTest`, `AdminTherapistDeleteGuardTest`. See §12.
> Current command used: `docker compose exec -T app php artisan test --env=testing`.
> AdminExercise targeted status is clean: `AdminExercisesPageTest` 12/12 passing and
> `AdminExerciseDetailsPageTest` 17/17 passing.
---
Appendix C — Remaining Open Items
Down from 8 to 2 after Jun 29 follow-up.
⚪ Confirm Templates field-builder UI exposure (§14). `TemplateService::createCustomTemplate()`
supports field-based templates at the domain level — is this reachable from any
therapist-facing UI, or only the admin metadata-only page?
⚪ `DecryptsRouteIds` trait usage (§1). Low priority — confirm whether it's actually used
anywhere or is dead code.
Resolved and removed from this checklist:
Therapist Settings page scope — Account + currency/`lbp_rate` + storage confirmed (§4.12); scheduling/notification prefs remain open in §14.
Notifications page functional status — ✅ in-app inbox + system alerts confirmed (`NotificationsPageTest` 12/12).
`Patient::injuries()` therapist-scoping gap — fixed with therapist-scoped relationship and
regression test coverage.
CI `.env.testing` `DB_HOST` mismatch — `.env.testing` now uses `127.0.0.1`; Docker-local
override in `tests/Pest.php` intentionally keeps `postgres`.
Full-suite baseline — current baseline is **1689 passed, 0 failed** (Jul 11, 2026).
AppointmentsPageTest drift — resolved (removed stale `$newCaseId` / case-picker tests; modal
assertions updated).
Physio/Admin dashboard wiring — therapist/patient/storage stat cards wired; Physio schedule
preview (5 rows + View all) live via `getForDate`.
`countForDate` — counts all statuses (stat card aligned with day header when viewing today +
All Statuses).
AdminExercise test status — 29/29 targeted AdminExercise tests passing.
Admin pagination filtered/unfiltered count — confirmed working correctly (§4).
`patient_therapist_visits` cleanup — confirmed limited/safe admin-only usage (§1); cleanup
is optional, not required.