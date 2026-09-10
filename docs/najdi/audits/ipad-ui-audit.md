# Physio Panel — iPad UI/UX Audit (Phase 1 Recon)

**Date:** 2026-09-10  
**Scope:** Physio therapist Filament panel — Dashboard, Patients, Appointments, Exercises, Templates, Analytics, My Income, Subscription, Notifications, Settings, plus modals/drawers/detail views reachable from those surfaces (e.g. Exercise Details, Template Details/builder, Add Patient, appointment/patient modals, patient record sub-pages).  
**Viewports:** 768px (iPad portrait) and 1024px (iPad landscape).  
**Status:** Read-only recon — **no code changes**. Findings only; no Phase 2 implementation in this pass.

---

## Methodology and limitations

| Item | What was done |
|------|----------------|
| **Sources** | Blade markup under `resources/views/filament/physio/**`, page CSS under `public/css/filament/Physio/**`, shared shell CSS `laralcn-sidebar.css`, shared `notifications.css`, LaralCN sidebar components (`resources/views/components/laralcn/sidebar/*`). |
| **Width model** | Effective main content width is approximated as **viewport − 16rem (256px) fixed sidebar − ~0.5–1rem shell frame/inset**, i.e. **~500px @ 768** and **~760px @ 1024** when the sidebar is expanded. Collapsed icon rail (~3rem) adds ~208px but is **not** the default; default follows `sidebar_state` cookie (usually expanded). |
| **Breakpoints** | Most phone rules use **`max-width: 767px`**; Tailwind **`md:`** and many tablet rules use **`min-width: 768px`**. At **exactly 768px**, phone and desktop rules can both apply — called out below as the **768px cliff**. |
| **Screenshots** | **Not captured** in this session (no Playwright/Chromium device profile available; PHP runtime could not boot the app for authenticated renders). Use DOM/class references below for reproduction. |
| **Console errors** | **Not verified** on load or interaction. A manual pass in Safari Web Inspector (768 / 1024) is required; likely script-heavy pages called out in § Console (unverified). |

---

## Cross-cutting (all pages)

Findings here affect multiple routes and are listed first by severity.

### Broken / bugs

| ID | Width | Issue | DOM / file reference |
|----|-------|--------|----------------------|
| X-1 | **768** | **768px cliff:** LaralCN treats **`max-width: 767px`** as mobile (`sidebar/provider.blade.php` `matchMedia('(max-width: 767px)')`) while Tailwind **`md:`** (sidebar panel `md:block`, Patients `md:table`) activates at **`min-width: 768px`**. At **768px** users get **desktop sidebar + desktop table/layout** without **bottom mobile nav** (hidden `>767`) and without **phone-only** affordances (e.g. appointments week agenda, patient mobile cards). | `resources/views/components/laralcn/sidebar/index.blade.php` (`md:block` / mobile panel); `laralcn-sidebar.css` `@media (max-width: 767px)` mobile nav; `mobile-nav.blade.php` `@resize.window` `>= 768`. |
| X-2 | **768** | **Narrow content column with full expanded sidebar:** Fixed **16rem** sidebar (`--sidebar-width: 16rem` in shell) leaves **~500px** for page content. No tablet-specific “icon rail by default” or auto-collapse — same as desktop. | `shell-open.blade.php` inline `--sidebar-width`; `laralcn-sidebar.css` `.laralcn-sidebar-panel` fixed desktop panel. |
| X-3 | **768** | **Competing `max-width: 768px` vs `min-width: 768px` rules** on the same viewport (e.g. Exercises single-column filters **and** full-width header CTA flip; Medical History **`min-width: 640px/900px`** tables while Patients list uses **`md:table`**). Produces **forced horizontal scroll** inside an already narrow column — functional but easy to read as “broken” on touch. | `exercises.css` `@media (max-width: 768px)` vs `@media (min-width: 768px)`; `patientMedicalHistory.css` `@media (max-width: 768px)` `.mh-table { min-width: 640px }`; `patients.blade.php` `hidden md:table` / `block md:hidden`. |

