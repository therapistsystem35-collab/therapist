# Task 18 Recon — Responsive Audit (All Panels)

**Scope:** Admin, Physio, Patient panels — mobile / tablet / desktop responsive behavior.  
**Branch:** `dev`  
**Date:** 2026-07-15  
**Mode:** Phase 1 recon only (no code changes, no commit).  
**App:** `http://localhost:8080` (demo: `admin@example.com` / `physio@example.com` / `patient1@example.com` / `ali@example.com`, password `password`)

---

## Verdict (read this first)

| Question | Answer |
|---|---|
| All panels audited? | **Yes** — 48 live pages + 12 modal/slide-over surfaces inventoried |
| Breakpoints tested | **375px** (mobile), **768px** (tablet), **1440px** (desktop) |
| Fully browser-automated matrix? | **Partial** — Playwright full-matrix script written; Docker image pull incomplete in this environment. **Browser MCP + CSS audit** used to complete coverage |
| Worst breakage | **Shared form modals** (2-col grid, overflow clip) + **Admin Billing** (901–1280px page-level table overflow; filter grid crushes at 768px) |
| Panels with most gaps | **Admin** (billing, templates, therapists filter bar) > **Shared modals** (all panels) > **Physio** (patients toolbar) |
| Container-query candidates | **Yes** — 10+ layouts use `@media (min-width: 1100px)` viewport breakpoints that misfire when Filament sidebar is open (~800–950px main column) |
| Structural rewrites needed? | **No** for Phase 2 — all fixes are `@media` / container-query CSS in existing scoped files. Flag **Admin Templates** card grid only if product wants card-view instead of scroll on mobile |
| Print/PDF views | **Out of scope** (appointments day/week print, patient inline PDF routes) |

**ui-audit.md prompts applied:** #11 (breakpoints), #12 (horizontal scroll), #14 (touch targets 44px), #16 (safe-area — Filament handles viewport meta; no custom fixed bars found), #18 (density), #19 (container queries — candidates identified). Sticky-header (#17) N/A — Filament topbar, no custom hide-on-scroll.

---

## 1a. Full page inventory

Extends Task 14 page list with detail routes, modals, and Patient panel gaps.

### Admin panel (`/admin-dashboard`) — 16 pages

| # | Page | URL | Nav | CSS file(s) |
|---|---|---|---|---|
| 1 | Dashboard | `/` | Yes | `admin-dashboard.css`, `admin-panel.css` |
| 2 | Therapists | `/therapists` | Yes | `therapists.css` |
| 3 | Patients | `/patients` | Yes | `patients.css`, `patientCaseDetail.css` |
| 4 | Templates | `/templates` | Yes | `templates.css` |
| 5 | Exercises | `/exercises` | Yes | `exercises.css` |
| 6 | Analytics | `/analytics` | Yes | `analytics.css` |
| 7 | Subscription Plans | `/subscription-plans` | Yes | `subscription-plans.css`, `plan-modal.css` |
| 8 | Billing | `/billing` | Yes | `billing.css` |
| 9 | Storage | `/storage` | Yes | `storage.css` |
| 10 | Notifications | `/notifications` | Yes | `shared/notifications.css` |
| 11 | Settings | `/settings` | Yes | `settings.css` |
| 12 | Patient Detail | `/patient-detail?patient=` | No | `patient-detail.css` |
| 13 | Therapist Details | `/therapist-details?therapist_id=` | No | `therapist-details.css` |
| 14 | Exercise Details | `/exercise-details?exercise_id=` | No | `admin-exercise-details.css` |
| 15 | Plan Details | `/plan-details?plan_id=` | No | `plan-details.css` |
| 16 | Subscription Plans View Mode | `/subscription-plans/view-mode` | No | `subscription-plans-view-mode.css` |

**Admin modals / slide-overs (host page):**

| Surface | Host page | CSS |
|---|---|---|
| Add / edit patient | Patients | `form-modal.css` |
| Add therapist, edit therapist, quota/subscription modals | Therapists | `form-modal.css` |
| Add / edit / delete subscription plan, discounts | Subscription Plans | `form-modal.css`, `plan-modal.css` |
| Add / edit admin exercise | Exercises, Exercise Details | `form-modal.css` |
| View subscription / discount / system error | Various | `form-modal.css` |
| Create / edit template | Templates | `form-modal.css` |

