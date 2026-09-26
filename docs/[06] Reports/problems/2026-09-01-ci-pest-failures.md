# CI Pest Failures — 2026-09-01

**Command:** `./vendor/bin/pest` (GitHub Actions `tests.yml`)  
**Run ended:** 2026-09-01  
**Duration:** 846.37s (~14.1 min)  
**Exit code:** 2

**Context:** Full suite on `ubuntu-latest` / PHP 8.4 against Postgres 15 (`theralink_test`). Workflow copies `.env.example` then runs Pest. No Redis or retired observability services are provisioned in CI.

**Fix session:** Failures were diagnosed and patched the same day. Targeted Docker re-runs of the affected files passed after the changes below.

---

## Summary

| Result | Count |
|--------|------:|
| Passed | 3156 |
| Failed | 11 |
| Risky | 2 |
| Skipped | 7 |
| Assertions | 17854 |

**Re-verification (2026-09-01, Docker `therapist-system-app-1`):** All 11 originally failing tests (and their parent files, except the two huge Filament pages which were filtered to the failing cases) pass in isolation against the current codebase.

---

## Failures (11)

### 1. retired observability channel tap never attached in CI (1) — **RESOLVED**

**File:** `tests/Unit/Core/Logging/RetiredObservabilityRedactionProcessorTest.php`  
**Test:** `it applies redaction and level filtering to the runtime logging channel`

**Error:**

```
Failed asserting that an array contains 'App\Core\Logging\loggingRedactionProcessor'.
```

at `tests/Unit/Core/Logging/RetiredObservabilityRedactionProcessorTest.php:55`.

**Cause:** `.env.example` ships `RETIRED_OBSERVABILITY_ENV=` (empty). PHPUnit does **not** override an already-set env var, so `phpunit.xml`’s `theralink-test` value never wins in CI or Docker Compose.

`logging\Handlers\LaravelHandler` throws when `project_id` or `host` is blank. Laravel’s `LogManager::get()` catches that and silently swaps in the **emergency file logger**. Channel taps (`TaploggingChannel` → `loggingRedactionProcessor` + `FilterHandler`) never run.

**Fix applied:**

- New factory `app/Core/Logging/MakeloggingLogger.php` is the `logging` channel `via`. Blank config yields a Monolog logger with `NullHandler` so taps still attach. Configured retired observability still delegated to `LaravelHandler`.
- `TapRedactingLogChannel::monolog()` unwraps nested `Illuminate\Log\Logger` wrappers before pushing the processor.
- Regression test: `it still taps redaction when logging is unconfigured`.

---

### 2. `revertToScheduled` rejected past appointment windows (4) — **RESOLVED**

**File:** `tests/Unit/Domains/Appointments/Services/AppointmentServiceTest.php`  
**Tests:**

- `revertToScheduled → it transitions completed → scheduled successfully`
- `revertToScheduled → it transitions cancelled → scheduled successfully`
- `revertToScheduled → it transitions missed → scheduled successfully`
- `revertToScheduled → it re-arms the auto-close job when reverting a completed appointment`

**Error:**

```
InvalidStatusTransitionException
Cannot set an appointment back to scheduled after its end time has passed.
```

at `app/Domains/Appointments/Services/AppointmentService.php:352`.

**Cause:** Production guard is correct — a closed window must not be set back to Scheduled (the auto-close job would complete it again immediately). Fixture helper `svcMakeAppt()` defaults to `2026-06-01 10:00`. The suite ran on **2026-09-01**, so every default appointment was already past. The `revertToScheduled` describe block did not freeze `Carbon::setTestNow()`.

**Fix applied:**

- `revertToScheduled` describe now freezes time at `2026-05-15` (before the default window).
- New unhappy-path test: `it throws InvalidStatusTransitionException when the appointment window has already closed` (time frozen at `2026-06-02`).

Production `AppointmentService::revertToScheduled()` was **not** changed.

---

### 3. Guardian Redis session revocation — host `redis` does not resolve in CI (1) — **RESOLVED**

**File:** `tests/Feature/Domains/PatientPortal/GuardianPortalAccessTransferTest.php`  
**Test:** `Guardian portal access transfer — redis session store → it destroys live redis-backed sessions indexed for revocation`

