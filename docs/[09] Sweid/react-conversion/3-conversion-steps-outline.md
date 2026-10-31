# React conversion — realistic steps outline

**Date:** 2026-10-31  
**Approach:** One repo. Laravel domain stays. Build React in batches, then **big-bang cutover** (flip panels to React together when ready).

---

## Phase 0 — Decide (1–2 days) ✅

1. ✅ **One repo**; React under `resources/js` (or `frontend/`).
2. ✅ API style: **JSON API + same-origin session cookies/CSRF** (Fortify login; no Sanctum).
3. ✅ Cutover style: **big-bang** — keep Filament until React parity is ready, then switch panels over (not side-by-side `/app` strangler).
4. ✅ Freeze “no new Filament pages” for surfaces in scope of the React rewrite.

---

## Phase 1 — Inventory (before coding UI) ✅

Collect, per panel (**Admin / Physio / Patient / Public**):

1. List of **pages/routes** (Filament pages + Livewire islands).
2. Per page: **reads** (lists, detail, charts) vs **writes** (modals → Actions).
3. Shared chrome: nav, auth, notifications, uploads, PDF/export, calendar, SurveyJS, realtime.
4. Mark each item: **API already exists?** / **needs new endpoint?** / **depends on EncryptedId + Policy**.
5. Rank by risk: auth → shell → low-write lists → high-write clinical flows last.

**Output:** checklist — `page → Actions used → API needed → React batch #`.  
**Done:** see [5-phase1-frontend-inventory.md](./5-phase1-frontend-inventory.md).

---

## Phase 2 — Foundation (do once) ✅

1. ✅ Scaffold React + Vite + Tailwind + router + TanStack Query + form lib.
2. ✅ Wire Laravel to serve SPA + `routes/api.php` prefix.
3. ✅ Auth end-to-end: login, logout, session, CSRF, role → panel redirect.
4. ✅ Shared API client (errors, 401, EncryptedId params) + shared UI primitives.
5. ✅ App shell: layout, nav, empty states, loading patterns.
6. ✅ One **spike feature** end-to-end: Physio patients read-only list (`/app/physio/patients` → `GET /api/physio/patients`).

Do **not** migrate clinical UI before this works.

---

## Phase 3 — Build in batches (big-bang cutover later)

**Batch rule:** one vertical slice = UI + API + authorize + tests. Build/test against React while Filament remains production UI until the flip.

| Batch | What | Why |
|-------|------|-----|
| **A** ✅ | Auth + shell + role home | Everything else hangs on this |
| **B** ✅ | Simple Admin/Physio **read lists** (patients/therapists indexes) | Low write risk; proves tables/filters |
| **C** ✅ | Simple **CRUD modals** on those lists | Replaces Pattern A create/edit |
| **D** ✅ | Settings / profile / notifications | Medium; shared everywhere |
| **E** ✅ | Appointments + FullCalendar | Isolated but complex UI |
| **F** ✅ | Case detail + session panel | Case workspace + sessions + notes/docs + payments/templates assign + exercise log |
| **G** ✅ | Clinical (SurveyJS, pain-map, medical history) | Specialized widgets |
| **H** ✅ | Analytics/charts + exports/PDF | Physio analytics + income + appointment PDFs; admin analytics sections + CSV |
| **I** ✅ | Patient portal | Separate panel; reuse patterns |
| **J** | Public site — Blade live; **J0–J1 ✅** (parked) | Freeze pack + `/__react` shadow shell landed. Plan: [6-public-site-quiet-transfer-plan.md](./6-public-site-quiet-transfer-plan.md). J2+ markup port next (does not block panel Phase 4). |

### Parallel agents (G–I vs J)

- **Do** run **G / H / I** (and remaining Admin slices) in parallel — each owns distinct panel routes under `/app` + matching `Api/**` + `tests/Feature/Spa`.
- **J (quiet):** Blade stays production. Optional **J0 freeze** (checksums / HTML goldens / screenshots) can run in parallel — **new files only** under freeze docs + later `resources/js/public/**` (separate Vite entry). Do **not** restyle onto `react-theme.css` or edit panel `App.tsx`.
- **J rule:** no public redesign; port markup 1:1 + reuse `public/css/filament/public/*.css`; flip per-route only after visual/SEO parity. Exercise-share + webhooks stay Blade.
- Coordinate only on shared primitives (API client, FormModal, shell nav) — prefer one owner per shared file when batches overlap.

### Per batch

1. Inventory Actions/Policies already used by that page.
2. Add thin API controllers → call existing Actions (no domain rewrite).
3. Build React page + wire Query/mutations.
4. Feature-test API; smoke-test UI (staging / internal).
5. Keep Filament as live UI until full parity for the cutover set.

### Landed so far (A–E)