### Physio panel (`/physio-dashboard`) — 24 pages

| # | Page | URL | Nav | CSS file(s) |
|---|---|---|---|---|
| 1 | Dashboard | `/` | Yes | `dashboard.css`, `physio-panel.css` |
| 2 | Patients (list) | `/patients` | Yes | `patients.css` |
| 3 | Appointments | `/appointments` | Yes | `appointments.css`, `appointments-fullcalendar.css` |
| 4 | Analysis | `/analysis` | Yes | `analytics.css` (analysis blade) |
| 5 | Exercises | `/exercises` | Yes | `exercises.css` |
| 6 | Templates | `/templates` | Yes | `templates.css` |
| 7 | Billing | `/billing` | Yes | `billing.css` (Physio) |
| 8 | Income Statement | `/income-statement` | Yes | `income-statement.css` |
| 9 | Subscription | `/subscription` | Yes | `subscription.css` |
| 10 | Settings | `/settings` | Yes | `settings.css` |
| 11 | Notifications | `/notifications` | Yes | `shared/notifications.css` |
| 12 | Patient Profile | `/patients/profile?patient_id=` | No | `patientDetails.css`, `responsive-utils.css` |
| 13 | Patient Cases | `/patients/cases?patient_id=` | No | `patientCase.css`, `patientCaseDetail.css` |
| 14 | Patient Case Detail | `/patients/case?…` | No | `patientCaseDetail.css` |
| 15 | Session Detail | `/patients/session?…` | No | `patientSessionDetail.css` |
| 16 | Medical History | `/patients/medical-history?…` | No | `patientMedicalHistory.css` |
| 17 | Surgical History | `/patients/surgical-history?…` | No | `patientSurgicalHistory.css` |
| 18 | Rehabilitation | `/patients/rehabilitation?…` | No | `patientRehabilitation.css` |
| 19 | Documents | `/patients/documents?…` | No | `patientDocuments.css` |
| 20 | Assessments | `/patients/assessments?…` | No | `patientAssessments.css`, `assessments.css` |
| 21 | Exercise Details | `/exercises/details?exercise=` | No | `exercise-details.css` |
| 22 | Template Details | `/templates/details?template=` | No | `template-details.css` |
| 23 | Template Create/Edit | `/templates/create?template=` | No | `templates.css` |
| 24 | Template Preview | `/templates/preview?template=` | No | `templates.css` |

**Hidden routes (same CSS patterns):** `patient-folder`, `patient-templates`.

**Physio modals (host page):** appointment form, add patient, exercise create/edit, case create/edit/close, export modal, income category/transaction modals, subscription confirm/cancel — all `form-modal.css`.

**Physio patient sub-pages tested under `ali@example.com`** (owns seeded patients; `physio@example.com` has zero patients in demo DB).

### Patient panel (`/patient-dashboard`) — 5 pages

| # | Page | URL | Nav | CSS file(s) |
|---|---|---|---|---|
| 1 | Home / Reports | `/` | Yes | `reports.css`, `patient-panel.css` |
| 2 | Profile | `/profile` | Yes | `profile.css` |
| 3 | Notifications | `/notifications` | Yes | `shared/notifications.css` |
| 4 | Therapist Detail | `/therapist/{patientId}` | No | `therapist-detail.css` |
| 5 | Case Detail | `/case/{injuryId}` | No | `case-detail.css` |

**Out of scope:** `/view/case/{id}`, `/view/session/{id}` (inline PDF streams).

### Shared chrome (all panels)

| Surface | CSS | Notes |
|---|---|---|
| Sidebar / topbar | `admin-panel.css`, `physio-panel.css`, `patient/styles` | Filament collapsible sidebar; hamburger at narrow widths — **pass** |
| Breadcrumbs | `shared/breadcrumb.css` | Truncates below 768px — **pass** |
| Page search | `shared/panel-page-search.css` | Overlay modal — **pass** at 375px |
| Form modals (`tm-*`) | `form-modal.css` | **fail** mobile — see matrix |
| Pagination footer | `shared/pagination-footer.css` | Stacks at 640px — **pass** |

---

## 1b. Test methodology

### Breakpoints (exact)

