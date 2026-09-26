# Promote staging (`dev`) → production (`main`)

> **Progress rule:** When a step is finished and verified, mark it ✅ beside that step’s title. Do not mark a step until you have checked it. Leave later steps unmarked until done.

This guide is the **release path** after staging is healthy.  
For **building / fixing staging itself**, use [`staging steps.md`](./staging%20steps.md).

---

## What this is (and is not)

| | Staging | Production |
|---|---|---|
| URL | `https://staging.theralink.cloud` | `https://theralink.cloud` |
| Git branch | `dev` | `main` |
| VPS directory | `/root/therapist-staging` | `/root/therapist` |
| Env file | `.env.staging` | `.env.production` |
| Compose | `docker-compose.staging.yml` + Traefik overlay | `docker-compose.prod.yml` (+ Traefik as configured) |
| Image tag | `therapist-system-app:staging` | `therapist-system-app:latest` |
| Auto-deploy workflow | **Deploy staging to VPS** | **Deploy to VPS** |
| Trigger | Green **`tests`** after push to **`dev`** | Green **`tests`** after push to **`main`** |

**This promotion does not:**

- Copy staging DB / Redis / R2 / `APP_KEY` into production  
- Run `migrate:fresh` / `migrate:refresh` / `db:wipe`  
- Replace production secrets with staging secrets  

**This promotion does:**

- Ship the **same application code** that passed on `dev`  
- Run **`php artisan migrate --force`** for any **pending** migrations only  
- Rebuild prod containers and sync `nginx-public` (same pattern as staging CI)

---

## Prerequisites (read once)

### Docker alignment

Staging and production are **intentionally the same stack shape**:

| Piece | Shared? | Notes |
|---|---|---|
| `Dockerfile.prod` | Yes | Both compose files build from it |
| Services (app, nginx, postgres, redis, queue, scheduler) | Yes | Same roles |
| Nginx config layout | Yes | Only `server_name` differs (`staging.conf` vs `production.conf`) |
| Project name / image tag / env / DB / R2 / session cookie | **No** | Isolation — must stay different |

If staging works with the current `Dockerfile.prod` + compose pattern, production uses the **same** build path. You do **not** need a separate “prod Docker rewrite” for a normal release.

### CI tests — same suite

There is **one** GitHub workflow named **`tests`** (Pint + Unit + Feature).

| Event | What runs |
|---|---|
| Push to `dev` | **`tests`** → on success → **Deploy staging to VPS** |
| Push to `main` | **`tests`** → on success → **Deploy to VPS** (production) |
| Pull request into `dev` | **`tests`** (PR checks) |
| Pull request into `main` | **Often no PR `tests` job** — `tests.yml` `pull_request.branches` lists `dev` / `develop`, not `main` |

So: **staging CI and production CI are the same test suite.**  
Safety for a `dev` → `main` PR = those commits already went **green on `dev`** (and preferably you soaked staging). After merge, **`tests` runs again on `main`** before prod deploy.

Browser / Playwright (`tests/Browser`) is **not** in CI yet — soak manually on staging.

### Hard safety rules

1. Never run staging commands inside `/root/therapist`.  
2. Never point prod DB / Redis / R2 at staging values (or the reverse).  
3. Never reuse staging `APP_KEY` on production.  
4. Never set prod `SESSION_DOMAIN` to `staging.theralink.cloud` or copy `SESSION_COOKIE=theralink-staging-session` into prod.  
5. Prod cookie domain stays `.theralink.cloud` (shared across prod hostnames as designed).  
6. Never use Actions **Deploy staging to VPS** for production, or **Deploy to VPS** for staging.  
7. Deploy scripts use **`migrate --force` only** — not `migrate:fresh`.

---

## Release checklist overview

```
Freeze work → push/green on dev → soak staging → prod .env check
  → open PR dev→main → merge → watch tests + Deploy to VPS → verify prod
```

---

## Step 1 — Freeze the release candidate

**Goal:** Know exactly which commits will go to production.

1. Finish or **stash / leave out** unfinished local WIP (do not mix half-done features into the release).  
2. On your laptop:

```bash
cd /path/to/therapist-system
git checkout dev
git fetch origin
git pull origin dev
git status   # should be clean for the release tip you intend to ship
git log -1 --oneline
```

3. Note the short SHA (example: `155fe741`). This is the candidate you will soak and promote.

**Done when:** `dev` is clean (or you explicitly know what is included), and you have written down the SHA.

---

## Step 2 — Ensure staging auto-deploy is green for that tip

**Goal:** VPS staging is running the candidate commit.

1. If you just pushed new commits to `dev`, wait for Actions:
   - **`tests`** on `dev` → **green**
   - **Deploy staging to VPS** → starts **automatically** → **green**
2. On the VPS:

```bash
cd /root/therapist-staging
git fetch origin dev
git rev-parse --short HEAD
git rev-parse --short origin/dev
```

Both hashes must match each other **and** match the candidate SHA from Step 1.

3. Confirm stack health:

```bash
COMPOSE="docker compose --env-file .env.staging -f docker-compose.staging.yml -f docker-compose.traefik.staging.yml"
$COMPOSE ps
```

