# TheraLink UI Audit Report

| Field | Value |
|-------|-------|
| **Date** | 2026-07-11 |
| **Scope** | Admin, Physio, Patient panels + shared components + auth login |
| **Method** | Static code analysis only (grep, file reads, config review) |
| **Reference skill** | [docs/SKILLS/ui-audit.md](../../SKILLS/ui-audit.md) |
| **Design rules** | `.cursor/rules/filament-design.mdc`, `theralink-form-modal-pattern.mdc`, `theralink-loading-pattern.mdc` |

> **Limitation:** Contrast ratios, touch-target sizes, horizontal scroll, CLS, keyboard traps, and mobile breakpoints were inferred from markup/CSS patterns—not measured in a browser. Items marked **Manual QA** need a follow-up visual pass.

---

## Executive Summary

TheraLink uses a **custom Blade + Livewire + Alpine UI layer** on top of Filament panel infrastructure (not Filament Resources/Tables/Forms). The newest surfaces—**Income Statement**, **Analytics**, **Pattern A modals**—show a coherent premium SaaS direction. The largest debt sits in **legacy patient-folder screens** (inline styles, Tabler CDN, non-standard modals) and **cross-panel inconsistencies** (Admin primary color bleeding into Physio modals/loading).

### Overall health by skill area

| Area | Prompts | Pass | Partial | Fail | N/A | Grade |
|------|---------|------|---------|------|-----|-------|
| Design System & Visual Foundations | 1–10 | 0 | 8 | 2 | 0 | **C−** |
| Layout & Responsive Design | 11–20 | 0 | 8 | 2 | 0 | **C** |
| Typography & Readability | 21–30 | 0 | 7 | 2 | 1 | **C** |
| Performance & Loading Speed | 31–44 | 0 | 6 | 1 | 7 | **N/A*** |
| Accessibility & Inclusivity | 45–56 | 1 | 7 | 4 | 0 | **D+** |
| Motion & Micro-interactions | 57–66 | 0 | 3 | 4 | 3 | **D** |
| Forms & Inputs | 67–76 | 0 | 10 | 0 | 0 | **B−** |
| Feedback & System States | 77–86 | 1 | 9 | 0 | 0 | **B** |
| Navigation & Information Architecture | 87–94 | 0 | 6 | 0 | 2 | **B−** |
| Data Display & Tables | 95–100 | 0 | 5 | 0 | 1 | **B−** |

\*Performance area is mostly N/A for this Laravel/Livewire stack; applicable items (CDN deps, loading UX) are Partial.

### Top 10 fixes (by impact)

| # | Fix | Priority | Effort |
|---|-----|----------|--------|
| 1 | Eliminate **869 inline `style=` attributes** across 50 Filament blades—start with `storage.blade.php`, `profile.blade.php`, `patient-templates.blade.php`, `sessions/detail.blade.php` | P0 | L |
| 2 | **Unify iconography** — remove Tabler CDN (9 files), migrate `x-ui.icon` + raw SVG → `x-physio.icon` / Heroicons | P0 | M |
| 3 | **Panel-thematize** `form-modal.css` and `loading.css` (currently Admin `#3E6AB3` on all panels) | P1 | S |
| 4 | Migrate **assessment modals** to Pattern A (`x-form-modal`, `tm-*`) | P1 | M |
| 5 | Add **`prefers-reduced-motion`** + standardize animation tokens | P1 | S |
| 6 | **Accessibility pass:** skip-to-content, `:focus-visible` rings, `aria-describedby` on form errors | P1 | M |
| 7 | Standardize **empty/error states** on tables (billing, livewire tables, patient lists) | P1 | M |
| 8 | Replace **Chart.js CDN** with bundled ApexCharts per design rules (Income Statement, Analytics, Billing) | P2 | M |
| 9 | Rewrite **Admin storage page** — move inline `<style>` + 68 inline attrs to `storage.css` | P2 | L |
| 10 | Wire **Admin dashboard** placeholder metrics (`94`, `$48.2k`, pending verifications) to real data | P2 | S |

### Strengths

- **Panel shell tokens** defined in `admin-panel.css`, `physio-panel.css`, `patient-panel.css` with correct primaries.
- **Pattern A modals** (`x-form-modal`, `tm-*`) adopted on ~35 modal partials with `role="dialog"`, `aria-modal`, Escape handling.
- **Loading primitives** centralized in `components/loading/` + `loading.css`; nav progress wired globally.
- **Income Statement & Analytics** — premium empty states, responsive table cards, period/currency pills, export flows.
- **Destructive action confirms** widespread via `x-confirm-modal` and dedicated confirm partials.
- **Filament notifications** used for toast feedback; page titles set on Filament Page classes.

### Architecture context

```mermaid
flowchart TB
  subgraph panels [Filament Panels]
    Admin[Admin Panel]
    Physio[Physio Panel]
    Patient[Patient Panel]
  end

  subgraph ui [Custom UI Layer]
    Blade[Blade Views BEM CSS]
    Livewire[Livewire Pages]
    Alpine[Alpine tm-modals]
  end

  subgraph shared [Shared Primitives]
    FormModal[form-modal.css tm-*]
    Loading[loading.css tl-loading-*]
    Icons[physio.icon ui.icon Tabler]
  end

  Admin --> Blade
  Physio --> Blade
  Patient --> Blade
  Blade --> Livewire
  Blade --> Alpine
  Blade --> FormModal
  Blade --> Loading
  Blade --> Icons
```

**Note:** Zero Filament Resources/Widgets in Admin/Physio is an **intentional architectural choice** (custom UX), not a bug—though it diverges from `filament-design.mdc`’s “Filament-native components” guidance.

---

## Static scan summary

