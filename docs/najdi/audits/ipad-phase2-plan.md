# Physio iPad Phase 2 — Implementation Plan

**Date:** 2026-09-10  
**Source audit:** [ipad-ui-audit.md](./ipad-ui-audit.md)  
**Scope:** Items 1–3 only (X-1, P-1/P-2, PR-2, A-2, I-1/I-2, touch targets X-6–X-8, A-6, AN-4, D-4, I-5, sidebar X-9).  
**Out of scope:** @container main tuning (D-2, ST-2, T-2, S-2), “none confirmed without render” pages, bottom mobile nav at 768+, full Appointments phone toolbar restack (T1 `@767` bands), global `physio-panel.css` form modals, Exercises/Templates/Settings/Subscription beyond what sidebar collapse incidentally improves.

**Breakpoint convention for this pass:** Treat **tablet compact** as **`max-width: 1023px`**, aligned with existing Analytics/Income `@media (max-width: 1023px)` usage. Keep **true phone shell** behaviors (bottom nav, zero frame radius, hide LaralCN header trigger) at **`max-width: 767px`** unchanged.

**Tailwind in Blade:** Project uses default **`md` = 768px**, **`lg` = 1024px**. For list/table visibility swaps, change **`md:` → `lg:`** so 768–1023 uses the same markup branch as phones (≤767), while CSS card/table styling catches 768–1023 via widened `@media`.

---

## Pre-implementation recon summary

| Audit ID | Root cause (confirmed) | Primary files |
|----------|------------------------|---------------|
| X-1 | `767` phone gate vs `768` desktop gate | LaralCN `sidebar-provider-data`, `laralcn-sidebar.css`, Blade `md:*`, scattered `@767` CSS/JS |
| P-1/P-2 | `hidden md:table` / `block md:hidden` on Patients list | `patients.blade.php`, `mobile-flow.css`, `patients.css` |
| PR-2 | `patient-mobile-table` card rules gated `@767`; MH `doc-table-wrap hidden md:block` hides table ≤767 only | `mobile-flow.css`, `medical-history.blade.php`, `patientMedicalHistory.css` |
| A-2 | Week agenda JS/CSS `matchMedia('(max-width: 767px)')` | `appointments-calendar.js`, `appointments-fullcalendar.css` |
| I-1/I-2 | Income labeled rows + 44px filters `@767` | `income-statement.css` |
| Touch | Same `@767` gates on shell header, dashboard links, analytics pills, appt icons | `laralcn-sidebar.css`, `dashboard.css`, `analytics.css`, `appointments.css` |
| X-9 | `sidebarOpen` defaults `true`; `localStorage`/`cookie` restore; no tablet band | `shell-open.blade.php`, `sidebar-provider-data.blade.php` |

**Sidebar product check (X-9):** No prior doc states “expanded sidebar by default on iPad” as a product requirement. [task-templates-responsive-implementation.md](../../[12]%20najdi/audits/task-templates-responsive-implementation.md) documents **768/767 as the phone/tablet collapse convention**, not expanded-by-default. [ipad-ui-audit.md](./ipad-ui-audit.md) describes current behavior as intentional **implementation**, not UX spec. **Proceed with tablet default collapsed** unless review objects.

---

## Item 1 — Widen phone-optimized layouts (768–1023)

### 1a. Patients list + filter toggle (P-1, P-2, part of X-1)

| Action | Detail |
|--------|--------|
| **Blade** | `resources/views/filament/physio/pages/patients.blade.php`: `hidden md:table` → `hidden lg:table`; `block md:hidden` → `block lg:hidden` on `.physio-patients-mobile-list`. |
| **CSS** | `public/css/filament/Physio/Patient/mobile-flow.css`: Replace **`@media (max-width: 767px)`** with **`@media (max-width: 1023px)`** on all blocks in this file (patient-flow-only). Update companion rule **`@media (min-width: 768px)`** for `.patient-mobile-action` → **`@media (min-width: 1024px)`** so mobile actions stay visible through 1023. |
| **CSS** | `public/css/filament/Physio/Pages/patients.css`: Widen **`@media (max-width: 767px)`** block at ~2958 (filterbar column stack + 44px buttons) to **`1023px`** — only if still needed for non–patient-flow patients page; verify overlap with `mobile-flow.css` (prefer mobile-flow for `[data-physio-patient-flow]` rules; keep patients.css for shared filterbar if used outside marker). |

**Expected DOM at 768:** `.physio-patients-mobile-list` visible; `.patient-mobile-filter-toggle` displayed via mobile-flow; desktop table hidden until `lg`.

**Tests (post-approval):** Extend `PatientMobileFlowTest` if any assertion assumed `md` breakpoint; re-run full Pest twice.

---

### 1b. Patient record — mobile nav + table cards (PR-2, PR-1)

