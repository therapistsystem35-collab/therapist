# Fly.io Removal Audit — Phase 1 Recon

**Date:** 2026-08-08  
**Scope:** Read-only inventory of Fly.io deployment configuration, scripts, docs, and code references across the TheraLink repo.  
**Status:** Phase 1 complete — **no files modified**. Awaiting Najdi review before Phase 2 approval.

---

## Executive summary

| Metric | Count |
|--------|------:|
| **Total files with Fly.io deployment references** | **36** |
| **Total reference occurrences (lines/snippets)** | **~171** |
| **Files safe to delete outright (Fly-only artifacts)** | **9** |
| **Files requiring edit (comments, defaults, docs, tests)** | **27** |
| **`.fly/` directory** | Not present |
| **Root `fly.toml`** | Not present (only under `dev-testing/`) |
| **Root `README.md`** | Not present |
| **`CLAUDE.md` / Cursor rules mentioning Fly** | None found |
| **Fly-specific Composer/npm packages** | None (`league/flysystem-aws-s3-v3` is **Flysystem**, not Fly.io — do not remove) |

**Search patterns used:** `fly.io`, `flyctl`, `FLY_*`, `fly deploy`, `fly proxy`, `fly secrets`, `thera-link-logbull`, `Dockerfile.fly`, `fly.toml`, `fly.conf`, `.internal` (6PN), `flycast`, `fly.dev`, plus comment patterns (`Fly capture`, `Fly/Compose`, `Fly production`).

**Excluded false positives:** `@patients.internal` (application email suffix), `secret-db.internal` in health tests (generic internal-DNS test fixture), `docs/[07] Skills/ui-audit.md` (“fly through common tasks”), minified Filament JS in `public/js/`.

---

## 1. Config files (Fly-only — safe to delete)

These files exist solely to deploy or run on Fly.io. No local Docker Compose path references them except indirectly via documentation.

### 1.1 `dev-testing/fly.toml` — **DELETE ENTIRE FILE**

Primary TheraLink app config (`app = 'thera-link'`, region `fra`).

| Lines | Snippet |
|------:|---------|
| 1–4 | `# fly.toml app configuration file generated for TheraLink test deployment.` / `# See https://fly.io/docs/reference/configuration/` |
| 6–9 | `app = 'thera-link'` / `primary_region = 'fra'` / `kill_signal = 'SIGTERM'` |
| 11–12 | `[build]` / `dockerfile = 'Dockerfile.fly'` |
| 14–23 | `[env]` block: `APP_ENV=testing`, Redis cache/session/queue, `FILESYSTEM_DISK=r2`, `LOG_CHANNEL=stderr` |
| 25–26 | `[deploy]` / `release_command = 'php artisan migrate --force'` |
| 28–38 | `[http_service]` with `force_https = true`, health check `GET /up` every 15s |
| 40–46 | `[processes]` — `app`, `worker` (`bash docker/queue-workers.sh`), `scheduler` |
| 48–50 | `[[vm]]` — `shared-cpu-1x`, `512mb` |

**Classification:** Pure Fly deployment config. Safe to delete.

**Note:** The `/up` health endpoint itself is standard Laravel (`bootstrap/app.php:16`) and is **not** Fly-specific — only the *wiring in fly.toml* is Fly-only.

---

### 1.2 `dev-testing/logbull/fly.toml` — **DELETE ENTIRE FILE**

LogBull observability stack on Fly (`app = 'thera-link-logbull'`).

| Lines | Snippet |
|------:|---------|
| 1–5 | `# Not publicly routable — reach via .internal from thera-link, or` / `` `fly proxy 4005:4005 -a thera-link-logbull` `` / `# See docs/logbull-fly-access.md` |
| 7–8 | `app = 'thera-link-logbull'` / `primary_region = 'fra'` |
| 10–11 | `[build]` / `dockerfile = 'Dockerfile'` |
| 13–15 | `[mounts]` — volume `logbull_data` → `/logbull-data` |
| 17–20 | `# org 6PN at http://thera-link-logbull.internal:4005` / `.internal` vs `.flycast` comments |
| 22–27 | `[[vm]]` — `2gb` memory (Fly-specific sizing note) |

**Classification:** Pure Fly deployment config. Safe to delete.

---

### 1.3 `dev-testing/Dockerfile.fly` — **DELETE ENTIRE FILE**

Multi-stage image built exclusively for Fly.io runtime.