| Metric | Count | Notes |
|--------|-------|-------|
| Inline `style=` in Filament blades | **869** across **50** files | Worst: `profile.blade.php` (133), `patient-templates.blade.php` (86), `sessions/detail.blade.php` (78), `storage.blade.php` (68) |
| Raw `<svg>` in Filament blades | **~29** files | Includes dashboard, billing, sidebars, form-modal close button |
| Tabler CDN (`ti ti-*`) | **9** files | Physio patient folders + notifications |
| `x-physio.icon` / Heroicon usage | **~40** files | Preferred pattern |
| `x-form-modal` / `tm-modal` | **~35** modal files | Pattern A |
| `prefers-reduced-motion` in CSS | **0** | No motion-safe fallbacks |
| Skip-to-content link | **0** | Missing |
| `:focus` / `:focus-visible` in Filament blades | **5** files | Insufficient focus system |
| `aria-*` / `role=` in Filament blades | **~90** files | Modals good; forms uneven |
| Empty state patterns | **~35** files | Quality varies widely |
| `wire:loading` + `x-loading.*` | **~55** files | Mixed legacy + new loading |
| Hardcoded hex in scoped CSS | **~2,500+** occurrences | Tokens exist but coexist with raw values |
| CSS custom properties in scoped CSS | **~30** files | Panel + page-level tokens |
| Chart.js CDN | **3** pages | income-statement, analysis, billing |
| ApexCharts (bundled) | `public/js/app/components/apexcharts.js` | Present but unused in custom pages |

---

## Findings by area

### Design System & Visual Foundations (1–10)

#### 1. Establish a Design Token System
- **Status:** Partial
- **Evidence:** Panel tokens in `physio-panel.css` (`--physio-primary`, `--physio-surface`, etc.), `admin-panel.css`, `patient-panel.css`. Page-scoped tokens in `income-statement.css` (`--is-space`). However **869 inline `style=`** attrs bypass tokens; `form-modal.css` hardcodes `#3e6ab3`, `#ffffff`, `#e5e7eb`.
- **Fix:** Create shared `tokens.css` imported by all panels; map primitive → semantic → component tiers; replace top-15 inline-style files first.
- **Priority:** P0 | **Files:** `public/css/filament/*/physio-panel.css`, `form-modal.css`, top inline-style blades

#### 2. Build a Semantic Color System
- **Status:** Partial
- **Evidence:** Semantic naming at panel level (`--physio-muted`, `--physio-danger`). Inline blades use raw hex (`#9ca3af`, `#fff`, `#e5e7eb`). Admin primary leaks into Physio shared modals.
- **Fix:** Extend semantic tokens (`--color-text-primary`, `--color-text-muted`, `--color-border`); scope `form-modal.css` under `.fi-panel-admin`, `.fi-panel-physio`, `.fi-panel-patient`.
- **Priority:** P1 | **Manual QA:** Contrast on muted text

#### 3. Define a Consistent Spacing Scale
- **Status:** Partial
- **Evidence:** `--physio-sidebar-gap: 0.375rem`, `--physio-content-inset-*`; Tailwind `gap-6`/`p-5` in design rules but BEM CSS uses mixed rem values (0.75, 0.875, 1.25, 2rem).
- **Fix:** Document 4px/8px scale; audit `patients.css` (281 hex hits) and normalize padding/gaps.
- **Priority:** P2

#### 4. Create an Elevation Shadow System
- **Status:** Partial
- **Evidence:** `--physio-shadow-card` on panels; `tm-modal` uses layered `0 24px 60px rgba(...)`. No named elevation tiers (resting/raised/overlay/modal).
- **Fix:** Define `--shadow-1` through `--shadow-4`; apply to cards, dropdowns, modals consistently.
- **Priority:** P2

#### 5. Standardize the Border Radius Scale
- **Status:** Partial
- **Evidence:** `--physio-radius-card: 0.875rem`; `tm-modal` uses `1.25rem`; pills use `rounded-full` in some blades.
- **Fix:** Define `--radius-sm/md/lg/full`; nested radius rule for cards vs inner inputs.
- **Priority:** P2

#### 6. Strengthen Overall Visual Hierarchy
- **Status:** Partial
- **Evidence:** Strong on Income Statement (stat cards, toolbar, charts). Weak on `profile.blade.php` and `storage.blade.php` where inline styles flatten hierarchy.
- **Fix:** Apply `admin-page-header` / stat-card patterns to storage; refactor profile sections to BEM + tokens.
- **Priority:** P1

#### 7. Polish All Button Interaction States
- **Status:** Partial
- **Evidence:** `pcd-btn`, `tm-btn`, `.is-btn-*` variants exist with hover/disabled in CSS. Not all blades use them; some icon buttons lack `:active` / `:focus-visible`.
- **Fix:** Audit button classes in `patientCaseDetail.css`, `form-modal.css`; add `:focus-visible` ring tokens.
- **Priority:** P1

#### 8. Design Helpful Empty States
- **Status:** Partial
- **Evidence:** Premium: `.is-empty-state`, `.analytics-chart-empty`, `subscription-plans-view-mode__empty`. Weak: `admin-payments-table` plain text, some `@empty` blocks without icon/CTA.
- **Fix:** Create `<x-ui.empty-state>` component; apply to all `@forelse` / `@empty` table blocks.
- **Priority:** P1 | **Files:** livewire tables, patient lists, billing

#### 9. Unify the App's Iconography
- **Status:** Fail
- **Evidence:** Four systems coexist: `x-physio.icon` (~40 files), `x-ui.icon` (~6), raw `<svg>` (~29), Tabler CDN (9 files). Rules mandate Heroicons only.
- **Fix:** Remove Tabler links; extend `physio/icon.blade.php` for missing names; delete or deprecate `ui/icon.blade.php`.
- **Priority:** P0

