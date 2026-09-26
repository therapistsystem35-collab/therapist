# Inline Styles Inventory — 63 Blade Files Baseline

**Date:** 2026-09-12  
**Source:** `docs/[01] Checkpoints/tech-stack-consistency-audit.md` (§7 UI consistency)  
**Total occurrences:** 432 matches across 63 files

---

## 1. Classification Overview

| Category | Description | File Count | Matches | Action |
|----------|-------------|------------|---------|--------|
| **A. DomPDF Print/Export Templates** | Print documents parsed by DomPDF; DomPDF cannot parse Tailwind v4 / modern CSS and requires static inline styles | 12 files | 53 | **Exempt (Do Not Touch)** |
| **B. Transactional HTML Emails** | Email clients (Gmail, Outlook) strip external CSS / `<style>` tags; inline CSS is mandatory | 1 file | 22 | **Exempt (Do Not Touch)** |
| **C. Dynamic Runtime & Cloak** | Dynamic calculations (`width: {{ $percent }}%`), `x-cloak` (`display: none;`), shell root CSS vars | Shared | ~20 | **Exempt (Allowed Invariant)** |
| **D. Actionable UI Debt** | Hardcoded presentation styling (`color`, `background`, `border`, `font-size`, `padding`, `display:flex/grid`) in UI components | 38 files | ~337 | **Phased Elimination into Tailwind / Tokens** |

---

## 2. Complete File-by-File Breakdown

### Category A: DomPDF Print/Export Templates (Exempt — 12 files / 53 matches)

DomPDF strictly requires inline styles and HTML table layout attributes. Modifying these to Tailwind classes breaks PDF document rendering.

| Matches | File Path | Scope |
|:-------:|-----------|-------|
| 15 | `resources/views/exports/patient-record.blade.php` | Full patient clinical record PDF export |
| 7 | `resources/views/filament/physio/appointments/week-print.blade.php` | Weekly appointment schedule PDF |
| 7 | `resources/views/filament/physio/appointments/month-print.blade.php` | Monthly appointment calendar PDF |
| 6 | `resources/views/filament/physio/appointments/day-print.blade.php` | Daily appointment schedule PDF |
| 6 | `resources/views/filament/physio/appointments/partials/pdf-header.blade.php` | Shared PDF clinic header branding |
| 6 | `resources/views/exports/patient-case-report.blade.php` | Patient clinical case summary PDF |
| 3 | `resources/views/exports/therapist-export-case-report.blade.php` | Exported case medical summary PDF |
| 2 | `resources/views/exports/income-statement-report.blade.php` | Financial income statement PDF |
| 2 | `resources/views/exports/case-report.blade.php` | Clinical case report PDF |
| 1 | `resources/views/exports/analytics-report.blade.php` | Practice analytics summary PDF |
| 1 | `resources/views/exports/patient-session-report.blade.php` | Single session workout report PDF |
| 1 | `resources/views/components/logo-loader.blade.php` | SVG loader animation keyframe inline fallback |

---

### Category B: Transactional HTML Emails (Exempt — 1 file / 22 matches)

| Matches | File Path | Scope |
|:-------:|-----------|-------|
| 22 | `resources/views/mail/contact-form-received.blade.php` | System notification email delivered to staff inbox |

---

### Category C & D: Actionable UI Debt (38 files / ~337 matches)

Ranked by debt volume for phased elimination:

#### Group 1: Storage & Quota Admin Surfaces (61 matches)
| Matches | File Path | Description of Inline Styles |
|:-------:|-----------|------------------------------|
| 59 | `resources/views/filament/admin/pages/storage.blade.php` | Hardcoded grid layouts, `#ffffff` card backgrounds, `#111827` text colors, `#e5e7eb` borders, table padding, and stat cards. *(Note: preserve the 2 dynamic progress bar `style="width:{{ min(100, $usedPercent) }}%;"`)* |
| 2 | `resources/views/filament/admin/TherapistPage/partials/therapist-quota-limits-section.blade.php` | Form input widths and custom borders |

#### Group 2: Add-Patient Modals (66 matches)
| Matches | File Path | Description of Inline Styles |
|:-------:|-----------|------------------------------|
| 36 | `resources/views/filament/physio/pages/partials/add-patient-modal.blade.php` | Search results list, avatar circular flexbox, status pill badges, duplicate warning banner, review summary rows |
| 30 | `resources/views/filament/admin/pages/partials/add-patient-modal.blade.php` | Identical duplicate styling as the Physio add-patient modal |

#### Group 3: Clinical Medical History & Cases Surfaces (80 matches)
| Matches | File Path | Description of Inline Styles |
|:-------:|-----------|------------------------------|
| 56 | `resources/views/filament/physio/patients/folders/medical-history.blade.php` | Section tabs, table cell paddings, empty state boxes, badge borders, flex alignments |
| 24 | `resources/views/filament/physio/patients/partials/cases-list-section.blade.php` | Case cards, status badges, progress tags, flex wraps |

#### Group 4: Clinical Modals & Patient Sub-Sections (46 matches)
| Matches | File Path | Description of Inline Styles |
|:-------:|-----------|------------------------------|
| 16 | `resources/views/filament/physio/patients/partials/medications-section.blade.php` | Medication list items, prescription badges, action buttons |
| 12 | `resources/views/filament/physio/patients/livewire/case-session-panel.blade.php` | Exercise list items, session tags, sets/reps grid |
| 12 | `resources/views/filament/physio/pages/analysis.blade.php` | Analysis charts container, metric stat cards |
| 6 | `resources/views/filament/physio/pages/finance/income-statement.blade.php` | Ledger category items, balance summary cards |

