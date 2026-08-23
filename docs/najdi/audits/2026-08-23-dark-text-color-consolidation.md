# Physio Dark Text Color Consolidation Audit

Date: 2026-08-23
Scope: Physio panel dark theme text colors only. Read-only recon.

## Proposed fixed dark text set

Use the existing Stage A dark tokens as the approved set, with one small clarification:

| Role | Token | Current dark value | Recommendation |
|---|---|---:|---|
| Primary text | `--tl-panel-text` | `#f8fafc` | Keep. Use for headings, values, key labels, row text, primary card copy. |
| Secondary text | `--tl-panel-text-muted` | `#94a3b8` | Keep. Use for captions, helper text, table headers, supporting labels. |
| Soft / placeholder / disabled only | `--tl-panel-text-soft` | `#64748b` | Keep, but limit to placeholders, disabled copy, and truly de-emphasized text only. |

Notes:

- Existing `theme-tokens.css` already defines the dark set as `#f8fafc`, `#94a3b8`, `#64748b`. This is a good 3-color system and is better aligned with the current codebase than introducing a new `#5b6578`.
- Semantic colors are exempt from consolidation if they intentionally carry meaning and remain legible on dark surfaces:
  - success / positive accent: examples already in use include `#86efac`, `#6ee7b7`
  - danger / negative accent: examples already in use include `#fca5a5`, `#fecaca`
  - warning / amber accent: examples already in use include `#fcd34d`
  - link / accent blue: examples already in use include `#8ed0ff`, `#5ba4e0`, `#7ec8f0`
- The Analytics bug is not a “semantic color is bad in principle” issue. It is a missed dark override: light-theme literals like `#6b7280`, `#111827`, `#3b6d11`, `#a32d2d` still drive dark stat cards.

## Token baseline confirmation

From [public/css/filament/Physio/theme-tokens.css](/home/user/myproject/public/css/filament/Physio/theme-tokens.css:118):

- `--tl-panel-text: #f8fafc`
- `--tl-panel-text-muted: #94a3b8`
- `--tl-panel-text-soft: #64748b`

## Audit method

- Inspected all Physio CSS files containing `html[data-theme='dark']` or `.dark .fi-panel-physio`.
- Extracted dark-theme `color:` declarations from:
  - `public/css/filament/Physio/Pages/*.css`
  - `public/css/filament/Physio/Patient/*.css`
  - `public/css/filament/Physio/physio-panel.css`
  - `public/css/filament/Physio/theme-tokens.css`
  - `public/css/filament/shared/*.css`
  - `public/css/filament/form-modal.css`
- Checked Physio Blade files for inline `style="...color:..."`.

Important filter:

- Raw extraction also surfaced many non-text matches such as `border-color`, custom props like `--color-muted`, and container rules whose `color` is serving as a token carrier. Those should not be mechanically changed in Phase 2.
- The deviation list below is narrowed to actual text-facing declarations that do not already resolve to the proposed 3-token set.

## Analytics root cause

### Root cause

The Analytics page stat cards still rely on light-theme literals in the base selectors, and the dark override block never remaps them.

Relevant selectors in [public/css/filament/Physio/Pages/analytics.css](/home/user/myproject/public/css/filament/Physio/Pages/analytics.css:263):

- `.analytics-stat-label { color: #6b7280; }`
- `.analytics-stat-value { color: #111827; }`
- `.analytics-stat-trend--up { color: #3b6d11; }`
- `.analytics-stat-trend--down { color: #a32d2d; }`
- `.analytics-chart-empty__hint { color: #d1d5db; }`

Dark override block at [analytics.css](/home/user/myproject/public/css/filament/Physio/Pages/analytics.css:866) themes:

- page shell
- cards
- toolbar/filter groups
- table headers / hover rows

It does **not** override:

- `.analytics-stat-label`
- `.analytics-stat-value`
- `.analytics-stat-trend--up`
- `.analytics-stat-trend--down`
- `.analytics-chart-empty__hint`

### Effect

- “New patients” and “Sessions this year” labels stay on `#6b7280` instead of the approved secondary token.
- stat values stay on `#111827` instead of primary near-white.
- `+17` / `+66` deltas use `#3b6d11`, which is tuned for light surfaces and is too dark on the dark card.

### Mapping