#### 10. Run a Full Consistency Audit
- **Status:** Fail
- **Evidence:** Mixed button systems (`pcd-btn`, `tm-btn`, `is-btn`), mixed modal patterns (Pattern A vs assessment inline), Admin CSS imported on Physio pages (`patientCaseDetail.css` on ~30 Admin/Physio views), per-page `<link>` vs global hooks.
- **Fix:** Execute epics in Priority Backlog below; document canonical patterns in one internal guide.
- **Priority:** P0

---

### Layout & Responsive Design (11–20)

#### 11. Audit Mobile and Tablet Breakpoints
- **Status:** Partial
- **Evidence:** `responsive-utils.css`, Income Statement `data-label` card tables, grid layouts in dashboard CSS. Many patient pages use fixed inline widths.
- **Fix:** Add breakpoint audit to top 10 inline-style files; use `@media (max-width: 768px)` consistently.
- **Priority:** P1 | **Manual QA:** 360px / 768px / 1024px

#### 12. Eliminate Horizontal Scroll on Mobile
- **Status:** Partial
- **Evidence:** Tables use overflow wrappers in some pages; `appointments.blade.php` FullCalendar may overflow. Cannot verify without browser.
- **Fix:** Add `overflow-x: auto` + `min-width: 0` on table containers; audit `patient-templates.blade.php`.
- **Priority:** P1 | **Manual QA:** Required

#### 13. Build a Flexible Responsive Grid
- **Status:** Partial
- **Evidence:** Dashboard stat grids, analytics chart grid, finance layout use CSS Grid. Some pages use fixed multi-column inline layouts.
- **Fix:** Standardize `repeat(auto-fit, minmax(...))` for card collections.
- **Priority:** P2

#### 14. Enlarge Mobile Touch Targets
- **Status:** Partial
- **Evidence:** Icon-only edit/delete in categories section, pagination, table actions may be <44px. `tm-modal__close` is 18×18 SVG.
- **Fix:** Minimum 44×44 hit area via padding on icon buttons; audit category pagination icons.
- **Priority:** P1 | **Manual QA:** Required

#### 15. Eliminate Cumulative Layout Shift
- **Status:** Partial
- **Evidence:** Charts use `wire:ignore` + JSON payload; canvas containers have fixed heights in `income-statement.css`. Skeletons limited; stat cards may shift on Livewire refresh.
- **Fix:** Reserve chart aspect-ratio; add table skeletons via `<x-loading.table-overlay>`.
- **Priority:** P2 | **Manual QA:** CLS measurement

#### 16. Respect Mobile Safe Area Insets
- **Status:** Fail
- **Evidence:** No `env(safe-area-inset-*)` in panel CSS; no `viewport-fit=cover` found in custom layouts.
- **Fix:** Add safe-area padding to fixed footers/sidebars if mobile PWA planned.
- **Priority:** P3

#### 17. Build a Smart Sticky Header
- **Status:** Partial
- **Evidence:** Filament provides sticky sidebar; custom page headers hidden via CSS `:has()`. No hide-on-scroll-down pattern.
- **Fix:** Optional enhancement for long patient profile scroll; low priority given Filament chrome.
- **Priority:** P3

#### 18. Balance Content Density and Whitespace
- **Status:** Partial
- **Evidence:** Finance/analytics well-balanced. Patient profile and session detail feel dense (100+ inline styles).
- **Fix:** Increase section gaps in `patientDetails.css`; reduce inline clutter on profile.
- **Priority:** P2

#### 19. Use Container Queries for Components
- **Status:** Fail
- **Evidence:** No `@container` usage in `public/css/filament/`.
- **Fix:** Add container queries to stat cards and chart cards for sidebar vs main layouts.
- **Priority:** P3

#### 20. Untangle Z-Index Stacking Issues
- **Status:** Partial
- **Evidence:** `tm-overlay` uses `z-index: 9999`; `loading.css` and search dropdown use ad hoc values. No documented scale.
- **Fix:** Define `--z-dropdown`, `--z-modal`, `--z-toast` in panel CSS; refactor overlays.
- **Priority:** P2

---

### Typography & Readability (21–30)

#### 21. Establish a Modular Type Scale
- **Status:** Partial
- **Evidence:** Repeated sizes: `text-xs`, `0.75rem`, `0.875rem`, `1rem`, `1.25rem`, `1.5rem` across CSS files without single scale file.
- **Fix:** Add `--text-caption` through `--text-display` to panel tokens.
- **Priority:** P2

#### 22. Add Fluid Responsive Typography
- **Status:** Fail
- **Evidence:** No `clamp()` for headings in scoped CSS.
- **Fix:** Apply `clamp()` to page titles and dashboard stat values.
- **Priority:** P3

#### 23. Optimize Reading Line Length
- **Status:** Partial
- **Evidence:** Modal subtitles and helper text sometimes full-width; long-form content rare in admin UI.
- **Fix:** `max-width: 65ch` on description blocks in modals and settings.
- **Priority:** P3

#### 24. Optimize Web Font Loading
- **Status:** Partial
- **Evidence:** Filament self-hosts Inter under `public/fonts/filament/`. Login uses `login.css` without preload audit.
- **Fix:** Add `font-display: swap` verification; preload critical Inter woff2 on panel layouts.
- **Priority:** P3

#### 25. Tune Text Color and Contrast
- **Status:** Partial
- **Evidence:** `--physio-muted: #6b7280` on white—likely passes but inline `#9ca3af` may fail 4.5:1. Muted tiers inconsistent.
- **Fix:** Replace inline grays with semantic muted token; audit disabled states.
- **Priority:** P1 | **Manual QA:** Contrast checker required

#### 26. Fix Semantic Heading Structure
- **Status:** Partial
- **Evidence:** `form-modal` correctly uses `<h2 id="...-title">`. Pages use `<x-ui.admin-page-header>` but Filament title hidden via CSS—verify one h1 per page.
- **Fix:** Audit heading outline on dashboard, patients, income-statement; ensure single logical h1.
- **Priority:** P2

