# Staging deploy — step-by-step reference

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

---

## Before you start — decide / prepare

Do **not** skip this. You can start Step 1 only after the checklist below is done.

### Must do first (blockers)

1. **Commit & push staging files to `dev`**  
   On your machine, these must exist **on `origin/dev`** before the VPS clone works:
   - `.env.staging.example`
   - `docker-compose.staging.yml`
   - `docker/nginx/staging.conf`
   - this doc (optional but useful)

   If they are only local / untracked, the VPS clone of `dev` will not have them.

2. **DNS** — create A record `staging` → VPS public IP (can propagate while you work).

3. **Cloudflare R2** — create bucket `theralink-staging-documents` (and API keys that can use it).

4. **Turnstile** — on the **same** prod widget, ensure hostname allows `staging.theralink.cloud` (root `theralink.cloud` often already covers subdomains).

5. **VPS capacity** — staging adds a second Postgres + Redis + PHP stack. Confirm free RAM/disk (`free -h`, `df -h`). Aim for several GB free RAM.

6. **Know how prod Traefik is wired** — on the VPS, inspect how production gets HTTPS:

   ```bash
   ls /root/therapist/docker-compose*.yml
   # often: docker-compose.traefik.yml (may exist only on VPS, not in git)
   docker network ls
   ```

   You will mirror that for staging (labels + external `proxy` network). If you do not know the Traefik network name / cert resolver name, find them from prod before Step 8.

### Nice to have (not blockers)

- Light prod backup (DB dump + copy of `.env.production` stored privately) before touching the VPS.
- Mail trap / test WhatsApp numbers if you do not want staging to message real users (Twilio can be shared).
- Whish: same merchant OK; staging URLs already in `.env.staging.example`.

### Explicitly independent (never copy from prod)

| Item | Staging value |
|---|---|
| `APP_KEY` | New (`php artisan key:generate --show`) |
| Database | `theralink_staging` / user `theralink_staging` / new password |
| Redis | Own container + volume (compose project `therapist-staging`) |
| R2 | Bucket `theralink-staging-documents` |
| `APP_URL` / `SESSION_DOMAIN` | `https://staging.theralink.cloud` / `staging.theralink.cloud` |

### OK to share with prod

- Turnstile site + secret (same widget)
- Whish channel + secret (callbacks must use staging URLs)
- Twilio / AI keys (optional)

### Verdict

**You can start Step 1 as soon as staging files are on `origin/dev`, DNS/R2/Turnstile are handled (or in progress), and you know Traefik’s network/certresolver names from prod.**  
You do **not** need a new VPS.

---

## Step 0 — Confirm production is healthy (do not touch it)

On the VPS:

```bash
ssh root@YOUR_VPS_IP
docker ps
curl -I https://theralink.cloud
```

Leave `/root/therapist` alone for the rest of this guide.

---

## Step 1 — Push staging scaffolding to `dev` (laptop)

From the project on branch `dev`:

```bash
git status
# ensure these are committed:
#   .env.staging.example
#   docker-compose.staging.yml
#   docker/nginx/staging.conf

git push -u origin dev
```

Verify remote has the files (GitHub UI or):

```bash
git ls-tree -r origin/dev --name-only | grep -E 'staging|env.staging'
```

---

## Step 2 — Create DNS record

In Cloudflare (or your DNS for `theralink.cloud`):

| Field | Value |
|---|---|
| Type | A |
| Name | `staging` |
| Value | VPS public IP |
| Proxy | DNS only (grey cloud) while first bringing Traefik up, or orange if that matches how prod works |
| TTL | 300 / Auto |

Check:

```bash
dig +short staging.theralink.cloud
```

Must equal the VPS IP before HTTPS will work.

---

## Step 3 — Create the R2 bucket

In Cloudflare R2:

1. Create bucket: `theralink-staging-documents`
2. Note endpoint + access key + secret (can reuse the same R2 **API token** as prod **only if** it can access this new bucket; bucket name in env must still be staging)

---

## Step 4 — Turnstile hostname

Cloudflare → Turnstile → your production widget → Hostname Management:

- Confirm `staging.theralink.cloud` is allowed (or that `theralink.cloud` covers subdomains).
- Keep the same site key + secret for staging `.env`.

---

## Step 5 — Clone `dev` into a new VPS directory

```bash
ssh root@YOUR_VPS_IP

# Never clone into /root/therapist
git clone --branch dev --single-branch YOUR_REPOSITORY_URL /root/therapist-staging
cd /root/therapist-staging

git status
git rev-parse --abbrev-ref HEAD   # must print: dev

ls docker-compose.staging.yml .env.staging.example docker/nginx/staging.conf Dockerfile.prod
```

If any of those `ls` files are missing → stop and finish Step 1.

---

## Step 6 — Create `.env.staging`

```bash
cd /root/therapist-staging
cp .env.staging.example .env.staging
chmod 600 .env.staging
nano .env.staging   # or vim
```

### Fill at least

```env
APP_ENV=staging
APP_DEBUG=false
APP_URL=https://staging.theralink.cloud
APP_KEY=                         # leave empty until Step 9 generate

DB_DATABASE=theralink_staging
DB_USERNAME=theralink_staging
DB_PASSWORD=                     # openssl rand -base64 32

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

WHISH_CHANNEL=                   # same as prod OK
WHISH_SECRET=                    # same as prod OK
WHISH_WEBSITE_URL=https://staging.theralink.cloud/home
WHISH_PUBLIC_BASE_URL=https://staging.theralink.cloud

# Twilio / mail / AI — fill as needed
```

Generate DB password:

```bash
openssl rand -base64 32
```

**Do not** copy `.env.production` wholesale into `.env.staging`.

---

