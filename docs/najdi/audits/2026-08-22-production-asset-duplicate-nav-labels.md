# Production Asset Recon: Duplicate Sidebar Labels + Broken Icons

Date: 2026-08-22
Scope: Phase 1 read-only recon, plus this audit file only.

## Summary

Root cause identified: **production serves a stale/mismatched Vite `/build` tree from the nginx/public asset layer while the Laravel app container can generate or reference a different Vite manifest/hash set**.

The narrow deploy bug is in `.github/workflows/deploy.yml`:

```sh
rsync -a --delete public/ nginx-public/ --exclude='build' --exclude='storage'
```

That preserves whatever `/build` already exists in the nginx static directory instead of syncing the freshly built `public/build` tree. Laravel `@vite(['resources/css/app.css'])` is used by Admin, Physio, and Patient panel style hooks, so if the app emits a newer hash but nginx still serves an older `/build`, the browser loses the compiled Tailwind/LaralCN CSS. That matches the shared symptom: custom LaralCN sidebar and Filament sidebar both become visible, producing stacked duplicate labels, while sidebar icon sizing/display utilities degrade.

## Evidence

### Live HTTPS production

Unauthenticated `/admin-dashboard` redirects to login, so the authenticated panel page source could not be captured without credentials:

| URL | Status | Content type | Bytes | Notes |
| --- | ---: | --- | ---: | --- |
| `https://theralink.cloud/admin-dashboard` | 302 | `text/html; charset=utf-8` | 362 | Redirects to `/login` |
| `https://theralink.cloud/login` | 200 | `text/html; charset=utf-8` | 12476 | Public login source only |

Live production `/login` references:

```html
<link rel="stylesheet" href="https://theralink.cloud/css/login.css?v=1787222835">
<script src="https://challenges.cloudflare.com/turnstile/v0/api.js" async defer>
<link rel="stylesheet" href="https://theralink.cloud/css/heartbeat-loader.css?v=1787222835">
<script src="https://theralink.cloud/js/login.js">
```

Those are not the authenticated panel/sidebar assets.

### Live production asset status matrix

| URL | Status | Content type | Bytes |
| --- | ---: | --- | ---: |
| `/build/manifest.json` | 200 | `application/json` | 564 |
| `/build/assets/app-C22Y-Ee4.css` | 200 | `text/css` | 346432 |
| `/build/assets/app-l0sNRNKZ.js` | 200 | `application/javascript; charset=utf-8` | 1 |
| `/build/assets/appointments-calendar-xOWpSgi_.js` | 200 | `application/javascript; charset=utf-8` | 263240 |
| `/build/assets/app-CFetzDAq.css` | 404 | `text/html; charset=utf-8` | 1671 |
| `/build/assets/appointments-calendar-6Ao0yjPU.js` | 404 | `text/html; charset=utf-8` | 1671 |
| `/css/filament/filament/app.css` | 200 | `text/css` | 604260 |
| `/js/filament/filament/app.js` | 200 | `application/javascript; charset=utf-8` | 11600 |
| `/css/filament/Admin/laralcn-sidebar.css` | 200 | `text/css` | 7357 |
| `/css/filament/Physio/laralcn-sidebar.css` | 200 | `text/css` | 11717 |
| `/css/filament/Patient/laralcn-sidebar.css` | 200 | `text/css` | 10396 |
| `/css/filament/Admin/admin-panel.css` | 200 | `text/css` | 14197 |
| `/css/filament/Physio/physio-panel.css` | 200 | `text/css` | 14802 |
| `/css/filament/Patient/patient-panel.css` | 200 | `text/css` | 9721 |

The direct panel CSS and Filament published assets are not missing: they return `200` and correct content types. The broken URLs are the newer local/app-container Vite hashes when requested through production HTTPS: they return Laravel HTML 404 pages.

### Live `/build/manifest.json`

