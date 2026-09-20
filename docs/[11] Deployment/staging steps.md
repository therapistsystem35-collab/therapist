# Staging deploy — step-by-step reference

> **Progress rule:** When a step is finished and you are sure it is applied correctly, mark it in this doc by putting ✅ beside that step’s title (example: `## Step 3 — R2 bucket ✅`). Do not mark a step until you have verified it. Leave later steps unmarked until done.

Independent staging app next to production.  
**Does not share** production DB, Redis, Docker volumes, `APP_KEY`, or R2 bucket.

| | Production | Staging |
|---|---|---|
| URL | `https://theralink.cloud` | `https://staging.theralink.cloud` |
| Git branch | `main` (auto-deploy) | **`dev`** |
| VPS directory | `/root/therapist` | `/root/therapist-staging` |
| Env file | `.env.production` | `.env.staging` |
| Compose | `docker-compose.prod.yml` | `docker-compose.staging.yml` |
| Project name | prod compose project | `therapist-staging` |
| Image | `therapist-system-app:latest` | `therapist-system-app:staging` |

Stack: Laravel · PHP-FPM · nginx · Postgres · Redis · queue · scheduler.

**Order of work:** prepare → push `dev` → clone → `.env` → **deploy app** → **then** Traefik/HTTPS → verify.

**Staging auto-deploy:** ✅ enabled — push to `dev` → green **`tests`** → **Deploy staging to VPS**. Do not use **Deploy to VPS** for staging (that is prod).

**When staging is proven and you want production:** follow [`staging-to-production.md`](./staging-to-production.md) (`dev` → `main` PR checklist).

---

## How the subdomain maps to this app (read this first)

Nothing in Hostinger “creates” the staging website by itself. Mapping is two layers:

```
Browser
  → DNS: staging.theralink.cloud  =  A record  →  VPS IP (same as prod)
  → Traefik on the VPS sees Host: staging.theralink.cloud
  → Traefik sends traffic to staging nginx (Docker)
  → nginx → PHP app (therapist-staging)
```

Production stays:

```
theralink.cloud  →  same VPS IP  →  Traefik  →  prod nginx
```

| Layer | What you configure | When |
|---|---|---|
| **DNS** | A record `staging` → VPS IP | Step 2 (before or while deploying) |
| **App** | `APP_URL` / `SESSION_DOMAIN` in `.env.staging` | Step 6 |
| **Traefik** | `Host(\`staging.theralink.cloud\`)` labels | Steps 10–11 **after** app is up |

### Hostinger / DNS — what to do for an undefined subdomain

You only need a **DNS record**. You do **not** need:

- a new Hostinger “Website” / hPanel site
- a separate VPS
- Hostinger SSL for that subdomain (Traefik + Let’s Encrypt will issue it in Step 11)

**Where to add the record** = wherever `theralink.cloud` DNS is managed today (same place prod’s A record lives):

1. Open that DNS zone (`theralink.cloud`).
2. Add:

   | Type | Name / host | Value | TTL |
   |---|---|---|---|
   | **A** | `staging` | your VPS public IP (same IP as prod, e.g. the IP you SSH to) | Auto / 300 |

3. Resulting hostname: `staging.theralink.cloud`.

If DNS is in **Cloudflare**, add it there.  
If DNS is in **Hostinger Domains → DNS / DNS Zone**, add it there.  
Do **not** add it in both places unless you know which nameservers are authoritative.

Check from your laptop:

```bash
dig +short staging.theralink.cloud
```

It must print the VPS IP. Until it does, HTTPS cannot work.

---

## Before you start — prepare only

Finish these before Step 1. **Do not** inspect Traefik yet — that is **Step 10** (after the app is running).

### Must do first

1. **Commit & push staging files to `dev`** ✅  
   Must exist on `origin/dev`:
   - `.env.staging.example`
   - `docker-compose.staging.yml`
   - `docker/nginx/staging.conf`

2. **DNS** — A record `staging` → VPS public IP. ✅

3. **R2** — bucket `theralink-staging-documents` (+ keys/endpoint). ✅

4. **Turnstile** — add hostname `staging.theralink.cloud` on the same prod widget. ✅

5. **VPS capacity** — enough RAM/disk for a second stack (you confirmed this). ✅

### Do later (after app deploy) — not now

| Later step | When |
|---|---|
| **Step 10** — Inspect prod Traefik (SSH, read-only) | After staging containers are up |
| **Step 11** — Add Traefik overlay + HTTPS for staging | Right after Step 10 |
| **Step 12** — Verify `https://staging.theralink.cloud` | After Traefik is wired |