All expected services **Up** / healthy.

**Done when:** staging `HEAD` == `origin/dev` == release candidate SHA, deploy green, containers healthy.

---

## Step 3 — Soak staging (manual QA)

**Goal:** Catch product/ops issues CI does not cover.

Work through at least:

| Area | Checks |
|---|---|
| Auth | Login / logout for Admin, Physio, Patient; no sticky **419** after refresh |
| Session cookies | Staging uses `SESSION_COOKIE=theralink-staging-session` (and host-only domain). Prefer a private window if you also use prod in the same browser |
| Panels | Open main Filament pages; CSS/JS present (no missing `nginx-public` assets) |
| Mutations | Create/edit something cheap (e.g. note, filter, non-destructive settings) |
| Uploads | Upload goes to **staging** R2 bucket only |
| Payments / webhooks | Only if you intentionally test them on staging (real money risk — be careful) |
| Jobs | Queue/scheduler containers up; spot-check a queued mail/notification if relevant |

**Done when:** you are willing to ship **this** SHA to real users. If not, fix on `dev`, redeploy staging, re-soak — do **not** open the prod PR yet.

---

## Step 4 — Production env readiness (SSH, read-only first)

**Goal:** Prod `.env.production` will boot and deploy without copying staging isolation settings.

On the VPS (production tree):

```bash
cd /root/therapist
test -f .env.production && echo "env ok"
test -f docker-compose.prod.yml && echo "compose ok"

# Print non-secret shape only — do NOT paste secrets into chat/docs
grep -E '^(APP_ENV|APP_DEBUG|APP_URL|SESSION_DRIVER|SESSION_ENCRYPT|SESSION_DOMAIN|SESSION_COOKIE|SESSION_SECURE_COOKIE|CACHE_STORE|QUEUE_CONNECTION|REDIS_DB|REDIS_CACHE_DB|DB_DATABASE|DB_USERNAME|CLOUDFLARE_R2_BUCKET|AWS_BUCKET)=' .env.production
```

### Must match production intent

| Key | Expected (prod) | Must NOT be |
|---|---|---|
| `APP_ENV` | `production` | `staging` |
| `APP_DEBUG` | `false` | `true` |
| `APP_URL` | `https://theralink.cloud` | staging URL |
| `SESSION_ENCRYPT` | `true` | `false` (boot/migrate fail-closed) |
| `SESSION_DOMAIN` | `.theralink.cloud` | `staging.theralink.cloud` |
| `SESSION_COOKIE` | default / prod name (omit staging override) | `theralink-staging-session` |
| `SESSION_SECURE_COOKIE` | `true` | empty/false on HTTPS prod |
| `CACHE_STORE` / `QUEUE_CONNECTION` / `SESSION_DRIVER` | `redis` | `file` / `sync` in prod |
| `REDIS_DB` / `REDIS_CACHE_DB` | `0` and `1` (different) | same number for both |
| `DB_*` | prod database user/name | `theralink_staging` |
| R2 bucket | **production** bucket | `theralink-staging-documents` |

Compare mentally to repo template: `.env.production.example`.  
**Never** `cp .env.staging .env.production`.

If you must change prod env, edit `.env.production`, then recreate app services (prod compose) — that is an ops change, separate from the git PR.

**Done when:** prod env shape matches the table; secrets present (DB password, `APP_KEY`, R2, Turnstile, payment keys as you use in prod).

---

## Step 5 — Review migrations that will run on prod

**Goal:** Know schema/data changes before merge. Still **no** `migrate:fresh`.

On your laptop:

```bash
git fetch origin
git diff --name-only origin/main...origin/dev -- database/migrations/
```

Skim any migration that:

- `dropColumn` / `dropTable`  
- deletes or consolidates rows  
- renames columns  

Pending migrations run automatically on deploy via:

```bash
php artisan migrate --force --no-interaction
```

That applies **only migrations not yet recorded** in production’s `migrations` table. It does **not** wipe data.

Optional on prod (read-only insight after merge is also fine):

```bash
cd /root/therapist
# After you have an image with the new code, or via a one-off run once merged:
# COMPOSE="docker compose --env-file .env.production -f docker-compose.prod.yml"
# $COMPOSE run --rm app php artisan migrate:status
```

**Done when:** you accept the migration list for this release (or you split risky migrations to a later PR).

---

## Step 6 — Open the PR: `dev` → `main`

**Goal:** Clean reviewable promotion — app code only, no env secret files.

1. Push any final release commits to `dev` and wait for staging deploy green again if needed.  
2. Open a GitHub PR:
   - **base:** `main`
   - **compare:** `dev`
3. PR title/body should say this is a **staging-proven** release and list:
   - Candidate SHA  
   - High-level features / fixes  
   - Migration risk notes (if any)  
4. Confirm the PR does **not** include:
   - `.env.production` / `.env.staging` with real secrets  
   - Accidental staging-only cookie domain copied into prod examples incorrectly  

5. Remember: PR into `main` may **not** show the `tests` check. Rely on **green `tests` on `dev`** for those commits.