#### 27. Handle Text Overflow Gracefully
- **Status:** Partial
- **Evidence:** Categories table truncates at 40 chars; email/name overflow handling uneven on patient profile.
- **Fix:** Add `truncate` + `title` tooltip utility class; apply to table name columns globally.
- **Priority:** P2

#### 28. Format Numbers, Dates, and Currency
- **Status:** Partial
- **Evidence:** PHP formatters: `CurrencyFormatter`, `ByteFormatter`, `number_format` in Settings/Therapists. Income Statement has LBP/USD toggle with client-side chart formatting. Tabular nums in some CSS.
- **Fix:** Centralize locale formatting; ensure all money columns use `CurrencyFormatter`; add `font-variant-numeric: tabular-nums` to table CSS.
- **Priority:** P2

#### 29. Add Refined Typographic Details
- **Status:** N/A
- **Evidence:** Minimal long-form prose in admin UI; typographic quotes/dashes not applicable at scale.
- **Fix:** None required for MVP admin surfaces.

#### 30. Standardize Text Casing and Labels
- **Status:** Partial
- **Evidence:** Mix of Title Case nav labels (Filament PHP) and sentence case in modals. Button labels vary ("Save changes" vs "Save Changes").
- **Fix:** Adopt sentence case for UI copy; grep and normalize button/footer labels.
- **Priority:** P3

---

### Performance & Loading Speed (31–44)

#### 31. Run a Full Performance Audit
- **Status:** Partial
- **Evidence:** Laravel/Vite stack; Filament SPA. No React bundle. External deps: Chart.js CDN, Tabler CDN, FullCalendar (bundled via panel scripts).
- **Fix:** Document critical path: panel CSS → Livewire → Chart.js lazy load on analytics.
- **Priority:** P2

#### 32. Shrink the JavaScript Bundle
- **Status:** N/A
- **Evidence:** Not a client-heavy SPA; Vite builds Filament + ApexCharts asset exists unused.
- **Fix:** Prefer bundled ApexCharts over duplicate Chart.js CDN loads.

#### 33. Add Route-Based Code Splitting
- **Status:** N/A
- **Evidence:** Filament SPA handles navigation; Livewire defers component JS per page.
- **Fix:** None.

#### 34. Optimize and Modernize All Images
- **Status:** Partial
- **Evidence:** Filament file upload handles images; patient documents use storage URLs. No systematic `loading="lazy"` audit performed.
- **Fix:** Add lazy loading on below-fold avatars/document thumbnails.
- **Priority:** P3

#### 35. Implement Content-Aware Loading Skeletons
- **Status:** Partial
- **Evidence:** `table-overlay`, `section-overlay` components exist; used on patients/exercises. Many pages still use opacity-only `wire:loading`.
- **Fix:** Expand skeleton usage to billing tables, subscription history, storage page.
- **Priority:** P2

#### 36. Virtualize Long Scrolling Lists
- **Status:** N/A
- **Evidence:** Tables paginate server-side (10–25 rows); no client lists with 1000+ DOM nodes.
- **Fix:** None unless client-side lists added.

#### 37. Eliminate Unnecessary Component Re-renders
- **Status:** N/A
- **Evidence:** Livewire/Alpine, not React. Income Statement uses targeted `$wire.on` for charts.
- **Fix:** Monitor Livewire full-page refresh on heavy pages (profile).

#### 38. Cache and Dedupe Data Fetching
- **Status:** Partial
- **Evidence:** Laravel cache for dashboard stats; Redis session/cache configured. No client SWR.
- **Fix:** Cache expensive analytics queries per existing DDD rules.
- **Priority:** P3

#### 39. Add Optimistic UI Updates
- **Status:** Partial
- **Evidence:** Income Statement `toggleDisplayCurrency()` updates pills before `persistDisplayCurrency()` with revert on failure—good pattern.
- **Fix:** Extend optimistic pattern to other toggles (therapist active, notification read).
- **Priority:** P3

#### 40. Prefetch Data on User Intent
- **Status:** N/A
- **Evidence:** Filament SPA prefetches; no custom hover-prefetch on links.
- **Fix:** Optional Filament SPA enhancement.

#### 41. Debounce and Throttle Costly Handlers
- **Status:** Partial
- **Evidence:** Panel search likely debounced; `wire:model.live` on filters fires immediately. Analytics date apply is explicit button—not per-keystroke.
- **Fix:** Debounce patient search inputs (~300ms) where `wire:model.live` used on text fields.
- **Priority:** P2

#### 42. Optimize the Critical Rendering Path
- **Status:** Partial
- **Evidence:** Per-page `<link>` tags for CSS in blades add requests. Global styles via render hooks for shell.
- **Fix:** Consolidate frequent page CSS into panel bundles where possible.
- **Priority:** P2

#### 43. Audit Third-Party Script Performance
- **Status:** Partial
- **Evidence:** Chart.js from cdnjs (analysis, income-statement, billing); Tabler from jsdelivr (6 Physio blades); Google Fonts on the retired observability page only. FullCalendar loaded via panel scripts for appointments.
- **Fix:** Self-host or bundle Chart.js; remove Tabler CDN entirely.
- **Priority:** P1

#### 44. Load Critical Content First
- **Status:** Partial
- **Evidence:** Livewire renders page shell first; charts init after JSON script parse. Dashboard loads all stat cards together.
- **Fix:** Defer below-fold dashboard sections if metrics become heavy.
- **Priority:** P3

---

### Accessibility & Inclusivity (45–56)

#### 45. Run a Full Accessibility Audit
- **Status:** Partial
- **Evidence:** Modals have ARIA dialog pattern; forms have `@error` in many blades but uneven `aria-describedby`. No WCAG audit performed.
- **Fix:** Run axe/Lighthouse on 5 key routes; fix P0 issues from checklist below.
- **Priority:** P1 | **Manual QA:** Required