#### Group 5: Admin Management Pages & Form Fields (38 matches)
| Matches | File Path | Description of Inline Styles |
|:-------:|-----------|------------------------------|
| 14 | `resources/views/filament/admin/TherapistPage/therapist-details.blade.php` | Therapist plan status banner, profile detail grids |
| 13 | `resources/views/filament/admin/pages/patients.blade.php` | Patient record rows, avatar layout, table action buttons |
| 5 | `resources/views/filament/admin/pages/partials/subscription-plan-feature-gating-fields.blade.php` | Feature toggle checkbox rows |
| 4 | `resources/views/filament/admin/pages/partials/subscription-plan-edit-form-fields-alpine.blade.php` | Price input field alignment |
| 4 | `resources/views/filament/admin/pages/partials/subscription-plan-form-fields.blade.php` | Create plan modal form inputs |
| 3 | `resources/views/filament/admin/pages/subscription-plans.blade.php` | Comparison section container |
| 2 | `resources/views/filament/admin/TherapistPage/therapists.blade.php` | Therapist listing table columns |
| 2 | `resources/views/filament/admin/pages/partials/discount-form-fields.blade.php` | Discount percentage/amount toggle alignment |
| 1 | `resources/views/filament/admin/pages/partials/admin-exercise-form-fields.blade.php` | Image upload preview box |
| 1 | `resources/views/filament/admin/pages/partials/subscription-plan-billing-period-toggles.blade.php` | Billing cycle radio toggles |
| 1 | `resources/views/filament/admin/pages/partials/subscription-plan-extra-days-fields.blade.php` | Extra days input |
| 1 | `resources/views/filament/admin/pages/partials/admin-exercise-edit-form-fields-alpine.blade.php` | Edit exercise preview container |
| 1 | `resources/views/filament/admin/TherapistPage/EditTherapist.blade.php` | Edit therapist header spacing |

#### Group 6: Residual Shells, Auth, Briefing & Minor Modals (46 matches)
| Matches | File Path | Description of Inline Styles |
|:-------:|-----------|------------------------------|
| 7 | `resources/views/welcome.blade.php` | Public landing page hero and features |
| 5 | `resources/views/livewire/physio-daily-briefing.blade.php` | Daily briefing appointment cards and weather badge |
| 4 | `resources/views/components/laralcn/sidebar/index.blade.php` | Shell sidebar width CSS variables (preserve runtime CSS var) |
| 2 | `resources/views/filament/physio/pages/finance/partials/category-delete-modal.blade.php` | Confirm warning text |
| 2 | `resources/views/filament/physio/pages/partials/current-subscription-banner.blade.php` | Banner alert box |
| 2 | `resources/views/filament/physio/patients/profile.blade.php` | Profile header spacing |
| 2 | `resources/views/filament/physio/patients/partials/booking-appointment-form-modal.blade.php` | Time picker alignment |
| 2 | `resources/views/filament/physio/patients/partials/delete-patient-confirm-modal.blade.php` | Delete confirm text |
| 2 | `resources/views/filament/physio/patients/partials/delete-case-confirm-modal.blade.php` | Delete case confirm text |
| 2 | `resources/views/auth/activate-consumed.blade.php` | Consumed token alert card |
| 2 | `resources/views/auth/activate-expired.blade.php` | Expired token alert card |
| 1 | `resources/views/filament/physio/laralcn/shell-open.blade.php` | Root shell min-height |
| 1 | `resources/views/filament/physio/pages/settings.blade.php` | Settings tab divider |
| 1 | `resources/views/filament/physio/pages/templates.blade.php` | Template list spacing |
| 1 | `resources/views/filament/physio/pages/subscription.blade.php` | Subscription card spacing |
| 1 | `resources/views/filament/physio/pages/partials/analytics-chart-empty.blade.php` | Empty chart canvas height |
| 1 | `resources/views/filament/physio/pages/partials/appointment-form-modal.blade.php` | Modal input spacing |
| 1 | `resources/views/filament/physio/pages/partials/analytics-feature-lock.blade.php` | Feature lock banner |
| 1 | `resources/views/filament/physio/patients/partials/close-case-modal.blade.php` | Modal text color |
| 1 | `resources/views/filament/physio/patients/partials/export-modal.blade.php` | Modal file type selector |
| 1 | `resources/views/filament/physio/patients/partials/pain-map-thumbnail.blade.php` | Thumbnail canvas dimensions |
| 1 | `resources/views/filament/patient/laralcn/shell-open.blade.php` | Patient root shell min-height |
| 1 | `resources/views/filament/admin/laralcn/shell-open.blade.php` | Admin root shell min-height |
| 1 | `resources/views/components/action-message.blade.php` | `x-show` / `x-transition` inline opacity |
| 1 | `resources/views/components/laralcn/sidebar/menu-skeleton.blade.php` | Skeleton item width |
| 1 | `resources/views/components/laralcn/sidebar/provider.blade.php` | Shell provider CSS vars |
| 1 | `resources/views/components/loading/upload-progress.blade.php` | Dynamic progress width bar (`style="width: {{ ... }}%"`) |