| Action | Detail |
|--------|--------|
| **CSS** | Same **`mobile-flow.css`** widening covers: `.patient-mobile-record-nav`, `.patient-mobile-case-nav`, `.patient-mobile-filter-toggle`, `table.patient-mobile-table` labeled rows, patient-folder `.data-table` cards, patient-flow full-screen `tm-modal` (acceptable side effect for record modals on tablet). |
| **Blade — Documents (MH tab)** | `medical-history.blade.php`: Remove **`hidden md:block`** from `.doc-table-wrap` so the **`patient-mobile-table doc-table`** is in DOM for 768–1023 (card CSS applies). Keep **`block md:hidden`** mobile duplicate cards for **≤767 only** (unchanged). |
| **CSS (optional hardening)** | `patientMedicalHistory.css`: Inside `@media (max-width: 768px)` rules that set `.mh-table { min-width: 640px }` / 900px — add override under **`@media (max-width: 1023px)`** for `.patient-mobile-table` → `min-width: 0` only if live check shows mobile-flow specificity insufficient (recon: `:has([data-physio-patient-flow]) table.patient-mobile-table` should win; skip unless QA finds scroll). |

**Not changing in this pass (unless review asks):** `cases-list-section.blade.php`, `case-documents-section.blade.php`, `medications-section.blade.php` `md:table-cell` — same cliff but not named in Phase 2 bullet list; can follow up as 1b-ext.

**Alpine:** `profile.blade.php` `matchMedia('(max-width: 767px)')` for `infoOpen` — **out of scope** (audit PR-4, not listed in item 1).

---

### 1c. Appointments week agenda (A-2)

| Action | Detail |
|--------|--------|
| **JS** | `resources/js/filament/appointments-calendar.js`: Change **`window.matchMedia('(max-width: 767px)')`** used by **`installWeekAgenda`** (and only where it gates **week agenda presentation**, ~line 378) to **`(max-width: 1023px)`**. Leave month-agenda / FC height / `showNonCurrentDates` phone queries at **767** unless week view breaks without them (recon: week agenda is isolated in `installWeekAgenda`; month install ~173 stays phone-only). |
| **CSS** | `public/css/filament/Physio/Pages/appointments-fullcalendar.css`: Widen **`@media (max-width: 767px)`** rules that target **`.appt-week-presentation`**, **`.appt-week-agenda`**, and **`.cal-card:has(.appt-fc-root--week-agenda)`** to **`1023px`**. Do **not** widen month-only or general FC phone rules in this file unless required for week parity. |
| **Rebuild** | Run Vite/`npm run build` (or project standard) so `public/js` bundle updates if calendar JS is compiled from `resources/js`. Confirm pipeline in repo before implement. |

**Not in scope:** Full `appointments.css` T1 toolbar stack (`@1424`, `@1580`), scroll-height phone fixes, `appt-sidebar-trigger` visibility — desktop two-row toolbar remains at 768–1023 with item 2 icon sizing only.

**Appointments mount default week** (`Appointments.php` UA sniff) — **leave as-is**; agenda UI is CSS/JS, not PHP default view.

---

### 1d. My Income — card rows + filters (I-1, I-2, ties to I-5)

| Action | Detail |
|--------|--------|
| **CSS** | `public/css/filament/Physio/Pages/income-statement.css`: Widen **`@media (max-width: 767px)`** at **~1396** (`.is-table-card` / `.is-categories-card` labeled row layout) to **`1023px`**. |
| **CSS** | Widen **`@media (max-width: 767px)`** at **~1122** block only for rules needed for tablet parity with item 2 **`is-filter-btn` min-height: 44px** (and closely coupled filter dropdown width fixes in that block if filters clip at 768). |
| **CSS** | Block at **~705** (view tabs flex) — widen to **1023** only if tabs clip at 768 during QA; optional minimal change. |

**DOM refs:** `.is-table-card`, `.is-categories-card`, `[data-label]` cells per existing income CSS.

---

### 1e. LaralCN `isMobile` gate (partial X-1)

| Action | Detail |
|--------|--------|
| **No change to `767` for `isMobile`** | Bottom nav, off-canvas mobile sidebar, and `toggleSidebar` mobile branch stay **`max-width: 767px`**. Tablet 768–1023 continues to use **desktop sidebar panel** (collapsed by item 3), not phone off-canvas. |

---

## Item 2 — Touch targets (768–1023)

Widen **only** the listed controls; use **`@media (max-width: 1023px)`** (or **`min-width: 768px) and (max-width: 1023px)`** where we must not affect wide desktop).