**Error:**

```
StreamInitException
php_network_getaddresses: getaddrinfo for redis failed: Temporary failure in name resolution [tcp://redis:6379]
```

at `vendor/predis/predis/src/Connection/Resource/StreamFactory.php:241`  
called from `tests/Feature/Domains/PatientPortal/GuardianPortalAccessTransferTest.php:263` (`Cache::store('redis')->flush()`).

**Cause:** Test only skipped when the Redis **extension/client** was missing. CI copies `.env.example` (`REDIS_HOST=redis`) but the workflow has **no Redis service**. Predis then fails DNS. Local Docker has Redis, so this only failed on GitHub Actions.

**Fix applied:** Ping `Redis::connection()` before switching the session/cache driver; `markTestSkipped` on any connection throwable — same contract as `tests/Unit/Infrastructure/RedisConnectionTest.php`.

---

### 4. Case report PDF missing session pain `7 → 4` (1) — **RESOLVED**

**File:** `tests/Feature/Exports/PhysicalExamExportRenderingTest.php`  
**Test:** `it renders the case detail sections only in the case report export`

**Error:** HTML did not contain `7 → 4` (`tests/Feature/Exports/PhysicalExamExportRenderingTest.php:142`).

**Cause:** `resources/views/exports/case-report.blade.php` sessions table had `# / Date / Duration / Progression / Notes` only. `pain_level_before` / `pain_level_after` (seeded as 7 and 4) were never rendered. Therapist case detail still shows `Pain 7→4`.

**Fix applied:** Added a **Pain** column: `7 → 4` when either side is set, otherwise `—`.

---

### 5. Patient session report PDF missing pain `7/10` and status (1) — **RESOLVED**

**File:** `tests/Feature/Filament/Patient/PatientSessionReportDownloadTest.php`  
**Test:** `it renders a session PDF with exercises and pain values via the render action`

**Error:** HTML did not contain `7/10` (`tests/Feature/Filament/Patient/PatientSessionReportDownloadTest.php:197`). The same assertion chain also required `4/10` and `Completed`.

**Cause:** `resources/views/exports/patient-session-report.blade.php` overview only had Date and Duration. Pain and status were dropped from the patient-facing PDF while tests still specified them.

**Fix applied:** Overview now includes Pain before / Pain after (`N/10`, or `—` when null so the null-pain test does not see `0/10`) and Status **Completed**.

---

### 6. Soft-deleted clinic name not in appointment detail payload (1) — **RESOLVED**

**File:** `tests/Feature/Filament/Physio/AppointmentsPageTest.php`  
**Test:** `it still shows a soft-deleted location name in the detail panel for a past appointment`

**Error:** Livewire HTML did not contain `"Old Downtown Clinic"` (`tests/Feature/Filament/Physio/AppointmentsPageTest.php:1045`).

**Cause (two layers):**

1. **UI:** Detail overlay is Alpine-only (`x-text="detail?.locationLabel"`). Location names live in `getCalendarEvents()` JSON, not in the Livewire-rendered HTML, so `assertSee` could never pass for a unique clinic name.
2. **Data:** `AppointmentDetailPayload::locationLabel()` trusted an eager-loaded `therapistLocation` even when it was `null` (default SoftDeletes scope). `findForTherapist()` did not eager-load the location `withTrashed()`.

**Fix applied:**

- `locationLabel()` falls back to `therapistLocation()->withTrashed()` when the loaded relation is null.
- `AppointmentRepository::findForTherapist()` eager-loads `therapistLocation` with `withTrashed()`.
- Test asserts `extendedProps.detail.locationLabel` on `getCalendarEvents('2026-05-26', '2026-05-27')`.

---

### 7. Lebanon 7-digit `+9618199992` no longer invalid (1) — **RESOLVED**

**File:** `tests/Feature/Filament/Physio/PatientsListPageTest.php`  
**Test:** `Add patient phone contact validation → it rejects an invalid lebanon patient phone length`

**Error:** `Component has no errors.` — `assertHasErrors(['addForm_phone'])` failed (`tests/Feature/Filament/Physio/PatientsListPageTest.php:1786`).