**Done when:** PR is open, diff reviewed, stakeholders agree to merge.

---

## Step 7 — Merge to `main`

**Goal:** Land the release on the default branch.

1. Merge the PR (merge commit or squash — follow your repo convention).  
2. Immediately open **Actions** and watch, in order:
   1. **`tests`** on `main` → must go **green**  
   2. **Deploy to VPS** → must start after green tests → must go **green**  

If **`tests` on `main` fails:** production deploy **should not** run. Fix forward on `dev` / hotfix — do not “force” prod with a broken main tip.

If **Deploy to VPS** fails: read the SSH log (build, migrate, asset verify). Prod may be partially updated — treat as an incident; do not blindly re-run without reading the error.

**Done when:** both `tests` (main) and **Deploy to VPS** are green.

---

## Step 8 — Verify production

**Goal:** Confirm live site matches the release and data path is still prod.

### On the VPS

```bash
cd /root/therapist
git fetch origin main
git rev-parse --short HEAD
git rev-parse --short origin/main
# Both should match the merged main tip

COMPOSE="docker compose --env-file .env.production -f docker-compose.prod.yml"
# Include your Traefik overlay file(s) if that is how prod is started day-to-day
$COMPOSE ps
```

### In the browser

1. `https://theralink.cloud` loads (TLS OK).  
2. Login works (private window recommended after big session/cookie changes).  
3. Spot-check a critical panel.  
4. Confirm uploads still hit the **production** R2 bucket.  
5. Confirm staging is still on `https://staging.theralink.cloud` and still isolated.

### Quick “we did not wipe prod” sanity

- Existing users / patients / cases still present  
- No empty “fresh install” feeling  
- Deploy logs show `migrate` of pending migrations only, never `migrate:fresh`

**Done when:** prod HEAD matches `origin/main`, smoke checks pass, staging still separate.

---

## Step 9 — Post-release notes (optional but recommended)

Record in your release chat / ticket:

- Merged SHA  
- Deploy Actions run URL  
- Migrations that ran (from deploy log)  
- Any follow-ups (perf, monitoring, docs)

Update related docs if needed (e.g. feature flags, runbooks).

---

## Manual prod deploy fallback (emergency only)

Prefer Actions. If you must SSH:

```bash
cd /root/therapist
git fetch origin && git checkout main && git reset --hard origin/main

COMPOSE="docker compose --env-file .env.production -f docker-compose.prod.yml"
# + Traefik overlay flags if required on this VPS

mkdir -p nginx-public
rsync -a --delete public/ nginx-public/ --exclude='build' --exclude='storage'

$COMPOSE build app queue scheduler

# Sync Vite build from image (same idea as CI) — see .github/workflows/deploy.yml
$COMPOSE run --rm app php artisan migrate --force --no-interaction
$COMPOSE up -d --force-recreate --remove-orphans app queue scheduler nginx

running_app="$($COMPOSE ps -q app)"
rm -rf nginx-public/build.tmp && mkdir -p nginx-public/build.tmp
docker cp "$running_app:/var/www/html/public/build/." nginx-public/build.tmp/
rm -rf nginx-public/build && mv nginx-public/build.tmp nginx-public/build

$COMPOSE exec -T app php artisan filament:assets
# Copy published filament public assets into nginx-public if your prod nginx serves from nginx-public
$COMPOSE exec -T app php artisan config:clear
$COMPOSE exec -T app php artisan view:clear
```

Prefer copying the exact sequence from `.github/workflows/deploy.yml` so manual and CI stay identical.

---

## FAQ

### Will production real data be deleted?

**Not by the standard deploy.** It runs `migrate --force`, which applies pending migrations. It does **not** run `migrate:fresh`. Destructive outcomes only happen if a **specific migration** drops/deletes something — review those in Step 5.

### Are Docker files “aligned”?

**Yes for runtime:** same `Dockerfile.prod`, same service set, same nginx pattern. Differences are isolation labels (name, tag, env, DB, session, R2). That is correct.

### Are CI tests the same for staging and prod?

**Yes — one `tests` workflow.** Staging deploy listens to green tests on **`dev`**. Prod deploy listens to green tests on **`main`**. Same suite; different branch trigger.

### Can I merge `dev` → `main` without soaking staging?

You *can* technically, but this guide treats soak as **required** for a clean, low-drama release. Auto-deploy green ≠ product-ready.

### Do I merge staging env into prod?

**No.** Only application code (and committed examples/docs). Prod secrets stay on the VPS in `.env.production`.

---

## Related files

| File | Role |
|---|---|
| [`staging steps.md`](./staging%20steps.md) | Build / operate staging |
| `.github/workflows/tests.yml` | Shared CI suite |
| `.github/workflows/deploy-staging.yml` | Staging VPS deploy |
| `.github/workflows/deploy.yml` | Production VPS deploy |
| `.env.staging.example` | Staging env template |
| `.env.production.example` | Production env template |
| `docker-compose.staging.yml` / `docker-compose.prod.yml` | Compose stacks |
| `Dockerfile.prod` | Shared app image build |