| Audit | File | Change |
|-------|------|--------|
| X-6 | `laralcn-sidebar.css` | `.physio-laralcn-shell__header-avatar-btn`: min **44×44** (padding or size) for **`max-width: 1023px`**. Avatar image can stay `size-8` inside hit area. |
| X-7 | `laralcn-sidebar.css` | `.panel-page-search__clear`: **44×44** touch box **`max-width: 1023px`**. |
| X-8 | `laralcn-sidebar.css` | `.physio-theme-selector__trigger`: **min-height 44px** (already 40px at 960) — extend **`max-width: 1023px`** band. |
| A-6 | `appointments.css` | Rules setting **`.appt-icon-btn` / `.nav-btn` / `.view-tab` to 44px** inside **`@media (max-width: 767px)`** (~1226–1498): duplicate or extend to **`1023px`** for icon/nav controls **without** importing full T1 column stack. Base **`.appt-icon-btn` 32×32** remains default; override at **`max-width: 1023px`**. |
| AN-4 | `analytics.css` | Widen **`@media (max-width: 767px)`** block (~759) for **period pills + Apply + date inputs** to **`1023px`** (or split: only min-height rules if stat typography should stay desktop). |
| D-4 | `dashboard.css` | Move **`min-height: 44px`** on **`.physio-dashboard__panel-link`** / patient links out of phone-only **`@767`** grid block into **`@media (max-width: 1023px)`** so dashboard reorder at 767 stays phone-only. |
| I-5 | `income-statement.css` | Covered in **1d** via **~1122** block **`is-filter-btn` min-height: 44px** → **1023**. |

**Physio-only header:** Touch rules live in **`Physio/laralcn-sidebar.css`** — scoped under **`.physio-laralcn-shell`** where possible so Admin/Patient shells unchanged.

---

## Item 3 — Sidebar default collapsed on tablet (X-9)

| Action | Detail |
|--------|--------|
| **Physio-only flag** | `resources/views/filament/physio/laralcn/shell-open.blade.php`: pass new prop into `@include('filament.shared.laralcn.sidebar-provider-data', …)` e.g. **`tabletCollapseDefault: true`**. Admin/Patient shells omit flag (default false). |
| **Alpine init** | `sidebar-provider-data.blade.php`: When flag true, after existing `localStorage` read: if **`window.matchMedia('(min-width: 768px) and (max-width: 1023px)').matches`** and **no** stored preference (`localStorage.getItem(storageKey) === null`), set **`this.open = false`**. If `localStorage` has `'true'`/`'false'`, keep current behavior. |
| **Cookie interaction** | PHP still passes **`$sidebarOpen`** from cookie default **true** when cookie absent — one frame of expanded possible before Alpine runs; acceptable unless review wants inline `@js` tablet detection (not planned). User toggle continues to persist via existing **`$watch('open')`** → cookie + localStorage. |
| **Resize** | On **`change`** from tablet band to **≥1024**, do not force-expand; on enter tablet band, do not override if user already stored preference. Optional: on first entry to tablet band without storage, collapse once — implement minimal version (init only) first. |

**Evidence note:** No audit requires expanded default at 768–1023; Filament-adjacent docs treat 768 as layout transition, not “always expanded.”

---

## File change checklist (implementation order)

1. **`sidebar-provider-data.blade.php` + physio `shell-open.blade.php`** (item 3 — improves content width for all pages).  
2. **`mobile-flow.css`** + **`patients.blade.php`** + **`medical-history.blade.php`** (item 1a/1b).  
3. **`appointments-calendar.js`** + **`appointments-fullcalendar.css`** + asset build (item 1c).  
4. **`income-statement.css`** (items 1d + I-5).  
5. **`laralcn-sidebar.css`**, **`dashboard.css`**, **`analytics.css`**, **`appointments.css`** touch portions (item 2).  
6. **`patients.css`** filterbar widen if still redundant (item 1a).  
7. **Tests** + **Pest ×2** (full suite, matching counts).

---

## Verification plan (after approval)

| Check | 768 | 1024 |
|-------|-----|------|
| Patients | Mobile cards, filter toggle, no wide table | Desktop table (`lg`), expanded sidebar if user opened |
| Patient MH | Record nav visible; chronic/allergy tables as labeled cards | Record nav hidden; desktop tables |
| Documents MH | Single table, card rows (no duplicate mobile list) | Desktop table layout |
| Appointments week | Week agenda switch visible; grid hidden when agenda selected | Week agenda or grid per JS; 44px icons |
| Income | Transaction/category card rows; 44px filters | Desktop tables if width ≥1024 |
| Shell | Sidebar collapsed on first visit (no LS); 44px avatar/search/theme | Sidebar follows stored pref |
| Regression | Phone ≤767 unchanged: bottom nav, no desktop table on patients | Desktop ≥1024 unchanged |

**Manual:** Safari responsive 768×1024 and 1024×768 once; console clean on load for Dashboard, Patients, Appointments week, Income.

---

## Risks and explicit non-goals

- **Widening `mobile-flow.css` to 1023** applies patient-flow **full-screen modals** on tablet — in scope for record UX, not global Physio modals (`physio-panel.css` stays `@767`).  
- **Dual breakpoint systems** (`767` phone shell vs `1023` compact) must stay documented to avoid future “fix one line” regressions.  
- **No `@container main` changes** — dashboard/settings/templates may still look sparse until sidebar collapsed + a future pass.  
- **Vite/build step** required for calendar JS; CI must run frontend build if tests hit compiled assets.

---

## Stop gate

**No application code has been changed for Phase 2 yet.** Review this plan; after approval, implement the checklist above, run **`php artisan test`** twice with identical pass counts, and stop before staging for diff review.
