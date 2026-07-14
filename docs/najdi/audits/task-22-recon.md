# Task 22 Recon — Health-Check Endpoints

**Scope:** Health/status/ping routes, Laravel `/up`, Docker healthchecks, dependency verification, exposure risk.  
**Date:** 2026-07-14  
**Mode:** Read-only recon (facts only, no fix recommendations).

---

## Summary

| Item | Finding |
|---|---|
| **App health route** | `GET /up` only — Laravel 12 default, configured in `bootstrap/app.php` |
| **Custom routes** | No `/health`, `/healthz`, `/status`, `/ping`, or API health routes |
| **Panel routes** | No health endpoints under Admin, Physio, or Patient panels |
| **What `/up` verifies** | PHP/Laravel boot + `DiagnosingHealth` event dispatch only — **no dependency probes** |
| **`DiagnosingHealth` listeners** | **None** registered in app code |
| **`docker-compose.prod.yml`** | **Does not exist** |
| **Docker healthchecks** | `postgres` (`pg_isready`) and `logbull` (`/api/v1/system/health`) only |
| **Related monitoring** | LogBull observability stack (port 4005); no in-repo uptime/downdetector config |

---

## 1. Route Search Results

### Searched locations

| Location | Result |
|---|---|
| `bootstrap/app.php` | `health: '/up'` (line 16) |
| `routes/web.php` | No health routes |
| `routes/console.php` | No health routes |
| `routes/settings.php` | Not loaded (orphan file) |
| `routes/api.php` | **File does not exist** |
| `routes/physio.php` | Referenced in `bootstrap/app.php:18-20` but **file does not exist** |
| Admin panel (`app/Providers/Filament/AdminPanelProvider.php`) | No health routes |
| Physio panel (`app/Providers/Filament/PhysioPanelProvider.php`) | No health routes |
| Patient panel (`app/Providers/Filament/PatientPanelProvider.php`) | No health routes |
| `composer.json` | No health-check packages (e.g. Spatie Health) |

### Live HTTP probes (2026-07-14, `http://localhost:8080`)

| Path | HTTP status |
|---|---|
| `/up` | **200** |
| `/health` | 404 |
| `/healthz` | 404 |
| `/status` | 404 |
| `/ping` | 404 |
| `/api/health` | 404 |
| `/api/up` | 404 |
| `/admin-dashboard/up` | 404 |
| `/physio-dashboard/up` | 404 |
| `/patient-dashboard/up` | 404 |
| `/admin-dashboard/health` | 404 |
| `/physio-dashboard/health` | 404 |
| `/patient-dashboard/health` | 404 |

---

## 2. Laravel Default `/up` Route

### Configuration

**File:** `bootstrap/app.php` (line 16)

```php
health: '/up',
```

**Status:** Present — **not removed, not customized**. Uses Laravel 12 framework default closure.

**Framework implementation:** `vendor/laravel/framework/src/Illuminate/Foundation/Configuration/ApplicationBuilder.php` (lines 218–237)

### Behavior

1. Registers `GET /up` **outside** the `web` middleware group (no session, CSRF, CSP, or app auth middleware).
2. Excludes `/up` from maintenance mode: `PreventRequestsDuringMaintenance::except('/up')` (ApplicationBuilder line 166).
3. Dispatches `Illuminate\Foundation\Events\DiagnosingHealth`.
4. On success: **HTTP 200** + HTML from `vendor/laravel/framework/src/Illuminate/Foundation/resources/health-up.blade.php`.
5. On listener failure:
   - `APP_DEBUG=true`: re-throws exception (full stack trace).
   - `APP_DEBUG=false`: catches, reports via `report($e)`, returns **HTTP 500** with same HTML template (red status indicator, heading "Application experiencing problems"). Exception message is **not rendered** in response body.

### `DiagnosingHealth` listeners

**Grep across `app/`:** zero matches. No app-registered listeners perform dependency checks.

---

## 3. `GET /up` — Route Details

| Attribute | Value |
|---|---|
| **Path** | `/up` |
| **Method** | `GET` |
| **Auth required** | **No** |
| **Rate limiting** | **None** |
| **Turnstile** | **Not applied** (Turnstile only on `POST /login` per `VerifyTurnstile.php:23`) |
| **CSP middleware** | **Not applied** (`ApplyContentSecurityPolicy` is appended to `web` group only) |
| **PreventSensitiveResponseCaching** | **Not applied** (`/up` not in `SENSITIVE_PREFIXES`) |
| **Maintenance mode** | **Excluded** from `PreventRequestsDuringMaintenance` |

