# Phased Plan — Inline Styles Remediation (Native Tailwind & Design Tokens)

**Date:** 2026-09-12  
**Source:** `docs/[01] Checkpoints/tech-stack-consistency-audit.md` (§7 UI consistency)  
**Rules Reference:** `.cursor/rules/filament-design.mdc` ("❌ Inline `style=\"\"` attributes")  
**Inventory Reference:** `docs/[01] Checkpoints/inline-styles/[02] inventory.md`  
**Scope:** 63 Blade files (432 occurrences of `style=`)  

---

## 0. Executive Summary & Problem Definition

The project's design standards (`.cursor/rules/filament-design.mdc`) explicitly forbid raw inline styles:
> ❌ **Forbidden:** Inline `style=""` attributes  
> ✅ **Stack:** Tailwind CSS utility classes + scoped CSS in `public/css/filament/` + CSS variables for theming.

An automated audit found `style=` in **63 Blade files** (432 occurrences). However, a deep architectural inspection reveals two distinct worlds:

1. **Exempt Engine Requirements (25 files / 75 matches):**
   - **12 DomPDF templates (53 matches):** DomPDF strictly requires inline styles and HTML table formatting; modern Tailwind or CSS variables break PDF rendering.
   - **1 Transactional Email template (22 matches):** Major email clients (Gmail, Outlook) strip external stylesheets and `<style>` blocks.
   - **Dynamic Runtime Styles (~20 matches):** Dynamic percentage bars (`style="width: {{ $percent }}%;"`), Alpine `x-cloak` flicker guards (`style="display: none;"`), and shell layout CSS variables.
2. **Actionable UI Debt (38 files / ~337 matches):**
   - Legacy markup carrying hardcoded `#ffffff` backgrounds, `#111827` text colors, `#e5e7eb` borders, and pixel paddings.
   - **Critical drawback:** These hardcoded hex colors break Dark Mode, creating visual glitches and unreadable text when dark theme is active.

**The Top 4 Files account for >60% of all UI debt:**
- `resources/views/filament/admin/pages/storage.blade.php` (59 matches)
- `resources/views/filament/physio/patients/folders/medical-history.blade.php` (56 matches)
- `resources/views/filament/physio/pages/partials/add-patient-modal.blade.php` (36 matches)
- `resources/views/filament/admin/pages/partials/add-patient-modal.blade.php` (30 matches)

---

## 1. Safety Principles & Execution Rules

1. **One phase per change:** Never batch all 38 files into one massive diff. Proceed incrementally by functional area.
2. **Never touch DomPDF or Email views:** PDF exports and email templates must remain strictly exempt.
3. **Preserve dynamic runtime values:** Do not convert `style="width: {{ $percent }}%;"` to arbitrary Tailwind classes; runtime percentages must stay as inline styles.
4. **Preserve `x-cloak` guards:** `style="display: none;"` on Alpine components must remain intact to prevent visual flash on load.
5. **Always provide Dark Mode equivalents:** Every `bg-white` must pair with `dark:bg-gray-900` or `dark:bg-white/5`. Every `text-gray-900` must pair with `dark:text-white`. Every `border-gray-200` must pair with `dark:border-white/10`.
6. **No CSS file bloat:** Use Tailwind utility classes directly in Blade; do not invent new ad-hoc classes or use `@apply` in PHP.
7. **Compilation check after every phase:** Run `php artisan view:cache` to guarantee zero syntax or Blade parsing regressions.

---

## 2. Design Token Translation Matrix

When converting inline styles, strictly follow these TheraLink design tokens from `filament-design.mdc`:

| Inline Style Pattern | Tailwind Utility Equivalent | Dark Mode Pair |
|----------------------|-----------------------------|----------------|
| `background: #ffffff;` | `bg-white` | `dark:bg-gray-900` |
| `background: #f9fafb;` | `bg-gray-50` | `dark:bg-white/5` |
| `color: #111827;` | `text-gray-900` | `dark:text-white` |
| `color: #374151;` | `text-gray-700` | `dark:text-gray-200` |
| `color: #6b7280;` | `text-gray-500` | `dark:text-gray-400` |
| `color: #9ca3af;` | `text-gray-400` | `dark:text-gray-500` |
| `border: 1px solid #e5e7eb;` | `border border-gray-200` | `dark:border-white/10` |
| `border-radius: 12px;` | `rounded-xl` | — |
| `border-radius: 8px;` | `rounded-lg` | — |
| `border-radius: 50%;` | `rounded-full` | — |
| `display: flex; align-items: center;` | `flex items-center` | — |
| `display: grid; grid-template-columns: repeat(3, 1fr);` | `grid grid-cols-1 md:grid-cols-3` | — |
| `font-size: 11px; text-transform: uppercase;` | `text-xs font-semibold uppercase tracking-wider` | — |
| `font-size: 24px; font-weight: 700;` | `text-2xl font-bold tracking-tight` | — |
| `padding: 20px;` | `p-5` | — |

---

## 3. Phased Implementation Roadmap

```
Phase 0: Inventory & Exemption Baseline ✅
    │
    ▼
Phase 1: Admin Storage & Quota Surfaces (61 matches)
    │
    ▼
Phase 2: Add-Patient Modals — Admin & Physio (66 matches)
    │
    ▼
Phase 3: Patient Medical History & Cases Surfaces (80 matches)
    │
    ▼
Phase 4: Clinical Modals & Panels (46 matches)
    │
    ▼
Phase 5: Admin Management & Subscription Plan Fields (38 matches)
    │
    ▼
Phase 6: Residual Shells, Auth, Briefing & Minor Modals (46 matches)
    │
    ▼
Phase 7: Architecture Guard Test & Audit Signoff
```

---

### Phase 0: Inventory & Exemption Baseline ✅
- **Status:** Complete.
- **Artifact:** `docs/[01] Checkpoints/inline-styles/[02] inventory.md` detailing all 63 files and categorizing the 25 exempt files vs 38 actionable files.

---

### Phase 1: Admin Storage & Quota Surfaces (61 matches)
- **Files:**
  - `resources/views/filament/admin/pages/storage.blade.php` (59 matches)
  - `resources/views/filament/admin/TherapistPage/partials/therapist-quota-limits-section.blade.php` (2 matches)
- **Scope:**
  - Refactor stat cards to standard Filament card tokens (`rounded-2xl border border-gray-200 bg-white p-5 shadow-sm dark:border-white/10 dark:bg-gray-900`).
  - Convert storage table headers, rows, and avatar circles to Tailwind utilities.
  - **Preserve:** `style="width:{{ min(100, $usedPercent) }}%;"` on progress bars.
- **Verification:** `php artisan view:cache`, inspect Admin → Storage page in light and dark mode.

---

### Phase 2: Add-Patient Modals — Admin & Physio (66 matches)
- **Files:**
  - `resources/views/filament/physio/pages/partials/add-patient-modal.blade.php` (36 matches)
  - `resources/views/filament/admin/pages/partials/add-patient-modal.blade.php` (30 matches)
- **Scope:**
  - Convert duplicate patient search result items (`border`, `border-radius`, `font-size`, `color`) to clean Tailwind classes.
  - Convert existing patient avatar circles to `size-9 rounded-full bg-gray-100 dark:bg-white/10`.
  - Convert review summary table rows to standard flex/grid with `text-sm text-gray-500 dark:text-gray-400`.
- **Verification:** Open Add Patient modal in Physio and Admin, test duplicate patient search dropdown.

---

### Phase 3: Patient Medical History & Clinical Cases (80 matches)
- **Files:**
  - `resources/views/filament/physio/patients/folders/medical-history.blade.php` (56 matches)
  - `resources/views/filament/physio/patients/partials/cases-list-section.blade.php` (24 matches)
