# Tasks 21–27 — Combined Verification + Fix Pass (Final Report)

**Date:** 2026-07-14  
**Rule observed:** No `git add`, `git commit`, or `git push` performed.

---

## 1. Task 21+22 Bisect Result

### Git stash workflow

**Before stash (`git status --short`):**
```
 M app/Providers/AppServiceProvider.php
 M docker-compose.yml
 M "docs/[04] Main/TheraLink-Project-Flows.md"
?? app/Core/Health/
?? docker/app-healthcheck.sh
?? docs/najdi/
?? tests/Feature/Auth/LoginIdempotencyTest.php
?? tests/Feature/Health/
?? tests/Unit/Core/Auth/LoginIdempotencyTest.php
?? tests/Unit/Core/Health/
```

**After `git stash --include-untracked`:** clean tree (no output from `git status --short`).

**After `git stash pop`:** same Task 21/22 files restored as above.

### Baseline full-suite run (clean tree, no Task 21/22 changes)

Raw summary line:
```
  Tests:    3 skipped, 1818 passed (10523 assertions)
  Duration: 354.91s
```

Failing test names: **none** (exit code 0).

### After-stash full-suite run (with Task 21/22 changes)

Raw summary line:
```
  Tests:    3 skipped, 1837 passed (10586 assertions)
  Duration: 339.75s
```

Failing test names: **none** (exit code 0).

### Three-way failure diff

| Category | Tests |
|---|---|
| Failing in **both** | *(none)* |
| Failing **only after** (real regression) | *(none)* |
| Failing **only in baseline** | *(none)* |

**Conclusion:** The previously reported 11 → 61 failure jump **does not reproduce** in this environment. Both runs pass with zero failures. The +19 test count on the after run matches the new Task 21/22 tests (login idempotency + health listener tests).

### DiagnosingHealth listener diagnosis (Step 6)

No only-after failures required a fix. For reference, the Task 22 listener (`CheckDependencyHealth`) is registered in `AppServiceProvider` and probes DB + Redis only when Laravel dispatches `DiagnosingHealth` (i.e. on `GET /up`). It does **not** fire during unrelated tests unless those tests hit `/up`. No regression fix was applied.

### Healthcheck script confirmation

```
-rwxr-xr-x 1 user user 210 Jul 14 14:32 docker/app-healthcheck.sh
```

Contents:
```sh
#!/bin/sh
set -e

# The app container runs PHP-FPM only (no HTTP listener on localhost).
# /up is served by nginx → app:9000; probe the same route via the nginx service.
curl -fsS http://nginx/up > /dev/null
```

Confirmed: real executable file, not a Docker-created directory.

### Container health inspect

```
docker inspect --format='{{json .State.Health}}' myproject-app-1
→ null
```

`docker-compose.yml` defines a healthcheck for `app`, but the running container (`myproject-app-1`, Up 58+ minutes) predates the compose change and was not recreated — so Docker reports no health state. This is an environment/recreate issue, not a missing script.

### Post-bisect regression fix

**None required.** No code changes made in Step 1.

---

## 2. Task 23 — Harden 10 Fragile Raw SQL Sites

### Site-by-site changes

#### `AnalyticsRepository.php` — lines 213–214, 222–223 (enum `CASE WHEN`)

**Before:** `AppointmentStatus::Cancelled->value` / `Completed->value` interpolated into `DB::raw("SUM(CASE WHEN status != '{$cancelled}' ...")`.

**After:** `selectRaw('SUM(CASE WHEN status != ? THEN 1 ELSE 0 END) AS booked', [$cancelled])` and `selectRaw('SUM(CASE WHEN status = ? THEN 1 ELSE 0 END) AS completed', [$completedStatus])` — enum values bound, not concatenated.

#### `AnalyticsRepository.php` — lines 308, 319 (`{$openedBucket}` / `{$closedBucket}`)

**Before:** boolean ternary assigned SQL fragment strings inline.

**After:** `injuryPeriodBucketExpression(bool $groupByDay, string $column)` with closed `match ($groupByDay)` returning only `{$column}::date` or `DATE_TRUNC('month', {$column})`. Column argument is hardcoded at call sites (`injuries.injury_date`, `injuries.end_date`).