| Lines | Snippet |
|------:|---------|
| 30 | `# Stage 3: PHP-FPM + Nginx + Supervisor (single-container Fly.io runtime)` |
| 87–88 | `COPY dev-testing/docker/nginx/fly.conf` / `COPY dev-testing/docker/supervisord.conf` |
| 95 | `EXPOSE 8080` (Fly internal port) |

**Classification:** Safe to delete. Local Docker uses root `Dockerfile`, not this file.

---

### 1.4 `dev-testing/docker/nginx/fly.conf` — **DELETE ENTIRE FILE**

Nginx config copied into Fly image only (`Dockerfile.fly:87`). Content is generic nginx+php-fpm on port 8080 — no Fly strings in file body, but **only consumer is Fly Dockerfile**.

**Classification:** Safe to delete with `Dockerfile.fly`.

---

### 1.5 `dev-testing/docker/supervisord.conf` — **DELETE (with Fly stack)**

Supervisor config for php-fpm + nginx in single Fly container. No Fly strings; only referenced from `Dockerfile.fly:88`.

**Classification:** Safe to delete with Fly stack.

---

### 1.6 `dev-testing/logbull/Dockerfile` — **DELETE ENTIRE FILE**

| Lines | Snippet |
|------:|---------|
| 3–5 | `# Private LogBull runtime for Fly.io (thera-link-logbull).` / `# Embeds its own Postgres/Valkey/OpenSearch — keep this on a separate app` / `# from thera-link so it does not compete with web/worker machines.` |

**Classification:** Fly-only LogBull image. Local Compose uses `logbull/logbull:latest` directly (`docker-compose.yml`).

---

### 1.7 `dev-testing/logbull/start-wrapper.sh` — **DELETE (Fly copy)**

Duplicate of `logbull-override/start-wrapper.sh` used for Fly LogBull deploy. Fly-specific comments and OpenSearch wait patches for 1GB Fly VMs.

| Lines | Snippet |
|------:|---------|
| 2 | `# Fly/Compose start wrapper for LogBull.` |
| 102–103 | `# OpenSearch cold-start on 1GB Fly VMs can exceed upstream 240s budget` |
| 103 | `for i in {1..300}; do # theralink: extended OpenSearch wait` |

**Classification:** Safe to delete **this copy**; keep `logbull-override/start-wrapper.sh` for local Compose (update comments only — see §4).

---

### 1.8 `docs/logbull-fly-access.md` — **DELETE ENTIRE FILE**

Dedicated Fly LogBull runbook (21+ references). Covers `fly proxy`, `.internal` DNS, `fly secrets`, `fly deploy`, `fly volumes create`, `fly machine update`, `fly ssh console`.

Key sections:

| Lines | Snippet |
|------:|---------|
| 3 | `TheraLink ships operational logs to a **private** LogBull app on Fly.` |
| 7–8 | Fly app `thera-link-logbull` / ingestion `http://thera-link-logbull.internal:4005` |
| 13–15 | Why `.internal` (6PN) vs `.flycast` |
| 21–24 | `flyctl` install + `` fly proxy 4005:4005 -a thera-link-logbull `` |
| 51 | `LOGBULL_URL` → `http://thera-link-logbull.internal:4005` |
| 68–80 | `fly deploy`, `fly volumes create`, `fly machine update` |

**Classification:** Pure Fly ops doc. Replace with generic LogBull access doc when new hosting is decided (Phase 3 placeholder).

**Do not remove:** LogBull ingestion channel, `LOGBULL_PROJECT_ID`, `LOGBULL_URL`, admin nav links — only Fly-specific *access method* documentation.

---

## 2. CI/CD

### 2.1 `.github/workflows/fly-deploy.yml` — **DELETE ENTIRE FILE**

| Lines | Snippet |
|------:|---------|
| 1 | `name: Deploy to Fly.io` |
| 4–6 | `on: push: branches: - dev` |
| 17 | `- uses: superfly/flyctl-actions/setup-flyctl@master` |
| 19–20 | `- name: Deploy to Fly` / `run: flyctl deploy . --config dev-testing/fly.toml --remote-only` |
| 22 | `FLY_API_TOKEN: ${{ secrets.FLY_API_TOKEN }}` |

**Classification:** Pure Fly CI. Safe to delete. Remove `FLY_API_TOKEN` from GitHub repo secrets separately (operator task, not in repo).

