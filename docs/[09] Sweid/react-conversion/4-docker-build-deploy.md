# React conversion — Docker, build, deployment

**Date:** 2026-10-31  
**Context:** One-repo React + Laravel. Current prod path already builds frontend in Docker — React does **not** require a new deploy architecture.

---

## What you already have

| Piece | Today |
|-------|--------|
| Local | `docker-compose*.yml` + app / nginx / db / redis / queue / reverb |
| Prod image | `Dockerfile.prod` multi-stage: **Composer → Node `npm run build` → PHP-FPM** |
| Frontend in image | Vite output copied to `public/build`; the host documents (`bootstrap/ssr/documents/*.html`, read by `SpaDocument`) copied into the PHP image |
| Deploy | GHCR image push → VPS pull → compose up → **copy `public/build` to nginx volume** |
| Envs | Staging + production compose + Traefik / nginx configs |

So: **same Docker shape**. React is another Vite app (or the same Vite entry) inside the existing Node build stage.

---

## Building (local + CI image)

### What changes

1. `package.json` — add React (+ router, TanStack Query, etc.).
2. `vite.config.js` — React plugin; SPA entry(ies) under `resources/js`.
3. `Dockerfile.prod` frontend stage — still `npm ci` + `npm run build`.
   - May need to `COPY` extra paths (e.g. `frontend/` if you don’t use `resources/js`).
   - [x] Filament/Livewire presence checks removed from the Composer stage (packages gone; `FilamentRemovedGuardTest` forbids stale `vendor/filament` and `vendor/livewire`).
4. CI (`tests.yml`) — keep `npm run build`; add React lint/typecheck when you adopt them; revisit `npm run budget` thresholds (React bundle ≠ Filament CSS budget).

### What does **not** change

- No separate “React Docker service” required for one-repo SPA.
- PHP image still owns Laravel; nginx still serves static `public/build` + PHP.
- Queue / Reverb / Redis / Postgres compose services stay.

### Local day-to-day

```text
docker compose up          # API + DB + redis + …
npm run dev                # Vite HMR for React (host or in a node service)
```

Optional later: a `node` service in compose for Vite — nice-to-have, not required day one.

---

## Deployment (staging / production)

### Same pipeline, small deltas

1. **Build image** (unchanged flow): Node stage produces `public/build` → baked into / copied for nginx.
2. **Release**: still GHCR tag → VPS `docker compose` → extract `public/build` for nginx (as today).
3. **Nginx / Traefik**
   - API: `/api/*` → Laravel.
   - SPA: fallback `try_files` / index for React routes (`/app/*` or `/`) so client routing works.
   - [x] Strangler complete for Filament UI paths; nginx falls back with Laravel `try_files` → `index.php` for the SPA.
4. **Env**
   - Sanctum / session domain, `SESSION_DOMAIN`, `SANCTUM_STATEFUL_DOMAINS`, `APP_URL`, CORS only if frontend origin differs (same-domain SPA usually avoids CORS pain).
   - No need for a second frontend hosting product (Vercel/Netlify) while one-repo + same origin.

### Strangler deploy tip

- Ship React behind `/app` (or feature flag) **without** removing Filament from the image until a panel is done.
- Rollback = point traffic back to Filament URL; image still contains both UIs for a while.

### When Filament is gone (done)

- [x] Smaller image (no Filament/Livewire vendor weight).
- [x] Dockerfile vendor asserts dropped; `FilamentRemovedGuardTest` covers stale vendor dirs.
- [x] Nginx has no Filament-only location rules (Laravel `try_files` → `index.php`).

---

## Renderer service (React-only frontend plan, S1)

`8-react-only-frontend-plan.md` adds **one** extra container: the Node renderer. It server-renders the React marketing, blog and error pages, renders React Email templates, and prints React print templates to PDF with headless Chromium. Everything else above is unchanged.

| | |
|---|---|
| Source | `resources/js/renderer/` (`server.ts`, one registry file per track) |
| Bundle | `npm run build` = `vite build && vite build --ssr` → `bootstrap/ssr/renderer.mjs` (git- and docker-ignored). Self-contained except `puppeteer-core` |
| Image | Local / CI: `docker/renderer/Dockerfile` (runs the mounted bundle). Staging / prod: the `renderer` stage of `Dockerfile.prod` (bundle baked in). Node 22, Debian `chromium`, `fonts-noto-core`, Manrope + IBM Plex Sans Arabic in `/app/fonts` |
| Network | **No public port, ever.** `expose: 3100` on the compose network only; nginx never proxies to it |
| Auth | Every `POST /page`, `/mail`, `/pdf` needs `X-Renderer-Token: $RENDERER_TOKEN`. `GET /health` is open |
| Limits | `mem_limit: 1g`, `cpus: 1.0`, `shm_size: 256m`; 5 MB request body; 2 PDFs at a time; 5 s page/mail, 30 s PDF |
| Health | Compose health check on `/health` (`{ ok, browser: up\|down, build }`). Laravel's `/up` logs an error when the renderer is down but stays 200 |

**Env**

- `RENDERER_TOKEN`: one random secret (`openssl rand -hex 32`). Put it in `.env.production` / `.env.staging`: the PHP services read it from `env_file`, and the renderer gets it by interpolation from `--env-file`. The renderer refuses to start without it. On the PHP side an empty token means "renderer not deployed here": render calls fail fast with `RendererUnavailableException` and `/up` skips the renderer check. Boot never fails because of it. Locally it defaults to `local-renderer-token` in `docker-compose.local.yml`.
- `RENDERER_URL`: `http://renderer:3100`, set in the compose files.