#### `TransactionRepository.php` — line 171 (`{$bucketExpr}`)

**Before:** inline `match ($bucket)` with silent `default => 'transaction_date::date'`.

**After:** `resolveSeriesBucketExpression(string $bucket)` with explicit `'day'|'week'|'month'` arms and `default => throw new InvalidArgumentException(...)`.

#### `PatientRepository.php` — lines 344–357 (`searchDropdown()`)

**Before:** `"WHERE p.user_id = users.id AND p.therapist_id = {$therapistUserId} ..."` interpolated int in three subqueries.

**After:** three `->selectRaw(..., [$therapistUserId])` bound-parameter subqueries.

### Dead-code confirmation (`searchDropdown`)

`grep -rn "searchDropdown"` across `app/` and `tests/`:

| Location | Role |
|---|---|
| `app/Domains/Patients/Repositories/PatientRepository.php` | Definition |
| `app/Domains/Patients/Interface/Repositories/IPatientRepository.php` | Interface |
| `tests/Unit/Domains/Patients/Repositories/PatientRepositoryTest.php` | New unit test only |

**Zero production callers.** Method hardened but **not removed** — flagged as dead code for separate review.

### Tests added/updated + raw output

**AnalyticsRepositoryTest** — `getBookedVsCompleted → it counts booked and completed appointments with bound status filters`:
```
  PASS  Tests\Unit\Domains\Analytics\Repositories\AnalyticsRepositoryTest
  ✓ getBookedVsCompleted → it counts booked and completed appointments…  2.82s

  Tests:    1 passed (3 assertions)
  Duration: 2.82s
```

**TransactionRepositoryTest** (new file):
```
  PASS  Tests\Unit\Domains\Finance\Repositories\TransactionRepositoryTest
  ✓ it groups transaction series by day bucket using allow-listed expre…  2.16s
  ✓ it groups transaction series by month bucket using allow-listed exp…  0.04s

  Tests:    2 passed (8 assertions)
  Duration: 2.16s
```

**PatientRepositoryTest** — `searchDropdown`:
```
  PASS  Tests\Unit\Domains\Patients\Repositories\PatientRepositoryTest
  ✓ it searchDropdown scopes correlated subqueries to the therapist via…  2.16s

  Tests:    1 passed (5 assertions)
  Duration: 2.16s
```

---

## 3. Task 24 — No Fix Required

Task 24 closed — zero `x-html` usage found; sole `innerHTML` site already uses manual `escapeHtml()` on non-clinical data. No action taken.

---

## 4. Task 25 — `nosniff` Coverage Gaps

### nginx diff (`docker/nginx/default.conf`)

```diff
-    add_header X-Frame-Options "SAMEORIGIN";
-    add_header X-Content-Type-Options "nosniff";
+    add_header X-Frame-Options "SAMEORIGIN" always;
+    add_header X-Content-Type-Options "nosniff" always;
```

### New middleware (`app/Http/Middleware/ApplySecurityHeaders.php`)

Sets on every response:
- `X-Content-Type-Options: nosniff`
- `X-Frame-Options: SAMEORIGIN`

### `bootstrap/app.php` registration

```diff
+        $middleware->append(\App\Http\Middleware\ApplySecurityHeaders::class);
+
         $middleware->web(append: [
```

Global append (not web-only) — covers `/up` and routes outside the `web` group.

CSP middleware and `PreventSensitiveResponseCaching` untouched.

### Tests + raw output (`tests/Feature/Security/SecurityHeadersTest.php`)

```
  PASS  Tests\Feature\Security\SecurityHeadersTest
  ✓ it adds nosniff to admin panel html responses                       2.66s
  ✓ it adds nosniff to the health endpoint                              0.05s
  ✓ it adds nosniff to app-proxied inline patient pdf responses         7.52s

  Tests:    3 passed (11 assertions)
  Duration: 10.37s
```

---

## 5. Task 26 — Device Fingerprint Hash Upgrade

### One-line diff (`DeviceDetectionService.php`)