- `.analytics-stat-label` -> secondary (`--tl-panel-text-muted`)
- `.analytics-stat-value` -> primary (`--tl-panel-text`)
- `.analytics-stat-trend--up` -> semantic success override for dark, not `#3b6d11`
- `.analytics-stat-trend--down` -> semantic danger override for dark, not `#a32d2d`
- `.analytics-chart-empty__hint` -> secondary, or primary if stronger emphasis is desired

## Deviation inventory

This list contains dark-theme text declarations that deviate from the approved 3-token set and should be mapped in Phase 2, plus intentional semantic/accent exceptions that should be checked for legibility but not collapsed into primary/secondary.

### Map to primary text

| File | Selector | Current value | Proposed map |
|---|---|---:|---|
| [analytics.css](/home/user/myproject/public/css/filament/Physio/Pages/analytics.css:275) | `.analytics-stat-value` | `#111827` | `--tl-panel-text` |
| [patientSessionDetail.css](/home/user/myproject/public/css/filament/Physio/Patient/patientSessionDetail.css:495) | `.psd-session-text-preview__body` | `#e2e8f0` | `--tl-panel-text` |
| [appointments.css](/home/user/myproject/public/css/filament/Physio/Pages/appointments.css:127) | `.appt-legends-btn` | `#e2e8f0` | `--tl-panel-text` |
| [appointments.css](/home/user/myproject/public/css/filament/Physio/Pages/appointments.css:401) | `.appt-legends-dialog .leg` | `#e2e8f0` | `--tl-panel-text` |
| [appointments.css](/home/user/myproject/public/css/filament/Physio/Pages/appointments.css:617) | `.appt-loc-badge` | `#e2e8f0` | `--tl-panel-text` |

Notes:

- `#f8fafc` occurrences already align with primary and do not need remapping.
- `#e2e8f0` / `#dbeafe` / `#cbd5e1` appear as near-white variants in several places. For consolidation, they should usually collapse to either primary or secondary instead of remaining custom intermediates.

### Map to secondary text

| File | Selector | Current value | Proposed map |
|---|---|---:|---|
| [analytics.css](/home/user/myproject/public/css/filament/Physio/Pages/analytics.css:269) | `.analytics-stat-label` | `#6b7280` | `--tl-panel-text-muted` |
| [analytics.css](/home/user/myproject/public/css/filament/Physio/Pages/analytics.css:263) | `.analytics-chart-empty__hint` | `#d1d5db` | `--tl-panel-text-muted` |
| [exercise-details.css](/home/user/myproject/public/css/filament/Physio/Pages/exercise-details.css:766) | `.exercise-details-gallery__file-kind` | `#cbd5e1` | `--tl-panel-text-muted` |
| [patientCaseDetail.css](/home/user/myproject/public/css/filament/Physio/Patient/patientCaseDetail.css:2087) | `.pcd-pain-slider__ticks` | `#94a3b8` | already matches secondary, keep |
| [patientDetails.css](/home/user/myproject/public/css/filament/Physio/Patient/patientDetails.css:675) | `.pp-folder-desc` | `#94a3b8` | already matches secondary, keep |
| [patientSessionDetail.css](/home/user/myproject/public/css/filament/Physio/Patient/patientSessionDetail.css:489) | `.psd-session-fact__view` | `#94a3b8` | already matches secondary, keep |

Notes:

- The three rows marked “already matches secondary” are not implementation changes; they are included here because they are literal values that happen to already match the proposed set and should be normalized to the token in a cleanup pass if desired.
- The only clear rogue in this group is `#6b7280` on Analytics labels and `#cbd5e1` on exercise detail file-kind copy.

### Map to soft / placeholder / disabled only

| File | Selector | Current value | Proposed map |
|---|---|---:|---|
| [patientDetails.css](/home/user/myproject/public/css/filament/Physio/Patient/patientDetails.css:671) | `.pp-folder-count--empty` | `#64748b` | `--tl-panel-text-soft` |
| [income-statement.css](/home/user/myproject/public/css/filament/Physio/Pages/income-statement.css:1402) | date/input placeholder rule | `var(--tl-panel-text-soft, #5b6578)` | keep token, remove fallback drift if consolidating |

### Semantic / accent text: exempt, but verify legibility

These should not be collapsed into the primary/secondary set, but several should be checked in Phase 2 for dark-surface contrast.