### Observed response (live, 2026-07-14)

**Request:** `GET http://localhost:8080/up`

**Status:** `200 OK`

**Response headers:**

```
Server: nginx/1.27.5
Content-Type: text/html; charset=utf-8
Cache-Control: no-cache, private
Date: Tue, 14 Jul 2026 10:55:16 GMT
X-Frame-Options: SAMEORIGIN
X-Content-Type-Options: nosniff
```

**No** `Content-Security-Policy` header on this response.

**Response body (substantive content):**

- `<title>TheraLink</title>` (from `config('app.name')` / `APP_NAME`)
- Heading: `Application up`
- Text: `HTTP request received.`
- Text: `Response rendered in 30ms.` (microtiming from `LARAVEL_START`)
- External resources loaded by page: `fonts.bunny.net`, `cdn.jsdelivr.net` (Tailwind browser build)

**Failure response shape (from framework code, not live-tested):** HTTP 500, same HTML shell, red indicator, heading "Application experiencing problems". Exception message not echoed in template.

---

## 4. What `/up` Does **Not** Verify

| Dependency | Checked by `/up`? | Evidence |
|---|---|---|
| **PostgreSQL** | **No** | No `DB::` calls, no `DiagnosingHealth` listener, no `SELECT 1` |
| **Redis** | **No** | No `Redis::ping()` or cache probe in health route |
| **Queue worker** | **No** | No queue connection or worker status check |
| **Disk space** | **No** | No filesystem probe |
| **R2/S3** | **No** | No storage driver probe |
| **Mailtrap / mail** | **No** | No mail transport check |
| **Twilio / WhatsApp** | **No** | No messaging provider check |
| **Per-dependency status codes** | **No** | Binary 200 (no listener failure) or 500 (listener throws) only |

**Note:** `tests/Unit/Infrastructure/RedisConnectionTest.php` exercises Redis in the test suite via `Redis::connection()->ping()` — this is **not** wired to any HTTP health endpoint.

---

## 5. Related Monitoring (No App Health Endpoint)

### LogBull observability

- **Docker service:** `logbull` in `docker-compose.yml` (image `logbull/logbull:latest`, port `4005`)
- **App integration:** `config/logging.php` → `logbull` channel; `UncaughtExceptionReporter` ships `exception.uncaught` events
- **Admin UI link:** `AdminPanelProvider.php:62-68` — "Logs" nav item → `http://localhost:4005` (visible when `LOGBULL_PROJECT_ID` set and `local` env)
- **Not an app health endpoint** — separate observability product

### LogBull internal health endpoint

**Docker healthcheck target:** `http://localhost:4005/api/v1/system/health`

**Observed response (2026-07-14):**

```
HTTP/1.1 200 OK
Content-Type: application/json; charset=utf-8

{"status":"Application is healthy, internal DB working fine and disk usage is below 95%. You can connect downdetector to this endpoint"}
```

This probes **LogBull's own** embedded stack (PostgreSQL 17, Valkey 8, OpenSearch per project docs) — **not** the TheraLink Laravel app or its `postgres`/`redis` services.

### CI (GitHub Actions)

**File:** `.github/workflows/tests.yml` (lines 17–29)

Postgres service container health:

```yaml
--health-cmd pg_isready
--health-interval 10s
--health-timeout 5s
--health-retries 5
```

CI-only; not exposed as a production health endpoint.

### Uptime / external monitoring

**Grep across repo:** no configured downdetector, Pingdom, UptimeRobot, or similar integration. LogBull's health JSON mentions downdetector as a suggestion string only.

---

## 6. Docker-Level Health Checks

### `docker-compose.yml` (only compose file present)

| Service | `healthcheck:` block | What it probes |
|---|---|---|
| **postgres** | **Yes** (lines 62–67) | `pg_isready -U $POSTGRES_USER -d $POSTGRES_DB` |
| **logbull** | **Yes** (lines 188–192) | `curl -f http://localhost:4005/api/v1/system/health` |
| **app** | **No** | — |
| **nginx** | **No** | — |
| **redis** | **No** | — |
| **queue** | **No** | — |
| **scheduler** | **No** | — |
| **vite** / **vite-build** | **No** (profile-gated) | — |

### `depends_on` conditions using health

| Dependent service | Waits for |
|---|---|
| `app` | `postgres: service_healthy`, `logbull: service_healthy`; `redis: service_started` |
| `queue` | `postgres: service_healthy`, `logbull: service_healthy`; `redis: service_started` |
| `scheduler` | Same as `queue` |

