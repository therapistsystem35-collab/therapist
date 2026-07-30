# Fly.io Deployment Parity Audit — Env Vars & Background Jobs (Phase 1 Recon)

Date: 2026-07-22 · App: `thera-link` (Frankfurt) · **Read-only recon — STOP GATE 1**

Scope: enumerate env vars referenced in code, compare against local/Fly configuration, and verify background-job infrastructure state in production. No secret values recorded anywhere in this document.

---

## Executive summary — critical findings

| # | Finding | Severity |
|---|---------|----------|
| 1 | **Queue worker machine is STOPPED** (`d891395f39d718`, process group `worker`). No `queue:work` running in production. | **Critical** |
| 2 | **75 pending jobs** in `jobs` table (+ 1 failed job) — backlog accumulating with no consumer. | **Critical** |
| 3 | **`queue.default = database`** in production (not `redis`). Matches `fly.toml [env]` + Fly secret; local dev uses `redis`. | High |
| 4 | **`REDIS_HOST` not set on Fly** — production resolves to default `127.0.0.1`. No Fly Redis/upstash provisioned (`fly redis list` empty). Redis secrets exist but are unused while queue/cache/session stay on database. | High |
| 5 | **`filesystems.default = local`** despite R2 credentials being set. `FILESYSTEM_DISK` not configured on Fly; orphan secret `FILESYSTEM_CLOUD` (not referenced in code). | High |
| 6 | Scheduler **is running** (`php artisan schedule:work` on machine `0805944f9230d8`). | OK |
| 7 | **No Laravel Horizon** — plain `queue:work` defined in `fly.toml` process group only. | Info |
| 8 | **`APP_ENV` mismatch**: `fly.toml` hardcodes `testing`; production resolved config = `staging` (Fly secret overrides toml). | Medium |
| 9 | Twilio template SIDs **`TWILIO_WHATSAPP_ACCOUNT_LOCKED_TEMPLATE_SID`** and **`TWILIO_WHATSAPP_APPOINTMENT_REMINDER_TEMPLATE_SID`** referenced in code but not in Fly secrets (former has empty default). | Medium |
| 10 | Orphan Fly secrets **`CONTACT_INBOX_ADDRESS`**, **`FILESYSTEM_CLOUD`** — present on Fly/local `.env` but not referenced via `env()` in codebase. | Low |

---

## 1. Methodology

### 1.1 Code env enumeration

```bash
grep -rhoE "env\(['\"][A-Z0-9_]+" app/ config/ routes/ bootstrap/ database/seeders/ \
  | sed "s/env(['\"]//" | sort -u
```

Also checked direct `env()` calls in `app/Providers/*` and multiline keys in `config/logging.php`, `config/laralcn-ui.php`, `config/view.php`, `config/services.php`.

**Result:** 164 unique keys (includes seeder-only and framework-optional keys).

### 1.2 Local env sources

| Source | Present? | Key count |
|--------|----------|-----------|
| `.env.example` | Yes | 72 |
| `.env` (local) | Yes | 49 (keys only extracted) |
| `.env.testing.example` | Yes | 13 (Pest/CI subset) |

### 1.3 Fly secrets

```bash
fly secrets list --app thera-link
```

**Result:** 47 secrets (names only; no values).

### 1.4 Production runtime checks

All via `fly ssh console --app thera-link --machine <id> -C "sh -c '...'"`.

---

## 2. Env parity table — production-critical keys

Full code inventory has 164 keys; this table covers keys that matter for Fly production runtime, background jobs, mail, storage, observability, and integrations.

