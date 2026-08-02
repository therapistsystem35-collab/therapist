# Task: Filter debug gating + Redis test noise — Phase 1 recon

**Date:** 2026-07-21  
**Scope:** Read-only recon for gating `filter.apply.debug` to slow/error-only and confirming whether Redis health-check logs during Pest runs are expected test noise leaking into LogBull.  
**Status:** STOP GATE — awaiting review before Phase 2 implementation.

---

## Executive summary

| Issue | Root cause | Phase 2 action |
|-------|------------|----------------|
| `filter.apply.debug` noise | `LogsFilterApplyDebug` emits unconditionally at `debug` on the default `stack` channel whenever `APP_DEBUG` or `FILTER_DEBUG_LOGGING` is true — every successful filter apply, with full SQL/bindings | Gate to slow-query threshold (`SLOW_QUERY_MS`) or exception; slow → `warning` on `logbull` only; error path → `error` on `logbull` |
| Redis “unreachable” in LogBull | `UpEndpointTest` forces Redis down; `CheckDependencyHealth` logs `Log::error(...)` on `stack`, and Laravel's `/up` route calls `report($e)` → `exception.uncaught` on `logbull`. Test runs **do** ship to LogBull when the Docker container has `LOGBULL_PROJECT_ID` set (phpunit.xml value is **not** overriding container env) | Likely fix: isolate test log routing (strip `logbull` from stack in `testing`, or `force="true"` empty project ID / `LOG_CHANNEL=single` in phpunit.xml) |

---

## 1. `filter.apply.debug` emitter

### Location

| Item | Value |
|------|-------|
| **File** | `app/Filament/Concerns/LogsFilterApplyDebug.php` |
| **Type** | Filament/Livewire trait (shared across list pages) |
| **Log call** | Line 65: `Log::debug('filter.apply.debug', $payload);` |

### Enable gate

Logging (and query-log capture) runs only when `isFilterApplyDebugEnabled()` returns true:

```php
return (bool) config('app.debug') || (bool) config('app.filter_debug_logging');
```

| Config key | Env var | Default | Source |
|------------|---------|---------|--------|
| `app.debug` | `APP_DEBUG` | `false` | `config/app.php` |
| `app.filter_debug_logging` | `FILTER_DEBUG_LOGGING` | `false` | `config/app.php` |

**Production/Fly noise path:** `FILTER_DEBUG_LOGGING=true` with `APP_DEBUG=false` — intentional short capture windows per `config/app.php` comment.  
**Local Docker (verified):** container boot with `APP_ENV=local` has both `APP_DEBUG=true` and `FILTER_DEBUG_LOGGING=true`.  
**Test env (verified via simulated bootstrap with `APP_ENV=testing`):** `APP_DEBUG=true` (from `.env.testing`), `FILTER_DEBUG_LOGGING=false`. Filter debug still fires in tests because **`APP_DEBUG=true` alone enables it**.

### Current log level, channel, trigger

| Property | Current behavior |
|----------|------------------|
| **Level** | `debug` |
| **Channel** | Default (`Log::debug` → `LOG_CHANNEL`, default `stack`) |
| **Stack composition** | `['single', 'logbull']` when `LOGBULL_PROJECT_ID` is set (`config/logging.php` + `LogBullServiceProvider`) |
| **Trigger** | Every completed filter apply/clear on pages using the trait — **not** gated on query duration or errors |
| **Query capture** | `DB::enableQueryLog()` in `beginFilterApplyDebug()`; flushed in `flushFilterApplyDebug()` |

### Payload fields (preserved for Phase 2 slow/error logs)

```php
[
    'screen' => $screen,           // e.g. 'admin.patients'
    'conditions' => $conditions,   // normalized filter dimensions (* = unrestricted)
    'queries' => [                 // from DB::getQueryLog()
        ['sql' => ..., 'bindings' => ..., 'time_ms' => ...],
        ...
    ],
    'returned' => $returned,       // count/total/ids/has_more etc.
]
```

Per-query `time_ms` comes from Laravel query log entry key `'time'` (milliseconds).

### Side effect (non-LogBull)