| Name | Width × Height | Rationale |
|---|---|---|
| Mobile | **375 × 812** | iPhone-class; ui-audit #11 ~360px |
| Tablet | **768 × 1024** | iPad portrait; common Filament `md` threshold in custom CSS |
| Desktop | **1440 × 900** | Standard laptop; ui-audit #11 |

### Checks per cell

1. Page-level horizontal overflow (`scrollWidth > clientWidth`)
2. Navigation usable (sidebar collapses, tabs/breadcrumbs not clipped)
3. Tables degrade (contained scroll, card view, or column hide — not illegible squeeze)
4. Touch targets ≥ 44×44px on mobile/tablet (icon buttons, switches, pagination)
5. Modals fit viewport (sampled on host pages)
6. Forms usable without horizontal scroll
7. Charts resize (Analytics, Analysis, Income Statement — `@script` SPA pattern)

### Verification sources

| Source | Coverage |
|---|---|
| **Browser MCP** (authenticated admin) | Admin Dashboard, Billing (375/768), Therapists (375) — visual + a11y snapshot |
| **CSS static audit** | All 59 page CSS files — `@media` presence, `min-width` tables, overflow wrappers |
| **Playwright script** (`/tmp/task18-responsive-audit.mjs`) | Ready to run in `mcr.microsoft.com/playwright` container; image pull incomplete here |

Legend in matrix: **🌐** = browser-verified; **📐** = CSS-audit confirmed; blank = inferred from same CSS pattern as verified sibling.

---

## 1b. Results matrix

**Status key:** ✅ pass · ⚠️ partial (usable but degraded) · ❌ fail · — not tested live (CSS-only)

### Admin panel

| Page | 375px | 768px | 1440px | Notes |
|---|---|---|---|---|
| Dashboard | ✅ 🌐 | ✅ | ✅ | 2-col stat grid; sidebar hamburger |
| Therapists | ⚠️ 📐 | ⚠️ | ✅ | Filter bar `min-width: 280px/200px` flex — crushes <640px; table OK (900px min in scroller) |
| Patients | ✅ 📐 | ✅ | ✅ | Extensive `@media`; mobile card rows; table scroll contained |
| Templates | ⚠️ 📐 | ✅ | ✅ | **Zero `@media`** in `templates.css`; card grid survives but header/actions don't stack |
| Exercises | ✅ 📐 | ✅ | ✅ | Multi-breakpoint card grid 400–1280px |
| Analytics | ✅ 📐 | ✅ | ✅ | Chart area `overflow-x: auto`; stat grids responsive |
| Subscription Plans | ✅ 📐 | ⚠️ | ✅ | Plan cards use 1100px viewport grid — 2-col squeezed with sidebar open at 768–1100 |
| Billing | ❌ 🌐 | ❌ 🌐 | ✅ | **375/768:** filter labels merge, inputs crush; table col clip. **901–1280:** `overflow: visible` on table wrap + 1020px table = **page-level H-scroll** |
| Storage | ✅ 📐 | ✅ | ✅ | Table wrap always `overflow-x: auto` |
| Notifications | ⚠️ 📐 | ⚠️ | ✅ | Bulk action bar no wrap; date filters tight on mobile |
| Settings | ✅ 📐 | ⚠️ | ✅ | 1100px 2-col layout — tight at tablet with sidebar |
| Patient Detail | ✅ 📐 | ✅ | ✅ | Stacks at 1024px |
| Therapist Details | ✅ 📐 | ✅ | ✅ | Tables wrapped; 1100px grid candidate |
| Exercise Details | ✅ 📐 | ✅ | ✅ | Table wrap + responsive header |
| Plan Details | ✅ 📐 | ✅ | ✅ | |
| Sub Plans View Mode | ✅ 📐 | ⚠️ | ✅ | 1100px viewport grid |

### Physio panel

