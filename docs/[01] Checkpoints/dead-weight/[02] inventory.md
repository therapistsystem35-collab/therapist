# Dead weight — living inventory

**Date snapshot:** 2026-09-12  
**Plan:** `[01] phased-dead-weight-plan.md`  
**Source:** `docs/[01] Checkpoints/tech-stack-consistency-audit.md` §8 (and related §4.3, §4.6, §4.7, §10 Dead code)  
**Re-run** the check commands after each phase and update the tables.

---

## How to read this inventory

| Verdict | Meaning |
|---------|---------|
| **DELETE** | Zero product references. Safe to remove after `rg` + targeted Pest. |
| **UNWIRE then DELETE** | Files exist but are not on the live path (Fortify / routes / `@include`). Delete as a set. |
| **MIGRATE then DELETE** | Still on a live CSS/JS pipeline. Must retarget the consumer first. |
| **KEEP** | Live product. Not dead weight. |
| **OWNED ELSEWHERE** | Another checkpoint track already owns the work. Do not duplicate here. |
| **DONE** | Cleared since the audit (or before this inventory). |

---

## Check commands

```bash
# Volt — must be empty after Phase 3
rg -n "livewire/volt|VoltServiceProvider|Livewire\\\\Volt" --glob '!vendor/**' --glob '!bootstrap/cache/**'

# Flux — must be empty after Phase 5
rg -n "livewire/flux|flux:|@fluxAppearance|Flux::" --glob '!vendor/**' --glob '!bootstrap/cache/**' --glob '!docs/**'

# Starter identity — composer name must not be the starter kit after Phase 2
rg -n "laravel/livewire-starter-kit" composer.json

# Empty Filament discovery — no discoverResources / discoverWidgets after Phase 4
rg -n "discoverResources|discoverWidgets" app/Providers/Filament

# ApexCharts product JS — file must be gone after Phase 1
ls public/js/app/components/apexcharts.js 2>&1

# Orphaned JS tree — directory must be gone after Phase 1
ls public/js/filament/filament/_orphaned 2>&1

# Backup UI — directory must be gone after Phase 1
ls resources/views/components/ui.theralink-backup 2>&1

# Starter Flux views — must be gone after Phase 1
ls resources/views/livewire/auth resources/views/flux resources/views/components/layouts 2>&1

# Domain *Request rule bags — already empty (domain-structure Phase 2)
find app/Domains -path '*/Requests/*Request.php'

# plan-modal.css — already gone (forms Phase 1)
ls public/css/filament/Admin/Pages/plan-modal.css 2>&1
```

---

## 1. Audit §8 rows (rescanned)

### 1.1 `livewire/volt` + `VoltServiceProvider` — ✅ **DONE** (Phase 3)

Removed from `composer.json` / lock (installed package), `bootstrap/providers.php`, and `app/Providers/VoltServiceProvider.php`. No product Volt SFCs existed. Livewire class components under `app/Livewire/` unchanged. Minimal non-Flux `resources/views/components/layouts/app.blade.php` satisfies `config/livewire.php` for rare full-page Livewire routes (panels use Filament).

---

### 1.2 `livewire/flux` — **MIGRATE then DELETE** (Phases 1 + 5)

Audit §4.6 marked starter **auth** as removed. That is **only half true**:

| Path | Live? | Notes |
|------|-------|-------|
| `resources/views/auth/*` + `login.css` | **KEEP** | Fortify views (`FortifyServiceProvider::configureViews()`). Product auth. |
| `resources/views/livewire/auth/*` (8 files) | **UNWIRE then DELETE** | Flux copies. Not referenced by Fortify, routes, or tests. Use `<x-layouts.auth>` but **no** `layouts/auth.blade.php` wrapper exists — they cannot even render. |
| `resources/views/components/layouts/auth/{card,simple,split}.blade.php` | **UNWIRE then DELETE** | Only included by the dead Flux auth layouts / `partials.head`. |
| `resources/views/components/app-logo.blade.php` | **UNWIRE then DELETE** | Still says **“Laravel Starter Kit”**. No product `@include`. |
| `resources/views/components/app-logo-icon.blade.php` | **UNWIRE then DELETE** | Only used by `app-logo` + dead auth layouts. |
| `resources/views/components/settings/layout.blade.php` | **UNWIRE then DELETE** | Links `route('profile.edit')` / `appearance.edit` — **those routes do not exist**. |
| `resources/views/partials/settings-heading.blade.php` | **UNWIRE then DELETE** | Flux headings. No product include. |
| `resources/views/partials/head.blade.php` | **UNWIRE then DELETE** | `@vite app.css` + `@fluxAppearance`. Only used by dead auth layouts. Product auth/public do **not** include it. |
| `resources/views/flux/icon/*` (4) + `flux/navlist/group.blade.php` | **UNWIRE then DELETE** | Starter icon overrides. No product `flux:` usage outside this tree. |
| `resources/css/app.css` | **MIGRATE then DELETE import** | `@import vendor/livewire/flux/dist/flux.css` + `@source` flux stubs (including **flux-pro**, which is **not** installed). |
| Admin `styles.blade.php` | **MIGRATE** | Still `@vite(['resources/css/app.css'])` — this is why Flux CSS is in the Admin bundle. |
| Patient `styles.blade.php` | **MIGRATE** | Same as Admin. |
| Physio `styles.blade.php` | **KEEP** | Already `@vite(['resources/css/filament-panel.css'])` with an explicit test that the panel CSS must **not** contain flux. |
| Public site | **KEEP (no Flux)** | Uses `public/css/filament/public/*` + `login.css`. Does **not** load `app.css`. |
| `config/livewire.php` `'layout'` | **FIX** | Points at `components.layouts.app` — **file does not exist**. Starter leftover. |
| `app/Livewire/Actions/Logout.php` | **UNWIRE then DELETE** | No callers. Logout is Filament / Fortify. |