**Scripts/bin:** No `flyctl` invocations found in `scripts/` or `bin/` (no `bin/` directory exists).

---

## 3. Environment & secrets

### 3.1 `.env.example` — **EDIT (18 Fly-related lines)**

No `FLY_APP_NAME` / `FLY_API_TOKEN` / `FLY_REGION` keys — Fly secrets were documented as operator-managed via `fly secrets`, not as env var names in the example file.

| Lines | Snippet | Action |
|------:|---------|--------|
| 4–8 | `# Dev (Fly.io): real values live in fly secrets — see fly.toml [env]` / `# copied into Fly secrets or any non-Compose environment.` | Remove Fly header; document new deployment target |
| 20 | `# Emit filter.apply.debug without full APP_DEBUG (Fly capture windows).` | Reword to generic “production capture windows” |
| 55 | `DB_HOST=postgres # … Fly uses its own DB_HOST via fly secrets` | Remove Fly comment |
| 59 | `DB_PASSWORD=secret # … fly secrets` | Remove Fly comment |
| 69 | `REDIS_HOST=redis # … Fly uses its own REDIS_HOST via fly secrets` | Remove Fly comment |
| 78–82 | Queue/cache/session comments referencing “Fly dev may use database” | Remove Fly comments |
| 104 | R2 endpoint comment “set in .env or fly secrets” | Change to “production secrets” |
| 107 | `# Set the same value as a Fly secret in production.` | Reword |
| 155–162 | LogBull Fly production block: `.internal` URL, `fly proxy`, `LOGBULL_ACCESS_COMMAND` default | Remove Fly block; keep Compose defaults; add TODO for production LogBull URL |

**Classification:** **Ambiguous if simply deleted** — comments guide operators. Must be rewritten, not silently removed, so `.env.example` remains accurate for Docker-only local dev.

---

### 3.2 `.env.testing.example` — **EDIT (1 line)**

| Line | Snippet |
|-----:|---------|
| 13 | `# Emit filter.apply.debug without full APP_DEBUG (Fly capture windows).` |

**Classification:** Comment-only. Safe to reword.

---

### 3.3 `config/logging.php` — **EDIT (LogBull channel — Fly default + comments)**

| Lines | Snippet | Classification |
|------:|---------|----------------|
| 133–134 | `// Ingestion host … Local Compose: http://logbull:4005.` / `// Fly: http://thera-link-logbull.internal:4005` | Remove Fly comment |
| 136–137 | `// Unset on Fly (defaults to http://127.0.0.1:4005/); run fly proxy first.` | Remove Fly comment |
| 139–142 | `'access_proxy_command' => env('LOGBULL_ACCESS_COMMAND', 'fly proxy 4005:4005 -a thera-link-logbull')` | **Ambiguous — see below** |

**`access_proxy_command` usage:** Grep shows this config key is **defined but never read** by application code (no Blade/PHP consumer). The admin Logs link uses `LogsAccess::getLogBullUiUrl()` only.

**Phase 3 recommendation:**
- Remove Fly default from `LOGBULL_ACCESS_COMMAND` (empty default or remove key entirely if unused).
- **App will not break** if `FLY_*` vars are absent — no runtime branching on Fly env vars exists.

---

### 3.4 `config/app.php` — **EDIT (comment only)**

| Lines | Snippet |
|------:|---------|
| 51–52 | `Use for short Fly capture windows during filter audits.` |

**Classification:** Comment-only. Feature (`FILTER_DEBUG_LOGGING`) is env-driven and works on any host.

---

### 3.5 `config/backup.php` — **EDIT (comment only)**

| Lines | Snippet |
|------:|---------|
| 13–14 | `Set via BACKUP_ENCRYPTION_PASSPHRASE (Fly secret in production; .env locally` |

**Classification:** Comment-only. Reword to “production secrets”.

---

### 3.6 `config/database.php`, `config/filesystems.php`, `config/session.php`

**No Fly-specific conditional logic found.** Redis and R2 use standard `env()` keys (`REDIS_HOST`, `REDIS_URL`, `CLOUDFLARE_R2_*`). Connection resolution is provider-agnostic.

---

## 4. Application code

### 4.1 `app/Filament/Admin/Navigation/LogsAccess.php` — **EDIT (comment only)**

| Lines | Snippet |
|------:|---------|
| 10 | `* Admin links for the private LogBull UI (via fly proxy / Compose).` |