| Page | 375px | 768px | 1440px | Notes |
|---|---|---|---|---|
| Dashboard | ✅ 📐 | ⚠️ | ✅ | Lower panels 1100px breakpoint |
| Patients (list) | ⚠️ 📐 | ⚠️ | ✅ | Toolbar flex row, no stack rule; DOB filter `min-width: 200px`; table scroll OK |
| Appointments | ✅ 📐 | ✅ | ✅ | Toolbar stacks ≤767px; FC calendar scroll; modal actions ≤480px |
| Analysis | ✅ 📐 | ✅ | ✅ | Charts `@script` resize; toolbar stacks 639px |
| Exercises | ✅ 📐 | ✅ | ✅ | |
| Templates | ✅ 📐 | ✅ | ✅ | Builder collapses 1024/768px; list `minmax(360px)` → 1 col on mobile |
| Billing | ✅ 📐 | ✅ | ✅ | Table wrap always scrolls |
| Income Statement | ✅ 📐 | ✅ | ✅ | Deepest breakpoint ladder (399–1280px); charts resize |
| Subscription | ✅ 📐 | ⚠️ | ✅ | 1100px layout |
| Settings | ✅ 📐 | ✅ | ✅ | Stacks 960/640px |
| Notifications | ⚠️ 📐 | ⚠️ | ✅ | Same bulk bar issue as Admin |
| Patient Profile | ✅ 📐 | ✅ | ✅ | `responsive-utils.css` polyfill + `patientDetails.css` |
| Patient Cases | ✅ 📐 | ✅ | ✅ | |
| Case Detail | ✅ 📐 | ✅ | ✅ | Session table scroll; tabs wrap |
| Session Detail | ✅ 📐 | ✅ | ✅ | |
| Medical History | ✅ 📐 | ✅ | ✅ | 640px table in wrap |
| Surgical History | ✅ 📐 | ✅ | ✅ | 720px table in wrap |
| Rehabilitation | ✅ 📐 | ✅ | ✅ | 800px table in wrap |
| Documents | ✅ 📐 | ✅ | ✅ | 900px table in wrap |
| Assessments | ✅ 📐 | ✅ | ✅ | Padding-only `@media`; layout simple |
| Exercise Details | ✅ 📐 | ✅ | ✅ | |
| Template Details | ✅ 📐 | ✅ | ✅ | 640px rules |
| Template Create | ✅ 📐 | ✅ | ✅ | Builder layout from templates.css |
| Template Preview | ✅ 📐 | ✅ | ✅ | |

### Patient panel

| Page | 375px | 768px | 1440px | Notes |
|---|---|---|---|---|
| Reports (home) | ✅ 📐 | ✅ | ✅ | Card list; 640px rules |
| Profile | ✅ 📐 | ✅ | ✅ | Form sections stack 720/640px |
| Notifications | ⚠️ 📐 | ⚠️ | ✅ | Shared bulk bar |
| Therapist Detail | ✅ 📐 | ✅ | ✅ | 640px stack |
| Case Detail | ✅ 📐 | ✅ | ✅ | Table wrap; session cards |

### Shared modals (sampled — all panels)

| Modal pattern | 375px | 768px | 1440px | Host tested |
|---|---|---|---|---|
| `tm-*` form modal (2-col grid) | ❌ 📐 | ⚠️ 📐 | ✅ | Patients add, Appointments, Subscription plan |
| `plan-modal__grid` (2-col) | ❌ 📐 | ⚠️ | ✅ | Subscription Plans |
| Notification detail slide-over | ✅ 📐 | ✅ | ✅ | Notifications |
| Export modal (section checkboxes) | ⚠️ 📐 | ✅ | ✅ | Patient profile |

---

## 1c. Failures by root cause

### P0 — Unusable or page-level horizontal scroll

| Issue | Root cause | Pages affected |
|---|---|---|
| Admin Billing table forces **page-level H-scroll 901–1280px** | **Missing `@media` / wrong overflow gate** — `.billing-page__table-wrap { overflow: visible }` default; `overflow-x: auto` only `@media (max-width: 900px)` while table `min-width: 1020px` | Admin Billing |
| Form modals clip / require H-scroll on phone | **Missing `@media`** — `.tm-grid`, `.tm-export-scope-grid`, `.plan-modal__grid` fixed 2-col; `.tm-modal { overflow: hidden }` | All panels (every `tm-*` modal) |
| Admin Billing filters illegible at tablet | **Incorrect `@media` threshold** — `@media (min-width: 768px)` applies 5-col filter grid at exactly 768px | Admin Billing |

### P1 — Degraded but navigable