### Density and layout

| ID | Width | Issue | DOM / file reference |
|----|-------|--------|----------------------|
| X-4 | **768, 1024** | **`@container main` thresholds assume wide content**, not viewport. Dashboard rail, Settings profile workspace, Subscription 3-up cards use **`min-width: 48–52rem` (768–832px)** on **`main`**, which is **sidebar-reduced**. At **1024** viewport (~760px `main`), most pages stay **single-column** “phone stack” mentally but with **desktop chrome** — large empty margins in hero/header bands. | `physio-panel.css` `container-name: main`; `dashboard.css` `@container main (min-width: 52rem)`; `settings.css` `@container main (min-width: 52rem)`; `subscription.css` `@container main (min-width: 48rem)`. |
| X-5 | **1024** | **Shell header wraps to two rows** between 1024–1280px: breadcrumb row full width, then search + theme + avatar — adds vertical chrome on landscape iPad. | `laralcn-sidebar.css` `@media (min-width: 1024px) and (max-width: 1280px)`. |

### Header / toolbar / touch / sidebar

| ID | Width | Issue | DOM / file reference |
|----|-------|--------|----------------------|
| X-6 | **768, 1024** | **Header avatar control ~32×32px** (`size-8` / `2rem` button) — below **44×44** touch guidance. | `shell-open.blade.php` `.physio-laralcn-shell__header-avatar-btn`; `laralcn-sidebar.css` lines 108–110. |
| X-7 | **768, 1024** | **Page search clear control 24×24px** in header. | `laralcn-sidebar.css` `.panel-page-search__clear` `1.5rem`. |
| X-8 | **768, 1024** | **Theme selector trigger height 40px** (`2.5rem`) — under 44px. | `laralcn-sidebar.css` `.physio-theme-selector__trigger`. |
| X-9 | **768, 1024** | **Sidebar behavior:** Expanded **desktop** sidebar is **intentional** at `≥768` (not a missing tablet state). Mobile off-canvas + bottom nav is **`≤767` only**. There is **no dedicated iPad breakpoint** (e.g. default collapsed rail, or bottom nav at 768–1023). Cookie `sidebar_state` drives expanded/collapsed on desktop/tablet. | `sidebar/provider.blade.php`; `laralcn-sidebar.css` `@media (max-width: 767px)` vs desktop panel. |

### Modals / drawers (reachable from listed pages)

| ID | Width | Issue | DOM / file reference |
|----|-------|--------|----------------------|
| X-10 | **≤767 only** | **Full-viewport form modals** (`100dvh`, sticky footer, 48px Save) apply only **`max-width: 767px`**. At **768+**, Pattern A modals use padded overlay and **`max-height: calc(100dvh - 1.5rem)`** — fine on desktop, but on **768** with ~500px content width modals feel **phone-tall in a narrow column** rather than tablet-optimized. | `physio-panel.css` `@media (max-width: 767px)` `.tm-modal:has(form)`. |
| X-11 | **768, 1024** | **Add Patient / long tm-* modals** inherit X-10; no tablet-specific two-column form layout in CSS. | `add-patient-modal.blade.php`, `form-modal.css`. |

### Console (unverified)

Manual check recommended on each route at 768 / 1024:

- **Appointments:** FullCalendar bundle (`appointments-calendar.js`), Livewire entangle, custom events `appt-calendar-ready` — watch for FC license/resource 404s or `$wire` timing.
- **Analytics:** ApexCharts widget — chart resize on sidebar toggle.
- **Templates (builder):** SurveyJS / designer scripts — CSP or lazy-load failures.
- **My Income:** Chart.js or inline chart containers if data empty.
- **Global:** `modal-draft.js`, Alpine `theralinkModalDraftMixin`, LaralCN sidebar cookie / `livewire:navigate`.