**Runtime behavior:** Uses `LOGBULL_UI_URL` or falls back to `http://127.0.0.1:4005/`. **No Fly runtime detection.** Works without any `FLY_*` vars.

**Classification:** Comment-only change. Functionality stays.

---

### 4.2 `app/Filament/Concerns/LogsFilterApplyDebug.php` — **EDIT (comment only)**

| Lines | Snippet |
|------:|---------|
| 20 | `* so Fly/production capture can run without full APP_DEBUG.` |

**Classification:** Comment-only.

---

### 4.3 Health check `/up` — **KEEP (not Fly-specific)**

| File | Lines | Notes |
|------|------:|-------|
| `bootstrap/app.php` | 16 | `health: '/up'` — Laravel built-in |
| `app/Core/Health/Listeners/CheckDependencyHealth.php` | 15–60 | Generic DB + Redis checks |
| `dev-testing/fly.toml` | 33–38 | Fly *consumes* `/up` — deleted with fly.toml |

**Classification:** Endpoint is portable to any deployment target. No code changes required for Fly removal.

---

### 4.4 `docker/queue-workers.sh` — **EDIT (comment only)**

| Lines | Snippet |
|------:|---------|
| 17 | `# script exits too, so Docker's/Fly's restart policy relaunches both workers` |

**Classification:** Script is used by Fly worker process **and** is valid for Docker. Comment-only change.

---

### 4.5 `logbull-override/start-wrapper.sh` — **EDIT (comments; keep file)**

Used by **local Compose** (`docker-compose.local.yml:90–91`). Contains Fly-oriented comments and VM sizing patches originally written for Fly LogBull.

| Lines | Snippet |
|------:|---------|
| 2 | `# Fly/Compose start wrapper for LogBull.` |
| 102–107 | OpenSearch wait extended for “1GB Fly VMs” |

**Classification:** **Keep file** — required for local LogBull. Reword comments; cgroup/memory logic is useful on Compose too.

---

## 5. Redis / Upstash & R2 — separate care section

Providers **stay**. Only Fly-specific **networking assumptions** and **documentation** need updates.

### 5.1 Redis (Upstash)

| Location | Fly-specific content | Code change needed? |
|----------|---------------------|---------------------|
| `config/database.php` | Generic `REDIS_HOST`, `REDIS_URL`, `REDIS_CACHE_DB` | **No** — works with any host |
| `dev-testing/fly.toml` `[env]` | Sets `CACHE_STORE`/`SESSION_DRIVER`/`QUEUE_CONNECTION=redis` | Delete with fly.toml |
| `docs/[12] najdi/audits/env-fly-parity-recon.md` | Documents `fly-thera-link-redis.upstash.io`, `fly redis create`, Fly secrets for Redis | Doc update only |
| `docs/[12] najdi/audits/redis-db-index-recon.md` | Fly secrets + `dev-testing/fly.toml` for Redis driver migration | Doc update only |

**Operational note (from recon docs, not in code):** Production Upstash hostname was `fly-thera-link-redis.upstash.io` (Fly-provisioned naming). New deployment must set `REDIS_HOST` / `REDIS_URL` to the Upstash endpoint directly — **no `.internal` DNS** for Redis.

**Ambiguous:** If production secrets still point at a Fly-internal Redis hostname, login/cache would fail after Fly teardown — that is an **operator secrets migration**, not a code change.

---

### 5.2 Cloudflare R2

| Location | Fly-specific content | Code change needed? |
|----------|---------------------|---------------------|
| `config/filesystems.php` | `CLOUDFLARE_R2_*` env only | **No** |
| `dev-testing/fly.toml` | `FILESYSTEM_DISK = 'r2'` | Delete with fly.toml |
| `.env.example:104` | Comment mentions fly secrets for R2 endpoint | Comment edit only |
| Legal/policy docs | “Fly.io application mediates authorization” | Legal copy update |

R2 is reached over public HTTPS API — **no Fly 6PN networking** in application code.

---

### 5.3 LogBull `.internal` ingestion URL

| Location | Content |
|----------|---------|
| `.env.example:155–158` | `http://thera-link-logbull.internal:4005` |
| `config/logging.php:134` | Comment referencing same |
| `docs/logbull-fly-access.md` | Full `.internal` / 6PN documentation |

**Phase 3:** Replace with whatever URL the LogBull instance uses on the new platform (or Compose-style service name if co-located). **Do not remove LogBull channel functionality.**

---

## 6. Tests