| File | Selector | Current value | Notes |
|---|---|---:|---|
| [analytics.css](/home/user/myproject/public/css/filament/Physio/Pages/analytics.css:289) | `.analytics-stat-trend--up` | `#3b6d11` | Too dark on dark cards. Replace with the dark success text used elsewhere, not primary/secondary. |
| [analytics.css](/home/user/myproject/public/css/filament/Physio/Pages/analytics.css:293) | `.analytics-stat-trend--down` | `#a32d2d` | Too dark on dark cards. Replace with the dark danger text used elsewhere. |
| [patientCaseDetail.css](/home/user/myproject/public/css/filament/Physio/Patient/patientCaseDetail.css:2082) | `.pcd-pain-slider__value` | `#6baed6` | Accent blue. Legible, but should probably reference an accent token instead of a page-local literal. |
| [patientCaseDetail.css](/home/user/myproject/public/css/filament/Physio/Patient/patientCaseDetail.css:2091) | `.pcd-pain-slider__ticks span.is-active` | `#6baed6` | Same as above. |
| [patientCaseDetail.css](/home/user/myproject/public/css/filament/Physio/Patient/patientCaseDetail.css:2420) | `.pcd-session-card--active` | `#1A6B9E` | Teal/blue from light theme. Candidate for dark accent token. |
| [income-statement.css](/home/user/myproject/public/css/filament/Physio/Pages/income-statement.css:1317) | `.is-categories-table__show-all` | `#5ba4e0` | Accent/link text. Fine conceptually; should use accent token instead of literal. |
| [income-statement.css](/home/user/myproject/public/css/filament/Physio/Pages/income-statement.css:1320) | `.is-categories-table__show-all:hover` | `#a8cce0` | Accent hover text. Token candidate. |
| [subscription.css](/home/user/myproject/public/css/filament/Physio/Pages/subscription.css:1568) | `.plans-view-mode__badge--promo` | `#8ed0ff` | Accent. Legible. |
| [subscription.css](/home/user/myproject/public/css/filament/Physio/Pages/subscription.css:1573) | `.plans-view-mode__whish-flash--info` | `#bbf7d0` | Semantic success. Legible. |
| [shared/breadcrumb.css](/home/user/myproject/public/css/filament/shared/breadcrumb.css:1) | breadcrumb hover | `#7ec8f0` | Accent/link. Legible. |
| [shared/notifications.css](/home/user/myproject/public/css/filament/shared/notifications.css:1866) | active neutral pill badge | `#8ed0ff` | Accent. Legible. |
| [appointments.css](/home/user/myproject/public/css/filament/Physio/Pages/appointments.css:89) | `.stat-icon.green` | `#6ee7b7` | Semantic success. |
| [appointments.css](/home/user/myproject/public/css/filament/Physio/Pages/appointments.css:90) | `.stat-icon.red` | `#fca5a5` | Semantic danger. |

## Inline Blade text colors

These bypass CSS token cleanup entirely and will need separate treatment in Phase 2 if the goal is truly consistent dark text.

### Live Physio UI holdovers

Mostly light-theme body/muted literals:

| File | Example current inline text color | Notes |
|---|---:|---|
| [resources/views/filament/physio/pages/finance/partials/category-delete-modal.blade.php](/home/user/myproject/resources/views/filament/physio/pages/finance/partials/category-delete-modal.blade.php:7) | `#374151` | Light-theme body text literal in modal body copy. |
| [resources/views/filament/physio/pages/finance/income-statement.blade.php](/home/user/myproject/resources/views/filament/physio/pages/finance/income-statement.blade.php:892) | `#374151` | Light-theme body copy in modal/notice content. |
| [resources/views/filament/physio/pages/partials/add-patient-modal.blade.php](/home/user/myproject/resources/views/filament/physio/pages/partials/add-patient-modal.blade.php:335) | `#6b7280` | Repeated muted labels in summary/help copy. |
| [resources/views/filament/physio/pages/partials/add-patient-modal.blade.php](/home/user/myproject/resources/views/filament/physio/pages/partials/add-patient-modal.blade.php:491) | `#6b7280` | Summary labels: Name / Phone / DOB / Gender / Email. |
| [resources/views/filament/physio/patients/livewire/case-session-panel.blade.php](/home/user/myproject/resources/views/filament/physio/patients/livewire/case-session-panel.blade.php:550) | `#374151` | Several table cells and destructive modal copy still hardcoded. |
| [resources/views/filament/physio/patients/cases/detail.blade.php](/home/user/myproject/resources/views/filament/physio/patients/cases/detail.blade.php:1136) | `#6b7280`, `#374151` | Delete-case modal copy and button text. |
| [resources/views/filament/physio/patients/folders/medical-history.blade.php](/home/user/myproject/resources/views/filament/physio/patients/folders/medical-history.blade.php:1146) | `#6b7280` | Document dates still inline. |
| [resources/views/filament/physio/patients/partials/cases-list-section.blade.php](/home/user/myproject/resources/views/filament/physio/patients/partials/cases-list-section.blade.php:100) | `#374151`, `#6b7280` | Table cells and empty-state copy. |
| [resources/views/filament/physio/patients/partials/close-case-modal.blade.php](/home/user/myproject/resources/views/filament/physio/patients/partials/close-case-modal.blade.php:20) | `#6b7280` | Modal helper copy. |