When enabled, the trait also injects a `$this->js(...)` block that logs the same payload to the browser DevTools console and sets `window.__theralinkLastFilterApply`. Phase 2 gating should clarify whether console output stays tied to `APP_DEBUG` only or follows the same slow/error rule.

---

## 2. Consumers — every page/component using the trait

Only **three** Filament list pages use `LogsFilterApplyDebug`:

| Page | File | Screen key | `beginFilterApplyDebug()` | `flushFilterApplyDebug()` |
|------|------|------------|---------------------------|---------------------------|
| Admin patients | `app/Filament/Admin/Pages/Patients.php` | `admin.patients` | `applyFilters()`, `clearFilters()` | `getViewData()` after `service->list()` |
| Admin therapists | `app/Filament/Admin/Pages/Therapist/Therapists.php` | `admin.therapists` | `applyFilters()`, `clearFilters()` | `getViewData()` after `therapistService->getFilteredTherapists()` |
| Physio patients | `app/Filament/Physio/Pages/PatientsList.php` | `physio.patients` | `applyFilters()`, `clearFilters()` | `fetchPatients()` after `physioPatientListService->listForTherapist()` |

All three also use `DeduplicatesDeferredFilterApply` — rapid duplicate apply/clear calls skip the refresh (and therefore skip flush) once per dedupe window.

### Test dependency

`tests/Feature/Filament/Concerns/DeferredFilterApplyDedupeTest.php` counts `filter.apply.debug` log events via `Log::listen()` to assert dedupe behavior. It expects logs on **every** distinct apply/clear (e.g. 1 log for deduped pair, 2 for distinct searches). **Phase 2 must update this test** (or force debug/slow conditions) when unconditional debug logging is removed.

---

## 3. Slow-query listener pattern (reuse target)

### Location

`app/Providers/AppServiceProvider.php` lines 307–316 (inside `boot()`, registered with other event listeners).

### Threshold

| Env var | Default | Read pattern |
|---------|---------|--------------|
| `SLOW_QUERY_MS` | `1000` | `(int) env('SLOW_QUERY_MS', 1000)` |

Not defined in `config/*.php` — read directly from `env()` at listener registration time (same as performance-audit docs).

### Gating conditions

```php
if (config('app.env') !== 'testing' && filled(env('LOGBULL_PROJECT_ID'))) {
    DB::listen(function ($query): void {
        $threshold = (int) env('SLOW_QUERY_MS', 1000);
        if ($query->time >= $threshold) {
            Log::channel('logbull')->warning(
                'Slow query detected',
                LogRedactor::slowQueryContext($query->sql, $query->bindings, $query->time),
            );
        }
    });
    // ... Queue::failing listener also logbull-only ...
}
```

| Property | Slow-query listener | Current `filter.apply.debug` |
|----------|---------------------|------------------------------|
| Env gate | Skipped when `APP_ENV=testing` or no `LOGBULL_PROJECT_ID` | No env gate beyond enable flag |
| Level | `warning` | `debug` |
| Channel | `logbull` only | `stack` (single + logbull) |
| Condition | `$query->time >= SLOW_QUERY_MS` | Every apply when debug enabled |
| Context helper | `LogRedactor::slowQueryContext()` — redacted bindings (count + types, not raw values) | Raw SQL + full bindings in payload |

**Phase 2 note:** Filter slow-path can reuse `SLOW_QUERY_MS` threshold against batch query log `time_ms` values. Consider whether to also run `LogRedactor::slowQueryContext()` per slow query or keep existing raw payload for filter audits (user asked to preserve existing fields for cases that do log).

---

## 4. Redis health-check logging + test env routing

### Health listener

| Item | Value |
|------|-------|
| **File** | `app/Core/Health/Listeners/CheckDependencyHealth.php` |
| **Registration** | `AppServiceProvider` → `Event::listen(DiagnosingHealth::class, CheckDependencyHealth::class)` |
| **Redis log message** | `Log::error('Health check failed: redis unreachable', ['exception' => $e])` |
| **Channel** | Default (`stack`) — **not** explicitly `logbull` |
| **Then throws** | `RuntimeException('Redis unreachable')` |

Redis check runs only when `cache.default`, `session.driver`, or `queue.default` is `redis` (`isRedisInUse()`).

### `/up` route exception reporting