```diff
-        return md5(
+        return hash('sha256',
             $request->userAgent() . '|' .
             $request->input('timezone', 'unknown') . '|' .
             $request->input('screen_resolution', 'unknown')
         );
```

### Migration/column-length confirmation

`database/migrations/2026_05_05_000001_create_device_fingerprints_table.php`:
```php
$table->string('fingerprint_hash', 64);
```

SHA-256 hex = 64 chars. Column already sized correctly (MD5 was 32 chars).

`EmailVerificationTest.php` SHA-1 usage untouched.

### Tests + raw output (`tests/Unit/Core/Auth/DeviceDetectionServiceTest.php`)

```
  PASS  Tests\Unit\Core\Auth\DeviceDetectionServiceTest
  ✓ it builds a 64-character sha256 device fingerprint hash             1.82s
  ✓ it uses unknown defaults when device signals are missing            0.04s

  Tests:    2 passed (4 assertions)
  Duration: 1.93s
```

---

## 6. Task 27 — Rate Limit Exercise Endpoints

### Route middleware (`routes/web.php`)

```diff
-        Route::get('/exercises', ExerciseLibraryJsonController::class)->name('physio.api.exercises');
+        Route::get('/exercises', ExerciseLibraryJsonController::class)
+            ->middleware('throttle:60,1')
+            ->name('physio.api.exercises');
```

**Limit reasoning:** Client debounce is 50 ms (`exercises.js`, `admin-exercises-list.js`), but real filter typing produces far fewer than 60 requests/minute. 60/min is generous for normal UI scrolling/filtering while blocking scripted hammering (~7 DB queries per call).

### Livewire rate-limit code

New helper: `app/Domains/Exercises/Support/ExerciseRateLimiter.php` — `RateLimiter::attempt()` keyed `exercise-livewire:{userId}:{method}`.

| Method | File | Limit | On exceed |
|---|---|---|---|
| `fetchLibraryPage` | `Admin/Pages/Exercises.php` | 60/min | `ValidationException` (`rate_limit` key) |
| `createExercise` | `Admin/Pages/Exercises.php` | 30/min | `ValidationException` (`rate_limit` key) |
| `updateExercise` | `Admin/Pages/Exercises.php` | 30/min | `ValidationException` (`rate_limit` key) |
| `createExercise` | `Physio/Pages/Exercises.php` | 30/min | `['ok' => false, 'error' => '...']` |
| `updateExercise` | `Physio/Pages/Exercises.php` | 30/min | `['ok' => false, 'error' => '...']` |

Write limits (30/min) are tighter than read limits (60/min). No other Livewire methods throttled.

**Note:** `mount()` on Admin Exercises calls `fetchLibraryPage` once via `refreshExerciseLibrary()` — tests clear the rate-limit key after mount to avoid counting setup traffic.

### Tests + raw output (`tests/Feature/Security/ExerciseRateLimitTest.php`)

```
  PASS  Tests\Feature\Security\ExerciseRateLimitTest
  ✓ it returns 429 when the physio exercise json route exceeds the per-…  4.33s
  ✓ it allows normal physio exercise json usage within the per-minute l…  0.20s
  ✓ it blocks admin fetchLibraryPage livewire calls after the per-minut…  2.43s
  ✓ it allows normal admin fetchLibraryPage usage within the per-minute…  0.44s
  ✓ it blocks physio createExercise livewire calls after the per-minute…  1.10s
  ✓ it allows normal physio createExercise usage within the per-minute…  0.16s

  Tests:    6 passed (166 assertions)
  Duration: 8.84s
```

---

## 7. Final Full-Suite Run

Command: `docker compose exec -T app php artisan test` (no path filter)

Raw summary line:
```
  Tests:    7 failed, 3 skipped, 1845 passed (10776 assertions)
  Duration: 505.13s
```

### Failure analysis

All 7 failures are in `tests/Unit/Domains/Patients/Actions/Medication/*` — `QueryException` from `RefreshDatabase` migration races (`relation "users" already exists` / `table "migrations" does not exist`). Re-running that directory in isolation:

```
  PASS  Tests\Unit\Domains\Patients\Actions\Medication\CreateMedicationActionTest
  PASS  Tests\Unit\Domains\Patients\Actions\Medication\DeleteMedicationActionTest
  PASS  Tests\Unit\Domains\Patients\Actions\Medication\MedicationEndDateTest
  PASS  Tests\Unit\Domains\Patients\Actions\Medication\UpdateMedicationActionTest

  Tests:    13 passed (21 assertions)
  Duration: 4.54s
```

### Comparison to Step 1 baseline

| Run | Passed | Failed | Skipped |
|---|---|---|---|
| Step 1 baseline (no Task 21/22) | 1818 | 0 | 3 |
| Step 1 after stash pop (Task 21/22 only) | 1837 | 0 | 3 |
| Final (all Tasks 21–27 changes) | 1845 | 7 | 3 |

The final failure count **does not match** the Step 1 baseline of 0 failures. The 7 failures are **not** attributable to Task 21/22 regression (bisect showed 0 failures with those changes) nor to Tasks 23–27 (medication tests pass in isolation; failures are parallel `RefreshDatabase` teardown/setup collisions during the 505 s full run). No Task 21/22 `DiagnosingHealth` regression was found or fixed.

---

## 8. Working Tree Summary

### `git status --short`

```
 M app/Core/Auth/Services/DeviceDetectionService.php
 M app/Domains/Analytics/Repositories/AnalyticsRepository.php
 M app/Domains/Finance/Repositories/TransactionRepository.php
 M app/Domains/Patients/Repositories/PatientRepository.php
 M app/Filament/Admin/Pages/Exercises.php
 M app/Filament/Physio/Pages/Exercises.php
 M app/Providers/AppServiceProvider.php
 M bootstrap/app.php
 M docker-compose.yml
 M docker/nginx/default.conf
 M "docs/[04] Main/TheraLink-Project-Flows.md"
 M routes/web.php
 M tests/Unit/Domains/Analytics/Repositories/AnalyticsRepositoryTest.php
 M tests/Unit/Domains/Patients/Repositories/PatientRepositoryTest.php
?? app/Core/Health/
?? app/Domains/Exercises/Support/ExerciseRateLimiter.php
?? app/Http/Middleware/ApplySecurityHeaders.php
?? docker/app-healthcheck.sh
?? docs/najdi/
?? tests/Feature/Auth/LoginIdempotencyTest.php
?? tests/Feature/Health/
?? tests/Feature/Security/ExerciseRateLimitTest.php
?? tests/Feature/Security/SecurityHeadersTest.php
?? tests/Unit/Core/Auth/DeviceDetectionServiceTest.php
?? tests/Unit/Core/Auth/LoginIdempotencyTest.php
?? tests/Unit/Core/Health/
?? tests/Unit/Domains/Finance/Repositories/
```

### `git diff --stat`

```
 app/Core/Auth/Services/DeviceDetectionService.php  |  2 +-
 .../Analytics/Repositories/AnalyticsRepository.php | 33 +++++++++++-----------
 .../Finance/Repositories/TransactionRepository.php | 16 +++++++----
 .../Patients/Repositories/PatientRepository.php    | 28 +++++++++---------
 app/Filament/Admin/Pages/Exercises.php             | 20 +++++++++++++
 app/Filament/Physio/Pages/Exercises.php            | 15 ++++++++++
 app/Providers/AppServiceProvider.php               |  4 +++
 bootstrap/app.php                                  |  2 ++
 docker-compose.yml                                 | 18 ++++++++++--
 docker/nginx/default.conf                          |  4 +--
 docs/[04] Main/TheraLink-Project-Flows.md          |  4 +--
 routes/web.php                                     |  4 ++-
 .../Repositories/AnalyticsRepositoryTest.php       | 30 ++++++++++++++++++++
 .../Repositories/PatientRepositoryTest.php         | 18 ++++++++++++
 14 files changed, 152 insertions(+), 46 deletions(-)
```

Untracked files (Tasks 21–22 + new tests/docs from this pass) are listed above and are not included in `git diff --stat`.