| KEY | Code | .env.example | Local .env | Fly secret | fly.toml [env] | Notes |
|-----|:----:|:------------:|:----------:|:----------:|:--------------:|-------|
| `APP_KEY` | Y | Y | Y | Y | — | |
| `APP_NAME` | Y | Y | Y | Y | — | |
| `APP_ENV` | Y | Y | Y | Y | Y | fly.toml=`testing`; prod resolved=`staging` (secret wins) |
| `APP_DEBUG` | Y | Y | Y | Y | Y | |
| `APP_URL` | Y | Y | Y | Y | — | |
| `FILTER_DEBUG_LOGGING` | Y | Y | Y | — | — | Not on Fly |
| `DB_CONNECTION` | Y | Y | Y | Y | Y | |
| `DB_HOST` | Y | Y | Y | Y | — | |
| `DB_PORT` | Y | Y | Y | Y | Y | |
| `DB_DATABASE` | Y | Y | Y | Y | — | |
| `DB_USERNAME` | Y | Y | Y | Y | — | |
| `DB_PASSWORD` | Y | Y | Y | Y | — | |
| `QUEUE_CONNECTION` | Y | Y | Y | Y | Y | fly.toml + secret = `database`; local = `redis` |
| `CACHE_STORE` | Y | Y | Y | Y | Y | prod = `database` |
| `SESSION_DRIVER` | Y | Y | Y | Y | Y | prod = `database` |
| `SESSION_SECURE_COOKIE` | Y | Y | — | Y | — | |
| `REDIS_CLIENT` | Y | Y | Y | Y | — | Set but unused while drivers = database |
| `REDIS_HOST` | Y | Y | Y | — | — | **Missing Fly secret; prod = `127.0.0.1`** |
| `REDIS_PORT` | Y | Y | Y | Y | — | |
| `REDIS_PASSWORD` | Y | Y | Y | Y | — | |
| `MAIL_MAILER` | Y | Y | Y | Y | — | prod = `smtp` |
| `MAIL_HOST` | Y | Y | Y | Y | — | |
| `MAIL_PORT` | Y | Y | Y | Y | — | |
| `MAIL_USERNAME` | Y | Y | Y | Y | — | |
| `MAIL_PASSWORD` | Y | Y | Y | Y | — | |
| `MAIL_FROM_ADDRESS` | Y | Y | Y | Y | — | |
| `MAIL_FROM_NAME` | Y | Y | Y | Y | — | |
| `FILESYSTEM_DISK` | Y | Y | — | — | — | **Not on Fly; prod = `local`** |
| `CLOUDFLARE_R2_ACCESS_KEY_ID` | Y | Y | Y | Y | — | Credentials set; disk not switched to R2 |
| `CLOUDFLARE_R2_SECRET_ACCESS_KEY` | Y | Y | Y | Y | — | |
| `CLOUDFLARE_R2_BUCKET` | Y | Y | Y | Y | — | |
| `CLOUDFLARE_R2_ENDPOINT` | Y | Y | Y | Y | — | |
| `CLOUDFLARE_R2_DEFAULT_REGION` | Y | Y | Y | Y | — | |
| `LOGBULL_PROJECT_ID` | Y | Y | Y | Y | — | |
| `LOGBULL_URL` | Y | Y | Y | Y | — | |
| `LOGBULL_UI_URL` | Y | Y | — | — | — | Optional; unset on Fly (expected) |
| `LOG_CHANNEL` | Y | Y | — | Y | Y | fly.toml = `stderr` |
| `LOG_LEVEL` | Y | Y | — | — | — | Not on Fly; uses Laravel default |
| `SLOW_QUERY_MS` | Y | Y | Y | Y | — | |
| `TURNSTILE_SITE_KEY` | Y | Y | Y | Y | — | |
| `TURNSTILE_SECRET_KEY` | Y | Y | Y | Y | — | |
| `TWILIO_ACCOUNT_SID` | Y | Y | Y | Y | — | |
| `TWILIO_AUTH_TOKEN` | Y | Y | Y | Y | — | |
| `TWILIO_FROM_NUMBER` | Y | Y | Y | Y | — | |
| `TWILIO_WHATSAPP_FROM` | Y | Y | Y | Y | — | Value correctness unverified |
| `TWILIO_WHATSAPP_ACTIVATION_TEMPLATE_SID` | Y | Y | Y | Y | — | |
| `TWILIO_WHATSAPP_LOGIN_READY_TEMPLATE_SID` | Y | Y | Y | Y | — | |
| `TWILIO_WHATSAPP_OTP_TEMPLATE_SID` | Y | Y | Y | Y | — | |
| `TWILIO_WHATSAPP_ACCOUNT_LOCKED_TEMPLATE_SID` | Y | — | — | — | — | **No Fly secret** (default `''`) |
| `TWILIO_WHATSAPP_APPOINTMENT_REMINDER_TEMPLATE_SID` | Y | Y | Y | — | — | **No Fly secret** |
| `CONTACT_TO_EMAIL` | Y | Y | Y | Y | — | Used by `config/contact.php` |
| `CONTACT_INBOX_ADDRESS` | — | — | Y | Y | — | **Orphan** — code uses `CONTACT_TO_EMAIL` |
| `FILESYSTEM_CLOUD` | — | — | Y | Y | — | **Orphan** — code uses `FILESYSTEM_DISK` |
| `CSP_REPORT_ONLY` | Y | Y | Y | Y | — | |