### Explicitly independent (never copy from prod)

| Item | Staging value |
|---|---|
| `APP_KEY` | New |
| Database | `theralink_staging` / `theralink_staging` / new password |
| Redis | Own container + volume |
| R2 | `theralink-staging-documents` |
| `APP_URL` / `SESSION_DOMAIN` | `https://staging.theralink.cloud` / `staging.theralink.cloud` |

### OK to share with prod

- Turnstile site + secret  
- Whish channel + secret (staging callback URLs)  
- Twilio / AI (optional)

---

## Step 0 — Confirm production is healthy ✅

On the VPS (SSH):

```bash
ssh root@YOUR_VPS_IP
docker ps
curl -I https://theralink.cloud
```

Leave `/root/therapist` alone until Step 10 (read-only Traefik peek).

---

## Step 1 — Push staging scaffolding to `dev` (laptop) ✅

```bash
git status
# commit if needed:
#   .env.staging.example
#   docker-compose.staging.yml
#   docker/nginx/staging.conf

git push -u origin dev
git ls-tree -r origin/dev --name-only | grep -E 'staging|env.staging'
```

---

## Step 2 — DNS ✅

| Field | Value |
|---|---|
| Type | A |
| Name | `staging` |
| Value | VPS public IP |

```bash
dig +short staging.theralink.cloud
# or: getent hosts staging.theralink.cloud
```

---

## Step 3 — R2 bucket ✅

Create `theralink-staging-documents`. Keep endpoint + access key + secret for Step 6  
(example endpoint shape: `https://….r2.cloudflarestorage.com`).

---

## Step 4 — Turnstile ✅

Add hostname:

```text
staging.theralink.cloud
```

Same site key + secret as production → paste into `.env.staging` in Step 6.

---

## Step 5 — Clone `dev` on the VPS (SSH) ✅

```bash
ssh root@YOUR_VPS_IP

# Never clone into /root/therapist
git clone --branch dev --single-branch YOUR_REPOSITORY_URL /root/therapist-staging
cd /root/therapist-staging

git rev-parse --abbrev-ref HEAD   # must print: dev
ls docker-compose.staging.yml .env.staging.example docker/nginx/staging.conf Dockerfile.prod
```

If files are missing → finish Step 1 and `git pull` again.

---

## Step 6 — Create `.env.staging` ✅

```bash
cd /root/therapist-staging
cp .env.staging.example .env.staging
chmod 600 .env.staging
nano .env.staging
```

Fill at least:

```env
APP_ENV=staging
APP_DEBUG=false
APP_URL=https://staging.theralink.cloud
APP_KEY=                         # empty until Step 7

DB_DATABASE=theralink_staging
DB_USERNAME=theralink_staging
DB_PASSWORD=                     # openssl rand -base64 32

CACHE_STORE=redis
SESSION_DRIVER=redis
QUEUE_CONNECTION=redis
REDIS_DB=0
REDIS_CACHE_DB=1

SESSION_ENCRYPT=true
SESSION_COOKIE=theralink-staging-session
SESSION_DOMAIN=staging.theralink.cloud

CLOUDFLARE_R2_BUCKET=theralink-staging-documents
AWS_BUCKET=theralink-staging-documents
CLOUDFLARE_R2_ACCESS_KEY_ID=
CLOUDFLARE_R2_SECRET_ACCESS_KEY=
CLOUDFLARE_R2_ENDPOINT=
AWS_ACCESS_KEY_ID=
AWS_SECRET_ACCESS_KEY=
AWS_ENDPOINT=

TURNSTILE_SITE_KEY=              # same as prod
TURNSTILE_SECRET_KEY=            # same as prod

WHISH_CHANNEL=
WHISH_SECRET=
WHISH_WEBSITE_URL=https://staging.theralink.cloud/home
WHISH_PUBLIC_BASE_URL=https://staging.theralink.cloud
```

```bash
openssl rand -base64 32
```

Do **not** copy `.env.production` wholesale.

---

## Step 7 — Build image & generate unique `APP_KEY` ✅

Deploy uses **staging compose only** first (no Traefik yet):

```bash
cd /root/therapist-staging
COMPOSE="docker compose --env-file .env.staging -f docker-compose.staging.yml"

$COMPOSE config >/dev/null
$COMPOSE build app queue scheduler

$COMPOSE run --rm --no-deps app php artisan key:generate --show
```

Paste `base64:...` into `.env.staging` as `APP_KEY=...` and save.

---

## Step 8 — Start DB/Redis, migrate, start the app ✅

