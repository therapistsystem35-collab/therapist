# CSS load order — per panel and per page

**Phase 0.1 · Source of truth for `resources/js/spa/styles/*.css` and per-page CSS imports.**
Read from code on `play`, 2026-11-01. All `public/…` paths are served at `/…`, so `public/css/filament/form-modal.css` is `/css/filament/form-modal.css`.

**Rule for React:** import the same files **in the same order**. The cascade depends on it (later files override earlier ones).

---

## 1. How CSS reaches a page today

The `<head>` of every panel page (see `shells.md` §1.2) loads CSS in 5 layers:

| # | Layer | Where it comes from |
|---|---|---|
| 1 | Critical inline CSS | HEAD_START: `filament/shared/css-gate-critical` (inlines `css/filament/page-loader.css` + FOUC rule), Physio/Patient `theme-bootstrap` (theme variables) |
| 2 | Filament theme | `@filamentStyles` → `css/filament/filament/app.css` (≈600 KB, all `fi-*` classes) |
| 3 | Font | `css/filament/shared/manrope.css` + `:root { --font-family: 'Manrope' }` |
| 4 | Page CSS pushed by the page Blade | `@push('styles')` `<link>`s → `@stack('styles')` (45 Blade files do this) |
| 5 | Panel styles + registry bundles | STYLES_AFTER → `filament/{panel}/styles.blade.php`, then the `*StyleRegistry` bundles (as `<link data-tl-css-defer>`) |

> Note: page CSS (layer 4) loads **before** panel CSS (layer 5) today, so when a page rule and a panel rule have equal specificity, the panel rule wins. React must keep that order: panel stylesheets after page stylesheets. Simplest way: the shell imports the panel list, and each page's CSS is imported with a lower cascade layer, or the page component is checked side by side and fixed where it differs.

The Tailwind entry `resources/css/filament-panel.css` (built by Vite) contains: `@import 'tailwindcss' source(none)`, `laralcn-tokens.css` (shadcn-style OKLCH tokens: `--background`, `--primary`, `--sidebar`, …), `laralcn-collapsible.css`, `@source` globs over `resources/views/filament`, `components/{laralcn,loading,ui,physio}`, `livewire`, `app/Filament`, a `dark` custom variant (`.dark`), and `@theme { --font-sans: Manrope … }`.
**React:** add `@source '../js/spa';` (or the SPA folder) so utilities used only in TSX are generated.

---

## 2. Admin — panel-wide order (`filament/admin/styles.blade.php`)

```
css/filament/shared/breadcrumb.css
css/filament/shared/panel-page-search.css
css/filament/shared/nationality-select.css
css/filament/shared/animated-cover.css
css/filament/shared/exercises-library.css
css/filament/shared/dashboard-brand-logo.css
css/filament/shared/laralcn-sidebar-account.css
css/filament/Admin/admin-panel.css
css/filament/shared/pagination-footer.css
css/filament/shared/empty-state.css
resources/css/filament-panel.css            (Vite: Tailwind + laralcn tokens)
css/filament/Admin/laralcn-sidebar.css
css/filament/shared/scrollbar.css
css/filament/loading.css                    (page-loader.css is inlined, not linked)
css/filament/shared/filament-toast.css
── AdminStyleRegistry bundles (per page, see §2.1) ──
```

### 2.1 `App\Filament\Admin\Support\AdminStyleRegistry`

| Bundle | File |
|---|---|
| dashboard | `css/filament/Admin/Pages/admin-dashboard.css` |
| pcd | `css/filament/Physio/physio-pcd-components.css` (shared buttons/cards, "PCD" = patient-case-detail components) |
| modals | `css/filament/form-modal.css` |
| blog | `css/filament/Admin/Pages/blog.css` |

| Pages | Bundles |
|---|---|
| Dashboard, Therapists, TherapistDetails, Patients, PatientDetail, SubscriptionPlans, SubscriptionPlansViewMode, Billing | dashboard + pcd + modals |
| Blog Resources (any `App\Filament\Admin\Resources\Blog*`) | pcd + modals + blog |
| Everything else | pcd + modals |

Admin scripts by page: `AdminScriptRegistry::needsExerciseScripts()` (exercise list/detail JS in HEAD) and `needsTherapistCreateScript()` (therapist create form JS) — see `scripts.md`.

