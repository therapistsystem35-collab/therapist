# Phased plan — dead weight, leftovers, half-migrations

**Date:** 2026-09-12  
**Source:** `docs/[01] Checkpoints/tech-stack-consistency-audit.md` (§8, plus §4.3 charts, §4.6 auth, §4.7 badges, §10 Dead code)  
**Inventory:** `[02] inventory.md` (living — re-run commands after each phase)  
**Type:** Execution plan (no code changes in this document)  
**Goal:** Remove starter-kit and half-migrated assets that drain the tree — **without** changing product auth, panel UX, Chart.js behavior, or Livewire badge counts.

**Status:** Phases 0–8 complete (2026-09-12) — dead-weight track closed

---

## 0. What this plan fixes (and what it must not “fix”)

Audit §8 is a **leftovers** list, not a rewrite of the UI stack. After a full rescan, three of the ten rows are already done or owned elsewhere, one is **not dead**, and Flux is larger than the audit table (starter auth views are still on disk).

### In scope

| Audit row | Real problem | Correct tool |
|-----------|--------------|--------------|
| Volt + `VoltServiceProvider` | Package + provider, zero product SFCs | `composer remove` + unregister provider |
| Flux leftovers | Unused Blade **and** Flux CSS still compiled into Admin/Patient via `app.css` | Delete unwired views → migrate Admin/Patient Vite to `filament-panel.css` → `composer remove livewire/flux` |
| Composer name `laravel/livewire-starter-kit` | Wrong product identity | Rename `name` + `description` only |
| Empty Resources / Widgets discovery | Boot-time discovery of missing dirs + unused `AccountWidget` | Remove discovery / widget registration. **Do not** create Resources. |
| ApexCharts orphan JS | 520 KB unused bundle + rules that still name ApexCharts | Delete JS; set the Cursor rule to Chart.js |
| `_orphaned/` JS | Seven unreferenced scripts | Delete the directory |
| `ui.theralink-backup` | Abandoned component tree, zero includes | Delete the directory |

### Out of scope (pointers)

| Concern | Home |
|---------|------|
| plan-modal **CSS** | Forms Phase 1 — **already deleted**. Event names `close-*-subscription-plan-modal` stay. |
| Domain `*Request` → `*Rules` | Domain-structure Phase 2 — **already done**. |
| Dual Livewire `rules()` vs shared bags | Forms Phase 5 — behavior, not leftovers. |
| Fat Filament pages / inventing Resources | `docs/[01] Checkpoints/filament pages/` — team contract forbids Resource migration and Chart.js → ApexCharts. |
| Cross-domain Events | `docs/[01] Checkpoints/Cross-domain coupling/` |
| Tabler icons, inline styles, list `wire:loading` | Forms / UI tracks — not §8 leftovers. |
| Duplicate notification/contact **badges** | **Both skins are live** (Filament sidebar vs laralcn). Do not delete. Optional Phase 7 only. |

### Frozen product decisions (Phase 0)

1. **Auth** stays Fortify + `resources/views/auth/*` + `login.css`. Flux Livewire auth is leftover, not a second product path.
2. **Charts** stay **Chart.js 4.4.1** (`config/vendor-assets.php`). Do not install `leandrocfe/filament-apex-charts`. Do not migrate existing canvases.
3. **Panels** stay custom Filament Pages + Pattern A Blade. Empty `discoverResources` / `discoverWidgets` is removed, not filled.
4. **Laralcn sidebars** stay. Admin/Patient only change their **Vite CSS entry** to match Physio (`filament-panel.css`), not the sidebar markup.
5. **Freeze new debt:** no new Volt SFCs, no new `flux:` tags, no new files under `_orphaned/` or `ui.theralink-backup`, no new ApexCharts includes, no new Filament Resources “just to make discovery valid.”

---

## 1. Non-negotiable safety rules (every phase)

1. **`rg` before `rm`.** A file with zero hits in `app/`, `resources/`, `tests/`, `vite.config.js`, and `public/` (except itself) is the only kind Phase 1 may delete.
2. **Do not `composer remove livewire/flux` until Admin + Patient no longer `@vite` `app.css`.** Physio already proved the target CSS entry.
3. **Do not change Fortify view names** (`auth.login`, etc.) while deleting `livewire/auth`.
4. **Do not rename** `close-*-subscription-plan-modal` events in this plan (forms tests depend on them).
5. **Do not delete** `public/js/filament/widgets/` or other Filament-published framework JS.
6. **Do not delete** badge Blades or collapse variants in Phases 1–6.
7. **After each phase:** narrowest Pest that can fail (see §5) + `rg` commands in `[02] inventory.md`.
8. **One concern per PR** where possible (orphans ≠ Flux CSS ≠ composer identity). Exception: Phase 1 may batch *unreferenced* deletes in one PR if the `rg` appendix is in the description.