- Auth shell + role homes; Blade keeps forgot/reset/activate.
- Read lists + shared FilterBar / DataTableShell / ListPager.
- Create modals: physio patient, admin therapist, admin patient (`FormModal` + POST APIs). Link-existing / pin / detail edits still Filament.
- **D:** shared notifications inbox + unread badge; `/api/me/profile` (role-aware); physio practice timezone/currency; subscription status page. Deeper settings tabs (security/2FA, reminders, locations, categories) and admin platform toggles stay Filament.
- **E:** physio calendar (FullCalendar) + book/edit modal + drag/resize schedule + detail status/delete + patient appointment chain.
- **F:** patient cases list/create + case workspace (`/physio/patients/:id/cases/:caseId`) with sessions, notes/treatment, documents, payments, template assign/unassign, exercise log (`…/sessions/:sessionId`).
- **G:** medical history CRUD + sleep (`/physio/patients/:id/medical-history`); case pain-map GET/PUT; SurveyJS fill for assigned case/session entries (`GET/PUT /api/physio/form-entries/{entry}`). Template designer + subjective intake still Filament.
- **H:** physio analytics + Chart.js + income statement (`/physio/analytics`, `/physio/income`); appointment day/week/month PDF queue; admin analytics sections + CSV (`/admin/analytics`). Routes live in `routes/spa-api-batch-h.php` to avoid colliding with parallel G edits on `spa-api.php`. Transaction category CRUD stays Filament.
- **I:** patient home (relationships + approve/decline access + notices); therapist detail + cases; case detail + session exercises. PDF case/session reports stay **H**; guardian transfer / reminders stay Filament. Owns `Api/Patient/**` + `pages/patient/**` only (shared `App.tsx` / `spa-api.php` patient block appends).
- **Wave 1 (portal gaps):** physio locations CRUD + reminder timing; security (password `/api/me/password`, Fortify 2FA, devices); income category CRUD; subscription billing history; patient pin/reorder/link-existing; patient guardian transfer + reminders; admin therapist/patient detail edit + destructive actions. Routes: `routes/spa-api-wave1.php` (+ password in wave3).
- **Wave 2 (library):** exercises list/pin, templates list + SurveyJS ensure, patient profile + subjective fields, case AI brief panel. Routes: `routes/spa-api-wave2.php`.
- **Wave 3 (admin ops):** platform settings, broadcast, admins CRUD, plans/expenses/leads/contacts/storage/AI/activity/errors/blog list surfaces via `AdminOpsPage` + `/api/admin/ops/*` (`routes/spa-api-wave3.php`). Public Batch **J** still parked.

### Cutover (big-bang)

1. ✅ Parity checklist green for **Admin / Physio / Patient** panels in scope (**not** public marketing — Batch **J** stays Blade) — see [7-phase4-parity-matrix.md](./7-phase4-parity-matrix.md).
2. ✅ Flip routing / panel entry to React via `theralink.spa_panel_cutover` (`SPA_PANEL_CUTOVER`): login + Filament **panel roots** → `/app/{role}`; deep Filament URLs stay for Partial surfaces. Default **on** for `APP_ENV=local`; set `true` on staging; keep **false** in production until smoke OK. Pest forces cutover off (`phpunit.xml`) so Filament suite stays stable.
3. ⬜ Remove Filament/Livewire for cut-over surfaces after the flip is stable (Phase 4 §4 / Phase 5).

---

## Phase 4 — Hardening (in progress)

1. ✅ Parity pass (cutover set): [7-phase4-parity-matrix.md](./7-phase4-parity-matrix.md) — React / Partial / Filament stay / Drop.
2. ✅ Perf (first slice): practice-zone memo; slim case list query; bulk template-picker hidden ids; patient appointment + session form-entry soft caps. Follow-ups: admin nested subscription/patient caps, calendar row soft-max.
3. ✅ Security (first pass): explicit `Gate::authorize` on SPA reads that were middleware-only; orphan form-entry context → 403; `SpaApiAuthorizePresenceGuardTest`.
4. ✅ Remove Filament panel providers / Livewire panel trees (Phase 5 wipe). Legacy export URL paths kept under `routes/legacy-panel-exports.php`.
5. ✅ CI: Pest `tests/Feature/Spa/*` + authorize presence architecture guard (Filament/Browser suites removed).

---

## Phase 5 — Cleanup ✅ (panel wipe)

1. ✅ Uninstalled `filament/filament` (and Livewire-via-Filament). Deleted `app/Filament`, `app/Livewire`, panel providers, panel CSS (kept `public/css/filament/public` for Blade marketing).
2. ✅ Dropped Alpine/Livewire panel chrome; SPA is sole panel UI. Gaps that were **Partial/Filament-only** (admin ops, exercise library designer, Whish billing UI, etc.) need new SPA batches — not restored Filament.
3. ✅ Updated `.cursor/rules/theralink.mdc` for SPA-only panels.

---

## Design clone (post Phase 5 wipe)

Filament UI trees are gone; SPA chrome/pages must still **match** the old LaralCN look and full page/action inventory:

→ **[8-filament-react-design-clone-plan.md](./8-filament-react-design-clone-plan.md)** — phased plan (auth → chrome → admin MISSING → physio nested depth → patient → QA), theme tokens, shell geometry, and every Admin/Physio/Patient page with actions + Done/Partial/MISSING status.

---

## Agent rules

Cursor project rules track the dual UI era:

- `.cursor/rules/theralink.mdc` — always-on DDD + Filament Pattern A + SPA happy path.
- `.cursor/rules/react-spa.mdc` — React/Vite/TanStack layout, API client, FormModal/list patterns.

---

## What not to do

- Don’t rewrite Domains/Actions “for React”.
- Don’t migrate all panels at once.
- Don’t start with Case Session / clinical — start with auth + one boring list.

---

## Timeline feel (honest)

| Scope | Feel |
|-------|------|
| Foundation + first list | Days to a couple of weeks |
| Full Physio clinical surface | Months, many batches |
| Whole product (all panels) | Multi-month program — not one PR |
