# Task 22 Fix — Health-Check Endpoint (DB + Redis Checks)

**Date:** 2026-07-14  
**Scope:** Wire real dependency checks into existing `GET /up`; add Docker healthchecks for `app` and `redis`.

---

## Files changed

| File | Change |
|---|---|
| `app/Core/Health/Listeners/CheckDependencyHealth.php` | **New** — `DiagnosingHealth` listener for DB + Redis probes |
| `app/Providers/AppServiceProvider.php` | Register listener on `DiagnosingHealth` |
| `docker/app-healthcheck.sh` | **New** — app container healthcheck script (curls `/up` via nginx) |
| `docker-compose.yml` | `app` + `redis` healthchecks; `redis: service_healthy` for `app`/`queue`/`scheduler` |
| `tests/Unit/Core/Health/CheckDependencyHealthTest.php` | **New** — unit tests for listener |
| `tests/Feature/Health/UpEndpointTest.php` | **New** — feature tests for `/up` success/failure |
| `docs/najdi/audits/task-22-test-output.txt` | Full raw output from `php artisan test` (3890 lines) |

---

## Listener code

**Class:** `App\Core\Health\Listeners\CheckDependencyHealth`  
**Registration:** `AppServiceProvider::boot()` → `Event::listen(DiagnosingHealth::class, CheckDependencyHealth::class)`

```php
<?php

declare(strict_types=1);

namespace App\Core\Health\Listeners;

use Illuminate\Foundation\Events\DiagnosingHealth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Redis;
use RuntimeException;

final class CheckDependencyHealth
{
    public function handle(DiagnosingHealth $event): void
    {
        $this->checkDatabase();
        $this->checkRedis();
    }

    private function checkDatabase(): void
    {
        try {
            DB::select('SELECT 1');
        } catch (\Throwable $e) {
            Log::error('Health check failed: database unreachable', [
                'exception' => $e,
            ]);

            throw new RuntimeException('Database unreachable');
        }
    }

    private function checkRedis(): void
    {
        try {
            $response = Redis::connection()->ping();

            if ($response === false || $response === null) {
                throw new \RuntimeException('Redis ping returned invalid response');
            }
        } catch (\Throwable $e) {
            Log::error('Health check failed: redis unreachable', [
                'exception' => $e,
            ]);

            throw new RuntimeException('Redis unreachable');
        }
    }
}
```

**Behavior:**
- Runs on Laravel's existing `GET /up` route via `DiagnosingHealth` dispatch (no parallel `/health` route).
- Underlying exception details are logged only; thrown messages are generic (`Database unreachable` / `Redis unreachable`).
- With `APP_DEBUG=false`, `/up` returns HTTP 500 and the stock template heading "Application experiencing problems" — no sensitive text in the body.

---

## Docker Compose diff

### `app` service — healthcheck + `redis: service_healthy`

```diff
     depends_on:
       postgres:
         condition: service_healthy
       redis:
-        condition: service_started
+        condition: service_healthy
       logbull:
         condition: service_healthy
+    healthcheck:
+      test: ["CMD-SHELL", "sh docker/app-healthcheck.sh"]
+      interval: 10s
+      timeout: 5s
+      retries: 5
+      start_period: 30s
```

**Note:** The `app` container runs PHP-FPM only (no HTTP listener on `localhost`). `docker/app-healthcheck.sh` curls `http://nginx/up` on the compose network — the same path external probes use via port 8080.

### `redis` service — healthcheck

```diff
   redis:
     image: redis:7-alpine
     restart: unless-stopped
     volumes:
       - redis_data:/data
+    healthcheck:
+      test: ["CMD", "redis-cli", "ping"]
+      interval: 5s
+      timeout: 5s
+      retries: 5
+      start_period: 5s
     networks:
       - therapist
```

### `queue` and `scheduler` — `redis: service_healthy`

```diff
       redis:
-        condition: service_started
+        condition: service_healthy
```

(`logbull` healthcheck left unchanged — out of scope.)

---

## Tests added

### Unit — `tests/Unit/Core/Health/CheckDependencyHealthTest.php`

| Test name | Purpose |
|---|---|
| `it passes database check when connection is fine` | DB `SELECT 1` succeeds (mocked) |
| `it passes redis check when connection is fine` | Redis `ping()` succeeds (mocked) |
| `it throws a generic message when database check fails` | Generic `Database unreachable`; no leak |
| `it throws a generic message when redis check fails` | Generic `Redis unreachable`; no leak |

### Feature — `tests/Feature/Health/UpEndpointTest.php`

| Test name | Purpose |
|---|---|
| `it returns 200 when dependencies are healthy` | `GET /up` → 200, "Application up" |
| `it returns 500 when database is unreachable without leaking error details` | Mocked DB failure → 500, no host/credentials in body |
| `it returns 500 when redis is unreachable without leaking error details` | Mocked Redis failure → 500, no host/port in body |

### Health tests raw output

```
  PASS  Tests\Unit\Core\Health\CheckDependencyHealthTest
  ✓ it passes database check when connection is fine
  ✓ it passes redis check when connection is fine
  ✓ it throws a generic message when database check fails
  ✓ it throws a generic message when redis check fails

  PASS  Tests\Feature\Health\UpEndpointTest
  ✓ it returns 200 when dependencies are healthy
  ✓ it returns 500 when database is unreachable without leaking error details
  ✓ it returns 500 when redis is unreachable without leaking error details

  Tests:    7 passed (26 assertions)
  Duration: 4.90s
```

### Full suite raw output

Command: `docker compose exec -T app php artisan test`

Full unabridged output (3890 lines): [`task-22-test-output.txt`](./task-22-test-output.txt)

**Summary line from full run:**

```
Tests:    61 failed, 3 skipped, 1776 passed (10385 assertions)
Duration: 422.59s
```

**Task 22 tests:** all 7 passed.  
**Pre-existing failures (61):** unrelated Filament Physio tests failing on missing `form_entries` table / migration drift — not introduced by this change.

---

## Manual verification

| Check | Result |
|---|---|
| `curl -s -o /dev/null -w "%{http_code}" http://localhost:8080/up` | **200** |
| Broken Redis (`REDIS_HOST=invalid-redis-host`, `APP_DEBUG=false`, dispatch `DiagnosingHealth`) | Exception message: `Redis unreachable` only — no hostname leak |
| Rate limiting on `/up` | **Left unchanged** (see tradeoff below) |

---

## Tradeoff: no rate limiting on `/up`

`GET /up` remains **public, unauthenticated, and without rate limiting** — unchanged from recon. This is intentional: load balancers and Docker health probes must reach it without auth friction or throttling risk. Adding rate limiting would require explicit sign-off and is **out of scope** for this task.