**Why Flux cannot be `composer remove`d in Phase 1:** Admin + Patient still compile `app.css`, which imports `flux.css`. Delete unused Blade first; retarget those two Vite entries to `filament-panel.css` (Physio pattern) before removing the package.

`tests/Unit/Views/PhysioPanelViteCssTest.php` is the template for Admin/Patient after the CSS switch.

---

### 1.3 `composer.json` name — ✅ **DONE** (Phase 2)

Was `laravel/livewire-starter-kit`. Now:

```json
"name": "theralink/theralink",
"description": "TheraLink — physiotherapy practice management (Admin, Physio, Patient panels)."
```

Packaging identity only. No runtime behavior. Not published to Packagist.

---

### 1.4 Filament Resources / Widgets discovery — ✅ **DONE** (Phase 4)

Removed Admin `discoverResources` (path never existed) and Physio `discoverWidgets` + `AccountWidget` registration. Product still has **0** app Resource/Widget classes; custom Pages only. `public/js/filament/widgets/` kept (Filament framework publish).

---

### 1.5 ApexCharts orphan JS — **DELETE JS + ALIGN RULES** (Phases 1 + 6)

| Item | Status |
|------|--------|
| `public/js/app/components/apexcharts.js` (~520 KB) | **DELETE** — zero Blade/`asset()`/`@vite` references |
| `leandrocfe/filament-apex-charts` | **Not installed** — do **not** add it |
| Product charts | **KEEP Chart.js 4.4.1** — `config/vendor-assets.php` + Admin Analytics, Physio Analysis, Income Statement, case detail, subscription overview |
| `.cursor/rules/filament-design.mdc` | Still mandates ApexCharts / `FilamentApexChartsWidget` — **update the rule** to Chart.js (Phase 6). Deleting the orphan without fixing the rule re-creates the competing story. |
| Panel CSS `:not(.apexcharts-svg)` | Harmless leftover in Admin/Physio/Patient panel CSS. Clean in the same CSS PR as Flux decoupling or a tiny follow-up — not a blocker. |
| `public/js/filament/widgets/components/chart.js` | Filament framework file (Chart.js, not Apex). **KEEP**. |

**Decision (frozen):** Chart.js is the product chart library. This plan does **not** migrate charts to ApexCharts. Fat-pages team contract already forbids that migration.

---

### 1.6 `_orphaned/` JS set — **DELETE** (Phase 1)

`public/js/filament/filament/_orphaned/` — **7 files, ~47 KB, zero product references**:

| File | ~bytes | Old job |
|------|-------:|---------|
| `analysis.js` | 12.9k | Chart.js analysis page (superseded by inline Blade) |
| `appointments.js` | 18.9k | Calendar leftover |
| `income.js` | 9.7k | Income-statement charts |
| `notifications.js` | 2.5k | Inbox leftover |
| `templates.js` | 2.4k | Template list leftover |
| `patient-cases.js` | 0.5k | Stub |
| `preview-template.js` | 0.5k | Stub |

`rg '_orphaned'` under `app/`, `resources/`, `public/` (except the folder itself), `tests/` → no hits.

---

### 1.7 Duplicate badge Blades — **DONE** (tech-stack §4.7)

Single skin each: `notification-badge.blade.php` / `contact-submission-badge.blade.php` → laralcn `menu-badge`. `variant` switch and Filament badge Blades removed; vendor Filament sidebar no longer mounts `NotificationBadge`.

