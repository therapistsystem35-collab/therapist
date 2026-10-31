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
| **G** | Clinical (SurveyJS, pain-map, medical history) | Specialized widgets |
| **H** | Analytics/charts + exports/PDF | Mostly read + download endpoints |
| **I** | Patient portal | Separate panel; reuse patterns |
| **J** | Public site (optional last) | Often still Blade is fine |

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
- **E:** physio calendar (FullCalendar) + book/edit modal + drag/resize schedule + detail status/delete + patient appointment chain. Day/week/month PDF exports stay for Batch H.
- **F:** patient cases list/create + case workspace (`/physio/patients/:id/cases/:caseId`) with sessions, notes/treatment, documents, payments, template assign/unassign, exercise log (`…/sessions/:sessionId`). SurveyJS fill stays Batch G; PDF/exports Batch H.

### Cutover (big-bang)

1. Parity checklist green for panels in scope.
2. Flip routing / panel entry to React (staging first, then prod).
3. Remove Filament/Livewire for cut-over surfaces after the flip is stable.

---

## Phase 4 — Hardening

1. Parity pass: every old route has a React owner (or deliberate drop).
2. Perf: keep repo pagination/eager-load — don’t reintroduce N+1 in API resources.
3. Security: every endpoint `authorize` + therapist tenant checks (same as today).
4. Remove Filament panel providers, Livewire components, dead Blade for migrated areas.
5. CI: Pest for API + React checks as you adopt them.

---

## Phase 5 — Cleanup

1. Uninstall Filament/Livewire if nothing left.
2. Drop Alpine-only panel chrome.
3. Update project rules/docs: thin React page → API → Action.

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