**No console output was recorded in this audit.**

---

## Dashboard

Route: Physio Dashboard (`physio-dashboard`, `.physio-dashboard`).

### Broken / bugs

| ID | Width | Issue | DOM / reference |
|----|-------|--------|-----------------|
| D-1 | **768** | None confirmed without render; no clip rules specific to 768. | — |

### Density and layout

| ID | Width | Issue | DOM / reference |
|----|-------|--------|-----------------|
| D-2 | **768, 1024** | **Single-column dashboard grid:** `@container main (min-width: 52rem)` for schedule + rail never fires at typical iPad `main` widths (~500 / ~760). Layout stays **hero → metrics → schedule → follow-ups → rail** (desktop order), not side-by-side schedule/rail. Large vertical scroll, sparse use of horizontal space. | `dashboard.css` `.physio-dashboard` grid + `@container main (min-width: 52rem)`; `@media (max-width: 767px)` reorders for phone only. |
| D-3 | **1024** | **Metrics strip 3-up** in one card fits, but **follow-ups + recent patients** remain full-width stacks — acceptable but reads as “blown-up mobile” vs a tablet dashboard. | `.physio-dashboard__stats` `@media (max-width: 767px)` only adjusts phone. |

### Polish (toolbar, touch, sidebar)

| ID | Width | Issue | DOM / reference |
|----|-------|--------|-----------------|
| D-4 | **768, 1024** | **“View all” / “View case” links** use compact padding (`0.35rem 0.5rem`); **44px min-height** only on **`max-width: 767px`**. | `dashboard.css` `.physio-dashboard__panel-link`; mobile block `@media (max-width: 767px)`. |
| D-5 | **768, 1024** | Inherits **X-6–X-9** shell sidebar/header. | Shell header on non-immersive pages. |

---

## Patients

Route: Patients list (`PatientsList`, `.patients-page`, `.physio-patients-layout`).

### Broken / bugs

| ID | Width | Issue | DOM / reference |
|----|-------|--------|-----------------|
| P-1 | **768** | **Desktop data table shown** (`hidden md:table`) in **~500px** column; **horizontal scroll** inside `.physio-patients-table-scroll` — not clipped if scroll works, but **status badges + many columns** truncate heavily. | `patients.blade.php` ~370, 479; `patients.css` `.physio-patients-table-scroll`. |
| P-2 | **767** | **Mobile card list + filter toggle** (`patient-mobile-filter-toggle`, `physio-patients-mobile-list`) — **not** shown at **768** (by design of `md:`). iPad portrait misses card UX optimized for touch. | `patients.blade.php`; `mobile-flow.css` `@media (max-width: 767px)`. |

### Density and layout

| ID | Width | Issue | DOM / reference |
|----|-------|--------|-----------------|
| P-3 | **768** | **`@media (max-width: 768px)`** stacks **toolbar** (search, DOB, clear) vertically — same as phone — while **table** layout is desktop. **Mixed metaphor** at exactly 768. | `patients.css` `@media (max-width: 768px)` `.physio-patients-toolbar`. |
| P-4 | **768, 1024** | **Filter bar** uses `nowrap` from **`min-width: 640px`** on `.physio-patients-filterbar` — on narrow **768** content, filters may **overflow/wrap awkwardly** with desktop table below. | `patients.css` `@media (min-width: 640px)` filterbar. |

### Polish

| ID | Width | Issue | DOM / reference |
|----|-------|--------|-----------------|
| P-5 | **768, 1024** | **Pagination 44px** only under `@media (hover: none) and (pointer: coarse)` — may **not** apply to iPad if Safari reports fine pointer; default pagination buttons may stay smaller. | `patients.css` `@media (hover: none) and (pointer: coarse)`. |
| P-6 | **768+** | **Add Patient modal** — see **X-10, X-11**. | `add-patient-modal.blade.php`. |

### Reachable: Patient record (Profile, History, Cases, etc.)