```json
{
  "resources/css/app.css": {
    "file": "assets/app-C22Y-Ee4.css",
    "src": "resources/css/app.css",
    "isEntry": true,
    "name": "app",
    "names": [
      "app.css"
    ]
  },
  "resources/js/app.js": {
    "file": "assets/app-l0sNRNKZ.js",
    "name": "app",
    "src": "resources/js/app.js",
    "isEntry": true
  },
  "resources/js/filament/appointments-calendar.js": {
    "file": "assets/appointments-calendar-xOWpSgi_.js",
    "name": "appointments-calendar",
    "src": "resources/js/filament/appointments-calendar.js",
    "isEntry": true
  }
}
```

### App-container / local production-style stack

The recorded production compose command with Traefik could not run from this checkout because the file is absent here:

```sh
docker compose --env-file .env.production -f docker-compose.prod.yml -f docker-compose.traefik.yml ps
# open /home/user/myproject/docker-compose.traefik.yml: no such file or directory
```

Using the available production compose file, the running local production-style app container has this `public/build` state:

```json
{
  "resources/css/app.css": {
    "file": "assets/app-CFetzDAq.css"
  },
  "resources/js/app.js": {
    "file": "assets/app-l0sNRNKZ.js"
  },
  "resources/js/filament/appointments-calendar.js": {
    "file": "assets/appointments-calendar-6Ao0yjPU.js"
  }
}
```

Files present there:

```text
public/build/assets/app-CFetzDAq.css                    224593 bytes
public/build/assets/app-l0sNRNKZ.js                         1 byte
public/build/assets/appointments-calendar-6Ao0yjPU.js   263369 bytes
```

Those `CFetzDAq` and `6Ao0yjPU` URLs are exactly the hashes that return `404 text/html` from live production HTTPS.

Important limitation: this local compose stack reports `APP_URL=http://localhost:8080`, so it is not itself proof of the live VPS app container state. It is still strong deploy-class evidence because the live static `/build` tree is stale relative to the current app build produced by this checkout.

### Filament asset publishing state

`php artisan filament:assets --help` is available and returns:

```text
Description:
  Set up Filament assets

Usage:
  filament:assets
```

The deploy workflow does **not** run `php artisan filament:assets`.

However, live HTTPS confirms the key Filament-published assets are present:

```text
/css/filament/filament/app.css  200 text/css
/js/filament/filament/app.js    200 application/javascript
```

Hash comparison showed these direct static assets match the checkout byte-for-byte:

```text
css/filament/Admin/laralcn-sidebar.css   live == local
css/filament/Physio/laralcn-sidebar.css  live == local
css/filament/Patient/laralcn-sidebar.css live == local
css/filament/filament/app.css            live == local
js/filament/filament/app.js              live == local
```

So `filament:assets` is not the primary observed break for this symptom. It remains a deploy hygiene gap.

## Panel Impact

Expected impact: **all three panels: Admin, Physio, and Patient**.

Evidence:

- `resources/views/filament/admin/styles.blade.php` includes `@vite(['resources/css/app.css'])` and `/css/filament/Admin/laralcn-sidebar.css`.
- `resources/views/filament/physio/styles.blade.php` includes `@vite(['resources/css/app.css'])` and `/css/filament/Physio/laralcn-sidebar.css`.
- `resources/views/filament/patient/styles.blade.php` includes `@vite(['resources/css/app.css'])` and `/css/filament/Patient/laralcn-sidebar.css`.
- All three panel providers render the LaralCN shell around the normal Filament layout.
- All three panel CSS files hide the original Filament chrome via selectors like `.fi-body:has([data-*-laralcn-shell]) .fi-sidebar { display: none !important; }`.

Admin and Physio are confirmed by screenshots. Patient was not screenshot-confirmed here, but it has the same asset path and shell architecture, so it is expected to be affected by the same `/build` mismatch.

## Nginx / Static Routing

`docker/nginx/production.conf` uses:

```nginx
root /var/www/html/public;

location / {
    try_files $uri $uri/ /index.php?$query_string;
}
```