**Local**

```bash
docker compose -f docker-compose.yml -f docker-compose.local.yml run --rm --no-deps vite-build sh -c "npm run build"
docker compose -f docker-compose.yml -f docker-compose.local.yml up -d renderer   # restart it after each rebuild
```

**Deploy:** build and pull `therapist-system-renderer:{latest|staging}` together with the app image, and roll both in the same release. The app does not wait for the renderer. If it is down, public pages are served from the last cached or prerendered HTML (the site has no client rendering to fall back to) and mail/PDF jobs retry from the queue.

- [x] `deploy.yml` / `deploy-staging.yml`: build and push the `renderer` target to the same GHCR package (tags `renderer-<sha>`, `renderer-prod|staging`), pull and tag it on the VPS as `therapist-system-renderer:{latest|staging}`, and start it with the other services. The deploy stops before touching anything when `RENDERER_TOKEN` is missing from `.env.production` / `.env.staging`, and fails when the renderer is not healthy after about a minute.

## Asset build needs PHP (React-only frontend plan, S3)

`npm run build` starts with `npm run i18n:build` (`php artisan i18n:export`). That writes `lang/{en,ar}/*.php` to `resources/js/generated/i18n/{locale}/{group}.json` (git-ignored), which React reads, and `scripts/tokens-export.mjs` writes `resources/js/generated/tokens.json` for the mail templates. So every place that builds assets needs PHP 8.4 CLI next to Node 22:

| Where | How |
|---|---|
| Local | `vite-build` is built from `docker/vite-build/Dockerfile` (`php:8.4-cli-bookworm` + Node copied from `node:22-bookworm-slim`). Rebuild it once: `docker compose -f docker-compose.yml -f docker-compose.local.yml build vite-build` |
| Prod / staging image | The `frontend` stage of `Dockerfile.prod` uses the same base. It copies `artisan`, `app`, `bootstrap`, `config`, `lang`, `routes` and `scripts` next to `vendor`, and sets build-only env (`APP_ENV=build`, a dummy `APP_KEY`, in-memory sqlite, array cache and session) so artisan boots with no database or Redis. None of that env reaches the PHP image |
| CI | `tests.yml` already sets up PHP and Node in the jobs that run `npm run build` |

`i18n:export` must never need a database, Redis, or the real `APP_KEY`. `I18nExportCommandTest` checks that.

## No Blade (React-only frontend plan, Z)

Laravel is the API, sessions, jobs, webhooks, files and page data. React is every UI: the portals (SPA), the site (marketing, blog, error pages through the renderer), mail (React Email) and print (PDF through the renderer's Chromium).

| Piece | How |
|---|---|
| Views | There is no `resources/views` and no `public/css`. `config/view.php` has `'paths' => []`, so `php artisan view:clear` and `view:cache` still work (they only see vendor namespaces). `BladeFreeGuardTest` is strict |
| Error pages | 400, 401, 402, 403, 404, 405, 410, 413, 419 and 429 are React pages rendered by the renderer (`ErrorPageResponder`). 500, 502 and 503 are prerendered by `npm run build` to `public/build/errors/{500,502,503}.html`: no PHP, database or renderer needed |
| nginx | `docker-compose.prod.yml` / `.staging.yml` mount `./nginx-public` (filled by the deploy's rsync of `public/` plus `public/build` from the app image) at `/var/www/html/public`, so nginx serves `/build/assets/*`, `/fonts/*` and the `error_page` files in `/build/errors/` itself |
| Maintenance | `php artisan down` **without** `--render`: Laravel answers 503 with `public/build/errors/503.html`, and nginx serves the same file when PHP is down |
| Fonts | `public/fonts/manrope/manrope-latin-wght-normal.woff2` (variable) and `public/fonts/ibm-plex-sans-arabic/ibm-plex-sans-arabic-arabic-{400,500,600,700}-normal.woff2` (static, Arabic subset, from `@fontsource/ibm-plex-sans-arabic`). The browser loads them through `spa/styles/app.css`; the renderer image copies both folders to `/app/fonts` and inlines 400 + 700 Arabic into every PDF. Debian `fonts-noto-core` is the fallback |
| Copy | Every string is in `lang/{en,ar}/*.php` (Arabic mirrors English where it is not translated yet). The build turns it into one JSON chunk per group and locale; a portal document preloads `portal`, `account` and its panel's group before the first render |

---

## What you do **not** need (for this plan)

| Idea | Verdict |
|------|---------|
| Separate React repo + separate deploy | Optional later — not required now |
| Second production host only for frontend | No — same nginx origin is simpler for cookie auth |
| Rewriting compose for “React containers” | No — static assets + PHP API is enough. The only Node container is the internal renderer (above) |
| New backend stack for Docker | No |

---

## Checklist when React lands

- [ ] Vite builds React in `Dockerfile.prod` Node stage
- [ ] `public/build` still copied to nginx on deploy
- [ ] Nginx SPA fallback for React routes
- [ ] Staging env: Sanctum/session domains correct
- [ ] Staging smoke: login + one API list + hard-refresh on a deep React URL
- [ ] CI: `npm run build` green; budget updated
- [x] Filament/Livewire removed from image + compose docs (Stage 10)

---

## Bottom line

**Docker / build / deploy stay one Laravel image + nginx assets.**  
React changes **what Vite builds** and **how nginx routes the SPA** — not the whole deployment model. Separate frontend hosting is only if you later split repos.