```bash
cd /root/therapist-staging
COMPOSE="docker compose --env-file .env.staging -f docker-compose.staging.yml"

$COMPOSE up -d postgres redis
$COMPOSE run --rm app php artisan migrate --force --no-interaction
$COMPOSE up -d --force-recreate --remove-orphans app queue scheduler nginx

$COMPOSE ps
$COMPOSE logs --tail=80 app
```

```bash
$COMPOSE exec -T app php artisan filament:assets
$COMPOSE exec -T app php artisan config:clear
$COMPOSE exec -T app php artisan view:clear
```

Confirm isolation (still no public HTTPS required):

```bash
docker ps --format '{{.Names}}' | grep therapist-staging
$COMPOSE exec app printenv APP_URL APP_ENV DB_DATABASE CLOUDFLARE_R2_BUCKET SESSION_DOMAIN
```

Must show staging values only. **Prod is untouched.**

App is deployed. HTTPS comes next.

---

## Step 9 — (Pause) App is up — Traefik is next ✅

At this point staging containers run on the Docker network only.  
Public `https://staging.theralink.cloud` will work after Steps 10–11.

---

## Step 10 — Inspect prod Traefik (SSH, read-only) — DO THIS AFTER THE APP ✅

**Where:** VPS over SSH (not your laptop).  
**When:** After Step 8.  
**Action:** Look only — do **not** change production.

```bash
cd /root/therapist
ls docker-compose*.yml
grep -n 'traefik\|proxy\|certresolver\|Host(' docker-compose*.yml || true
docker network ls
```

Write down exact names:

- External network (often `proxy`)
- Entrypoint (often `websecure`)
- Cert resolver (often `letsencrypt`)

---

## Step 11 — Wire Traefik for staging HTTPS ✅

```bash
cd /root/therapist-staging
nano docker-compose.traefik.staging.yml
```

Paste (replace `proxy` / `websecure` / `letsencrypt` with names from Step 10):

```yaml
services:
  nginx:
    labels:
      - traefik.enable=true
      - traefik.http.routers.therapist-staging.rule=Host(`staging.theralink.cloud`)
      - traefik.http.routers.therapist-staging.entrypoints=websecure
      - traefik.http.routers.therapist-staging.tls=true
      - traefik.http.routers.therapist-staging.tls.certresolver=letsencrypt
      - traefik.http.services.therapist-staging.loadbalancer.server.port=80
    networks:
      - therapist-staging
      - proxy

networks:
  proxy:
    external: true
```

Recreate with Traefik overlay:

```bash
cd /root/therapist-staging
COMPOSE="docker compose --env-file .env.staging -f docker-compose.staging.yml -f docker-compose.traefik.staging.yml"

$COMPOSE up -d --force-recreate --remove-orphans nginx
$COMPOSE ps
```

Load balancer port is **80** (nginx).

---

## Step 11b — Reverb realtime notifications (independent)

In-app notification badges and the Notifications page use **Laravel Reverb** (WebSocket). The `reverb` container is a sibling of `queue` / `scheduler` — not Redis itself and not the scheduler.

### What you need on staging

1. Env vars in `.env.staging`
2. Traefik labels so `wss://staging.theralink.cloud/app` reaches the reverb container
3. `docker compose … up -d reverb`

### 11b-1 — Generate and set Reverb keys

Keys are **not** from a third-party dashboard. Generate them once per environment (staging ≠ production):

```bash
# From the app container (or any machine with PHP):
php -r "echo 'REVERB_APP_ID='.bin2hex(random_bytes(4)).PHP_EOL; echo 'REVERB_APP_KEY='.bin2hex(random_bytes(16)).PHP_EOL; echo 'REVERB_APP_SECRET='.bin2hex(random_bytes(16)).PHP_EOL;"
```

Or run `php artisan reverb:install` locally and copy the generated values.

Add to `/root/therapist-staging/.env.staging`:

```env
BROADCAST_CONNECTION=reverb
REVERB_APP_ID=...
REVERB_APP_KEY=...
REVERB_APP_SECRET=...
REVERB_HOST=staging.theralink.cloud
REVERB_PORT=443
REVERB_SCHEME=https
# PHP app/queue publish inside Docker network (not the public hostname).
REVERB_BROADCAST_HOST=reverb
REVERB_BROADCAST_PORT=8080
REVERB_BROADCAST_SCHEME=http
REVERB_SERVER_HOST=0.0.0.0
REVERB_SERVER_PORT=8080
```

`REVERB_HOST` / `PORT` / `SCHEME` are what the **browser** uses (public HTTPS / WSS).  
`REVERB_BROADCAST_*` is what **app/queue** use to push events to the reverb container (`reverb:8080`).  
The reverb process still listens on **8080** internally.