### 2.1 Additional code-only / dev-only keys (not on Fly — expected)

These are referenced in `config/*.php` or seeders but are framework defaults, dev tooling, or seed-only. No Fly secret expected unless switching drivers:

`ANALYTICS_SEED_*`, `APP_FAKER_LOCALE`, `APP_FALLBACK_LOCALE`, `APP_LOCALE`, `APP_MAINTENANCE_*`, `APP_PREVIOUS_KEYS`, `AUTH_*`, `AWS_*` (generic S3), `BEANSTALKD_*`, `BROADCAST_CONNECTION` (phpunit only), `CSP_REPORT_URI`, `DB_CACHE_*`, `DB_CHARSET`, `DB_COLLATION`, `DB_ENCRYPT`, `DB_FOREIGN_KEYS`, `DB_QUEUE_*`, `DB_SOCKET`, `DB_SSLMODE`, `DB_TRUST_SERVER_CERTIFICATE`, `DB_URL`, `DYNAMODB_*`, `FULL_DEMO_*`, `LARALCN_UI_REGISTRY_URL`, `LOGBULL_ACCESS_COMMAND`, `LOG_DAILY_DAYS`, `LOG_DEPRECATIONS_*`, `LOG_PAPERTRAIL_HANDLER`, `LOG_SLACK_*`, `LOG_STDERR_FORMATTER`, `LOG_SYSLOG_FACILITY`, `MAIL_EHLO_DOMAIN`, `MAIL_LOG_CHANNEL`, `MAIL_SCHEME`, `MAIL_SENDMAIL_PATH`, `MAIL_URL`, `MEMCACHED_*`, `MYSQL_ATTR_SSL_CA`, `PAPERTRAIL_*`, `POSTMARK_*`, `REDIS_BACKOFF_*`, `REDIS_CACHE_*`, `REDIS_CLUSTER`, `REDIS_DB`, `REDIS_MAX_RETRIES`, `REDIS_PERSISTENT`, `REDIS_PREFIX`, `REDIS_QUEUE_*`, `REDIS_URL`, `REDIS_USERNAME`, `RESEND_API_KEY`, `SEED_FULL_DEMO`, `SESSION_CONNECTION`, `SESSION_COOKIE`, `SESSION_DOMAIN`, `SESSION_ENCRYPT`, `SESSION_EXPIRE_ON_CLOSE`, `SESSION_HTTP_ONLY`, `SESSION_LIFETIME`, `SESSION_PARTITIONED_COOKIE`, `SESSION_PATH`, `SESSION_SAME_SITE`, `SESSION_STORE`, `SESSION_TABLE`, `SLACK_BOT_*`, `SQS_*`, `VIEW_COMPILED_PATH`, `VITE_DEV_ORIGIN`, `VITE_*` (build-time only).

Local-only keys not in code: `APP_PORT`, `VITE_PORT`.

---

## 3. Process definitions

### 3.1 `dev-testing/fly.toml` (deploy config)