---

## 3. Physio — panel-wide order (`filament/physio/styles.blade.php`)

```
css/filament/shared/breadcrumb.css
css/filament/shared/panel-page-search.css
css/filament/shared/nationality-select.css
css/filament/shared/animated-cover.css
css/filament/shared/exercises-library.css
css/filament/shared/dashboard-brand-logo.css
css/filament/shared/laralcn-sidebar-account.css
css/filament/Physio/theme-tokens.css
css/filament/Physio/physio-panel.css
css/filament/shared/pagination-footer.css
css/filament/shared/empty-state.css
resources/css/filament-panel.css            (Vite)
css/filament/Physio/laralcn-sidebar.css
css/filament/shared/scrollbar.css
css/filament/loading.css
css/filament/shared/filament-toast.css
── PhysioStyleRegistry (always first) ──
css/filament/Physio/daily-briefing.css
── bundles per page (§3.1) ──
css/filament/form-modal.css                 (every page — global modals need it; deduped with array_unique, so on
                                            patient pages mobile-flow / case CSS come AFTER it)
[+ css/filament/Physio/Patient/case-agent-brief.css when bundle case-full]
```

### 3.1 `App\Filament\Physio\Support\PhysioStyleRegistry`

| Bundle | File |
|---|---|
| dashboard | `css/filament/Physio/Pages/dashboard.css` |
| pcd | `css/filament/Physio/physio-pcd-components.css` |
| modals | `css/filament/form-modal.css` |
| mobile-flow | `css/filament/Physio/Patient/mobile-flow.css` |
| case-full | `css/filament/Physio/Patient/patientCaseDetail.css` (+ `case-agent-brief.css`) |

| Pages | Bundles |
|---|---|
| Dashboard | dashboard |
| Analysis | pcd |
| PatientsList, PatientProfile, PatientCases, PatientSubjectiveInfo, PatientMedicalHistory, PatientAppointmentsChain | pcd + modals + mobile-flow |
| PatientCaseDetail, PatientCaseDocuments, PatientSessionDetail | pcd + modals + mobile-flow + case-full |
| Appointments, Settings, Exercises, ExerciseDetails, TemplatesList, Subscription, IncomeStatement, EditTemplate, Notifications | pcd + modals |
| default | pcd + modals |

---

## 4. Patient — panel-wide order (`filament/patient/styles.blade.php`)

No style registry; page CSS comes only from `@push('styles')`.

```
css/filament/shared/dashboard-brand-logo.css
css/filament/shared/laralcn-sidebar-account.css
css/filament/shared/breadcrumb.css
css/filament/shared/panel-page-search.css
css/filament/shared/nationality-select.css
css/filament/Patient/patient-panel.css
css/filament/form-modal.css                 (kept in head)
css/filament/shared/pagination-footer.css
css/filament/shared/empty-state.css
resources/css/filament-panel.css            (Vite)
css/filament/Patient/laralcn-sidebar.css
css/filament/Patient/treatment-experience.css
css/filament/shared/scrollbar.css
css/filament/loading.css
css/filament/shared/filament-toast.css
```

---

## 5. Page CSS pushed by each page Blade (layer 4)

Only the page's top-level view is listed. Partials and Livewire children may push more; each page spec lists its full set.

