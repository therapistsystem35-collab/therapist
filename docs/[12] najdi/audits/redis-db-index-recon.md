# Redis DB-index recon — Upstash incompatibility (Phase 1)

**Date:** 2026-07-23  
**Symptom:** `Predis\Connection\ConnectionException: ERR Only 0th database is supported! Selected DB: 1` on `POST /login` (production, Upstash Redis).  
**Scope:** Read-only recon. No config changes in this phase.

---

## Executive summary

Production recently switched cache/session/queue to Redis (`CACHE_STORE=redis`, `SESSION_DRIVER=redis`, `QUEUE_CONNECTION=redis` via Fly secrets + `dev-testing/fly.toml`). The **`cache` Redis connection defaults to DB index `1`** in `config/database.php`. Upstash only supports DB `0`.

**Root cause:** Laravel’s default cache store (`redis`) uses the `cache` connection → `REDIS_CACHE_DB` unset in production → falls back to hardcoded default `'1'` → Predis issues `SELECT 1` → Upstash rejects it.

**Login path trigger:** Fortify login rate limiting (`RateLimiter::for('login')`) and Turnstile missing-token throttling both persist counters via the **default cache store** (`redis` → `cache` connection). Session writes use the **`default`** connection (DB `0`) and may succeed until cache is touched.

**Health check blind spot:** `/up` Redis probe calls `Redis::connection()` (the `default` connection, DB `0`) only — it does **not** exercise the `cache` connection. `/up` can pass while login fails.

---

## 1. Full `redis` array — `config/database.php`

```php
'redis' => [

    'client' => env('REDIS_CLIENT', 'predis'),

    'options' => [
        'cluster' => env('REDIS_CLUSTER', 'redis'),
        'prefix' => env('REDIS_PREFIX', Str::slug((string) env('APP_NAME', 'laravel')).'-database-'),
        'persistent' => env('REDIS_PERSISTENT', false),
    ],

    'default' => [
        'url' => env('REDIS_URL'),
        'host' => env('REDIS_HOST', '127.0.0.1'),
        'username' => env('REDIS_USERNAME'),
        'password' => env('REDIS_PASSWORD'),
        'port' => env('REDIS_PORT', '6379'),
        'database' => env('REDIS_DB', '0'),
        'max_retries' => env('REDIS_MAX_RETRIES', 3),
        'backoff_algorithm' => env('REDIS_BACKOFF_ALGORITHM', 'decorrelated_jitter'),
        'backoff_base' => env('REDIS_BACKOFF_BASE', 100),
        'backoff_cap' => env('REDIS_BACKOFF_CAP', 1000),
    ],

    'cache' => [
        'url' => env('REDIS_URL'),
        'host' => env('REDIS_HOST', '127.0.0.1'),
        'username' => env('REDIS_USERNAME'),
        'password' => env('REDIS_PASSWORD'),
        'port' => env('REDIS_PORT', '6379'),
        'database' => env('REDIS_CACHE_DB', '1'),
        'max_retries' => env('REDIS_MAX_RETRIES', 3),
        'backoff_algorithm' => env('REDIS_BACKOFF_ALGORITHM', 'decorrelated_jitter'),
        'backoff_base' => env('REDIS_BACKOFF_BASE', 100),
        'backoff_cap' => env('REDIS_BACKOFF_CAP', 1000),
    ],

],
```

**Connections defined:** `default`, `cache` only (no dedicated session or queue connection).

---

## 2. Codebase grep — Redis DB env vars and `database` keys