## Step 7 — Learn prod Traefik wiring (read-only)

```bash
cd /root/therapist
ls docker-compose*.yml
grep -n 'traefik\|proxy\|certresolver\|Host(' docker-compose*.yml || true
docker network ls
```

Write down:

- External Docker network name (often `proxy`)
- Entrypoint name (often `websecure`)
- Cert resolver name (often `letsencrypt`)

You need these exact strings in Step 8.

---

## Step 8 — Add Traefik overlay for staging (VPS-only file)

Still on the VPS, create a file that is **not** required in git (same pattern as prod’s Traefik overlay):

```bash
cd /root/therapist-staging
nano docker-compose.traefik.staging.yml
```

Paste (adjust `proxy` / `letsencrypt` / `websecure` to match Step 7):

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

Load balancer port is **80** (staging nginx), not 3000.

---

## Step 9 — Build images & generate `APP_KEY`

```bash
cd /root/therapist-staging

COMPOSE="docker compose --env-file .env.staging -f docker-compose.staging.yml -f docker-compose.traefik.staging.yml"

$COMPOSE config >/dev/null
$COMPOSE build app queue scheduler

# Generate a UNIQUE app key (do not reuse prod)
$COMPOSE run --rm --no-deps app php artisan key:generate --show
```

Copy the printed `base64:...` value into `.env.staging` as `APP_KEY=...` and save.

---

## Step 10 — Start DB/Redis, migrate, start app

```bash
cd /root/therapist-staging
COMPOSE="docker compose --env-file .env.staging -f docker-compose.staging.yml -f docker-compose.traefik.staging.yml"

$COMPOSE up -d postgres redis
$COMPOSE run --rm app php artisan migrate --force --no-interaction
$COMPOSE up -d --force-recreate --remove-orphans app queue scheduler nginx

$COMPOSE ps
$COMPOSE logs --tail=80 app
$COMPOSE logs --tail=80 nginx
```

Then:

```bash
$COMPOSE exec -T app php artisan filament:assets
$COMPOSE exec -T app php artisan config:clear
$COMPOSE exec -T app php artisan view:clear
```

Optional seed (only if you have a safe staging seeder):

```bash
# $COMPOSE exec app php artisan db:seed --force
```

---

## Step 11 — Verify isolation & HTTPS

```bash
# Staging only
docker ps --format '{{.Names}}' | grep therapist-staging

COMPOSE="docker compose --env-file .env.staging -f docker-compose.staging.yml -f docker-compose.traefik.staging.yml"
$COMPOSE exec app printenv APP_URL APP_ENV DB_DATABASE CLOUDFLARE_R2_BUCKET SESSION_DOMAIN

# Must show staging values, never theralink.cloud production DB name / prod bucket

curl -I https://staging.theralink.cloud
curl -I https://theralink.cloud          # prod still OK
```

Browser checks:

1. `https://staging.theralink.cloud` loads (TLS OK)
2. Login / Turnstile works
3. Upload a file → appears in **staging** R2 bucket only
4. Prod site and prod data unchanged

---

## Step 12 — Create a staging admin / test user

Use your normal create-admin path (Artisan command or first-user flow you already use in prod), **against staging**:

```bash
COMPOSE="docker compose --env-file .env.staging -f docker-compose.staging.yml -f docker-compose.traefik.staging.yml"
$COMPOSE exec app php artisan tinker
# or whatever create-user / assign-role command you use in this project
```

Do not log into staging with production-only assumptions about data — DB is empty until you seed/import.

---

## Step 13 — Document what you deployed (no secrets)

Keep a private note:

- Staging URL: `https://staging.theralink.cloud`
- Branch: `dev`
- Path: `/root/therapist-staging`
- Compose project: `therapist-staging`
- DB name: `theralink_staging`
- R2 bucket: `theralink-staging-documents`
- Traefik network / certresolver names used
- Date of first deploy

---

## Later — update staging from `dev`

```bash
ssh root@YOUR_VPS_IP
cd /root/therapist-staging

git fetch origin
git checkout dev
git reset --hard origin/dev

COMPOSE="docker compose --env-file .env.staging -f docker-compose.staging.yml -f docker-compose.traefik.staging.yml"

$COMPOSE build app queue scheduler
$COMPOSE run --rm app php artisan migrate --force --no-interaction
$COMPOSE up -d --force-recreate --remove-orphans app queue scheduler nginx
$COMPOSE exec -T app php artisan filament:assets
$COMPOSE exec -T app php artisan config:clear
$COMPOSE exec -T app php artisan view:clear
$COMPOSE ps
```

Production (`/root/therapist` + `main`) is untouched.

---

## Rollback staging only

```bash
cd /root/therapist-staging
git rev-parse HEAD          # note current
git reset --hard PREVIOUS_SHA
# then rebuild/recreate with the COMPOSE commands in “update staging”
```

Do not run staging rollback commands inside `/root/therapist`.

---

## Quick command cheat sheet

```bash
cd /root/therapist-staging
COMPOSE="docker compose --env-file .env.staging -f docker-compose.staging.yml -f docker-compose.traefik.staging.yml"

$COMPOSE ps
$COMPOSE logs -f app
$COMPOSE restart app queue scheduler nginx
$COMPOSE exec app php artisan about
```

---

## Safety rules (always)

1. Never `cd /root/therapist` for staging commands.
2. Never point staging `DB_*` / Redis / R2 at production.
3. Never reuse production `APP_KEY`.
4. Never use `SESSION_DOMAIN=.theralink.cloud` on staging.
5. Staging scheduler/queue **will** run — live Twilio/mail keys can message real people.
6. Prod GitHub deploy stays on `main` only; staging is updated manually from `dev` (unless you add a separate workflow later).