### 6.1 `tests/Feature/Public/PoliciesPageTest.php` — **EDIT**

| Lines | Snippet | Notes |
|------:|---------|-------|
| 13 | `->assertSee('Frankfurt, Germany')` | **Stale** — `policies.blade.php` no longer mentions Frankfurt |
| 50 | `->assertSee('Fly.io')` | **Stale** — policies page no longer lists Fly.io as subprocessor |

**Classification:** Tests assert removed legal copy. Update assertions when policies are revised for new hosting provider (or remove Fly/Frankfurt expectations now).

---

### 6.2 `tests/Feature/Security/CspAndAssetUrlFixesTest.php` — **EDIT (example URLs)**

| Lines | Snippet |
|------:|---------|
| 17, 26 | `'document-uri' => 'https://thera-link.fly.dev/admin-dashboard/patients'` |
| 125 | `config(['app.url' => 'http://thera-link.fly.dev']);` |

**Classification:** Uses Fly.dev hostname as **test fixture**, not runtime logic. Replace with neutral example domain (e.g. `https://app.theralink.test`).

---

### 6.3 `tests/Feature/Health/UpEndpointTest.php` — **NO CHANGE**

Uses `secret-db.internal` as mock error string to verify health endpoint does not leak internal hostnames. **Not Fly-specific** — simulates any internal DNS pattern.

---

## 7. Documentation

### 7.1 Active docs requiring update (deployment instructions)

| File | Refs | Summary |
|------|-----:|---------|
| `docs/local-docker.md` | 2 | Line 3: “cannot leak into Fly.io deploys”; line 36: link to `logbull-fly-access.md` |
| `docs/[04] Main/TheraLink-Project-Flows.md` | 3+ | `fly proxy`, LogBull access, Fly image notes |
| `docs/[10]TheraLink-QA-docs/Admin/01-dashboard.md` | 4 | LogBull fly proxy QA steps; Fly cache driver notes |

### 7.2 Legal / policy docs (hosting provider named as Fly.io)

| File | Refs | Notes |
|------|-----:|-------|
| `docs/[11] legal Policies/policy-data-inventory.md` | 19 | “Fly.io hosting environment” in many table rows |
| `docs/[11] legal Policies/policy-open-items.md` | 1 | Line 56: confirm Fly.io org/region/contract |

**Classification:** Legal content — Najdi may want to **update provider name** rather than delete historical inventory. Coordinate with counsel before bulk find-replace.

### 7.3 Historical recon audits (reference Fly extensively)

These are point-in-time audits; Najdi may **keep for history** or archive:

| File | Refs |
|------|-----:|
| `docs/[12] najdi/audits/env-fly-parity-recon.md` | 22+ |
| `docs/[12] najdi/audits/therapist-data-export-recon.md` | 11 |
| `docs/[12] najdi/audits/redis-db-index-recon.md` | 3+ |
| `docs/[12] najdi/audits/backup-system-recon.md` | 4 |
| `docs/[12] najdi/audits/backup-system-phase2-report.md` | 2 |
| `docs/[12] najdi/audits/logs-page-popup-recon.md` | 5 |
| `docs/[12] najdi/audits/ai-assistant-recon.md` | 4 |
| `docs/[12] najdi/audits/home-part2-luxury-recon.md` | 1 |
| `docs/[12] najdi/audits/public-pages-ui-audit-2026-07-21.md` | 1 |
| `docs/[12] najdi/audits/physio-case-status-filter-phase2-plan.md` | 1 |
| `docs/najdi/audits/security-audit-recon-2026-08-03.md` | 7 |
| `docs/najdi/audits/task-session-idle-timeout-recon.md` | 2 |

**Recommendation:** Leave recon docs unchanged unless Najdi wants a clean docs tree — they document past decisions, not active deploy paths.

---

## 8. Dependencies

| File | Finding |
|------|---------|
| `composer.json:18` | `"league/flysystem-aws-s3-v3"` — **NOT Fly.io** (filesystem abstraction for R2/S3). **Do not remove.** |
| `composer.lock` | No `fly.io`, `superfly`, or `flyctl` packages |
| `package.json` / `package-lock.json` | No Fly.io packages |

---

## 9. Ambiguity matrix (Phase 3 decisions)