### Semantic inline colors

These are intentional, but still bypass tokens:

- required asterisks in [income-statement.blade.php](/home/user/myproject/resources/views/filament/physio/pages/finance/income-statement.blade.php:780) use `#dc2626`
- pain-color spans in [appointment-detail-modal.blade.php](/home/user/myproject/resources/views/filament/physio/pages/partials/appointment-detail-modal.blade.php:123) use runtime semantic colors
- success/warning callouts in [add-patient-modal.blade.php](/home/user/myproject/resources/views/filament/physio/pages/partials/add-patient-modal.blade.php:351) and [add-patient-modal.blade.php](/home/user/myproject/resources/views/filament/physio/pages/partials/add-patient-modal.blade.php:442) use green / amber literals

### Print / PDF views

These showed up in the scan but are likely out of scope for live dark theme:

- `appointments/week-print.blade.php`
- `appointments/month-print.blade.php`
- `appointments/day-print.blade.php`
- `appointments/partials/pdf-header.blade.php`

## Summary judgment

Most of the Physio dark theme is already converging on the right model:

- `--tl-panel-text`
- `--tl-panel-text-muted`
- `--tl-panel-text-soft`

The remaining inconsistency comes from three sources:

1. Missed dark overrides on page-level light-theme selectors, especially Analytics stat cards.
2. Literal near-whites / blue-grays such as `#e2e8f0`, `#cbd5e1`, `#d1d5db`, `#6b7280`, `#111827`.
3. Inline Blade `style="color:..."` usage in live Physio components.

## Stop gate recommendation

Before Phase 2, confirm:

- Primary: `--tl-panel-text` / `#f8fafc`
- Secondary: `--tl-panel-text-muted` / `#94a3b8`
- Soft only: `--tl-panel-text-soft` / `#64748b`

Then Phase 2 can be a mostly mechanical pass:

- map non-semantic literals to one of the 3 tokens
- replace dark-surface semantic text literals with the existing accessible dark semantic palette
- separately convert inline Blade text colors in live Physio components to CSS classes or token-backed inline vars

## Addendum: utility-class regression

Follow-up finding after the first implementation pass:

- The new shared helpers added in `physio-panel.css`:
  - `.physio-text-primary`
  - `.physio-text-secondary`
  - `.physio-text-soft`
- only set `color`, not `background`, so the regression was not caused by an explicit background rule in the utility definitions.
- The regression surface is the shared utility rollout itself: those classes were applied to a small set of live Blade nodes across 8 files, and removing that dependency is the safest fix because it eliminates any selector/cascade collision without touching the approved token palette.

Affected rollout scope confirmed in recon:

1. `resources/views/filament/physio/pages/finance/partials/category-delete-modal.blade.php`
2. `resources/views/filament/physio/pages/finance/income-statement.blade.php`
3. `resources/views/filament/physio/pages/partials/add-patient-modal.blade.php`
4. `resources/views/filament/physio/patients/livewire/case-session-panel.blade.php`
5. `resources/views/filament/physio/patients/cases/detail.blade.php`
6. `resources/views/filament/physio/patients/folders/medical-history.blade.php`
7. `resources/views/filament/physio/patients/partials/cases-list-section.blade.php`
8. `resources/views/filament/physio/patients/partials/close-case-modal.blade.php`

Recommended fix:

- remove the shared text utility definitions from `physio-panel.css`
- replace each usage with direct token-backed inline `color:` styles on the exact Blade element
- keep print/PDF views untouched