**Cause:** Test used `+9618199992` (7 local digits, comment “7 local digits”). `PhoneE164Normalizer` now pads 7-digit non-`3` country-code numbers to 8-digit local (`08199992`), which `PhoneNumberRules::isValid()` accepts. That padding is intentional (country-code picker / `creates a patient from a country-code composed +961 seven-digit local number`).

**Fix applied:** Invalid-length fixture is now `+961819999` (6 local digits), which still fails the 7-or-8 rule. Production phone rules were **not** loosened.

---

### 8. Public nav locale-toggle regex exhausted PCRE backtracking (1) — **RESOLVED**

**File:** `tests/Feature/Public/PublicPagesI18nTest.php`  
**Test:** `it keeps the locale toggle grouped away from the logo in nav markup`

**Error:**

```
Exception
Regular expression cannot be matched: Backtrack limit exhausted
```

at `tests/Feature/Public/PublicPagesI18nTest.php:81`.

**Cause:** Pattern `/<div class="tl-nav__actions">[\s\S]*tl-nav__locale[\s\S]*tl-nav__signin[\s\S]*<\/div>/` is greedy over the entire Arabic homepage (large HTML + CSS). PCRE backtracks from the end of the document looking for `</div>` until the backtrack limit.

Markup itself was already correct: `resources/views/partials/public-nav.blade.php` groups `tl-nav__locale` then `tl-nav__signin` inside `tl-nav__actions`.

**Fix applied:** Slice HTML from `<div class="tl-nav__actions">` to `tl-nav__mobile-menu` and `toContain` both class names. No unbounded regex.

---

## Not in this batch (reported but not failing assertions)

| Kind | Count | Notes |
|------|------:|-------|
| Risky | 2 | Suite output listed 2 risky tests; not investigated in this pass. |
| Skipped | 7 | Expected skips (missing services / environment). Redis skip added in §3 will increase this on CI. |

---

## Files touched

| Area | Path |
|------|------|
| retired observability factory | `app/Core/Logging/MakeloggingLogger.php` |
| retired observability taps | `app/Core/Logging/TaploggingChannel.php`, `app/Core/Logging/TapRedactingLogChannel.php` |
| Logging config | `config/logging.php` (`via` → `MakeloggingLogger`) |
| Appointments | `app/Domains/Appointments/Services/AppointmentService.php` (unchanged), `app/Domains/Appointments/Repositories/AppointmentRepository.php`, `app/Filament/Physio/Support/AppointmentDetailPayload.php` |
| Case PDF | `resources/views/exports/case-report.blade.php` |
| Session PDF | `resources/views/exports/patient-session-report.blade.php` |
| Tests | `tests/Unit/Core/Logging/RetiredObservabilityRedactionProcessorTest.php`, `tests/Unit/Domains/Appointments/Services/AppointmentServiceTest.php`, `tests/Feature/Domains/PatientPortal/GuardianPortalAccessTransferTest.php`, `tests/Feature/Filament/Physio/AppointmentsPageTest.php`, `tests/Feature/Filament/Physio/PatientsListPageTest.php`, `tests/Feature/Public/PublicPagesI18nTest.php` |

---

## CI vs local Docker (why some only failed on GitHub)

| Factor | GitHub Actions | Local Compose |
|--------|----------------|---------------|
| `RETIRED_OBSERVABILITY_ENV` | Empty from `.env.example`; phpunit.xml does not override | Empty from `docker-compose.local.yml` unless `.env` sets it |
| Redis | Not a workflow service; `REDIS_HOST=redis` does not resolve | `therapist-system-redis-1` healthy |
| “Today” | 2026-09-01 (hard-coded appointment dates in the past) | Same calendar date unless `Carbon::setTestNow()` |

---

## Suggested follow-ups (not done)

1. Add a Redis service to `.github/workflows/tests.yml` if Redis-backed session revocation should be **enforced** in CI rather than skipped.
2. Prefer relative dates (`now()->addDay()`) in appointment fixtures that must be in the future, so the suite does not depend on freezing 2026 clocks.
3. Triage the **2 risky** tests from this run separately.