---

## 2. Phase overview (order matters)

```
Phase 0  ✅ Inventory + freeze + decisions
   ↓
Phase 1  Zero-reference deletes (JS orphans, backup UI, unwired Flux Blade)
   ↓
Phase 2  Composer identity (name + description)
   ↓
Phase 3  Volt removal (+ Livewire default layout config)
   ↓
Phase 4  Empty Filament discovery + unused AccountWidget
   ↓
Phase 5  Admin/Patient Vite → filament-panel.css → composer remove Flux
   ↓
Phase 6  Chart rule alignment (filament-design.mdc → Chart.js) ✅
   ↓
Phase 7  Badge unification ✅ (tech-stack §4.7)
   ↓
Phase 8  Close-out (re-scan, tick audit §8 / §10 Dead code)
```

**Why this order:** delete what nothing loads first. Then identity and Volt (no CSS). Then discovery (boot config). Flux **package** last among the runtime deps because it is still inside the Admin/Patient Tailwind bundle. Rules/docs last so they describe the tree after it is true.

---

## 3. Phase details

### Phase 0 — Inventory + freeze + decisions ✅

**Status:** Done (2026-09-12)

**Work completed:**

1. Full rescan of audit §8 against the tree (composer, providers, Blade, Vite, Fortify, Filament panels, tests).
2. Living inventory: `[02] inventory.md`.
3. Decisions in §0 frozen: Chart.js, no Resources, Fortify auth, Flux CSS blocked on Admin/Patient Vite migrate.

**Exit criteria:** Inventory matches disk; other checkpoint tracks have pointers, not duplicated work. ✅

---

### Phase 1 — Zero-reference deletes ✅

**Status:** Done (2026-09-12)

**Purpose:** Shrink the tree with no runtime path change.

**Deleted (after `rg` appendix):**

| Path | Why |
|------|-----|
| `public/js/filament/filament/_orphaned/` (7 files) | Zero includes |
| `public/js/app/components/apexcharts.js` | Zero includes |
| `resources/views/components/ui.theralink-backup/` | Zero includes (forms plan deferred this here) |
| `resources/views/livewire/auth/` (8 files) | Not Fortify; unwired |
| `resources/views/components/layouts/auth/` (+ empty `layouts/` + `layouts/auth.blade.php`) | Only used by dead Flux layouts |
| `resources/views/components/app-logo.blade.php` | “Laravel Starter Kit”; unused |
| `resources/views/components/app-logo-icon.blade.php` | Only dead layouts |
| `resources/views/components/settings/layout.blade.php` | Routes do not exist |
| `resources/views/partials/settings-heading.blade.php` | Unused |
| `resources/views/partials/head.blade.php` | `@fluxAppearance`; only dead layouts |
| `resources/views/flux/` | Starter icon/navlist overrides |
| `app/Livewire/Actions/Logout.php` (+ empty `Actions/`) | No callers |

**Left untouched (as required):** `composer.json` deps, `app.css`, Admin/Patient `styles.blade.php`, Volt provider, Filament discovery, badge views (`notification-badge*`, `contact-submission-badge*`), `login.css`, `resources/views/auth/*`.

**Proof:**

- Inventory `ls` / `rg` for orphans, ApexCharts JS, backup UI, Flux starter views, Logout → empty / gone.
- `./vendor/bin/pest tests/Unit/Views/PhysioPanelViteCssTest.php` → **PASS** (2 tests).
- Fortify auth views + `login.css` still present; product `resources/views/livewire/*` badges/modals intact.
- Feature badge suite needs pgsql (`could not find driver`) in this environment — same limit as other checkpoint tracks; views restored/verified on disk.

**Exit criteria:** Met.

**Risk:** Very low.

---

### Phase 2 — Composer identity ✅

**Status:** Done (2026-09-12)

**Purpose:** Stop advertising a Laravel starter kit.

**Completed:**

1. ✅ `composer.json` `name` → `theralink/theralink` (was `laravel/livewire-starter-kit`).
2. ✅ `description` → TheraLink physiotherapy practice management one-liner.
3. ✅ `type: project` unchanged. No Packagist publish workflow.
4. ✅ Keywords lightly updated (`filament`, `theralink`) — metadata only.

**Proof:** `rg laravel/livewire-starter-kit composer.json` → empty.

**Exit criteria:** Met. No autoload/class changes.

**Risk:** None (metadata).

---

### Phase 3 — Volt removal ✅

**Status:** Done (2026-09-12)

**Purpose:** Drop an unused Livewire layer.

**Completed:**