| ID | Width | Issue | DOM / reference |
|----|-------|--------|-----------------|
| PR-1 | **768** | **Mobile record nav hidden** (`mobile-flow.css` `min-width: 768` hides `.patient-mobile-action`; record nav styles **`max-width: 767px`**). Tablet uses **desktop** patient chrome without sticky section nav tuned for touch. | `mobile-flow.css`; `mobile-record-nav` partial. |
| PR-2 | **768** | **Medical History tables** force **`min-width: 640px` / `900px`** at **`max-width: 768px`** — applies at **768**, causing **wide horizontal scroll** in ~500px content. | `patientMedicalHistory.css` `@media (max-width: 768px)` `.mh-table`, `.mh-table--rehab`. |
| PR-3 | **768** | **Documents table** `min-width: 900px`; file/category cells **`max-width: 120px`** ellipsis — heavy truncation before scroll. | `patientMedicalHistory.css` `.doc-table`, `.doc-file-name`. |
| PR-4 | **768** | **Patient profile** collapsible “info” defaults **open** (`matchMedia('(max-width: 767px)')`) — at 768, panels default **desktop** (more density, less thumb-friendly). | `profile.blade.php` Alpine `infoOpen`. |

---

## Appointments

Route: Appointments (`appointments-page`, immersive — **no** LaralCN top header).

### Broken / bugs

| ID | Width | Issue | DOM / reference |
|----|-------|--------|-----------------|
| A-1 | **767** | **Documented scroll/clipping risk:** mobile header stacking + fixed-height calendar chain can **clip month grid** (prior recon). **Does not apply at 768** (uses desktop two-row toolbar). | `docs/najdi/audits/appointments-mobile-header-scroll-recon.md`; `appointments.css` `@media (max-width: 767px)`. |
| A-2 | **768** | **Week view:** Mobile **week agenda** (`.appt-week-presentation`, `.appt-week-agenda`) is **`max-width: 767px` only**. At **768**, users get **FullCalendar week time grid** in ~500px — labels/slots may **overlap or require horizontal scroll**. | `appointments-fullcalendar.css` `@media (max-width: 767px)`; `appointments.blade.php` week UI. |
| A-3 | **768** | **No in-page sidebar trigger** (`appt-sidebar-trigger` **`display: none` at `min-width: 768`**). Immersive page has **no shell header**; navigation depends on **visible desktop sidebar** or rail — if sidebar off-canvas were ever triggered at 768, recovery path is unclear (desktop panel expected visible). | `appointments.css` `@media (min-width: 768px)` `.appt-sidebar-trigger`. |

### Density and layout

| ID | Width | Issue | DOM / reference |
|----|-------|--------|-----------------|
| A-4 | **768** | **Desktop compact two-row header** (`appt-row1`, `appt-row2`) in ~500px — **controls wrap** (`flex-wrap`) into many lines; stat strip + view tabs + export compete for width. Reads as **cramped desktop**, not tablet layout. | `appointments.css` `.appt-row1`, `.appt-row2`; tablet band `@media (max-width: 1024px) and (min-width: 768px)`. |
| A-5 | **1024** | Tablet media query **softens** row2 alignment only; still **immersive full-height** flex page — reasonable on landscape but **dense** toolbar. | `appointments.css` `@media (max-width: 1024px) and (min-width: 768px)`. |

### Polish

| ID | Width | Issue | DOM / reference |
|----|-------|--------|-----------------|
| A-6 | **768, 1024** | **`.appt-icon-btn` 32×32px** default; bumped to **40px** only **`max-width: 767px`**. Toolbar icon targets **under 44px** on iPad. | `appointments.css` `.appt-icon-btn` lines 230–235, 1226–1228. |
| A-7 | **768+** | Appointment create/edit **tm-modal**, detail drawer **`.dc-*`** — detail columns stack only **`max-width: 767px`**. At 768, side column may be **too narrow** beside main detail. | `appointments.css` `.dc-body` `@media (max-width: 767px)`. |