| Location | Variables / keys found |
|----------|------------------------|
| `config/database.php` | `REDIS_DB` → `default.database` (default `'0'`); `REDIS_CACHE_DB` → `cache.database` (default **`'1'`**); `REDIS_PREFIX`, `REDIS_URL`, `REDIS_USERNAME`, host/port/password shared |
| `config/cache.php` | `REDIS_CACHE_CONNECTION` (default `'cache'`); `REDIS_CACHE_LOCK_CONNECTION` (default `'default'`) |
| `config/queue.php` | `REDIS_QUEUE_CONNECTION` (default `'default'`) — no DB index key |
| `config/session.php` | `SESSION_CONNECTION` (unset → Laravel uses `default` for `redis` driver); no DB index key |
| `.env` | `REDIS_CLIENT`, `REDIS_HOST`, `REDIS_PASSWORD`, `REDIS_PORT` only — **no `REDIS_DB` / `REDIS_CACHE_DB`** |
| `.env.example` | Same four `REDIS_*` vars — **no DB index vars documented** |
| `.env.testing` | `REDIS_CLIENT`, `REDIS_HOST`, `REDIS_PASSWORD`, `REDIS_PORT` — drivers forced to `array`/`sync` |
| `.env.testing.example` | No Redis vars; `CACHE_STORE=array`, `SESSION_DRIVER=array`, `QUEUE_CONNECTION=sync` |
| `dev-testing/fly.toml` | `CACHE_STORE=redis`, `SESSION_DRIVER=redis`, `QUEUE_CONNECTION=redis` — **no DB index vars** |
| `docker-compose.yml` | Redis service only; no DB index env |
| `docker-compose.local.yml` | `REDIS_HOST`, `REDIS_PORT`; `CACHE_STORE`/`SESSION_DRIVER`/`QUEUE_CONNECTION` default to `redis` — **no DB index vars** |
| `.github/workflows/tests.yml` | `CACHE_STORE=array`, `SESSION_DRIVER=array`, `QUEUE_CONNECTION=sync` — Redis not used in CI |
| `.github/workflows/fly-deploy.yml` | Deploy only; no Redis DB vars |
| `.github/workflows/lint.yml` | No Redis vars |
| `phpunit.xml` | `CACHE_STORE=array`, `SESSION_DRIVER=array`, `QUEUE_CONNECTION=sync` |
| `docs/[04] Main/TheraLink-Project-Flows.md` | Documents intentional split: **“DB 0 = sessions, DB 1 = cache”** (pre-Upstash design) |

**Not found anywhere:** `REDIS_SESSION_DB`, `REDIS_QUEUE_DB`, or any other Redis connection with a non-zero default besides `cache`.

---

## 3. Runtime wiring — session, cache, queue

### Session (`config/session.php`)

| Setting | Production value | Redis connection used |
|---------|------------------|----------------------|
| `driver` | `redis` (Fly secret + fly.toml) | — |
| `connection` | `null` (`SESSION_CONNECTION` unset) | Laravel `redis` session handler → **`default`** |
| `store` | `null` (`SESSION_STORE` unset) | N/A for `redis` driver |

**Resolved DB index:** `0` (`REDIS_DB` default).

### Cache (`config/cache.php`)

| Setting | Production value | Redis connection used |
|---------|------------------|----------------------|
| `default` store | `redis` | — |
| `stores.redis.connection` | `'cache'` (`REDIS_CACHE_CONNECTION` default) | **`cache`** |
| `stores.redis.lock_connection` | `'default'` (`REDIS_CACHE_LOCK_CONNECTION` default) | **`default`** (DB `0`) for locks only |
| `prefix` | `{APP_NAME-slug}-cache-` (`CACHE_PREFIX` default) | Applied at cache layer |

**Resolved DB index for cache reads/writes:** **`1`** (`REDIS_CACHE_DB` default) ← **failure point**.

### Queue (`config/queue.php`)

| Setting | Production value | Redis connection used |
|---------|------------------|----------------------|
| `default` | `redis` | — |
| `connections.redis.connection` | `'default'` (`REDIS_QUEUE_CONNECTION` default) | **`default`** |

**Resolved DB index:** `0` (`REDIS_DB` default).

### Rate limiter / login-specific cache usage

| Component | Store / connection | DB index |
|-----------|-------------------|----------|
| Fortify `login` + `two-factor` rate limits | Default cache store → `redis` → **`cache`** | **1** |
| Turnstile missing-token throttle | `RateLimiter` → default cache | **1** |
| `LoginIdempotency` | Explicit `Cache::store('database')` | PostgreSQL (not Redis) |
| Most app `Cache::` calls | Default store when `CACHE_STORE=redis` | **1** |

---

## 4. Fly secrets — `thera-link` (names only)

Present and relevant:

- `CACHE_STORE`
- `SESSION_DRIVER`
- `QUEUE_CONNECTION`
- `REDIS_CLIENT`
- `REDIS_HOST`
- `REDIS_PASSWORD`
- `REDIS_PORT`

**Absent (not deployed as secrets):**

- `REDIS_DB`
- `REDIS_CACHE_DB`
- `REDIS_PREFIX`
- `REDIS_URL`
- `REDIS_USERNAME`
- `REDIS_CACHE_CONNECTION`
- `REDIS_QUEUE_CONNECTION`
- `REDIS_SESSION_DB` / `REDIS_QUEUE_DB` (do not exist in codebase)

`CACHE_STORE`, `SESSION_DRIVER`, and `QUEUE_CONNECTION` share the same secret digest → all set to the same value (documented elsewhere as `redis`).

