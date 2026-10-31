# React conversion — one-repo structure, backend vs frontend changes

**Date:** 2026-10-31  
**Decision:** Stay in **one repo** for now (Laravel + React). Split frontend to its own project later only if deploy/team needs require it.

---

## 1. Repo layout (one project)

```
therapist-system/
  app/                      ← Laravel domain (keep)
    Domains/
    Core/
  routes/
    api.php                 ← new JSON API for React
    web.php                 ← public / legacy / SPA fallback as needed
  resources/
    js/                     ← React app (Vite)
      app/
      pages/
      components/
      hooks/
      lib/                  ← API client, auth helpers
    css/                    ← Tailwind / shared styles
  public/                   ← built React assets (+ existing static)
  docs/[09] Sweid/react-conversion/
```

- **No new backend project.** Same Laravel app.
- React lives under `resources/js` (or a top-level `frontend/` if preferred — pick one and keep it consistent).
- Vite builds into `public/`; Laravel serves API (+ optionally the SPA shell).

---

## 2. What changes where

### Frontend (main swap)

| Leave behind | Move to |
|--------------|---------|
| Filament panels / pages | React pages + router |
| Livewire islands | React components + TanStack Query |
| Blade panel markup | React JSX |
| Alpine Pattern A chrome | React modals / UI state |
| Panel CSS tied to Filament | Tailwind in React app |

**Keep (as React-friendly libs):** Tailwind · Chart.js · FullCalendar · SurveyJS · Vite · Axios/fetch.

**Stack target:** React + router + TanStack Query + React Hook Form/Zod + Tailwind + Chart.js + FullCalendar + SurveyJS + Vite.

### Backend (Laravel stays — surface changes)

Domain core largely **unchanged**: Actions, DTOs, Services, Repos, Policies, Events, encryption, jobs, PDF/Excel, Twilio.

**Still required on Laravel:**

| Change | Why |
|--------|-----|
| JSON API routes / controllers | React cannot call Filament/Livewire; UI → API → Action |
| Auth for SPA | Same-origin session cookies + CSRF; Fortify `POST /login`/`/logout` JSON |
| API validation / error JSON shape | Client needs consistent responses |
| Upload / download / PDF as API endpoints | Same features, new delivery |
| Reverb contract for React client | If realtime stays |
| Stop / remove Filament panel registration | Once React owns that panel UI |

**Not a new backend stack** — same Laravel, new API + auth wiring, thin controllers that call existing Actions.

---

## 3. Happy path after migration

```
React page (validate UI)
  → API request
  → Controller (authorize)
  → DTO → Action → Service/Repo → DB
  → Event (cross-domain)
  → JSON response → React (TanStack Query)
```

**Rule:** UI rewrite kills presentation code; domain that survives stays in Laravel.

---

## 4. Later (optional)

Separate repo (`theralink-web` + API-only Laravel) only if you need independent deploy/CI/teams — then handle CORS, cookies/tokens, and two pipelines.