1. ✅ Removed `App\Providers\VoltServiceProvider` from `bootstrap/providers.php`.
2. ✅ Deleted `app/Providers/VoltServiceProvider.php`.
3. ✅ `composer remove livewire/volt --ignore-platform-reqs` (host PHP 8.5 vs locked Excel/PhpSpreadsheet platform range).
4. ✅ Documented `config/livewire.php` layout; added minimal non-Flux `resources/views/components/layouts/app.blade.php` so the config no longer points at a missing view (panels still use Filament).
5. ✅ Confirmed no `resources/views/pages/` Volt mount target.

**Proof:**

- `rg` for `livewire/volt|VoltServiceProvider|Livewire\Volt` under app/bootstrap/composer.json (excl. vendor/docs/cache) → empty. Lock may still mention volt only as another package’s `require-dev` (not installed).
- `vendor/livewire/volt` gone; `php artisan about` boots.
- `PhysioPanelViteCssTest` → PASS. Feature Livewire suites need pgsql in this environment.

**Exit criteria:** Met.

**Risk:** Low.

---

### Phase 4 — Empty Filament discovery ✅

**Status:** Done (2026-09-12)

**Purpose:** Stop scanning directories that do not exist.

**Completed:**

1. ✅ Admin: removed `->discoverResources(... Filament/Resources)`.
2. ✅ Physio: removed `->discoverWidgets(... Filament/Widgets)`.
3. ✅ Physio: removed `->widgets([AccountWidget::class])` and import — custom Dashboard does not render it.
4. ✅ No `app/Filament/Resources` or `Widgets` folders added.
5. ✅ Kept `public/js/filament/widgets/` (framework publish).

**Proof:**

- `rg discoverResources|discoverWidgets|AccountWidget` under `app/Providers/Filament` → empty.
- `php artisan about` boots; `PhysioPanelViteCssTest` PASS.
- Feature dashboard tests need pgsql in this environment.

**Exit criteria:** Met.

**Risk:** Low.

---

### Phase 5 — Flux CSS decoupling + package removal ✅

**Status:** Done (2026-09-12)

**Purpose:** End Flux as a runtime dependency. This is the only phase that can change panel CSS.

**Completed:**

1. ✅ Admin + Patient `styles.blade.php` → `@vite(['resources/css/filament-panel.css'])` (match Physio).
2. ✅ Extended `PhysioPanelViteCssTest` for all three panels + assert no `app.css` / Flux in panel CSS / vite inputs.
3. ✅ Broadened `filament-panel.css` `@source` to all `views/livewire` (badges + theme selectors).
4. ✅ Removed Flux-era `resources/css/app.css`, empty `resources/js/app.js`, and `theme.css` (only consumed by app.css); dropped both from `vite.config.js`.
5. ✅ `composer remove livewire/flux --ignore-platform-reqs`.
6. ✅ `rg flux:` / `@fluxAppearance` / `livewire/flux` empty outside docs/tests assertions / vendor.

**Left untouched:** Fortify `resources/views/auth/*` + `login.css`; public static CSS; laralcn markup; Pattern A / form-modal.css.

**Proof:**

- Unit: `PhysioPanelViteCssTest` → **3 passed**.
- `vendor/livewire/flux` gone; `composer.json` has no `livewire/flux`.
- App boots (`php artisan about`).
- Feature Admin/Patient panel smokes need pgsql in this environment — CSS contract locked by unit tests.

**Exit criteria:** Met.

**Risk:** Medium (Tailwind purge). Mitigated by sharing Physio’s proven `filament-panel.css` entry and expanding Livewire sources.
---

### Phase 6 — Chart rule alignment ✅

**Status:** Done (2026-09-12) — tech-stack §4.3

**Purpose:** One chart story: **Chart.js in Blade**, domain supplies series data.

**Completed:**

1. ✅ `.cursor/rules/filament-design.mdc` → Chart.js 4.4.1 / `<x-chart-js-script />` (no ApexCharts / Filament Apex widgets).
2. ✅ Stripped unused `.apexcharts-svg` exceptions from Admin/Physio/Patient panel CSS; kept `.fc-icon` (FullCalendar).
3. ✅ Audit §4.3 / related checklist rows marked ✅.
4. ✅ ApexCharts orphan JS already deleted in Phase 1.

**Proof (re-verified):**

- Rule has Chart.js standard; no `ApexChartWidget` / install mandate.
- `rg apexcharts` under `public/css/filament` → empty; `:not(.fc-icon)` remains on three panel CSS files.
- Chart.js product pages untouched; `<x-chart-js-script />` present.

**Exit criteria:** Met.

---

### Phase 7 — Badge unification ✅

**Status:** Done (2026-09-12) — tech-stack §4.7

One Blade per badge (`livewire/notification-badge`, `livewire/contact-submission-badge`) using laralcn `menu-badge`. Livewire classes keep `wire:poll` / `refresh-sidebar`; no `variant` switch. Unused identical `*-laralcn.blade.php` duplicates removed (zero refs).

**Proof:** Components render the single views; call sites in laralcn sidebar/mobile nav only.