```toml
app = 'thera-link'
primary_region = 'fra'

[build]
  dockerfile = 'Dockerfile.fly'

[env]
  APP_ENV = 'testing'
  APP_DEBUG = 'false'
  CACHE_STORE = 'database'
  SESSION_DRIVER = 'database'
  QUEUE_CONNECTION = 'database'
  DB_CONNECTION = 'pgsql'
  DB_PORT = '5432'
  LOG_CHANNEL = 'stderr'

[deploy]
  release_command = 'php artisan migrate --force'

[http_service]
  internal_port = 8080
  force_https = true
  processes = ['app']

[processes]
  app = ''
  worker = 'php artisan queue:work --sleep=3 --tries=3 --max-time=3600'
  scheduler = 'php artisan schedule:work'

[[vm]]
  size = 'shared-cpu-1x'
  memory = '512mb'
```

**Notes:**
- Three Fly process groups: `app`, `worker`, `scheduler`.
- `app` process uses empty string → container default CMD (supervisord).
- No `[processes.worker]` VM sizing override; all groups share `[[vm]]`.
- **No `auto_stop_machines` / `auto_start_machines` / `min_machines_running`** directives anywhere in fly.toml.
- No `Procfile` in repo.

### 3.2 `dev-testing/Dockerfile.fly`

| Setting | Value |
|---------|-------|
| Base | `php:8.4-fpm-bookworm` + nginx + supervisor |
| PHP extensions | `pdo_pgsql`, `redis` (pecl), etc. |
| ENTRYPOINT | `docker-entrypoint.sh` |
| CMD | `/usr/bin/supervisord -n -c /etc/supervisor/supervisord.conf` |
| Assets | Multi-stage Vite build baked into image |

Root `Dockerfile` is local-dev PHP-FPM only (`CMD ["php-fpm"]`) — **not** used for Fly deploy.

### 3.3 `dev-testing/docker/supervisord.conf` (runs inside `app` machines only)

| Program | Command |
|---------|---------|
| `php-fpm` | `php-fpm -F` |
| `nginx` | `nginx -g "daemon off;"` |

**No queue worker, scheduler, or Horizon entry in supervisord.** Workers/schedulers rely entirely on Fly `[processes]` overrides.

### 3.4 Horizon vs plain queue worker

| Check | Result |
|-------|--------|
| `composer.json` requires `laravel/horizon` | **No** |
| `config/horizon.php` | **Absent** |
| Production worker command | `php artisan queue:work --sleep=3 --tries=3 --max-time=3600` (fly.toml) |
| Local docker-compose worker | `php artisan queue:work` with `QUEUE_CONNECTION=redis` |

**Conclusion:** Plain `queue:work` — Horizon not installed or used.

---

## 4. Fly machine state & auto-stop settings

### 4.1 Scale (2026-07-22)

```
fly status --app thera-link
```

```
PROCESS   │ ID             │ STATE   │ CHECKS
app       │ 683e16dbee1938 │ started │ 1 total, 1 passing
app       │ 7819721c0e0328 │ started │ 1 total, 1 passing
scheduler │ 0805944f9230d8 │ started │
worker†   │ d891395f39d718 │ stopped │
Notes: † Standby machine (it will take over only in case of host hardware failure)
```

```
fly scale show --app thera-link
```

| Group | Count | Kind | CPU | Memory | Region |
|-------|-------|------|-----|--------|--------|
| app | 2 | shared | 1 | 512 MB | fra(2) |
| scheduler | 1 | shared | 1 | 512 MB | fra |
| worker | 1 | shared | 1 | 512 MB | fra |

### 4.2 Auto-stop / min-machines

`fly config show --app thera-link` — no `auto_stop_machines`, `auto_start_machines`, or `min_machines_running` keys present.

Per-machine JSON inspection shows `autostop`/`autostart`/`min_machines_running` all `None` on app machines; worker/scheduler have no HTTP services (N/A).

**Worker suspension:** The sole worker machine is **`stopped`**, flagged as **standby** (hardware-failover only). It is not actively consuming the database queue. This is distinct from HTTP auto-stop — the worker never started after last deploy (2026-07-22T11:52:47Z).