### 11b-2 — Traefik overlay: PathPrefix `/app` → reverb

Edit the VPS-local overlay (untracked):

```bash
cd /root/therapist-staging
nano docker-compose.traefik.staging.yml
```

Add a `reverb:` service with Traefik labels (keep existing `nginx:` labels). Full example lives in the repo:

[`traefik-reverb-labels.example.yml`](traefik-reverb-labels.example.yml)

Minimal shape:

```yaml
services:
  nginx:
    # ... existing staging Host → port 80 labels ...
  reverb:
    labels:
      - traefik.enable=true
      - traefik.http.routers.therapist-staging-reverb.rule=Host(`staging.theralink.cloud`) && PathPrefix(`/app`)
      - traefik.http.routers.therapist-staging-reverb.entrypoints=websecure
      - traefik.http.routers.therapist-staging-reverb.tls=true
      - traefik.http.routers.therapist-staging-reverb.tls.certresolver=letsencrypt
      - traefik.http.routers.therapist-staging-reverb.service=therapist-staging-reverb
      - traefik.http.services.therapist-staging-reverb.loadbalancer.server.port=8080
    networks:
      - therapist-staging
      - proxy
```

Recreate:

```bash
cd /root/therapist-staging
COMPOSE="docker compose --env-file .env.staging -f docker-compose.staging.yml -f docker-compose.traefik.staging.yml"

$COMPOSE up -d --force-recreate --remove-orphans reverb nginx
$COMPOSE ps
```

### 11b-3 — Smoke test

1. Log into staging Physio (or Admin / Patient) in two browsers or a private window.
2. Create a notification that targets that user (admin broadcast, or any domain event that calls `NotificationService::notify`).
3. Sidebar Notifications badge should bump **without** waiting ~45s; Notifications page list should refresh if open.
4. If Reverb is down, the badge still corrects on the slow `wire:poll` (~45s).

### Production parallel

Same steps on prod with:

- `.env.production` (different `REVERB_APP_*` secrets)
- `REVERB_HOST=theralink.cloud` (or your prod host), `REVERB_PORT=443`, `REVERB_SCHEME=https`
- `docker-compose.traefik.yml` reverb labels (`Host(\`theralink.cloud\`) && PathPrefix(\`/app\`)`)
- Deploy workflow already builds/starts the `reverb` service alongside `app` / `queue` / `scheduler`

---

## Step 12 — Verify HTTPS & prod still healthy ✅

```bash
curl -I https://staging.theralink.cloud
curl -I https://theralink.cloud
```

Browser:

1. Staging loads with valid TLS  
2. Login / Turnstile works  
3. Upload goes to **staging** R2 bucket only  
4. Production unchanged  

---

## Step 13 — Seed staging catalog + admin user

Staging starts empty after migrate. Seed **only** what you need (do not run full `DatabaseSeeder` / `FullDemoDatasetSeeder` on the VPS unless you intentionally want a huge demo dump).

```bash
cd /root/therapist-staging
COMPOSE="docker compose --env-file .env.staging -f docker-compose.staging.yml -f docker-compose.traefik.staging.yml"
```

### 13a — Subscription plans ✅ (run this)

Creates/updates by name (idempotent):

| Name | Price | Patients | Storage | Notes |
|---|---|---|---|---|
| Free Trial | $0 | 50 | 1 GB | 3 days, admin-assign only |
| Starter | $15 | 150 | 1 GB | 1 & 12 month |
| Basic | $30 | 500 | 5 GB | 1 & 12 month |

```bash
$COMPOSE exec -T app php artisan db:seed --class=SubscriptionPlanSeeder --force

$COMPOSE exec -T app php artisan tinker --execute='
App\Domains\Subscriptions\Models\SubscriptionPlan::query()
  ->orderBy("id")
  ->get(["id","name","price","max_patients","max_storage_mb","is_active","is_free_trial"])
  ->each(fn ($p) => print("{$p->id}\t{$p->name}\t\${$p->price}\tpatients={$p->max_patients}\tstorage_mb={$p->max_storage_mb}\tactive=".($p->is_active?"yes":"no")."\ttrial=".($p->is_free_trial?"yes":"no")."\n"));
'
```

### 13b — Admin settings row (recommended)

```bash
$COMPOSE exec -T app php artisan db:seed --class=AdminSettingSeeder --force
```

### 13c — Staging admin login (required)

`AdminAccountSeeder` **fails on staging/prod images** (needs Faker / `fake()`). Create admin with tinker instead:

```bash
$COMPOSE exec -T app php artisan tinker --execute='
$u = App\Domains\Users\Models\User::query()->firstOrCreate(
  ["email" => "admin@example.com"],
  [
    "first_name" => "Admin",
    "last_name" => "User",
    "password" => "password",
    "is_active" => true,
    "email_verified_at" => now(),
  ]
);
$u->forceFill([
  "password" => "password",
  "is_active" => true,
  "email_verified_at" => now(),
])->save();
app(App\Domains\Users\Services\UserService::class)->assignRole(
  $u,
  App\Domains\Users\Enums\UserRole::Admin
);
$u->refresh();
echo "id={$u->id} email={$u->email} role={$u->role->value}\n";
'
```

**Login:**
- URL: https://staging.theralink.cloud/admin-dashboard  
- Email: `admin@example.com`  
- Password: `password`  

Change the password after first login.

### 13d — Optional extras (only if you want demo data)

```bash
# Free Trial only (already included in SubscriptionPlanSeeder):
# $COMPOSE exec -T app php artisan db:seed --class=FreeTrialPlanSeeder --force

# Demo physio account (needs Starter plan from 13a first):
# $COMPOSE exec -T app php artisan db:seed --class=DemoTherapistAccountSeeder --force
```

Avoid on VPS unless intentional: `FullDemoDatasetSeeder`, `FilterTestDataSeeder`, `PhysioPanelDemoSeeder` (heavy / Faker-dependent).

---

## Step 14 — Note what you deployed (no secrets)

- URL / branch `dev` / path `/root/therapist-staging`  
- DB `theralink_staging` / R2 `theralink-staging-documents`  
- Traefik: host-network Traefik + `docker-compose.traefik.staging.yml` labels (`websecure` / `letsencrypt`)  
- Seeded: `SubscriptionPlanSeeder`, `AdminSettingSeeder`, admin via tinker  
- Date  

---

## Later — update staging from `dev`

### Enable staging auto-deploy on GitHub ✅

**Status: done** (verified 2026-09-20). Workflow file is on **`main`** (Actions registration) and on **`dev`**; staging app still deploys **`dev`** only.

| What | Branch / path |
|---|---|
| Staging **app** code | `dev` → `/root/therapist-staging` |
| Staging **workflow file** (must also live on default branch) | `.github/workflows/deploy-staging.yml` on **`main`** as well as `dev` |

Verified:

1. ✅ `.github/workflows/deploy-staging.yml` on **`main`** (PR #1 — workflow file only).  
2. ✅ Actions lists **Deploy staging to VPS**.  
3. ✅ Push to `dev` with green **`tests`** → **Deploy staging to VPS** auto-ran; VPS `HEAD` matched `origin/dev` (`155fe741`).  

Prefer auto-deploy. Manual SSH below is fallback only. Never use **Deploy to VPS** for staging (that is production).

### Automatic (GitHub Actions) ✅

1. Push to `dev` → workflow **`tests`** runs (Pint + Unit + Feature).  
2. **Only if tests succeed** → workflow **`Deploy staging to VPS`** deploys `/root/therapist-staging` from **`dev`** (includes `nginx-public` rsync + Vite `build` sync).  
3. If tests **fail**, staging auto-deploy **does not run**.

Manual override: Actions → **Deploy staging to VPS** → Run workflow (use sparingly).

### Manual (SSH)

```bash
cd /root/therapist-staging
git fetch origin && git checkout dev && git reset --hard origin/dev

COMPOSE="docker compose --env-file .env.staging -f docker-compose.staging.yml -f docker-compose.traefik.staging.yml"
$COMPOSE build app queue scheduler
$COMPOSE run --rm app php artisan migrate --force --no-interaction
$COMPOSE up -d --force-recreate --remove-orphans app queue scheduler nginx
$COMPOSE exec -T app php artisan filament:assets
$COMPOSE exec -T app php artisan config:clear
$COMPOSE exec -T app php artisan view:clear
```

---

## Safety rules

1. Never run staging commands inside `/root/therapist`.  
2. Never point staging DB / Redis / R2 at production.  
3. Never reuse production `APP_KEY`.  
4. Never use `SESSION_DOMAIN=.theralink.cloud` on staging.  
5. Always set a unique `SESSION_COOKIE` on staging (e.g. `theralink-staging-session`) so prod’s `Domain=.theralink.cloud` cookie cannot collide.  
5. Traefik inspect/wire = **after** app deploy (Steps 10–11).  
6. Prod stays on `main`; staging updates from `dev`.