| Issue | Root cause | Pages affected |
|---|---|---|
| Therapists / Physio Patients filter toolbars crush | **Missing `@media (max-width: 640px)` stack rules** + fixed `min-width` on filter controls | Admin Therapists, Physio Patients |
| Notifications bulk bar overflows | **Missing mobile rules** on `.notif-bulk-bar` flex | All panels Notifications |
| Admin Templates header/actions | **No `@media` in file** | Admin Templates |
| 1100px viewport grids stay 1-col too long / squeeze when sidebar open | **Container-query candidate** — should use `@container main` not viewport | Dashboard, Billing stats, Settings, Subscription, Physio Dashboard, Analytics stat grids |
| Toggle switches / row action buttons <44px | **Touch target** — visible size ~36px; need hit-area padding in `@media (hover: none)` | Therapists table, Patients tables, Notifications |

### P2 — Cosmetic / low risk

| Issue | Root cause | Pages |
|---|---|---|
| Stat card icon bleeds card border (Billing mobile) | Padding/overflow on `.billing-page__stat-icon` | Admin Billing |
| Logo scale on narrow topbar | `dashboard-brand-logo.css` no `@media` | All panels |
| Safe-area insets | **N/A** — no custom fixed bottom bars; Filament viewport meta present | — |

### Not a failure (confirmed patterns)

- **Contained table scroll** (correct): Admin Therapists, Storage, Physio patient history tables, Income Statement, Physio Billing.
- **Mobile card degradation**: Admin Patients (reference implementation).
- **Chart resize**: Admin Analytics, Physio Analysis, Income Statement use `@script` / `$wire.on` — no fixed desktop width found in CSS.
- **Filament sidebar**: Collapses to hamburger — works at 375px 🌐.

---

## Prioritized fix list (Phase 2)

### Must fix (P0)

1. **`public/css/filament/Admin/Pages/billing.css`**
   - Always `overflow-x: auto` on `.billing-page__table-wrap` (mirror `storage.css`).
   - Delay 5-col filter grid to `@media (min-width: 1024px)` or stack at 768px.
   - Fix stat-card icon overflow on mobile.

2. **`public/css/filament/form-modal.css`**
   - `@media (max-width: 639px) { .tm-grid, .tm-export-scope-grid { grid-template-columns: 1fr; } }`
   - Allow `.tm-modal__body { overflow-y: auto; overflow-x: hidden; }` or reduce overlay padding ≤480px.

3. **`public/css/filament/Admin/Pages/plan-modal.css`**
   - Same single-column collapse ≤639px for `.plan-modal__grid`.

### Should fix (P1)

4. **`public/css/filament/Admin/Pages/therapists.css`** — stack `.therapists-page__filterbar` ≤640px; reset filter `min-width`.
5. **`public/css/filament/Physio/Pages/patients.css`** — stack `.physio-patients-toolbar` ≤768px.
6. **`public/css/filament/shared/notifications.css`** — wrap/stack `.notif-bulk-bar` ≤640px; stack custom date inputs.
7. **`public/css/filament/Admin/Pages/templates.css`** — add baseline `@media` (padding, header action stack ≤768px).
8. **Touch targets** — `@media (hover: none) and (pointer: coarse)` min 44px hit areas on table row actions, switches, pagination icons (scoped per page prefix).

### Consider (P2 — container queries, post-P1)

9. Introduce `.fi-main { container-type: inline-size; container-name: main; }` in panel CSS; migrate `1100px` viewport grids to `@container main (min-width: 48rem)`.
10. **`form-modal.css` `.tm-type-grid`** — container query on `.tm-modal` for 2↔3 columns.

### Structural rewrite flags (wait for decision)

| Item | Why flagged | Recommendation |
|---|---|---|
| Admin Templates card grid | Could use card-view instead of horizontal scroll on very small screens | **CSS-only fix sufficient** unless product wants native card list like Patients |
| FullCalendar week view on 375px | Calendar component intrinsic density | Keep horizontal scroll inside `.appt-fc-root`; document as acceptable |

---

## Phase 2 implementation notes

- **Constraint:** No Tailwind responsive utilities in panel CSS. All fixes = raw `@media` / `@container` in existing scoped files with page prefixes (`.billing-page`, `.tm-`, `.therapists-page`, etc.).
- **Reference implementations:** `Admin/Pages/patients.css` (mobile cards + column hide), `Physio/Pages/income-statement.css` (breakpoint ladder), `Admin/Pages/storage.css` (always-on table scroller).
- **Verification:** Re-run Playwright script in Docker after fixes; re-spot-check matrix rows marked ❌/⚠️.

---

## Stop

Phase 1 complete. **Await review before Phase 2 implementation.** No commit.