---

## Exercises

Route: Exercises library (`.exercises-page`).

### Broken / bugs

| ID | Width | Issue | DOM / reference |
|----|-------|--------|-----------------|
| E-1 | **768** | None confirmed without render. | — |

### Density and layout

| ID | Width | Issue | DOM / reference |
|----|-------|--------|-----------------|
| E-2 | **768** | **`max-width: 768px`** forces **single-column** filters and stacked card actions; **`min-width: 768px`** puts header CTA **inline** — card grid may still be **1-col** if container `<36rem`. **Sparse card grid** in narrow column. | `exercises.css` `@media (max-width: 768px)` / `(min-width: 768px)`; `@container` not used for card grid on list. |
| E-3 | **1024** | **`max-width: 1024px`** 2-column filter grid — OK; library cards depend on viewport width, may be **2-up** with wide gutters. | `exercises.css` `@media (max-width: 1024px)`. |

### Polish

| ID | Width | Issue | DOM / reference |
|----|-------|--------|-----------------|
| E-4 | **768** | **48px card actions** only **`max-width: 767px`**. At 768, **`.exercise-card-actions .pcd-btn`** uses **~50% width** flex row — targets may be **<44px tall**. | `exercises.css` `@media (max-width: 767px)` vs `.exercise-card-actions .pcd-btn`. |
| E-5 | **768+** | **Create/edit exercise modals** — full-screen phone rules **X-10**; create exercise uses same Pattern A. | `create-exercise-modal.blade.php`, `physio-panel.css`. |

### Reachable: Exercise Details

| ID | Width | Issue | DOM / reference |
|----|-------|--------|-----------------|
| ED-1 | **1024** | Usage filters **2-column** at `max-width: 1024px` — OK on landscape; **768** may stack awkwardly between 641–1024. | `exercise-details.css` `@media (max-width: 1024px)`. |

---

## Templates

Route: Templates list (`.templates-page`).

### Broken / bugs

| ID | Width | Issue | DOM / reference |
|----|-------|--------|-----------------|
| T-1 | **768** | None confirmed without render. | — |

### Density and layout

| ID | Width | Issue | DOM / reference |
|----|-------|--------|-----------------|
| T-2 | **768** | **Template grid** needs `@container main (min-width: 36rem)` for **2 columns** (~576px). At **~500px `main`**, list stays **1 column** — large empty side space inside inset card (frame + sidebar consume width). | `templates.css` `@container main (min-width: 36rem)`. |
| T-3 | **1024** | **2 columns** typically active (~760px `main`); **3 columns** need **56rem** — not reached on iPad landscape. | `templates.css` `@container main (min-width: 56rem)`. |
| T-4 | **768, 1024** | **Template builder** at `max-width: 1024px` stacks builder + sidebar rows; at **`max-width: 768px`** footer pinned with **extra bottom padding** — on 768, builder may use **phone footer** without phone full-width cards. | `templates.css` `@media (max-width: 1024px)` / `(max-width: 768px)`. |

### Polish

| ID | Width | Issue | DOM / reference |
|----|-------|--------|-----------------|
| T-5 | **767** | **Mobile “More actions” menu + 48px Edit/View** — **`max-width: 767px` only**; at **768**, corner actions return to **desktop density** (<44px likely). | `templates.css` / `templates.blade.php` (mobile menu pattern from prior work). |
| T-6 | **768+** | **Template details** sidebar layout — `.template-details-sidebar`; narrow `main` may squeeze designer preview. | `template-details.blade.php`, `templates.css`. |

---

## Analytics

Route: Analysis / Analytics (`.analytics-page`).

### Broken / bugs

| ID | Width | Issue | DOM / reference |
|----|-------|--------|-----------------|
| AN-1 | **768, 1024** | **Two-column chart rows** collapse to **1 col** at `max-width: 1023px` — safe; no clip rule identified. | `analytics.css` `@media (max-width: 1023px)`. |