Pest: `SidebarUnreadNotificationBadgeTest` + `ContactSubmissionsPageTest` badge cases (no variant args).

---

### 1.8 plan-modal CSS + pages — **DONE** (forms Phase 1)

| Item | Status |
|------|--------|
| `plan-modal.css` | **Deleted** 2026-09-12 (`docs/[01] Checkpoints/forms/`) |
| SubscriptionPlans / PlanDetails pages | **KEEP** — live product, already Pattern A (`x-form-modal`) |
| Livewire events `close-*-subscription-plan-modal` | **KEEP** — Page + Blade + Pest still use these names by design |

No work in this plan except a documentation close-out tick.

---

### 1.9 Domain FormRequests — **OWNED ELSEWHERE** (mostly **DONE**)

| Concern | Owner | Status |
|---------|-------|--------|
| `*Request` → `*Rules` class names | `docs/[01] Checkpoints/domain-structure/` Phase 2 | ✅ Zero `app/Domains/*/Requests/*Request.php` |
| Dual Livewire `rules()` vs shared bags | `docs/[01] Checkpoints/forms/` Phase 5 | Still open (behavior, not leftovers) |
| Real HTTP FormRequest | `app/Core/Auth/Http/Requests/LoginRequest.php` | **KEEP** — Fortify, not a Domain leftover |

This plan does **not** rename or move validation bags.

---

### 1.10 `ui.theralink-backup` — **DELETE** (Phase 1)

`resources/views/components/ui.theralink-backup/` — **18 files, ~56 KB**.

`rg 'ui\.theralink-backup|x-ui\.theralink'` under `app/` + `resources/` + `tests/` → **docs only**.

Forms plan deferred this delete here. Safe.

---

## 2. Extra leftovers found in the full scan (not in the §8 table)

These showed up while proving the table. Include them in the same cleanup so the starter-kit era actually ends.

| Item | Verdict | Phase |
|------|---------|-------|
| `resources/views/livewire/auth/*` (8) | UNWIRE then DELETE | 1 |
| Flux layouts / logo / settings / `partials/head` / `partials/settings-heading` | UNWIRE then DELETE | 1 |
| `app/Livewire/Actions/Logout.php` | UNWIRE then DELETE | 1 |
| `config/livewire.php` layout `components.layouts.app` (missing file) | FIX to a real layout or Filament default | 3 |
| Admin + Patient still Vite `app.css` (Flux CSS in panel) | MIGRATE to `filament-panel.css` | 5 |
| `resources/css/app.css` Flux import + flux-pro `@source` | DELETE import after CSS migrate | 5 |
| `filament-design.mdc` ApexCharts mandate | ALIGN to Chart.js | 6 |
| Physio `AccountWidget` registration | DELETE registration | 4 |
| Composer `description` still “starter kit” | FIX with name | 2 |

**Explicitly not this plan:** Tabler webfont, inline `style=""`, raw `wire:loading` on lists, fat Filament pages, Policies, cross-domain Events, Chart.js → ApexCharts.

---

## 3. Size / blast-radius snapshot

| Bucket | Approx. on disk | Risk if deleted wrongly |
|--------|-----------------|-------------------------|
| ApexCharts JS | 520 KB | None (unreferenced) |
| `_orphaned/` JS | 68 KB | None (unreferenced) |
| `ui.theralink-backup` | 56 KB | None (unreferenced) |
| Flux unused Blade | small | None if `rg` is clean |
| Volt package | composer dep | Low — no SFCs |
| Flux package | composer dep + Admin/Patient CSS | **High** until Vite entries moved |
| Badge Blades | tiny | **High** — both skins live |
| Empty Filament discovery | config only | Low |

---

## Phase progress

| Phase | Status |
|-------|--------|
| 0 Inventory + freeze + decisions | ✅ This folder (2026-09-12) |
| 1 Zero-reference deletes | ✅ Done (2026-09-12) — orphans, Apex JS, backup UI, unwired Flux Blade/Logout gone; badges/auth/`app.css` untouched |
| 2 Composer identity | ✅ Done (2026-09-12) — `theralink/theralink` |
| 3 Volt removal | ✅ Done (2026-09-12) — package + provider gone; minimal `layouts/app` fallback |
| 4 Empty Filament discovery | ✅ Done (2026-09-12) — no `discoverResources` / `discoverWidgets`; Physio `AccountWidget` gone |
| 5 Flux CSS decoupling + `composer remove flux` | Pending |
| 6 Chart rule alignment | Pending |
| 7 Badge unification (optional) | Deferred — not required |
| 8 Close-out | Pending |
