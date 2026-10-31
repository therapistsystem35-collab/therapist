# React conversion — Docker, build, deployment

**Date:** 2026-10-31  
**Context:** One-repo React + Laravel. Current prod path already builds frontend in Docker — React does **not** require a new deploy architecture.

---

## What you already have

| Piece | Today |
|-------|--------|
| Local | `docker-compose*.yml` + app / nginx / db / redis / queue / reverb |
| Prod image | `Dockerfile.prod` multi-stage: **Composer → Node `npm run build` → PHP-FPM** |
| Frontend in image | Vite output copied to `public/build` |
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
   - Drop later: Filament/Livewire presence checks in Composer stage (`test -d vendor/filament/...`) once removed.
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
   - During strangler: Filament paths and React paths can coexist until cutover.
4. **Env**
   - Sanctum / session domain, `SESSION_DOMAIN`, `SANCTUM_STATEFUL_DOMAINS`, `APP_URL`, CORS only if frontend origin differs (same-domain SPA usually avoids CORS pain).
   - No need for a second frontend hosting product (Vercel/Netlify) while one-repo + same origin.

### Strangler deploy tip

- Ship React behind `/app` (or feature flag) **without** removing Filament from the image until a panel is done.
- Rollback = point traffic back to Filament URL; image still contains both UIs for a while.

### When Filament is gone

- Smaller image (no Filament/Livewire vendor weight).
- Simpler Vite entries; update budget + Dockerfile vendor asserts.
- Nginx can drop Filament-only location rules.

---

## What you do **not** need (for this plan)

| Idea | Verdict |
|------|---------|
| Separate React repo + separate deploy | Optional later — not required now |
| Second production host only for frontend | No — same nginx origin is simpler for cookie auth |
| Rewriting compose for “React containers” | No — static assets + PHP API is enough |
| New backend stack for Docker | No |

---

## Checklist when React lands

- [ ] Vite builds React in `Dockerfile.prod` Node stage
- [ ] `public/build` still copied to nginx on deploy
- [ ] Nginx SPA fallback for React routes
- [ ] Staging env: Sanctum/session domains correct
- [ ] Staging smoke: login + one API list + hard-refresh on a deep React URL
- [ ] CI: `npm run build` green; budget updated
- [ ] (Later) remove Filament from image + compose docs

---

## Bottom line

**Docker / build / deploy stay one Laravel image + nginx assets.**  
React changes **what Vite builds** and **how nginx routes the SPA** — not the whole deployment model. Separate frontend hosting is only if you later split repos.