### 4.3 Process evidence (production SSH)

**App machine `683e16dbee1938` — `/proc/*/cmdline`:**

```
/usr/bin/python3 /usr/bin/supervisord -n -c /etc/supervisor/supervisord.conf
nginx: master process nginx -g daemon off;
nginx: worker process
php-fpm: master process (/usr/local/etc/php-fpm.conf)
php-fpm: pool www
```

No `artisan queue:work` on app machines (expected — separate process group).

**Scheduler machine `0805944f9230d8` — `/proc/*/cmdline`:**

```
php artisan schedule:work
```

**Worker machine `d891395f39d718`:**

```
Error: --machine="d891395f39d718" not found/started
```

Cannot inspect processes — machine is stopped.

---

## 5. Production resolved config (non-secret values)

Commands run on app machine `683e16dbee1938`:

```bash
fly ssh console --app thera-link --machine 683e16dbee1938 -C \
  "sh -c 'cd /var/www/html && php artisan config:show queue.default && \
   php artisan config:show cache.default && \
   php artisan config:show session.driver && \
   php artisan config:show mail.default'"
```

**Output:**

```
queue.default ..................................................... database
cache.default ..................................................... database
session.driver .................................................... database
mail.default .......................................................... smtp
```

Additional checks:

```bash
php artisan config:show app.env
# app.env ............................................................ staging

php artisan config:show filesystems.default
# filesystems.default .................................................. local

php artisan tinker --execute="echo config('database.redis.default.host');"
# 127.0.0.1

php artisan tinker --execute="echo DB::table('jobs')->count();"
# jobs_pending=75

php artisan tinker --execute="echo DB::table('failed_jobs')->count();"
# failed_jobs=1
```

### 5.1 Redis on Fly

```bash
fly redis list
# (empty — no Fly Redis provisioned)

fly apps list | grep thera
# thera-link, thera-link-db, thera-link-logbull
```

`REDIS_CLIENT`, `REDIS_PASSWORD`, `REDIS_PORT` are Fly secrets, but **`REDIS_HOST` is not**. With queue/cache/session on `database`, Redis is effectively dormant.

---

## 6. Local vs production driver parity

| Setting | Local `.env` | fly.toml [env] | Fly secret | Production resolved |
|---------|--------------|----------------|------------|---------------------|
| `QUEUE_CONNECTION` | `redis` | `database` | `database` | **`database`** |
| `CACHE_STORE` | (not set → default) | `database` | `database` | **`database`** |
| `SESSION_DRIVER` | `database` | `database` | `database` | **`database`** |
| `APP_ENV` | — | `testing` | `staging` | **`staging`** |
| `REDIS_HOST` | set | — | — | **`127.0.0.1` (default)** |
| `FILESYSTEM_DISK` | — | — | — | **`local` (default)** |

Local docker-compose (`docker-compose.local.yml`) runs dedicated `queue` and `scheduler` containers with `QUEUE_CONNECTION=redis`, `REDIS_HOST=redis`.

---

## 7. Anomalies register

### Critical

1. **Worker not running** — `worker` process group machine stopped; 75 jobs queued.
2. **Jobs not being processed** — even with `database` driver, a running `queue:work` process is required. None active.

### High

3. **Redis configured on paper, unused in production** — secrets for `REDIS_*` exist (except `REDIS_HOST`); drivers remain `database`. No Redis service on Fly.
4. **R2 credentials set but `FILESYSTEM_DISK=local`** — uploaded documents likely on ephemeral container disk, not R2.
5. **Local/production queue driver mismatch** — local uses Redis; production uses database queue without a running worker.

### Medium

6. **`APP_ENV=staging`** in production vs **`testing`** in fly.toml — intentional secret override unclear.
7. **Missing Twilio template secrets** for account-locked and appointment-reminder WhatsApp flows.
8. **`FILTER_DEBUG_LOGGING`** set locally, absent on Fly (defaults `false` — OK unless wanted in staging).

### Low / cleanup candidates