**Redis** uses `service_started` (not `service_healthy`) — no Docker health probe defined for Redis.

### `docker-compose.prod.yml`

**File does not exist** in repository.

### Nginx / Dockerfile

- `docker/nginx/default.conf`: no dedicated health location; `/up` proxied via standard `try_files → index.php` (lines 16–18, 23–29)
- `Dockerfile`: no `HEALTHCHECK` instruction; `CMD ["php-fpm"]`

---

## 7. Exposure Risk (Facts)

### `GET /up` disclosure surface

| Data exposed | Present in 200 response? |
|---|---|
| App name (`TheraLink`) | **Yes** — `<title>` |
| Response render timing | **Yes** — `Response rendered in Nms` |
| Laravel/PHP version | **No** |
| DB version / hostname | **No** |
| Stack traces | **No** (in normal 200; would appear if `APP_DEBUG=true` and `DiagnosingHealth` listener throws) |
| Exception message text | **No** (passed to view but not rendered in template) |
| Auth/session cookies required | **No** |

### Other observations

- Endpoint is **public and unauthenticated**.
- **No rate limiting** on `/up`.
- **No CSP** header on `/up` response (CSP middleware not in route stack).
- Health page loads **third-party CDN assets** (`fonts.bunny.net`, `cdn.jsdelivr.net`).
- Prior security recon (`docs/[05] Najdi/audits/security-recon-report.md`, lines 104–108) flagged `/up` as low-severity info disclosure ("confirm not exposing internals in prod").

### LogBull health endpoint exposure

- Port `4005` published to host in `docker-compose.yml` (line 184).
- JSON response includes disk-usage summary text.
- Separate from TheraLink app health; monitors LogBull container only.

---

## 8. Gap List (Facts)

| Capability | Present today? | Notes |
|---|---|---|
| **DB check** (real query) | **No** | `/up` does not touch PostgreSQL |
| **Redis check** | **No** | No HTTP or Docker probe for app Redis |
| **Queue check** | **No** | `queue` service has no healthcheck |
| **Disk check** | **No** | Not in app; LogBull checks its own disk (<95%) |
| **R2/S3 check** | **No** | No storage connectivity probe |
| **Mailtrap / mail check** | **No** | — |
| **Twilio check** | **No** | — |
| **Per-dependency status codes** | **No** | Only 200 vs 500 via `DiagnosingHealth` |
| **Safe error handling** | **Partial** | Non-debug: 500 HTML without exception text; debug mode would expose stack on listener failure |
| **No sensitive leakage** | **Partial** | 200 exposes app name + timing; no DB/host/stack in normal response |
| **App container Docker healthcheck** | **No** | `app`/`nginx` not probed at container level |
| **Production compose health config** | **N/A** | `docker-compose.prod.yml` absent |

---

## 9. Files Referenced

| File | Relevance |
|---|---|
| `bootstrap/app.php` | `health: '/up'` registration |
| `vendor/laravel/framework/src/Illuminate/Foundation/Configuration/ApplicationBuilder.php` | Default `/up` route closure |
| `vendor/laravel/framework/src/Illuminate/Foundation/resources/health-up.blade.php` | Response template |
| `routes/web.php` | No additional health routes |
| `docker-compose.yml` | `postgres` + `logbull` healthchecks |
| `docker/nginx/default.conf` | Proxies `/up` through PHP-FPM |
| `app/Http/Middleware/ApplyContentSecurityPolicy.php` | CSP — `web` group only |
| `app/Http/Middleware/PreventSensitiveResponseCaching.php` | `/up` not in sensitive paths |
| `app/Core/Auth/Middleware/VerifyTurnstile.php` | `POST /login` only |
| `config/logging.php` | LogBull channel config |
| `docs/[05] Najdi/audits/security-recon-report.md` | Prior `/up` finding (lines 104–108) |
| `tests/Unit/Infrastructure/RedisConnectionTest.php` | Redis test-suite probe (not HTTP) |

---

## 10. Conclusion

TheraLink exposes **one** application health endpoint: Laravel's stock **`GET /up`**. It confirms the framework can boot and render a view; it does **not** verify PostgreSQL, Redis, queue, disk, R2, mail, or Twilio. No custom `/health`, `/healthz`, `/status`, or `/ping` routes exist across any panel or API surface. Docker healthchecks cover **postgres** (`pg_isready`) and **logbull** (internal JSON health) only — the Laravel `app` and `nginx` containers have none. Operational failure detection relies on **LogBull** (uncaught exceptions, slow queries, failed jobs) rather than proactive dependency health endpoints.
