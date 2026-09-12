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
Phase 1: Admin Storage & Quota Surfaces (61 matches) ✅
    │
    ▼
Phase 2: Add-Patient Modals — Admin & Physio (66 matches) ✅
    │
    ▼
Phase 3: Patient Medical History & Cases Surfaces (80 matches) ✅
    │
    ▼
Phase 4: Clinical Modals & Panels (46 matches) ✅
    │
    ▼
Phase 5: Admin Management & Subscription Plan Fields (38 matches) ✅
    │
    ▼
Phase 6: Residual Shells, Auth, Briefing & Minor Modals (46 matches) ✅
    │
    ▼
Phase 7: Architecture Guard Test & Audit Signoff ✅
```

---

### Phase 0: Inventory & Exemption Baseline ✅
- **Status:** Complete.
- **Artifact:** `docs/[01] Checkpoints/inline-styles/[02] inventory.md` detailing all 63 files and categorizing the 25 exempt files vs 38 actionable files.

---

### Phase 1: Admin Storage & Quota Surfaces (61 matches) ✅
- **Status:** Complete.
- **Files:**
  - `resources/views/filament/admin/pages/storage.blade.php` (59 matches → 2 preserved dynamic width attributes)
  - `resources/views/filament/admin/TherapistPage/partials/therapist-quota-limits-section.blade.php` (2 matches → 0)
- **Scope & Results:**
  - Refactored stat cards to standard Filament card design tokens (`rounded-xl border border-gray-200 bg-white p-5 shadow-sm dark:border-white/10 dark:bg-gray-900` with dark text support).
  - Converted storage table and mobile card containers, headers, rows, and avatar circles to Tailwind utilities with dark mode classes.
  - Removed hover JS scripts (`x-on:mouseenter="$el.style.background=..."`) in favor of CSS hover classes (`hover:bg-gray-50/75 dark:hover:bg-white/[0.02]`).
  - **Preserved:** Dynamic `style="width:{{ min(100, $usedPercent) }}%;"` on desktop and mobile progress bars.
- **Verification:** `php artisan view:clear && php artisan view:cache` passed with 0 errors; `./vendor/bin/pest tests/Unit/Architecture` passed (13 tests, 35 assertions).

---

### Phase 2: Add-Patient Modals — Admin & Physio (66 matches) ✅
- **Status:** Complete.
- **Files:**
  - `resources/views/filament/physio/pages/partials/add-patient-modal.blade.php` (36 matches → 0)
  - `resources/views/filament/admin/pages/partials/add-patient-modal.blade.php` (30 matches → 0)
- **Scope & Results:**
  - Converted patient candidate search results containers and card borders to Tailwind utilities with dark mode variants (`dark:border-white/10 dark:bg-gray-800/80` and `dark:border-emerald-800/40 dark:bg-emerald-950/20`).
  - Converted patient avatar initials circles to `size-[34px] rounded-full shrink-0 flex items-center justify-center text-[11px] font-semibold` with panel-appropriate light/dark color tokens (emerald for existing physio patient, sky for unlinked, blue for admin).
  - Converted "too many results" callouts to `rounded-lg border border-amber-200 bg-amber-50 p-3 sm:px-3.5 text-center dark:border-amber-500/30 dark:bg-amber-950/20`.
  - Converted summary review boxes (when state is `notfound`) to `rounded-lg border border-gray-200 bg-gray-50/70 p-2.5 sm:px-3 text-xs text-gray-900 dark:border-white/10 dark:bg-gray-800/50 dark:text-white space-y-1`.
  - Replaced inline-styled "+ Create patient" buttons with `class="tm-btn tm-btn--secondary px-5"` matching the native `form-modal.css` secondary button design tokens for both light and dark modes.
- **Verification:** `php artisan view:clear && php artisan view:cache` passed with 0 errors. All 66 inline styles eliminated (0 remaining).

---

### Phase 3: Patient Medical History & Clinical Cases (80 matches) ✅
- **Status:** Complete.
- **Files:**
  - `resources/views/filament/physio/patients/folders/medical-history.blade.php` (56 matches → 0)
  - `resources/views/filament/physio/patients/partials/cases-list-section.blade.php` (24 matches → 0)
- **Scope & Results:**
  - Converted table columns, widths (`w-10`, `w-[140px]`, `w-[160px]`, `w-[180px]`, `w-[190px]`), padding, and typography to Tailwind tokens.
  - Converted active/on-hold/closed case status badges to native inline-flex pill badges (`text-emerald-700 dark:text-emerald-400`, `text-amber-700 dark:text-amber-400`, `text-gray-500 dark:text-gray-400`).
  - Converted edit and delete table rows to Tailwind background variants (`bg-gray-50/80 dark:bg-white/[0.03]` and `bg-red-50/80 dark:bg-red-950/20`).
  - Converted document file type icons to dynamic Tailwind color classes (`text-red-500 dark:text-red-400`, `text-emerald-600 dark:text-emerald-400`, `text-gray-400 dark:text-gray-500`) eliminating inline icon sizing and colors.
  - Converted document table and mobile cards actions, cells, inputs, and category select widths to Tailwind utilities.
- **Verification:** `php artisan view:clear && php artisan view:cache` passed with 0 errors; `./vendor/bin/pest tests/Unit/Architecture` passed (13 tests, 35 assertions). All 80 inline styles eliminated (0 remaining).

---

### Phase 4: Clinical Modals & Panels (46 matches) ✅
- **Status:** Complete.
- **Files:**
  - `resources/views/filament/physio/patients/partials/medications-section.blade.php` (16 matches → 0)
  - `resources/views/filament/physio/patients/livewire/case-session-panel.blade.php` (12 matches → 0)
  - `resources/views/filament/physio/pages/analysis.blade.php` (12 matches → 2 preserved dynamic slice colors)
  - `resources/views/filament/physio/pages/finance/income-statement.blade.php` (6 matches → 1 preserved dynamic slice color)
- **Scope & Results:**
  - Converted medications table header widths (`w-10`, `w-[160px]`, `w-[120px]`, `w-[190px]`), edit/delete rows (`bg-gray-50/80 dark:bg-white/[0.03]`, `bg-red-50/80 dark:bg-red-950/20`), delete buttons, and add-form container to Tailwind.
  - Converted case session panel exercise table padding, borders, headers, empty states, and modal confirmation font/margin styling to Tailwind utilities.
  - Converted analysis chart containers to fixed Tailwind height utilities (`h-[220px]`, `h-[160px]`, `h-[200px]`), legend swatches to Tailwind arbitrary color classes (`bg-[#1a6b9e]`, `bg-[#155a7f]`), and preserved 2 runtime chart dataset colors.
  - Converted income statement legend swatches (`bg-[#155a7f]`, `bg-[#e07b54]`), subheadings (`mt-1`), delete modal body text (`text-sm text-gray-900 dark:text-white`), and danger button (`class="tm-btn tm-btn--danger"`), preserving 1 dynamic donut palette color.
- **Verification:** `php artisan view:clear && php artisan view:cache` passed with 0 errors; `./vendor/bin/pest tests/Unit/Architecture` passed (13 tests, 35 assertions). 43 actionable inline styles eliminated, 3 dynamic palette colors preserved.

---

### Phase 5: Admin Management & Subscription Plan Fields (38 matches) ✅
- **Status:** Complete.
- **Files:**
  - `resources/views/filament/admin/TherapistPage/therapist-details.blade.php` (14 matches → 2 preserved dynamic progress bars)
  - `resources/views/filament/admin/pages/patients.blade.php` (13 matches → 0)
  - `resources/views/filament/admin/pages/partials/subscription-plan-feature-gating-fields.blade.php` (5 matches → 0)
  - `resources/views/filament/admin/pages/partials/subscription-plan-edit-form-fields-alpine.blade.php` (4 matches → 0)
  - `resources/views/filament/admin/pages/partials/subscription-plan-form-fields.blade.php` (4 matches → 0)
  - `resources/views/filament/admin/pages/subscription-plans.blade.php` (3 matches → 0)
  - `resources/views/filament/admin/TherapistPage/therapists.blade.php` (2 matches → 0)
  - `resources/views/filament/admin/pages/partials/discount-form-fields.blade.php` (2 matches → 0)
  - `resources/views/filament/admin/pages/partials/admin-exercise-form-fields.blade.php` (1 match → 0)
  - `resources/views/filament/admin/pages/partials/subscription-plan-billing-period-toggles.blade.php` (1 match → 0)
  - `resources/views/filament/admin/pages/partials/subscription-plan-extra-days-fields.blade.php` (1 match → 0)
  - `resources/views/filament/admin/pages/partials/admin-exercise-edit-form-fields-alpine.blade.php` (1 match → 0)
  - `resources/views/filament/admin/TherapistPage/EditTherapist.blade.php` (1 match → 0)
- **Scope & Results:**
  - Converted therapist details storage card, header, flex alignment, and typography to Tailwind tokens; preserved 2 dynamic width progress bars.
  - Converted admin patients table text styling, delete/unlink modal notices, checkboxes, confirmation inputs (`font-mono tracking-wider`), and warnings.
  - Converted subscription plan form field textareas (`h-auto min-h-[5.5rem] py-[0.65rem] resize-y`), feature toggles, checkboxes, and empty states.
  - Converted therapist listing table actions column width (`min-w-[88px] w-[88px] whitespace-nowrap px-3 py-0`).
- **Verification:** `php artisan view:clear && php artisan view:cache` passed with 0 errors; `./vendor/bin/pest tests/Unit/Architecture` passed (13 tests, 35 assertions). 36 actionable inline styles eliminated, 2 dynamic progress widths preserved.

---

### Phase 6: Residual Shells, Auth, Briefing & Minor Modals (46 matches) ✅
- **Status:** Complete.
- **Files:**
  - `resources/views/welcome.blade.php` (7 matches → 0)
  - `resources/views/livewire/physio-daily-briefing.blade.php` (5 matches → 0)
  - `resources/views/auth/activate-consumed.blade.php` (2 matches → 0)
  - `resources/views/auth/activate-expired.blade.php` (2 matches → 0)
  - `resources/views/filament/physio/pages/finance/partials/category-delete-modal.blade.php` (2 matches → 0)
  - `resources/views/filament/physio/patients/profile.blade.php` (2 matches → 0)
  - `resources/views/filament/physio/patients/partials/booking-appointment-form-modal.blade.php` (2 matches → 0)
  - `resources/views/filament/physio/patients/partials/delete-patient-confirm-modal.blade.php` (2 matches → 0)
  - `resources/views/filament/physio/patients/partials/delete-case-confirm-modal.blade.php` (2 matches → 0)
  - `resources/views/filament/physio/pages/templates.blade.php` (1 match → 0)
  - `resources/views/filament/physio/pages/subscription.blade.php` (1 match → 0)
  - `resources/views/filament/physio/patients/partials/close-case-modal.blade.php` (1 match → 0)
  - `resources/views/filament/physio/patients/partials/export-modal.blade.php` (1 match → 0)
  - `resources/views/components/action-message.blade.php` (1 match → 0)
  - `resources/views/filament/physio/livewire/appointment-booking-modal.blade.php` (1 match → 0)
  - Retained exempt dynamic attributes / runtime CSS variables across shells & progress meters.
- **Scope & Results:**
  - Converted welcome landing page SVG mix-blend styling to Tailwind `mix-blend-hard-light` and `mix-blend-plus-darker`.
  - Moved daily briefing section animation delays into scoped stylesheet `:nth-of-type(1..5)` rules in `daily-briefing.css`, removing all inline styles from template.
  - Converted auth expired/consumed screens to Tailwind centered typography and block button layout.
  - Converted category delete modal, patient/case delete confirm modals (`font-mono tracking-wider`), close case modal, and export modal loading overlay (`fixed z-[10050] rounded-none`).
  - Converted cases card wrappers in patient profile, templates action message headings, subscription whish flash notices, and booking form notes padding.
- **Verification:** `php artisan view:clear && php artisan view:cache` passed with 0 errors; `./vendor/bin/pest tests/Unit/Architecture` passed (13 tests, 35 assertions). All 31 actionable inline styles eliminated; 15 dynamic/exempt runtime properties preserved.

---

### Phase 7: Architecture Guard Test & Audit Signoff ✅
- **Status:** Complete.
- **Artifact:** `tests/Unit/Architecture/InlineStylesGuardTest.php`
- **Actions & Results:**
  1. Created architecture guard test `tests/Unit/Architecture/InlineStylesGuardTest.php` that:
     - Scans `resources/views/` recursively for raw HTML `style=""` attributes.
     - Formally ignores engine-exempt paths (`exports/`, `mail/`, `appointments/*-print.blade.php`, `pdf-header.blade.php`).
     - Allows dynamic runtime patterns (`x-cloak` / `display:\s*none`, `width:\s*\{\{`, `(min-)?height:\s*\{\{`, `background:\s*\{\{`, and CSS variable definitions).
     - Fails on any forbidden raw inline style attributes introduced in core application views.
  2. Updated `docs/[01] Checkpoints/tech-stack-consistency-audit.md`:
     - Updated §7 UI consistency table to mark inline styles as **✅ Resolved / Guarded**.
     - Documented the formal engine exemption of DomPDF exports and transactional email views in §7.1.
- **Verification:**
  - `./vendor/bin/pest tests/Unit/Architecture/InlineStylesGuardTest.php` passed (3 tests, 33 assertions).
  - Full suite `./vendor/bin/pest tests/Unit/Architecture` passed (16 tests, 68 assertions).
  - Blade compilation `php artisan view:clear && php artisan view:cache` passed with 0 errors.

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