9. **`CONTACT_INBOX_ADDRESS`** — Fly secret, not used in code (`CONTACT_TO_EMAIL` is canonical).
10. **`FILESYSTEM_CLOUD`** — Fly secret, not used in code (`FILESYSTEM_DISK` is canonical).
11. **`LOGBULL_UI_URL`** — unset on Fly by design (proxy access pattern documented elsewhere).

---

## 8. Fly secrets inventory (names only)

47 secrets deployed on `thera-link`:

`APP_DEBUG`, `APP_ENV`, `APP_KEY`, `APP_NAME`, `APP_URL`, `CACHE_STORE`, `CLOUDFLARE_R2_ACCESS_KEY_ID`, `CLOUDFLARE_R2_BUCKET`, `CLOUDFLARE_R2_DEFAULT_REGION`, `CLOUDFLARE_R2_ENDPOINT`, `CLOUDFLARE_R2_SECRET_ACCESS_KEY`, `CONTACT_INBOX_ADDRESS`, `CONTACT_TO_EMAIL`, `CSP_REPORT_ONLY`, `DB_CONNECTION`, `DB_DATABASE`, `DB_HOST`, `DB_PASSWORD`, `DB_PORT`, `DB_USERNAME`, `FILESYSTEM_CLOUD`, `LOGBULL_PROJECT_ID`, `LOGBULL_URL`, `LOG_CHANNEL`, `MAIL_FROM_ADDRESS`, `MAIL_FROM_NAME`, `MAIL_HOST`, `MAIL_MAILER`, `MAIL_PASSWORD`, `MAIL_PORT`, `MAIL_USERNAME`, `QUEUE_CONNECTION`, `REDIS_CLIENT`, `REDIS_PASSWORD`, `REDIS_PORT`, `SESSION_DRIVER`, `SESSION_SECURE_COOKIE`, `SLOW_QUERY_MS`, `TURNSTILE_SECRET_KEY`, `TURNSTILE_SITE_KEY`, `TWILIO_ACCOUNT_SID`, `TWILIO_AUTH_TOKEN`, `TWILIO_FROM_NUMBER`, `TWILIO_WHATSAPP_ACTIVATION_TEMPLATE_SID`, `TWILIO_WHATSAPP_FROM`, `TWILIO_WHATSAPP_LOGIN_READY_TEMPLATE_SID`, `TWILIO_WHATSAPP_OTP_TEMPLATE_SID`

---

## Phase 2 — Backlog drain (2026-07-22)

### 2.1 Pre-drain inspection

**Command:** `fly ssh console --app thera-link --machine 683e16dbee1938` + tinker on `jobs` table.

| Metric | Value |
|--------|-------|
| Total pending | **75** |
| Queue | `default` (all 75) |
| Oldest `created_at` | `1784628000` → **2026-07-21 10:00:00 UTC** |
| Newest `created_at` | `1784719800` → **2026-07-22 11:30:00 UTC** |

**Job classes (payload `displayName` only — no PHI printed):**

| Class | Count | Schedule | Time-sensitive? |
|-------|------:|----------|-----------------|
| `App\Domains\PatientPortal\Jobs\AutoDeclineStalePendingReportsAccessJob` | 52 | every 30 min | **No** — idempotent batch; uses `now()->subDays(7)` at runtime |
| `App\Domains\PatientPortal\Jobs\ResendDuePatientActivationLinksJob` | 23 | hourly | **Side-effect flag** — idempotent resend logic, but **may send live WhatsApp activation messages** to eligible patients when each job runs (not OTP/TTL-expired; eligibility re-checked at runtime) |

**No OTP jobs, no per-job 48h activation TTL payloads.** Nothing flagged for discard on expiry grounds.

### 2.2 Worker start (stopgap drain)

```bash
fly machine start d891395f39d718 --app thera-link
# d891395f39d718 has been started
```

Worker confirmed running:

```
php artisan queue:work --sleep=3 --tries=3 --max-time=3600
```

### 2.3 Drain poll

| Time (UTC) | `jobs` count |
|------------|-------------:|
| Before start | 75 |
| After start (~5s) | 28 |
| 11:59:57 | **0** |