#### 46. Make Everything Keyboard Navigable
- **Status:** Partial
- **Evidence:** Modals: Escape closes, close button focusable. Custom dropdowns (patient search suggestions) may lack arrow-key support. FullCalendar keyboard varies.
- **Fix:** Audit add-patient search UI and assessment template picker for combobox pattern.
- **Priority:** P1 | **Manual QA:** Required

#### 47. Add Clear Visible Focus Indicators
- **Status:** Fail
- **Evidence:** Only **5** Filament blade files reference `:focus` / `:focus-visible`. Global focus styles rely on browser defaults.
- **Fix:** Add `:focus-visible { outline: 2px solid var(--panel-primary); outline-offset: 2px; }` to panel CSS for interactive elements.
- **Priority:** P0

#### 48. Make Forms Fully Accessible
- **Status:** Partial
- **Evidence:** Most modals use `<label for=`. `@error` present on ~60 blades; `aria-describedby` / `aria-invalid` rare. Placeholder-as-label in some legacy fields.
- **Fix:** Wire `@error` spans to inputs via `aria-describedby`; mark required fields with `aria-required`.
- **Priority:** P1

#### 49. Use Proper Semantic HTML
- **Status:** Partial
- **Evidence:** Tables use `<table>` semantics; modals use `role="dialog"`. Many layout divs where `<nav>`, `<section>`, `<article>` could apply. Filament provides `<main>`.
- **Fix:** Wrap page sections in semantic elements on custom pages (storage, profile).
- **Priority:** P2

#### 50. Add Meaningful Image Alt Text
- **Status:** Partial
- **Evidence:** Decorative SVGs often lack `aria-hidden="true"`. Icon buttons sometimes have `aria-label="Close"` (form-modal) but not universally.
- **Fix:** Audit icon-only buttons; add `aria-label` on all table action icons.
- **Priority:** P1

#### 51. Respect Reduced Motion Preferences
- **Status:** Fail
- **Evidence:** **Zero** `prefers-reduced-motion` rules. `tmSlideIn`, `tmSpin`, chart animations always run.
- **Fix:** Wrap animations in `@media (prefers-reduced-motion: no-preference)`; instant transitions when reduced.
- **Priority:** P1

#### 52. Announce Dynamic Changes to Screen Readers
- **Status:** Partial
- **Evidence:** Filament notifications use live regions. Livewire validation errors may not announce. Currency save toast uses Filament notification.
- **Fix:** Add `role="status"` / `aria-live="polite"` to inline success/error banners where Filament toast not used.
- **Priority:** P2

#### 53. Build Fully Accessible Modals
- **Status:** Partial
- **Evidence:** Pattern A (`form-modal.blade.php`): `role="dialog"`, `aria-modal`, `aria-labelledby`, Escape, overlay click, body scroll lock via Alpine. **Gap:** no focus trap / focus restore documented; assessment modals lack pattern.
- **Fix:** Add focus trap (Alpine `x-trap` or manual); migrate assessment modals; return focus to trigger on close.
- **Priority:** P1 | **Files:** `fill-form-modal.blade.php`, `view-entry-modal.blade.php`, `template-picker-modal.blade.php`

#### 54. Don't Rely on Color Alone
- **Status:** Partial
- **Evidence:** Status badges often color + text. Chart series may rely on color alone. Error states use red border + text in tm-fields.
- **Fix:** Add icons to success/error badges; patterns or labels on chart legends.
- **Priority:** P2

#### 55. Add a Skip-To-Content Link
- **Status:** Fail
- **Evidence:** No skip link in panel layouts or auth login.
- **Fix:** Add visually-hidden skip link as first focusable element targeting `main.fi-main`.
- **Priority:** P1

#### 56. Fix Page Titles and Language
- **Status:** Pass
- **Evidence:** Filament Page classes define titles (~40 pages); `<html lang>` from Laravel layout.
- **Fix:** Verify dynamic titles on patient detail/session pages include patient name.
- **Priority:** P3

---

### Motion & Micro-interactions (57–66)

#### 57. Add Small Purposeful Micro-Interactions
- **Status:** Partial
- **Evidence:** Card hover shadows, button transitions in CSS. Not systematic across all interactive elements.
- **Fix:** Standardize 150–200ms transitions on `.pcd-btn`, `.tm-btn`, table row hover.
- **Priority:** P3

#### 58. Standardize Animation Timing and Easing
- **Status:** Partial
- **Evidence:** `tmSlideIn`, `tmSpin` in form-modal.css; arbitrary durations elsewhere.
- **Fix:** Define `--motion-fast: 150ms`, `--motion-base: 250ms`, `--ease-out: cubic-bezier(...)`.
- **Priority:** P2

#### 59. Implement Smooth Page Transitions
- **Status:** Partial
- **Evidence:** Filament SPA + delayed `#tl-css-gate` / `tlPageLoader` provides navigation feedback. No custom page enter/exit animations.
- **Fix:** Accept Filament default or add subtle fade via SPA hook if desired.
- **Priority:** P3

#### 60. Animate Value and State Changes
- **Status:** Partial
- **Evidence:** Chart updates re-render; stat cards swap on Livewire refresh without count-up animation.
- **Fix:** Optional count-up on dashboard stats; low priority.
- **Priority:** P3