### Density and layout

| ID | Width | Issue | DOM / reference |
|----|-------|--------|-----------------|
| AN-2 | **768** | **Stat grid 2×2** (`analytics-stat-grid`) because `@container main (min-width: 48rem)` **not met** (~500px `main`). **4-up row** only when content ≥768px — **landscape iPad ~760px** may **just qualify** for 4-up, portrait **cannot**. | `analytics.css` `@container main (min-width: 48rem)`. |
| AN-3 | **768** | **`analytics-three-col`** stays **2 columns** down to 639px — middle ground OK; **`max-width: 639px`** drops to 1 — not iPad. | `analytics.css` `@media (max-width: 639px)`. |

### Polish

| ID | Width | Issue | DOM / reference |
|----|-------|--------|-----------------|
| AN-4 | **768, 1024** | **44px period pills / Apply** only **`max-width: 767px`**. At 768+, pills use **desktop height** — likely **<44px**. | `analytics.css` `@media (max-width: 767px)`. |
| AN-5 | **768+** | Export / filter toolbar: **`analytics-page__header-actions` full width** only `<639px`. | `analytics.css` `@media (max-width: 639px)`. |

---

## My Income

Route: Income Statement (`.is-page`).

### Broken / bugs

| ID | Width | Issue | DOM / reference |
|----|-------|--------|-----------------|
| I-1 | **768, 1024** | **Transaction/category tables** use **card rows** only `@media (max-width: 767px)`. At **768+**, **desktop table** layouts return in narrow column — **horizontal scroll** likely (by design in older CSS comments). | `income-statement.css` `@media (max-width: 767px)` `.is-table-card` / labeled rows. |
| I-2 | **768** | **`max-width: 768px` in file comment** vs **`767` mobile block** — at **768**, user sees **3-up stat grid** (1023 breakpoint) + **desktop tables**, not phone card rows. | `income-statement.css` breakpoints §1058–1122. |

### Density and layout

| ID | Width | Issue | DOM / reference |
|----|-------|--------|-----------------|
| I-3 | **1024** | **Stats 3-up**, charts **single column** (`max-width: 1023px`) — reasonable; donut legend **2-col**. | `income-statement.css` `@media (max-width: 1023px)`. |
| I-4 | **768** | **Add transaction form grid** mostly **2-col** at 767 rules — at **768**, reverts toward **desktop 3-col** `is-form-grid` — **cramped** in ~500px. | `income-statement.css` `@media (max-width: 767px)` `.is-form-grid`. |

### Polish

| ID | Width | Issue | DOM / reference |
|----|-------|--------|-----------------|
| I-5 | **767** | **44px filter buttons** — not at 768. | `income-statement.css` `@media (max-width: 767px)` `.is-filter-btn`. |

---

## Subscription

Route: Subscription / plans (`.plans-view-mode`).

### Broken / bugs

| ID | Width | Issue | DOM / reference |
|----|-------|--------|-----------------|
| S-1 | **768, 1024** | None identified from CSS alone. | — |

### Density and layout

| ID | Width | Issue | DOM / reference |
|----|-------|--------|-----------------|
| S-2 | **768** | Plan cards **`min-width: 768px` → 2-up** flex; **`@container main (min-width: 48rem)` → 3-up**. Portrait **`main` ~500px** → **1-up** cards (full width), large vertical scroll. | `subscription.css` `@media (min-width: 768px)` + `@container main (min-width: 48rem)`. |
| S-3 | **1024** | **`main` ~760px** may activate **3-up** cards (threshold 768px content) — **tight** card width (~240px each) with long feature lists. | `.plans-view-mode__card` flex basis. |

### Polish

| ID | Width | Issue | DOM / reference |
|----|-------|--------|-----------------|
| S-4 | **768, 1024** | Inherits shell **X-6–X-9**. | — |

---

## Notifications

Route: Notifications (`.notif-page`, shared `notifications.css`).

