# Deployment Process

Follow these steps to deploy your application to a VPS.

| Env | Domain | Env file | Compose | Nginx |
|---|---|---|---|---|
| Production | `theralink.cloud` | `.env.production` | `docker-compose.prod.yml` | `docker/nginx/production.conf` |
| Staging | `staging.theralink.cloud` | `.env.staging` | `docker-compose.staging.yml` | `docker/nginx/staging.conf` |

Staging uses Compose project name `therapist-staging` (separate containers, Postgres volume, and Redis volume from prod).

---

## Production

### 1. Prepare the VPS

- Ensure your VPS is set up and accessible.

### 2. First Deployment

```bash
git clone YOUR_REPOSITORY
cd YOUR_PROJECT
```

- Create production env from the template (never copy local `.env`):

```bash
cp .env.production.example .env.production
# fill secrets (APP_KEY, DB_PASSWORD, R2, META_WA_ACCESS_TOKEN, META_APP_SECRET, etc.)
```

### 3. Build Docker Images

```bash
docker compose \
  --env-file .env.production \
  -f docker-compose.prod.yml \
  build
```

### 4. Start Docker Containers

```bash
docker compose \
  --env-file .env.production \
  -f docker-compose.prod.yml \
  up -d
```

### 5. Check Container Status

```bash
docker compose \
  --env-file .env.production \
  -f docker-compose.prod.yml \
  ps
```

### 6. Run Database Migrations

The GitHub Actions VPS deploy runs this automatically on every push to `main`
after building the new production image and before recreating live services.

Manual command, if needed:

```bash
docker compose \
  --env-file .env.production \
  -f docker-compose.prod.yml \
  run --rm app \
  php artisan migrate --force
```

### 7. Optimize Laravel

```bash
docker compose \
  --env-file .env.production \
  -f docker-compose.prod.yml \
  exec app \
  php artisan optimize
```

### 8. Configure Your Domain

#### DNS

```
theralink.cloud
       ↓
   A record
       ↓
  YOUR VPS IP
```

#### Nginx & Laravel

```
:80 (Nginx)
   ↓
 Laravel (App)
```

### 9. Enable HTTPS

```
https://theralink.cloud
        ↓
      SSL
        ↓
     Nginx
        ↓
    Laravel
```

### 10. Generate APP_KEY (if empty)

```bash
docker compose \
  --env-file .env.production \
  -f docker-compose.prod.yml \
  run --rm app \
  php artisan key:generate --show
```

Paste the value into `.env.production` as `APP_KEY=...`, then recreate app/queue/scheduler if they were already running.

---

## Staging (first deploy)

Staging must **not** reuse prod `APP_KEY`, database, Redis volume, or R2 bucket.
Whish merchant credentials may be shared. Turnstile may reuse the **same** widget as prod if hostname `staging.theralink.cloud` is allowed.

| | Production | Staging |
|---|---|---|
| Branch | `main` | **`dev`** |
| Path | `/root/therapist` | `/root/therapist-staging` |
| Env / compose | `.env.production` · `docker-compose.prod.yml` | `.env.staging` · `docker-compose.staging.yml` |

**Full ordered checklist:** [`docs/[11] Deployment/staging steps.md`](../[11]%20Deployment/staging%20steps.md)

Quick reminders:

- Unique: `APP_KEY`, `DB_*`, Redis volume, R2 bucket `theralink-staging-documents`, `SESSION_DOMAIN=staging.theralink.cloud`
- Shared OK: Turnstile widget, Whish merchant (staging callback URLs)
- Own Redis container in staging compose — no extra Redis change needed