Laravel health route (`vendor/laravel/framework/.../ApplicationBuilder.php`):

```php
try {
    Event::dispatch(new DiagnosingHealth);
} catch (\Throwable $e) {
    if (app()->hasDebugModeEnabled()) {
        throw $e;
    }
    report($e);  // → UncaughtExceptionReporter → logbull
    $exception = $e->getMessage();  // "Redis unreachable"
}
```

So a failing Redis health check produces **two** LogBull-bound events when `app.debug=false` and LogBull is wired:

1. **`Health check failed: redis unreachable`** — `error` via `stack` → fans out to `logbull`
2. **`exception.uncaught`** — `error` via `Log::channel('logbull')` with message **"Redis unreachable"** (`UncaughtExceptionReporter` has **no** `testing` env gate)

### Test sources

| Test | File | What it does |
|------|------|--------------|
| HTTP feature | `tests/Feature/Health/UpEndpointTest.php` | Sets `cache/session/queue` to `redis`, mocks `Redis::connection()->ping()` to throw, GET `/up`, expects 500 + no secret leak |
| Unit | `tests/Unit/Core/Health/CheckDependencyHealthTest.php` | Directly invokes listener; expects `RuntimeException('Redis unreachable')` |

Normal test bootstrap (`tests/Pest.php`) forces `CACHE_STORE=array`, `SESSION_DRIVER=array`, `QUEUE_CONNECTION=sync` — Redis health check is **skipped** unless a test overrides config (as above).

---

## 5. Test environment vs LogBull shipping

### Config files involved

| Source | Log-related settings |
|--------|---------------------|
| `config/logging.php` | `LOG_CHANNEL` default `stack`; `stack.channels = ['single', 'logbull']`; `logbull` uses `LOGBULL_PROJECT_ID`, `LOGBULL_URL` |
| `app/Providers/LogBullServiceProvider.php` | Removes `logbull` from stack **only** when `LOGBULL_PROJECT_ID` is empty |
| `phpunit.xml` | `LOGBULL_PROJECT_ID=theralink-test`, `LOGBULL_URL=http://localhost:4005` — **no** `LOG_CHANNEL` override |
| `tests/Pest.php` | Forces DB/cache/session/queue/mail for testing; **does not** touch log/LogBull vars |
| `.env.testing` (local, gitignored) | Only `APP_ENV`, `APP_DEBUG` confirmed — no `LOG_*` or `LOGBULL_*` keys |
| `.env.testing.example` | Documents `FILTER_DEBUG_LOGGING=false`; no log routing overrides |
| Main `.env` (Docker container) | Has `LOGBULL_PROJECT_ID`, `LOGBULL_URL`, `FILTER_DEBUG_LOGGING`, `SLOW_QUERY_MS` set |

### PHPUnit env precedence (critical)

PHPUnit `<env>` entries **do not override** variables already present in the process environment unless `force="true"`. Project comment in `tests/Pest.php` line 9 confirms this behavior for DB vars.

**Verified in running Docker app container:**

| Check | `APP_ENV=local` (container boot) | Simulated `APP_ENV=testing` |
|-------|----------------------------------|----------------------------|
| `STACK_CHANNELS` | `single,logbull` | `single,logbull` |
| `LOGBULL_PROJECT_ID` set | yes (from container `.env`) | yes (container env wins over phpunit.xml `theralink-test`) |
| `APP_DEBUG` | true | true |
| `FILTER_DEBUG_LOGGING` | true | false |

**Conclusion:** `docker compose exec app php artisan test` runs with the **real** container `LOGBULL_PROJECT_ID` and ships logs to the **live** LogBull instance at `LOGBULL_URL` (Compose: `http://logbull:4005`). The phpunit.xml `theralink-test` project ID is **not** applied in Docker runs.

There is **no** test-specific isolation of the `logbull` stack channel today — unlike the DB slow-query listener, which explicitly skips `testing`.

### What is “expected” vs “leaking”

| Scenario | Expected? | Notes |
|----------|-----------|-------|
| Redis error during `UpEndpointTest` in Docker with LogBull wired | **Test noise leaking to operational LogBull** | Not production traffic; intentional failure assertion |
| Same test on CI with empty `LOGBULL_PROJECT_ID` | Harmless / local-only | `LogBullServiceProvider` would strip `logbull` from stack |
| Manual local test run against real project ID | Visible in LogBull | By current design — not prod, but indistinguishable in UI |