### Broken / bugs

| ID | Width | Issue | DOM / reference |
|----|-------|--------|-----------------|
| N-1 | **768, 1024** | **Item grid** switches to **44px touch row** at **`max-width: 1100px`** — **applies on iPad**. Subject/preview **wrap** (`white-space: normal`) — good; verify no overlap with date/trail in live render. | `notifications.css` `@media (max-width: 1100px)`. |

### Density and layout

| ID | Width | Issue | DOM / reference |
|----|-------|--------|-----------------|
| N-2 | **768** | **Period pills + filters** stack with **44px** controls — slightly **tall header** but appropriate for touch. | Same block as N-1. |
| N-3 | **1024** | Same as N-1 — **touch-sized list** on landscape; may feel **large** vs desktop admin. | — |

### Polish

| ID | Width | Issue | DOM / reference |
|----|-------|--------|-----------------|
| N-4 | **768+** | **`.tm-btn--compact`** sizing on notification actions — confirm height ≥44px in browser. | `notifications.css` `.notif-page .tm-btn--compact`. |

---

## Settings

Route: Settings (`.tm-settings-page`).

### Broken / bugs

| ID | Width | Issue | DOM / reference |
|----|-------|--------|-----------------|
| ST-1 | **768, 1024** | None identified from CSS alone. | — |

### Density and layout

| ID | Width | Issue | DOM / reference |
|----|-------|--------|-----------------|
| ST-2 | **768, 1024** | **Profile workspace 2-col (main + rail)** requires `@container main (min-width: 52rem)` — **not met** on iPad; **single column** for account/profile/security sections. | `settings.css` `@container main (min-width: 52rem)`. |
| ST-3 | **768** | **Profile name/contact grids** use `@container main (min-width: 40rem)` — **portrait may not** activate 2-col contact row (~500px `main`). | `settings.css` `@container main (min-width: 40rem)`. |
| ST-4 | **1024** | **~760px `main`** — **40rem** satisfied, **52rem** not — **partial** tablet layout (grids 2-col, workspace still 1-col). | — |

### Polish

| ID | Width | Issue | DOM / reference |
|----|-------|--------|-----------------|
| ST-5 | **640** | **`max-width: 640px`** stacks profile name grid — **not** iPad widths. | `settings.css` `@media (max-width: 640px)`. |
| ST-6 | **768+** | **Appointment settings** sub-panels use **`@container appt-settings-panel`** — narrow panels may trigger **`max-width: 24rem`** stacked rules inside sections. | `settings.css` `@container appt-settings-panel (max-width: 24rem)`. |

---

## Suggested manual verification checklist (Phase 1.5)

1. Log in as therapist; set viewport **768×1024** and **1024×768** in Safari responsive mode (or iPad device).
2. For each route above, capture **one screenshot** and **Console + Network** on load; tap **primary action** (Add, Save, week/day toggle) once.
3. Toggle **sidebar collapsed** vs expanded and re-check **Dashboard**, **Patients table width**, **Appointments week grid**.
4. Confirm **768 vs 767** by resizing 767 → 768 and noting **Patients** (cards vs table) and **bottom nav** visibility.

---

## Summary priority (cross-page)

1. **P0 — Behavior cliff at 768px (X-1, X-3, P-1/P-2, PR-2, A-2, I-1/I-2):** desktop chrome and tables without phone optimizations in ~500px content.  
2. **P1 — Density / wrong layout tier (X-4, D-2, T-2, ST-2, A-4):** `@container main` and dashboard/template grids assume width that iPad `main` does not have.  
3. **P2 — Touch targets & header polish (X-6–X-8, A-6, AN-4, D-4):** sub-44px controls on tablet breakpoints.  
4. **P3 — Sidebar product choice (X-9):** document or design tablet-default collapsed rail if preserving expanded desktop sidebar is intentional.

**Stop gate:** This document completes Phase 1 recon only. No fixes implemented.