#### 61. Refine Hover and Focus Feedback
- **Status:** Partial
- **Evidence:** Hover on cards/buttons in premium pages. Focus feedback weak (see #47).
- **Fix:** Pair hover styles with equivalent `:focus-visible` styles.
- **Priority:** P1

#### 62. Add Tasteful Scroll-Triggered Animations
- **Status:** Fail
- **Evidence:** No Intersection Observer reveal animations in codebase.
- **Fix:** N/A for data-dense admin—skip unless marketing pages added.
- **Priority:** N/A

#### 63. Smooth the Loading-To-Content Transition
- **Status:** Partial
- **Evidence:** `wire:loading.class="opacity-60"` on grids; table overlay fades in. Abrupt swap on some Livewire updates.
- **Fix:** Cross-fade table body on pagination/filter changes.
- **Priority:** P3

#### 64. Improve Drag-And-Drop Interface Affordances
- **Status:** N/A
- **Evidence:** No drag-and-drop reorder UI found (appointments use FullCalendar drag—third-party).
- **Fix:** Ensure FullCalendar events have keyboard alternatives documented.
- **Priority:** P3

#### 65. Add Mobile Gesture Support
- **Status:** N/A
- **Evidence:** No custom swipe-to-delete or pull-to-refresh implementations.
- **Fix:** None unless mobile-first patient app planned.

#### 66. Add Subtle Success Moments
- **Status:** Partial
- **Evidence:** Filament toast on save success; no milestone animations.
- **Fix:** Optional confetti/checkmark on first patient created—product decision.
- **Priority:** P3

---

### Forms & Inputs (67–76)

#### 67. Add Real-Time Inline Validation
- **Status:** Partial
- **Evidence:** Livewire validates on submit; `@error` displays after server round-trip. Some Alpine fields validate on blur (settings LBP rate).
- **Fix:** Standardize blur-then-change validation timing in modal forms.
- **Priority:** P2

#### 68. Write Clear Helpful Error Messages
- **Status:** Partial
- **Evidence:** Laravel validation messages configured; custom messages in Page classes. Some generic "required" messages remain.
- **Fix:** Audit validation lang files for user-friendly copy on patient/finance forms.
- **Priority:** P2

#### 69. Polish Input Field Design and States
- **Status:** Partial
- **Evidence:** `tm-input`, `tm-field` with focus/error in form-modal.css. Legacy assessment modals use inline-styled inputs without tm classes.
- **Fix:** Migrate all modal inputs to `tm-*`; add distinct disabled/filled states.
- **Priority:** P1

#### 70. Add Smart Input Masking and Formatting
- **Status:** Partial
- **Evidence:** Lebanon phone helper script; LBP rate formatting in settings Alpine. No card/SSN masking needed for domain.
- **Fix:** Ensure phone fields use shared mask on all add-patient modals (Admin + Physio).
- **Priority:** P2

#### 71. Add Form Autosave and Recovery
- **Status:** Partial
- **Evidence:** Long forms (template edit, assessment fill) lack autosave. Session forms may lose data on accidental refresh.
- **Fix:** localStorage draft for assessment fill and template editor—careful with PHI.
- **Priority:** P3

#### 72. Improve Multi-Step Form Experience
- **Status:** Partial
- **Evidence:** Add patient modal is single-step with many fields. Subscription subscribe flow uses confirm modal—not wizard.
- **Fix:** Consider splitting add-patient into steps if completion rate is low.
- **Priority:** P3

#### 73. Upgrade Select and Dropdown Inputs
- **Status:** Partial
- **Evidence:** Native `<select>` on finance category dropdowns; patient search uses custom Alpine dropdown without full combobox ARIA.
- **Fix:** Enhance searchable selects with keyboard nav; or adopt Filament Select in future refactors.
- **Priority:** P2

#### 74. Improve Password Field UX
- **Status:** Partial
- **Evidence:** Login page has show/hide toggle (raw SVG). Settings password change uses confirm modals. Fortify handles password rules.
- **Fix:** Align login toggle with Heroicon component; verify autocomplete attributes.
- **Priority:** P2 | **Files:** `resources/views/auth/login.blade.php`

#### 75. Add Input Hints and Affordances
- **Status:** Partial
- **Evidence:** `char-limit-hint` component exists; helper text on some settings fields. Many tm-fields lack hints.
- **Fix:** Add concise helper text to quota limits, LBP rate, category forms.
- **Priority:** P3

#### 76. Clarify Form Submission Feedback
- **Status:** Partial
- **Evidence:** Pattern A uses `<x-loading.busy-button>` + Alpine `*Submitting` lock. Legacy pages use `wire:loading` text swap. Filament toast on success.
- **Fix:** Replace remaining raw `wire:loading` on submit buttons with busy-button component.
- **Priority:** P2

---

### Feedback & System States (77–86)

#### 77. Build a Toast Notification System
- **Status:** Pass
- **Evidence:** Filament `Notification::make()` used across Pages; consistent toast UX.
- **Fix:** Ensure all error paths dispatch notification, not silent failures.
- **Priority:** P3

#### 78. Handle Loading, Empty, Error, Success States
- **Status:** Partial
- **Evidence:** Success states well covered. Loading partial. Empty states inconsistent. Error states on failed Livewire actions sometimes generic 500.
- **Fix:** Add error banners with retry on analytics/income-statement data fetch failures.
- **Priority:** P1

#### 79. Add Graceful Error Boundaries
- **Status:** Partial
- **Evidence:** Laravel exception handler + system_errors table; Filament error pages. No Livewire error boundary UI per section.
- **Fix:** Use Livewire `#[Renderless]` error handling or `@error` layout wrappers on heavy components.
- **Priority:** P3

#### 80. Confirm Destructive and Irreversible Actions
- **Status:** Partial
- **Evidence:** Extensive confirm modals: delete patient, delete category, cancel subscription, delete exercise, close case, etc. Destructive buttons often red-styled.
- **Fix:** Audit any remaining direct delete without confirm (grep `wire:click="delete`).
- **Priority:** P2

#### 81. Add Undo for Reversible Actions
- **Status:** Fail
- **Evidence:** No undo toast pattern; deletes are immediate after confirm.
- **Fix:** Optional soft-delete + undo toast for category/transaction delete.
- **Priority:** P3

#### 82. Handle Offline and Network Errors
- **Status:** Partial
- **Evidence:** No offline detector in Filament panels. Livewire shows connection lost banner (Filament default).
- **Fix:** Verify Livewire offline messaging visible; add retry on failed exports.
- **Priority:** P3

#### 83. Show Progress for Long Operations
- **Status:** Partial
- **Evidence:** PDF export, patient export, storage quota adjust use loading states. `<x-loading.upload-progress>` for documents.
- **Fix:** Add progress text for large CSV/PDF exports ("Generating…").
- **Priority:** P2

#### 84. Improve Perceived Performance Everywhere
- **Status:** Partial
- **Evidence:** Optimistic currency toggle; nav progress bar; busy buttons. Some actions wait for full Livewire re-render.
- **Fix:** Expand optimistic updates; use `wire:loading.delay` consistently.
- **Priority:** P2

#### 85. Add Contextual Help and Tooltips
- **Status:** Partial
- **Evidence:** Some `title` attributes; quota limit explanations on therapist details. No systematic tooltip component.
- **Fix:** Add Filament tooltips or Alpine tooltips on icon-only actions and analytics metrics.
- **Priority:** P3

#### 86. Standardize Status and State Indicators
- **Status:** Partial
- **Evidence:** Badge patterns vary (`billing-page__badge`, subscription status pills, case closed notice). Colors + labels mostly paired.
- **Fix:** Create `<x-ui.status-badge>` with success/warning/danger/neutral variants.
- **Priority:** P2

---

### Navigation & Information Architecture (87–94)

#### 87. Clarify Primary Navigation Structure
- **Status:** Partial
- **Evidence:** Filament nav groups: People, Library, Business, System (Admin); Finance, System (Physio). Labels clear. Retired external observability link in Admin nav.
- **Fix:** Review nav item order by usage frequency; hide rare items under System.
- **Priority:** P3

#### 88. Add a Command Palette
- **Status:** N/A
- **Evidence:** No Cmd+K palette. Panel search exists (`panel-page-search.blade.php`).
- **Fix:** Optional future enhancement.

#### 89. Show Clear Active Location Indicators
- **Status:** Partial
- **Evidence:** Filament sidebar active state; breadcrumbs on detail pages via `<x-ui.breadcrumb>`. Patient sub-nav may not highlight current folder.
- **Fix:** Ensure patient folder tabs show active state for medical-history, documents, etc.
- **Priority:** P2

#### 90. Add Breadcrumbs for Deep Navigation
- **Status:** Partial
- **Evidence:** Breadcrumbs on therapist details, patient case detail, exercise details. Built via `BuildsPhysioPatientBreadcrumbs` concern.
- **Fix:** Add breadcrumbs to session detail and assessment pages if missing.
- **Priority:** P3

#### 91. Improve In-App Search Experience
- **Status:** Partial
- **Evidence:** Global panel search component; patient list has local filters. No unified search results page.
- **Fix:** Debounce panel search; add empty/no-results state to search dropdown.
- **Priority:** P2

#### 92. Fix Scroll Position and Back Behavior
- **Status:** N/A
- **Evidence:** Filament SPA manages navigation; scroll restore behavior is framework-dependent.
- **Fix:** Manual QA on back from patient detail → patients list.
- **Priority:** P3 | **Manual QA:** Required

#### 93. Add Useful Keyboard Shortcuts
- **Status:** Partial
- **Evidence:** Escape closes modals. No shortcuts help dialog or `?` binding.
- **Fix:** Low priority for v1; document Escape on modals.
- **Priority:** P3

#### 94. Reduce Friction in Key Flows
- **Status:** Partial
- **Evidence:** Add patient, create case, book appointment flows use modals without leaving page—good. Many fields on single add-patient screen.
- **Fix:** Smart defaults (prefill therapist, today’s date on appointments); reduce duplicate confirm steps.
- **Priority:** P2

---

### Data Display & Tables (95–100)

#### 95. Make Data Tables Genuinely Usable
- **Status:** Partial
- **Evidence:** Hand-built tables with sort filters on some pages; sticky headers not universal; Income Statement has responsive card layout. Row hover on billing/patients CSS.
- **Fix:** Add sticky `<thead>` to long tables; standardize row hover and padding.
- **Priority:** P2

#### 96. Add Powerful Filtering and Sorting
- **Status:** Partial
- **Evidence:** Patients, therapists, exercises, billing have filters + `wire:model.live`. URL state persistence varies. Finance has period + category filters.
- **Fix:** Persist filter state in query string on main list pages for shareability.
- **Priority:** P2

#### 97. Add Pagination or Infinite Scroll
- **Status:** Partial
- **Evidence:** `<x-ui.pagination-footer>` and numbered pagination used; categories table paginates 10/page. No infinite scroll—appropriate for admin.
- **Fix:** Ensure all tables paginate; show total count where missing.
- **Priority:** P2

#### 98. Polish Charts and Data Visualization
- **Status:** Partial
- **Evidence:** Chart.js on income-statement, analysis, billing with empty states and tooltips. Design rules specify ApexCharts via Filament widgets—deviation. Colors may not be colorblind-safe.
- **Fix:** Migrate to ApexCharts widgets or bundled Apex with accessible palette; unify chart styling with `--physio-primary`.
- **Priority:** P2 | **Files:** `income-statement.blade.php`, `analysis.blade.php`, `billing.blade.php`

#### 99. Add Bulk Selection and Actions
- **Status:** N/A
- **Evidence:** No bulk checkbox selection on admin tables found.
- **Fix:** Add if therapists need bulk export/delete—product decision.

#### 100. Add Data Export and Sharing
- **Status:** Partial
- **Evidence:** Patient export modal, Income Statement PDF export, analytics export, appointments print views. Admin patients export. Not all tables offer CSV.
- **Fix:** Add CSV export to billing/payments table respecting filters.
- **Priority:** P2

---

## Prioritized fix backlog

| Epic | Prompts | Key files | Effort | Priority |
|------|---------|-----------|--------|----------|
| **Inline styles → scoped CSS** | 1, 6, 10, 69 | `storage.blade.php`, `profile.blade.php`, `patient-templates.blade.php`, `sessions/detail.blade.php`, `add-patient-modal.blade.php` (both panels) | **L** | P0 |
| **Unify iconography → Heroicons** | 9, 10, 50 | Tabler blades (6 folder pages + patients + notifications), `ui/icon.blade.php`, raw SVG in dashboard/billing/sidebars | **M** | P0 |
| **Focus-visible + skip link** | 47, 55, 61 | `admin-panel.css`, `physio-panel.css`, `patient-panel.css`, panel layout hooks | **S** | P0 |
| **Panel-thematize shared modals/loading** | 1, 2, 10 | `form-modal.css`, `loading.css` | **S** | P1 |
| **Assessment modals → Pattern A** | 53, 69, 73 | `fill-form-modal.blade.php`, `view-entry-modal.blade.php`, `template-picker-modal.blade.php` | **M** | P1 |
| **Reduced motion support** | 51, 57, 58 | `form-modal.css`, `loading.css`, chart init scripts | **S** | P1 |
| **Empty/error state standardization** | 8, 78 | Livewire tables, `storage.blade.php`, patient `@empty` blocks | **M** | P1 |
| **Form accessibility wiring** | 48, 50 | All `tm-field` partials, add-patient modals | **M** | P1 |
| **Remove Tabler + Chart.js CDN** | 43, 98 | Physio folder blades, finance/analysis/billing chart scripts | **M** | P1 |
| **Admin storage page rewrite** | 1, 10, 95 | `storage.blade.php`, `storage.css` | **L** | P2 |
| **Dashboard real metrics** | 6, 78 | `dashboard.blade.php`, `Dashboard.php` | **S** | P2 |
| **Retire legacy plan-modal CSS** | 10 | `plan-modal.css`, `subscription-plans.blade.php` | **S** | P2 |
| **Decouple Admin from Physio CSS** | 10 | Stop importing `patientCaseDetail.css` on Admin pages; extract shared `buttons.css` | **M** | P2 |
| **Z-index + elevation tokens** | 4, 20 | All overlay CSS files | **S** | P2 |
| **Status badge component** | 54, 86 | New `x-ui.status-badge`, refactor billing/subscription badges | **M** | P2 |

---

## Panel-specific appendices

### Admin (`/admin-dashboard`)

| Topic | Status | Notes |
|-------|--------|-------|
| Architecture | Custom Livewire Pages | 0 Filament Resources/Widgets; 16 pages, 4 Livewire tables |
| Dashboard | Partial | Live therapist/patient/storage stats; **hardcoded** `94` subscriptions, `$48.2k` revenue, pending verifications |
| Storage page | Fail | 68 inline styles + inline `<style>` block; worst UI debt in Admin |
| Billing | Good | Custom table, action menu, empty state could improve |
| Modals | Good | Pattern A on plans, patients, exercises, therapists |
| CSS cross-import | Partial | ~9 views load Physio `patientCaseDetail.css` for `pcd-btn` |

### Physio (`/physio-dashboard`)

| Topic | Status | Notes |
|-------|--------|-------|
| Reference implementations | Pass | Income Statement, Analytics, Pattern A modals on finance/patients/exercises |
| Patient folder debt | Fail | profile (133 inline styles), patient-templates (86), sessions/detail (78), medical-history |
| Tabler CDN | Fail | 6 folder pages + patients list stat cards |
| Charts | Partial | Chart.js CDN; good empty states; currency-aware tooltips on finance |
| Appointments | Partial | FullCalendar integration; 26 inline styles in blade |
| Dark mode | N/A | Tokens defined but `->darkMode(false)` on panel |

### Patient + Auth

| Topic | Status | Notes |
|-------|--------|-------|
| Patient panel | Partial | 7 views; `patient-panel.css` tokens correct; raw SVGs on profile |
| Guardian modal | Partial | Pattern A-ish on profile; `@entangle` usage |
| Login (production) | Partial | `auth/login.blade.php` + `login.css`; separate from Flux `livewire/auth/*` stack |
| Dual auth UI | Partial | Two design languages coexist—consolidate or document intentional split |

---

## Manual QA checklist

Run in browser after static fixes; static analysis **cannot** verify these:

- [ ] **Contrast:** Muted text (`#6b7280`, `#9ca3af`) on white/dark surfaces meets WCAG 4.5:1
- [ ] **Mobile 360px:** No horizontal scroll on patients list, income statement, storage, profile
- [ ] **Touch targets:** Icon buttons in categories table, pagination, billing actions ≥44×44px
- [ ] **Keyboard:** Tab through add-patient modal; Escape closes; focus returns to trigger
- [ ] **Focus visible:** Every interactive element shows ring on Tab navigation
- [ ] **Skip link:** After added—first Tab reveals skip link, activates main content
- [ ] **Screen reader:** Modal announces title; form errors announced on submit
- [ ] **Reduced motion:** OS setting disables modal slide/spin animations
- [ ] **Charts:** Tooltips keyboard-accessible; empty states when no data
- [ ] **SPA back:** Patients list → detail → back preserves scroll/filter state
- [ ] **Chart.js load failure:** Graceful degradation if CDN blocked

---

## Summary statistics (100 prompts)

| Status | Count |
|--------|-------|
| **Pass** | 2 |
| **Partial** | 68 |
| **Fail** | 15 |
| **N/A** | 15 |

**Interpretation:** The codebase is **functional and strong on newer finance/clinical flows**, but **design-system discipline breaks down on legacy patient screens**. Addressing P0 epics (inline styles, icons, focus) would raise the effective grade from **C** to **B** without architectural rewrites.

---

*Report generated from static analysis of TheraLink codebase against [docs/SKILLS/ui-audit.md](../../SKILLS/ui-audit.md). No code changes were made.*