The LogBull entries tracing to `UpEndpointTest.php` are **expected given current wiring**, but they are **not desirable** operational signal — they are test contamination of a production-oriented observability channel.

---

## 6. Phase 2 implementation sketch (for review — not executed)

### 6a. Filter debug gating

**Suggested home (DDD):** Extract log decision/send into `app/Core/Logging/` (e.g. `FilterApplyDebugLogger` service) invoked from the trait — keeps Filament pages thin, mirrors `LogRedactor` / `UncaughtExceptionReporter` placement.

**Rules:**

| Condition | Level | Channel | Message |
|-----------|-------|---------|---------|
| Any query in batch has `time_ms >= SLOW_QUERY_MS` | `warning` | `logbull` only | Keep `filter.apply.debug` or align with `Slow query detected` naming — **confirm with reviewer** |
| Filter apply throws | `error` | `logbull` only | Same payload + exception context |
| Neither | **no log** | — | Suppress entirely |

**Open questions for reviewer:**

1. Should browser console output remain on `APP_DEBUG` only while LogBull gets slow/error only?
2. Exception path: trait currently has no try/catch — need `try/finally` wrapper so `flushFilterApplyDebug` runs on failure or a separate catch logs at error.
3. `DeferredFilterApplyDedupeTest` — switch to mocking the logger, forcing slow queries, or toggling a test-only config flag.
4. Raw bindings in filter payload vs `LogRedactor::slowQueryContext()` redaction for slow path.

### 6b. Redis / test LogBull isolation

**Preferred fix (minimal, matches slow-query precedent):** In `LogBullServiceProvider` (or phpunit.xml with `force="true"`), when `APP_ENV=testing`:

- Remove `logbull` from `stack.channels`, **or**
- Set `LOGBULL_PROJECT_ID` empty / `LOG_CHANNEL=single`

Existing tests that assert LogBull via `listenForLogBullEntries()` in `tests/Pest.php` listen to `MessageLogged` events globally — **they do not require actual LogBull HTTP shipping** and should remain valid.

**Optional additional hardening:** Gate `UncaughtExceptionReporter` or health-check `Log::error` in `testing` — lower priority if stack no longer includes `logbull`.

### 6c. Tests (Phase 2)

- Run full suite: `docker compose -f docker-compose.yml -f docker-compose.local.yml exec -T app php artisan test`
- Record exact pass/skip/fail counts; two consecutive clean runs before new baseline.
- Do **not** commit.

---

## 7. File index

| Path | Relevance |
|------|-----------|
| `app/Filament/Concerns/LogsFilterApplyDebug.php` | Emitter |
| `app/Filament/Admin/Pages/Patients.php` | Consumer |
| `app/Filament/Admin/Pages/Therapist/Therapists.php` | Consumer |
| `app/Filament/Physio/Pages/PatientsList.php` | Consumer |
| `app/Providers/AppServiceProvider.php` | Slow-query listener; health listener registration |
| `app/Providers/LogBullServiceProvider.php` | Stack channel wiring |
| `app/Core/Health/Listeners/CheckDependencyHealth.php` | Redis unreachable logging |
| `app/Core/ExceptionHandling/UncaughtExceptionReporter.php` | Second LogBull path for `/up` failures |
| `app/Core/Logging/LogRedactor.php` | `slowQueryContext()` helper |
| `config/logging.php` | Channel definitions |
| `config/app.php` | `filter_debug_logging` |
| `phpunit.xml` | Test env vars (LogBull not force-overridden) |
| `tests/Pest.php` | Test bootstrap (no log isolation) |
| `tests/Feature/Health/UpEndpointTest.php` | Redis failure feature test |
| `tests/Unit/Core/Health/CheckDependencyHealthTest.php` | Redis failure unit test |
| `tests/Feature/Filament/Concerns/DeferredFilterApplyDedupeTest.php` | Depends on unconditional debug logs |

---

**STOP — Phase 1 complete. Awaiting go-ahead for Phase 2.**