---

## 5. Connections with resolved DB index ≠ 0 (production)

| Connection name | Config key | Env var | Production value | Set where | Subsystems |
|-----------------|------------|---------|------------------|-----------|------------|
| **`cache`** | `database.redis.cache.database` | `REDIS_CACHE_DB` | **`1`** (config default) | Hardcoded default in `config/database.php`; env unset on Fly | Default cache store, rate limiter, dashboard/analytics cache keys, upload rate limits, admin search rate limits, patient portal rate limits, all `Cache::` / `Cache::store('redis')` |
| `default` | `database.redis.default.database` | `REDIS_DB` | `0` | Config default; env unset | Session (redis driver), queue (redis driver), cache lock connection, health check ping, raw `Redis::connection()` |

**Only one offender:** the `cache` connection.

---

## 6. Existing key separation (no DB index required)

Even on a single DB index, keys are already namespaced:

| Layer | Mechanism | Example prefix |
|-------|-----------|----------------|
| All Redis connections | `REDIS_PREFIX` in `database.redis.options` | `thera-link-database-` (from `APP_NAME`) |
| Cache store | `CACHE_PREFIX` in `config/cache.php` | `thera-link-cache-` |
| Sessions | Laravel session key naming + cookie | `laravel_session` / `{app}-session` cookie |
| Queues | Laravel queue key convention | `queues:{name}` under connection prefix |
| App cache keys | Application-defined prefixes | `admin:analytics:*`, `therapist:{id}:*`, etc. |

Historical doc (`TheraLink-Project-Flows.md`) assumed DB-level separation (0 = session/queue, 1 = cache). Prefix-based separation is sufficient for Upstash and is already partially in place.

---

## 7. Why login fails but `/up` may pass

1. `POST /login` → Fortify rate limiter → `RateLimiter` → cache store `redis` → connection `cache` → **`SELECT 1`** → exception.
2. `GET /up` → `CheckDependencyHealth` → `Redis::connection()->ping()` → connection **`default`** → **`SELECT 0`** → OK.

---

## 8. Implicated vs not implicated

| Area | Implicated? |
|------|-------------|
| `config/database.php` `cache.database` default | **Yes — primary fix target** |
| Fortify / Turnstile rate limiting | **Yes — triggers cache connection on login** |
| Session redis driver | No (uses `default`, DB 0) |
| Queue redis driver | No (uses `default`, DB 0) |
| `LoginIdempotency` | No (uses `database` cache store explicitly) |
| Encrypted-field caching, LogRedactor, AuditLogService | No Redis DB index references found |
| Local Docker Redis | Unaffected today (supports multiple DBs); would benefit from same fix for prod parity |

---

## 9. Phase 2 options (awaiting approval)

### Option A — Config default + optional Fly secret (minimal)

1. Change `config/database.php`: `'database' => env('REDIS_CACHE_DB', '0')` (was `'1'`).
2. Optionally set Fly secret `REDIS_CACHE_DB=0` for explicitness (not strictly required if default is `0`).
3. Rely on existing `REDIS_PREFIX` + `CACHE_PREFIX` for logical separation.

**Pros:** One-line config change; no new prefix scheme; matches Upstash constraint.  
**Cons:** Cache + session + queue share DB `0` (already separated by prefixes; same as most managed Redis offerings).

### Option B — Option A + explicit prefix hardening

Same as A, plus document/set optional env vars for clarity:

- `REDIS_PREFIX` — already supported; ensure production value is stable and unique per environment.
- `CACHE_PREFIX` — already supported; no change required unless collision risk is a concern.

**Pros:** Makes separation explicit in ops docs; future-proof if more Redis consumers are added.  
**Cons:** Slightly more Fly secret surface; prefixes already exist with sensible defaults.

### Not recommended

- Setting `REDIS_CACHE_DB=1` on Fly — would not fix Upstash.
- Adding a third Redis connection with another non-zero DB index.

---

## 10. Fly secrets to set/update (Phase 2 — for operator, not agent)

| Secret | Intended value | Required? |
|--------|------------------|-----------|
| `REDIS_CACHE_DB` | `0` | Optional if config default changed to `0` |
| `REDIS_DB` | `0` | Optional (already default) |

No secret **values** need changing for `REDIS_HOST`, `REDIS_PASSWORD`, or `REDIS_PORT`.

---

## STOP GATE — Phase 1 complete

**Awaiting decision:** Option A (env default change only) vs Option B (default change + explicit prefix documentation/secrets).

Do **not** proceed to Phase 2 until approved.