There is no explicit `/build/` location. That is acceptable if nginx's `/var/www/html/public/build` is kept in sync. The deploy workflow, though, copies `public/` to `nginx-public/` while excluding `build`, creating the stale-static-root risk.

Observed behavior for missing live Vite hashes:

```text
/build/assets/app-CFetzDAq.css                  404 text/html; charset=utf-8
/build/assets/appointments-calendar-6Ao0yjPU.js 404 text/html; charset=utf-8
```

This means missing static assets fall through to Laravel/HTML 404 rather than failing as static `text/css`/`application/javascript`. That silently breaks CSS/JS loading in the browser.

## Deploy Pipeline Comparison To Known Migration Gap

This is the same class of CI/CD gap as the already documented migration issue in `docs/najdi/audits/recon-deploy-pipeline-migrations-2026-08-12.md`:

- Known migration gap: deploy updates/recreates containers but does not run `php artisan migrate --force`.
- Asset gap here: deploy builds the app image, but the nginx/public static directory intentionally excludes `public/build`, so the public static layer can keep stale Vite hashes after app code changes.

The deploy workflow also lacks:

```text
php artisan filament:assets
php artisan optimize:clear
php artisan config:clear with the same -f docker-compose.traefik.yml invocation
php artisan view:clear with the same -f docker-compose.traefik.yml invocation
```

It does run:

```text
docker compose --env-file .env.production -f docker-compose.prod.yml -f docker-compose.traefik.yml build app queue scheduler
docker compose --env-file .env.production -f docker-compose.prod.yml -f docker-compose.traefik.yml up -d --force-recreate --remove-orphans app queue scheduler nginx
docker compose --env-file .env.production -f docker-compose.prod.yml exec -T app php artisan config:clear
docker compose --env-file .env.production -f docker-compose.prod.yml exec -T app php artisan view:clear
```

`Dockerfile.prod` does run `npm run build` and copies `public/build` into the app image, but the nginx static layer is managed separately by `rsync` and currently preserves an old build directory.

## Environment URL Check

Local `.env.production` in this checkout has no `APP_URL`, `ASSET_URL`, or `VITE_*` entries.

The local production-style app container reports:

```text
APP_URL=http://localhost:8080
VITE_PORT=5173
```

Because this is not the live VPS environment, no definitive live `APP_URL`/`ASSET_URL` conclusion can be made from this workspace. The live HTTPS asset URLs are same-origin `https://theralink.cloud/...`, so there is no externally visible `ASSET_URL` domain mismatch in the checked URLs.

## Proposed Phase 2 Fix

Scope narrowly to asset deploy/sync; no application behavior, migrations, PostgreSQL, or patient-data-adjacent code.

1. Fix the production deploy pipeline so nginx's static `/build` tree is updated atomically with the app image's Vite manifest.
2. Remove the `--exclude='build'` from the `rsync public/ nginx-public/` step, or add an explicit safe sync step for `public/build/` after the image build completes.
3. Add a post-deploy verification step that reads the app container's `public/build/manifest.json`, extracts each `file`, and curls `https://theralink.cloud/build/<file>` expecting `200` and the correct content type.
4. Add `php artisan filament:assets` to the build/deploy lifecycle for hygiene, even though current evidence shows Filament's direct assets are present.
5. Keep cache clearing after code/assets are in place. Prefer consistent compose files for all production artisan calls:

```sh
docker compose --env-file .env.production -f docker-compose.prod.yml -f docker-compose.traefik.yml exec -T app php artisan filament:assets
docker compose --env-file .env.production -f docker-compose.prod.yml -f docker-compose.traefik.yml exec -T app php artisan optimize:clear
```

Do not run these until Najdi approves Phase 2.

## Stop Gate

STOP. No deploy config, nginx config, build, cache clear, restart, migration, database, patient-data-adjacent code, or production mutation was performed in Phase 1.