| Item | Safe to delete? | Risk if Fly env absent | Recommended action |
|------|-----------------|------------------------|-------------------|
| Entire `dev-testing/` Fly stack | Yes | None locally | Delete after approval |
| `.github/workflows/fly-deploy.yml` | Yes | None | Delete |
| `docs/logbull-fly-access.md` | Yes | None in app | Delete; add TODO doc for new LogBull access |
| `config/logging.php` default `fly proxy…` | Yes | None (`access_proxy_command` unused) | Remove default or entire unused key |
| `LogsAccess` / LogBull UI fallback `127.0.0.1:4005` | No | Admin logs link breaks without local proxy/tunnel | Keep; document new access method |
| `/up` health route | No | Fly.toml deleted; other platforms may still use it | Keep |
| `docker/queue-workers.sh` | No | Used for multi-queue workers | Keep; edit comment |
| `logbull-override/start-wrapper.sh` | No | Local Compose LogBull breaks | Keep; edit comments |
| `FILTER_DEBUG_LOGGING` | No | Works anywhere | Keep; edit comments |
| Production secrets (`LOGBULL_URL=*.internal`, Upstash host) | N/A (not in repo) | **Ingestion/logging breaks** if not migrated | Operator: rotate secrets on new platform |
| Stale `PoliciesPageTest` Fly/Frankfurt asserts | N/A | Tests may already fail | Update tests + policy copy |
| Historical recon docs | Optional | None | Najdi decides keep vs archive |

---

## 10. Complete file inventory (36 files)

### Delete outright (9)
1. `dev-testing/fly.toml`
2. `dev-testing/logbull/fly.toml`
3. `dev-testing/Dockerfile.fly`
4. `dev-testing/docker/nginx/fly.conf`
5. `dev-testing/docker/supervisord.conf`
6. `dev-testing/logbull/Dockerfile`
7. `dev-testing/logbull/start-wrapper.sh`
8. `docs/logbull-fly-access.md`
9. `.github/workflows/fly-deploy.yml`

### Edit in place (18)
1. `.env.example`
2. `.env.testing.example`
3. `config/logging.php`
4. `config/app.php`
5. `config/backup.php`
6. `app/Filament/Admin/Navigation/LogsAccess.php`
7. `app/Filament/Concerns/LogsFilterApplyDebug.php`
8. `docker/queue-workers.sh`
9. `logbull-override/start-wrapper.sh`
10. `docs/local-docker.md`
11. `docs/[04] Main/TheraLink-Project-Flows.md`
12. `docs/[10]TheraLink-QA-docs/Admin/01-dashboard.md`
13. `docs/[11] legal Policies/policy-data-inventory.md`
14. `docs/[11] legal Policies/policy-open-items.md`
15. `tests/Feature/Public/PoliciesPageTest.php`
16. `tests/Feature/Security/CspAndAssetUrlFixesTest.php`

### Historical / optional (9 — Najdi discretion)
1. `docs/[12] najdi/audits/env-fly-parity-recon.md`
2. `docs/[12] najdi/audits/therapist-data-export-recon.md`
3. `docs/[12] najdi/audits/redis-db-index-recon.md`
4. `docs/[12] najdi/audits/backup-system-recon.md`
5. `docs/[12] najdi/audits/backup-system-phase2-report.md`
6. `docs/[12] najdi/audits/logs-page-popup-recon.md`
7. `docs/[12] najdi/audits/ai-assistant-recon.md`
8. `docs/najdi/audits/security-audit-recon-2026-08-03.md`
9. `docs/najdi/audits/task-session-idle-timeout-recon.md`

*(Plus 3 more low-ref audit docs: `home-part2-luxury-recon.md`, `public-pages-ui-audit-2026-07-21.md`, `physio-case-status-filter-phase2-plan.md` — same optional treatment.)*

---

## 11. Phase 2 gate

**STOP.** Do not proceed to Phase 3 until Najdi:

1. Reviews this audit.
2. Confirms delete list (especially whether to keep historical recon docs).
3. Confirms legal/policy doc treatment (update provider vs archive).
4. Confirms LogBull future access model placeholder wording.
5. Explicitly approves implementation.

---

## 12. Phase 3 preview (not executed)

After approval:
- Remove approved files/blocks.
- Rewrite `.env.example` for Docker-only + production TODO.
- Change `LOGBULL_ACCESS_COMMAND` default away from `fly proxy`.
- Update deployment docs with placeholder for new target.
- Run Phase 4 verification (two full test suite runs, app boot without `FLY_*` vars).

**No commits or pushes in Phase 3 unless Najdi requests.**