### Admin
| Page | View | Page CSS |
|---|---|---|
| Admins | `filament/admin/pages/admins` | `Admin/Pages/admins.css` |
| AiUsage | `…/ai-usage` | `Admin/Pages/ai-usage.css` |
| Analytics | `…/analytics` | — |
| Billing | `…/billing` | `Admin/Pages/billing.css` |
| CaseBriefLimits | `…/ai-brief-limits` | `Admin/Pages/ai-brief-limits.css`, `form-modal.css` |
| CompanyExpenses | `…/company-expenses` | `Admin/Pages/company-expenses.css`, `form-modal.css` |
| ContactSubmissions | `…/contact-submissions` | `Admin/Pages/contact-submissions.css` |
| Dashboard | `…/dashboard` | — (bundle `admin-dashboard.css`) |
| ExerciseDetails | `…/exercise-details` | `Admin/Pages/admin-exercise-details.css`, `Admin/Pages/exercises.css`, `Admin/Pages/plan-details.css`, `Admin/Pages/subscription-plans.css` |
| ExerciseLibraryImport | `…/exercise-library-import` | — |
| Exercises | `…/exercises` | `Admin/Pages/exercises.css` |
| Leads | `…/leads` | `Admin/Pages/leads.css`, `form-modal.css` |
| Notifications | `filament/shared/pages/notifications` | `form-modal.css`, `shared/notifications.css` |
| PatientDetail | `…/patient-detail` | `Admin/Pages/patient-detail.css` |
| Patients | `…/patients` | `Admin/Pages/patients.css` |
| PlanDetails | `…/plan-details` | `Admin/Pages/plan-details.css`, `Admin/Pages/subscription-plans.css` |
| Seeds | `…/seeds` | `Admin/Pages/seeds.css` |
| Storage | `…/storage` | `Admin/Pages/storage.css` |
| SubscriptionPlans | `…/subscription-plans` | `Admin/Pages/subscription-plans.css` |
| SubscriptionPlansViewMode | `…/subscription-plans-view-mode` | `Admin/Pages/subscription-plans-view-mode.css` |
| SystemActivity | `…/system-activity` | `Admin/Pages/system-activity.css` |
| SystemErrors | `…/system-errors` | `Admin/Pages/system-errors.css` (+ `css/errors.css`) |
| SystemSettings | `…/settings` | — |
| Templates | `…/templates` | `Admin/Pages/templates.css` |
| TherapistDetails | `filament/admin/TherapistPage/therapist-details` | `Admin/Pages/plan-details.css`, `Admin/Pages/therapist-details.css`, `Admin/Pages/therapists.css` |
| Therapists | `filament/admin/TherapistPage/therapists` | `Admin/Pages/therapists.css` |
| WhishPay | `…/whish-pay` | `Admin/Pages/whish-pay.css` |
| Blog Resources | Filament Resource views | bundle `blog.css` |

### Physio
| Page | View | Page CSS |
|---|---|---|
| Analysis | `filament/physio/pages/analysis` | `Physio/Pages/analytics.css`, `Physio/Pages/appointments.css`, `modal-overlay.css` |
| Appointments | `…/appointments` | `Physio/Pages/appointments-fullcalendar.css`, `Physio/Pages/appointments.css`, `Physio/Pages/booking-requests.css` |
| Dashboard | `…/dashboard` | — (bundle `dashboard.css`) |
| ExerciseDetails | `…/exercise-details` | `Physio/Pages/exercise-details.css`, `Physio/Pages/exercises.css` |
| Exercises | `…/exercises` | `Physio/Pages/exercises.css` |
| IncomeStatement | `…/finance/income-statement` | `Physio/Pages/income-statement.css` |
| Notifications | `filament/shared/pages/notifications` | `form-modal.css`, `shared/notifications.css` |
| PatientsList | `…/patients` | `Physio/Pages/patients.css` |
| Settings | `…/settings` | `Physio/Pages/booking-settings.css`, `Physio/Pages/income-statement.css`, `Physio/Pages/settings.css`, `form-modal.css` |
| Subscription | `…/subscription` | `Physio/Pages/subscription.css` |
| TemplatesList | `…/templates` | `Physio/Pages/templates.css` |
| PatientAppointmentsChain | `filament/physio/patients/folders/appointments-chain` | `Physio/Pages/appointments.css`, `Physio/Patient/patientAppointmentsChain.css`, `Physio/Patient/patientDetails.css`, `modal-overlay.css` |
| PatientCaseDetail | `filament/physio/patients/cases/detail` | `Physio/Pages/exercises.css`, `Physio/Patient/assigned-templates.css`, `Physio/Patient/painMap.css`, `Physio/Patient/patientSessionDetail.css`, `Physio/Patient/template-fillout.css`, `modal-overlay.css` |
| PatientCaseDocuments | `…/cases/documents` | — (bundles only) |
| PatientCases | `…/cases/index` | — (bundles only) |
| PatientMedicalHistory | `…/folders/medical-history` | `Physio/Patient/patientMedicalHistory.css` |
| PatientProfile | `…/patients/profile` | `Physio/Pages/patients.css`, `Physio/Patient/patientCase.css`, `Physio/Patient/patientDetails.css`, `modal-overlay.css` |
| PatientSessionDetail | `…/sessions/redirect` | — (redirect view; see its spec) |
| PatientSubjectiveInfo | `…/folders/subjective-info` | `Physio/Pages/appointments.css`, `Physio/Pages/patients.css`, `Physio/Patient/patientDetails.css`, `Physio/Patient/patientSubjectiveInfo.css`, `modal-overlay.css` |
| EditTemplate | `filament/physio/templates/edit-template` | `Physio/Pages/surveyjs-physio.css`, `Physio/Pages/templates.css`, `Physio/Patient/template-fillout.css` |