- **Scope:**
  - Convert section header tabs and container boxes to Tailwind tokens.
  - Convert record listing items, empty states, and status badges to native tokens.
  - Clean up cases list cards and action button flexwraps.
- **Verification:** Navigate to Patient Folder → Medical History and Patient Case Detail.

---

### Phase 4: Clinical Modals & Panels (46 matches)
- **Files:**
  - `resources/views/filament/physio/patients/partials/medications-section.blade.php` (16 matches)
  - `resources/views/filament/physio/patients/livewire/case-session-panel.blade.php` (12 matches)
  - `resources/views/filament/physio/pages/analysis.blade.php` (12 matches)
  - `resources/views/filament/physio/pages/finance/income-statement.blade.php` (6 matches)
- **Scope:**
  - Convert prescription list items and action buttons.
  - Convert exercise items and sets/reps grid in the case session panel.
  - Refactor analysis chart containers and income statement category ledger items.
- **Verification:** Test exercise prescription in case session, verify analysis charts display.

---

### Phase 5: Admin Management & Subscription Plan Fields (38 matches)
- **Files:**
  - `resources/views/filament/admin/TherapistPage/therapist-details.blade.php` (14 matches)
  - `resources/views/filament/admin/pages/patients.blade.php` (13 matches)
  - `resources/views/filament/admin/pages/partials/subscription-plan-feature-gating-fields.blade.php` (5 matches)
  - `resources/views/filament/admin/pages/partials/subscription-plan-edit-form-fields-alpine.blade.php` (4 matches)
  - `resources/views/filament/admin/pages/partials/subscription-plan-form-fields.blade.php` (4 matches)
  - `resources/views/filament/admin/pages/subscription-plans.blade.php` (3 matches)
  - Sibling form field partials (discount, extra days, etc.)
- **Scope:**
  - Convert therapist details profile cards and admin patients table cells.
  - Clean up subscription plan modal form field flex wraps and input alignments.
- **Verification:** Test Admin → Therapists → Detail and Subscription Plans edit modal.

---

### Phase 6: Residual Shells, Auth, Briefing & Minor Modals (46 matches)
- **Files:**
  - `resources/views/welcome.blade.php` (7 matches)
  - `resources/views/livewire/physio-daily-briefing.blade.php` (5 matches)
  - Auth pages (`activate-consumed.blade.php`, `activate-expired.blade.php`)
  - Partials & confirmation modals (1-2 matches each)
- **Scope:**
  - Convert landing page hero styling and daily briefing card spacing.
  - Convert auth token expiration alert boxes to standard alert tokens.
  - Retain runtime CSS variables in shell roots (`style="--sidebar-width: 16rem;"`).
- **Verification:** Visit public welcome page, daily briefing on physio dashboard, and auth token screens.

---

### Phase 7: Architecture Guard Test & Audit Signoff
- **Actions:**
  1. Create an architecture test: `tests/Unit/Architecture/InlineStylesGuardTest.php` that:
     - Scans `resources/views/`.
     - Ignores exempt paths (`exports/`, `mail/`, `appointments/*-print.blade.php`, `pdf-header.blade.php`).
     - Ignores allowed dynamic patterns (`x-cloak`, `style="display:\s*none`, `style="width:\s*\{\{`).
     - Fails if new raw inline styling is introduced into core application views.
  2. Update `docs/[01] Checkpoints/tech-stack-consistency-audit.md`:
     - Update §7 UI consistency table to mark inline styles as **✅ Resolved / Guarded**.
     - Document the formal exemption of DomPDF and transactional email views.

---

## 4. Verification & Testing Checklist

For every phase:
```bash
# 1. Verify Blade syntax and template compilation
php artisan view:cache
php artisan view:clear

# 2. Syntax check modified files
php -l <modified-file>

# 3. Run architecture tests
./vendor/bin/pest tests/Unit/Architecture

# 4. Run Feature tests for touched screens
./vendor/bin/pest tests/Feature/Filament/<Panel>/<Page>Test.php
```