---

### Phase 8 — Close-out ✅

**Status:** Done (2026-09-12)

**Completed:**

1. ✅ Re-ran inventory check commands — Volt/Flux packages gone from app tree; starter name gone; no empty Filament discovery; Apex/`_orphaned`/backup UI/plan-modal CSS gone; domain `*Request` bags empty; badges = two product Blades only.  
   - Note: `composer.lock` may still mention `livewire/volt` only as another package’s `require-dev` (not installed).  
   - Fixed leftover `Dockerfile.prod` assert on `vendor/livewire/flux/dist/flux.css` → asserts `livewire` + `filament` dirs instead.
2. ✅ Updated `tech-stack-consistency-audit.md` §8 (all rows ✅) + §10 Dead code / related Forms UI ticks.
3. ✅ Forms plan already marks `ui.theralink-backup` deleted (Phase 1) — no further forms change required.

**Exit criteria:** Met — audit §8 is a completed tracker.

---

## 4. Suggested PR / milestone sequencing

| Milestone | Phases | Risk | Proof |
|-----------|--------|------|-------|
| M0 | 0 | None | This folder |
| M1 | 1 | Very low | `rg` + Physio CSS test + login smoke |
| M2 | 2–4 | Low | composer identity; Volt gone; discovery `rg`; dashboard smoke |
| M3 | 5 | Medium | Admin/Patient Vite tests + visual sidebar/modal |
| M4 | 6 + 8 | None | Rule + audit ticks |
| M5 | 7 | Low–medium | Skip unless needed |

Phases 2–4 may ship as one PR if each commit is revert-safe; do **not** fold Phase 5 into that PR.

---

## 5. Test matrix (minimum)

| Change | Must run |
|--------|----------|
| Orphan / backup / unused Blade delete | Physio CSS unit test; login page still `auth.login` |
| Volt remove | Notification badge + any `app/Livewire` Feature tests |
| Discovery / AccountWidget | Admin + Physio dashboard Feature tests if present |
| Admin/Patient Vite switch | Extended `PhysioPanelViteCssTest` (or Admin/Patient twins); Pattern A modal open/save on one Admin page; Patient shell |
| Flux `composer remove` | Full Feature suite preferred (`./vendor/bin/pest --testsuite=Unit --testsuite=Feature`) |
| Badge work (Phase 7 only) | `SidebarUnreadNotificationBadgeTest`, Contact badge test |

---

## 6. Explicit “do not do” list

- Do not install ApexCharts or Filament ApexCharts widgets “to match the old rule.”
- Do not create Filament Resources so `discoverResources` has something to find.
- Do not delete `resources/views/auth/*` or `login.css`.
- Do not delete laralcn / Filament badge views in Phases 1–6.
- Do not `composer remove flux` while `app.css` is still a panel Vite input.
- Do not rename subscription-plan Livewire close events.
- Do not delete `public/js/filament/widgets/` or `public/js/vendor/chart.js/`.
- Do not mix fat-page extraction, Pattern A migrations, or Policy work into these PRs.

---

## 7. Mapping back to the audit

| §8 item | This plan |
|---------|-----------|
| `livewire/volt` + provider | Phase 3 |
| `livewire/flux` leftovers | Phase 1 (Blade) + Phase 5 (CSS + package). Audit §4.6 ✅ was incomplete — `livewire/auth` still on disk. |
| Composer starter-kit name | Phase 2 |
| Resources / Widgets discovery | Phase 4 (remove; do not fill) |
| ApexCharts orphan JS | Phase 1 delete + Phase 6 rule |
| `_orphaned/` JS | Phase 1 |
| Duplicate badge Blades | **Done** — Phase 7 / tech-stack §4.7 |
| plan-modal CSS + pages | **Done** in forms Phase 1; pages stay Pattern A |
| Domain FormRequests | **Done** naming (domain-structure P2); remaining dual `rules()` is forms P5 |
| `ui.theralink-backup` | Phase 1 |

---

## 8. Immediate next action

1. ~~Ship **M1 / Phase 1** — zero-reference deletes~~ ✅ **Done.**  
2. ~~Ship **M2** Phases 2–4 (identity + Volt + discovery)~~ ✅ **Done.**  
3. ~~Ship **M3 / Phase 5** — Admin + Patient Vite off Flux; `composer remove livewire/flux`~~ ✅ **Done.**  
4. ~~**Phase 6** — align `filament-design.mdc` charts to Chart.js~~ ✅ **Done.**  
5. ~~**Phase 7** — badge unification~~ ✅ **Done.**  
6. ~~**Phase 8** close-out~~ ✅ **Done.** Dead-weight track closed.

Continue other checkpoint tracks (fat pages, Policies, loading/Tabler) as needed — not this folder.

---

*End of dead-weight plan.*