Patient-file-only helper: `filament/physio/patients/_responsive-utils.blade.php` → `Physio/Patient/responsive-utils.css`.
Print views (stay Blade): `Physio/appointments-day-print.css`, `Physio/appointments-week-print.css`.

### Patient
| Page | View | Page CSS |
|---|---|---|
| BookAppointment | `filament/patient/pages/book-appointment` | `Patient/Pages/book-appointment.css` |
| CaseDetail | `…/case-detail` | `Patient/Pages/case-detail.css`, `Patient/Pages/dark-overrides.css` |
| Notifications | `filament/shared/pages/notifications` | `form-modal.css`, `shared/notifications.css` |
| Profile | `…/profile` | `Patient/Pages/profile.css`, `Patient/Pages/dark-overrides.css` |
| Reports (Home) | `…/reports` | `Patient/Pages/reports.css`, `Patient/Pages/dark-overrides.css` |
| TherapistDetail | `…/therapist-detail` | `Patient/Pages/therapist-detail.css`, `Patient/Pages/dark-overrides.css` |

---

## 6. Outside the panels

| Area | CSS | JS |
|---|---|---|
| Login (`auth/login`) | `css/login.css` (imports `manrope.css`) + `css/filament/loading.css` + `page-loader.css` | `js/login.js` |
| Other auth pages (`auth/*`) | `css/login.css` | `js/auth-submit.js` (OTP, verify email, confirm password) |
| Booking flow (`booking/layout`) | Vite `resources/css/booking-public.css` (Tailwind, `source(none)`) | Vite `resources/js/booking-public.js`, `js/filament/public/public-nav.js` |
| Appointment links (`appointment-links/show`) | Vite `resources/css/booking-public.css` | — |
| Exercise share (`public/exercise-share`) | Vite `resources/css/public-exercise-share.css` | — |
| Home (`public/home`) | `css/filament/public/home.css`, `css/filament/public/waiting-list.css`, `css/public-home.css` | `js/public-home.js` |
| About | `css/filament/public/home.css`, `css/filament/public/about.css` | `js/filament/public/about-connection-map.js` |
| Contact | `css/filament/public/home.css`, `css/filament/public/contact.css`, `css/public/contact-phone-picker.css` | `js/filament/public/contact.js` |
| Policies | `css/filament/public/home.css`, `css/filament/public/policies.css` | — |
| Blog (`layouts/blog`) | `css/filament/public/home.css`, `css/filament/public/blog.css` | `js/blog.js` |
| Error pages (`errors/layout`: 401, 402, 403, 404, 419, 429, 500, 503) | `css/errors.css` (imports `manrope.css`) | — |

---

## 7. Files shared across pages (watch for leaks in the SPA)

Each panel loads its **own** page files (Admin and Physio have separate `exercises.css`, `patients.css`, `templates.css`, `settings.css` with the same names, so always use the full path). What is shared:
- `Physio/physio-pcd-components.css` and `form-modal.css`: loaded by both the Admin and Physio registries.
- Within Physio, the patient pages reuse each other's files (`Physio/Pages/patients.css`, `Physio/Pages/appointments.css`, `Physio/Patient/patientDetails.css`, `modal-overlay.css`).

In a SPA, CSS stays loaded after you leave the page. Each page spec records its exact set so leaks can be traced.

Largest files (lines): `Physio/Pages/templates.css` 4075 · `Physio/Pages/settings.css` 3680 · `Physio/Patient/patientCaseDetail.css` 3332 · `Physio/Pages/patients.css` 3138 · `public-home.css` 2997 · `public/home.css` 2852 · `Physio/physio-pcd-components.css` 2688 · `form-modal.css` 2662.