**All 75 pending jobs processed** under current `database` queue driver.

### 2.4 Failed jobs (unchanged)

| id | class | failed_at | exception (head) |
|----|-------|-----------|------------------|
| 1 | `App\Domains\Exports\Jobs\CleanupExpiredExportsJob` | 2026-07-21 12:57:43 | `Job is incomplete class` — **class no longer exists in codebase** (removed/refactored) |

`failed_jobs` count: **1** (not re-attempted during drain; pre-existing).

### STOP GATE 2 — awaiting approval

Backlog **clear** (`jobs=0`). No jobs held for discard.

---

## Phase 3 — Implementation (2026-07-22)

### 3.1 Redis provisioned

```bash
fly redis create --name thera-link-redis --region fra --no-replicas \
  --disable-eviction --enable-prodpack=false --enable-auto-upgrade=false --org personal
```

| Property | Value |
|----------|-------|
| Name | `thera-link-redis` |
| Plan | Pay-as-you-go |
| Region | `fra` |
| Eviction | **Disabled** (safe for session keys) |
| ProdPack | Disabled |

### 3.2 Fly secrets set (values redacted)

```bash
fly secrets set REDIS_HOST="<redacted>" REDIS_PORT="<redacted>" REDIS_PASSWORD="<redacted>" \
  QUEUE_CONNECTION=redis CACHE_STORE=redis SESSION_DRIVER=redis FILESYSTEM_DISK=r2 \
  --app thera-link
```

**Post-set resolved config** (app machine `683e16dbee1938`):

```
queue.default ........................................................ redis
cache.default ........................................................ redis
session.driver ....................................................... redis
filesystems.default ..................................................... r2
database.redis.default.host → fly-thera-link-redis.upstash.io
Redis::connection()->ping() → PONG
```

### 3.3 Worker always-on

```bash
fly machine update d891395f39d718 --restart always --standby-for '' -y --app thera-link
fly machine start d891395f39d718 --app thera-link
```

| Before | After |
|--------|-------|
| `stopped`, † standby | `started`, no † |
| `restart: on-failure` | `restart: always` |
| `standbys: ['78454edf672398']` | `standbys: None` |

Worker process confirmed: `php artisan queue:work --sleep=3 --tries=3 --max-time=3600`

**Note:** `restart=always` is machine-level; not yet in `fly.toml`. After deploy, re-verify worker restart policy.

### 3.4 `dev-testing/fly.toml` diff (local — not deployed yet)

```diff
+kill_signal = 'SIGTERM'
+kill_timeout = '30s'
-CACHE_STORE = 'database'
-SESSION_DRIVER = 'database'
-QUEUE_CONNECTION = 'database'
+CACHE_STORE = 'redis'
+SESSION_DRIVER = 'redis'
+QUEUE_CONNECTION = 'redis'
+FILESYSTEM_DISK = 'r2'
```

### 3.5 Twilio secrets — **NOT SET** (awaiting SID values from Najdi)

- `TWILIO_WHATSAPP_ACCOUNT_LOCKED_TEMPLATE_SID`
- `TWILIO_WHATSAPP_APPOINTMENT_REMINDER_TEMPLATE_SID`

### 3.6 Orphan secret cleanup

Final grep: `CONTACT_INBOX_ADDRESS` / `FILESYSTEM_CLOUD` only in local `.env` — **not referenced in app code**.

```bash
fly secrets unset CONTACT_INBOX_ADDRESS FILESYSTEM_CLOUD --app thera-link
```

Confirmed absent from `fly secrets list`.

### 3.7 Other actions

- **APP_ENV:** unchanged (still `staging` via secret; fly.toml still `testing`).
- **Failed job id=1** (`CleanupExpiredExportsJob`, removed class): flushed from `failed_jobs`.

### STOP GATE 3 — awaiting deploy approval

**Not yet run:** `flyctl deploy . --config dev-testing/fly.toml --remote-only`

Proceed to Phase 4 verification only after explicit deploy approval.
