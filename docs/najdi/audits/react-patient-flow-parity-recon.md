# React patient flow: parity recon against production Filament

Phase 1, read only. Nothing was implemented. Date: 2026-11-19. Branch: `work/from-play`.

## 0. Read this first

### Where the source of truth lives

- The Filament code is not on this branch. `app/Filament`, `resources/views` and `public/css` exist only on `main`. All Filament references below are paths on **`main` @ `be1e0274c`**, read from a `git archive` snapshot. No checkout was done.
- Most of the visual values are in **`public/css/filament/**`** on `main`, not in scoped `<style>` blocks. `app/Filament/Physio/Support/PhysioStyleRegistry.php` decides which sheets each page loads. The ones that matter here:
  - `Physio/theme-tokens.css`
  - `Physio/physio-panel.css`
  - `Physio/physio-pcd-components.css`
  - `Physio/laralcn-sidebar.css`
  - `form-modal.css`
  - `Physio/Pages/appointments.css`
  - `Physio/Patient/{patientCaseDetail,patientSessionDetail,patientMedicalHistory,patientDetails,painMap,mobile-flow}.css`
  - `shared/{empty-state,scrollbar,laralcn-sidebar-account}.css`
- `/home/user/myproject/.merge-play` is a stale, broken worktree. Its CSS differs from `main` in 5 Physio files (calendar legend, settings avatar, old case tab styles). Every value cited below was checked against `main`. Do not use `.merge-play` as a reference.
- Production has no Arabic for these screens. The Filament Blade views for the shell, appointment modals, Health Profile, case and session hard-code English and contain no `__()` calls. Arabic copy exists in `lang/ar/physio.php`, but these views don't use it. The Filament CSS has no `[dir=rtl]` rules for these screens. Physical properties such as `text-align:left`, `border-left`, `right:` and `left-0` don't mirror. **For Arabic/RTL there is no production reference to copy.** React's existing `t()` strings and logical classes are the only Arabic implementation.

### Corrections to the brief

The source contradicts the brief in these places:

| Brief says | Source says |
|---|---|
| A1: sidebar groups have collapse chevrons | Physio groups Clinical, Business and Account are static labels, non-collapsible in both Filament and React (`app/Core/Spa/SpaShellBuilder.php:246-250`, `laralcn-sidebar.css:942-952`). |
| A1: collapse toggle is next to the logo, not in the top bar | Filament has **both** (`shared/laralcn/sidebar-header.blade.php:25` and `physio/laralcn/shell-open.blade.php:154`). React only has the top-bar one. |
| A3: "WhatsApp reminders" nav item with lock icon and "Epic" badge | Doesn't exist in Filament or React. WhatsApp reminders is a plan feature (`TherapistPlanChoicesPresenter.php:48-54`) and a Settings card. "Epic" is a plan name (`FreeTrialPlanSeeder.php:13`). |
| A4: notification badge is a solid red circle | Solid red `#dc2626`, white text, but a **rounded-md square** (`components/laralcn/sidebar/menu-badge.blade.php:11`). |
| A6: "Sign out" is a white pill | It's a **bordered white button**: 1px sidebar border, radius 8px, red hover `#fef2f2 / #fecaca / #dc2626` (`shared/laralcn-sidebar-account.css:57-79`). |
| B3: footer is Missed + Cancel | Buttons depend on status: Complete, Missed, Cancel, Scheduled (matrix in §5B). |
| B: React LOCATION shows "Clinic" | Not reproducible in code. The API returns the clinic name (`app/Core/Spa/AppointmentDetailPayload.php:123-148`). It falls back to "Clinic" only when the appointment has no clinic row. Check on live data. |
| C: Duration defaults to "0 min" | Not reproducible. Every React blank form defaults to `'45'` (`AppointmentBookingFields.tsx:45` and others). Need the page and locale where this was seen; the built bundle may be out of date. |
| C: location option "Main Clinic" with a dropdown | The option is labelled **"Clinic"** (enum label). When there is more than one clinic, it holds a select of clinic names, default first. "Main Clinic" is a location name. |
| D: React lacks the "+ Add …" footer link and uses a circle | React already has the dashed-footer link (`RecordTable.tsx:219-233`). Its icon box is already a rounded square. Only the size and colors are off (§5D). |
| D: Health Profile tabs add rows via modals | No add modals in either version. Both add rows inline. |
| F2: square gear = case settings | Gear opens a **dropdown** (`aria-label="Case actions"`): Templates, Documents, Page layout, Edit Case, Export case, Close/Reopen, Delete. |
| F3: pain map shows the point count | Thumbnail shows only "Pain map" or "Not yet assessed". The count appears only in the pain-map modal footer. |
| F5/F6: edit and eye buttons are round | 28×28 with an 8px radius (rounded square) (`patientCaseDetail.css:1288-1308`). |
| F6: referral grid has 4 columns | **3 blocks**: 1 column below 640px, 2 columns from 640px, 3 columns from 1100px (`patientCaseDetail.css:1388-1392, 1524-1548`). |
| F7: sessions list | Horizontal **carousel** of cards (#ordinal, date, "N min · pain before→after"). Clicking a card mounts the session panel below it. |
| F: the "Add session" header button doesn't exist in production | It **does** exist (`cases/detail.blade.php:714`), as does "New Session" in the Sessions section header. Also present and missing from the brief: "Case brief" (feature-flagged), the pain progression chart, the closed-case notice, and the discharge card (closed cases only). |
| G3: Treatment card says "Tap to expand" | Treatment is **open** by default. Subtitle reads "What was done in this session" (or "Treatment recorded for this session"). "Tap to expand" appears only when collapsed. Button reads "Edit" once treatment is filled. |
| G4: "+ Create exercise" and "+ Add Exercise" are soft info | "Create exercise" is secondary outline; "Add Exercise" is solid primary. "Download PDF" also appears when exercises exist. |

### Blockers and decisions needed before Phase 2

Phase 2 can't start until these are settled:

1. **Backend gap (Rule 2: listed, not fixed).** Case-level referral fields exist on `main` but not here:
   - **`main` has:**
     - migration `database/migrations/2026_11_10_000001_add_referral_detail_columns_to_injuries_table.php`
     - `Injury` fillable `referral_diagnosis`, `family_history`, `referral_medication`
     - matching params on `UpdateCaseReferralBackgroundData`
   - **This branch:** has none of them. React's case page reads and writes referral data on the **Patient** instead (`CaseDetailResource.php:82-91, 135-155`; `PhysioCaseDetailController::updateReferral` 117-139).
   - **Result:** the React and Filament values for the same case disagree. F6 can't reach parity until the `main` backend change is ported.
2. **Missing endpoints:**
   - Appointment detail: LAST SESSION and "Sessions this day".
   - Session: editing and removing session exercises.
   - Assigned templates: Fill, View, Delete.
   - Case: pain progression data and `case_ordinal`.

   Full list in §6.
3. **Scope of "last session".** Filament uses `SessionRepository::findLastSessionForPatient` (107-114), which is **not therapist-scoped**. It returns the latest session from any therapist. Keep that, or scope it to the therapist?
4. **Unsaved-changes model.** For booking and case modals, Filament silently keeps an **in-memory draft** on close (Esc, X, overlay) and has no discard prompt. React prompts "Discard unsaved changes?" and keeps no draft. Copy Filament's draft behavior, or keep React's prompt? The brief's verification step 3 assumes a warning exists.
5. **Intentional React deviations that conflict with "copy it":**
   - Dark primary is `#2a7ac0` for contrast, vs Filament `#5ba4e0`.
   - Badge on the colored rail is white. React's comment says red "clashes".
   - Sidebar width: 15rem vs 16rem.

   Revert all three to production?
6. **Arabic/RTL has no production reference** (see above). Proposal: keep React's `t()` keys and logical properties, mirror the layout in RTL, and use the existing `lang/ar` strings that match the Filament English copy.

### Decisions (2026-11-19)

These replace the open questions above.

- **Scope:** B to G only. Screen A (panel shell) is out of scope, so the A rows above are informational. No re-verification against `origin/main` is needed: none of its 15 newer commits touch B to G.
- **1. Referral:** port the case-level referral change from `main` exactly: the migration (same filename), the `Injury` fillable fields and the DTO params. React reads and writes the case, never the patient. Existing patient-level referral data stays untouched.
- **2. Missing endpoints:** added inside their screen's step (B, F, G), read-only where possible.
- **3. Last session:** scoped to the current therapist.
- **4. Unsaved changes:**
  - Prompts appear only on Subjective Info, Health Profile, the case page and the calendar appointment modal.
  - The patient booking modal and the New case modal copy Filament's silent in-memory draft. Esc, X and overlay keep it; Cancel discards it; the key is shared per patient. The blur-capture bug is fixed.
  - Health Profile also gets a navigation guard and `beforeunload`.
- **5. Visual deviations:** danger red is `#dc2626`, scoped to Physio as `--physio-danger`.
  - **Dark primary:** stays `#2a7ac0`. `DesignSystemTokenGuardTest` fails for production's `#5ba4e0`: white on `#5ba4e0` is 2.68:1, both in physio dark and in admin dark (the variable is shared).
  - **Sidebar width and the solid red badge:** belong to screen A, which is out of scope.
- **6. Payment and icons:** the payment pill uses the therapist's currency. Lucide icons stay, picked to match each Heroicon's look, size and color.
- **7. Arabic/RTL:** use logical properties, mirror in RTL, and use the `lang/ar` strings that match the Filament English copy.
- **8. Bugs:**
  - New case start date uses the local date.
  - "Clinic" label: confirmed as Filament's fallback. `DemoClinicalSeeder` creates James Demo's appointments with no clinic row, and the `location_type` column defaults to `clinic`, so the enum label shows. No code change.
- **Plan calls:**
  - Calendar "Edit" in the detail kebab is deferred until an update endpoint and an edit-mode booking modal exist.
  - Four Filament color pairs below WCAG AA are kept for parity. The guard test pins their ratios as floors.

## 1. Files per screen

`main:` means a path on `main`. React paths are under `resources/js/spa/` on this branch.

### A. Panel shell

- Filament:
  - `main:resources/views/filament/physio/laralcn/{shell-open,shell-close,mobile-nav}.blade.php`
  - `main:resources/views/filament/shared/laralcn/{sidebar-nav-groups,sidebar-header,sidebar-brand-button,sidebar-account-footer}.blade.php`
  - `main:resources/views/components/laralcn/sidebar/{index,menu-button,menu-badge}.blade.php`
  - `main:resources/views/filament/shared/panel-page-search.blade.php`
  - `main:resources/views/filament/physio/laralcn/_search-recent-patients.blade.php`
  - `main:resources/views/livewire/{physio-theme-selector,notification-badge}.blade.php`
  - `main:resources/views/filament/physio/theme-bootstrap.blade.php`
  - CSS: `Physio/{laralcn-sidebar,theme-tokens,physio-panel}.css`, `shared/{panel-page-search,laralcn-sidebar-account,scrollbar}.css`
- React:
  - `shells/PhysioShell.tsx`
  - `shells/shared/{AppShell,SidebarBrandHeader,SidebarNavGroups,SidebarAccountFooter,AccountMenu,ThemeSelector,PanelPageSearch,NavBadges,MobileNav}.tsx`
  - `components/common/layout/Sidebar.tsx`
  - `components/ui/sidebar.tsx`
  - `styles/panel-theme.css`
  - Data: `app/Core/Spa/SpaShellBuilder.php`

### B. Appointment details modal

- Filament:
  - `main:resources/views/filament/physio/pages/partials/appointment-detail-modal.blade.php`, used by `pages/appointments.blade.php:932` and `patients/folders/appointments-chain.blade.php:703-706`
  - `main:app/Filament/Physio/Support/AppointmentDetailPayload.php`
  - `main:app/Filament/Physio/Concerns/ManagesAppointmentDetail.php`
  - CSS: `Physio/Pages/appointments.css`, `form-modal.css`
- React:
  - `pages/physio/patients/AppointmentsChainPage.tsx:385-447` (patient chain)
  - `pages/physio/AppointmentsPage.tsx:405-451` (calendar)
  - `lib/api/physio/appointments.ts`
- Backend:
  - `app/Http/Resources/Physio/Appointments/{PatientAppointmentsResource,CalendarFeedResource}.php`
  - `app/Core/Spa/AppointmentDetailPayload.php`
  - `PhysioAppointmentStatusController.php`

### C. New appointment modal (patient context)

- Filament:
  - `main:resources/views/filament/physio/patients/partials/booking-appointment-form-modal.blade.php`, included by `profile.blade.php:458` and `appointments-chain.blade.php:701`
  - `main:resources/views/filament/physio/partials/appointment-location-toggle.blade.php`
  - `main:app/Filament/Physio/Patients/Concerns/ManagesPatientAppointmentBooking.php`
  - `main:app/Filament/Physio/Livewire/Concerns/ResolvesAppointmentBookingLocations.php`
  - Draft JS: `main:public/js/filament/filament/modal-draft.js`
  - Draft store: `main:resources/views/filament/physio/panel-scripts.blade.php:13-39`
  - CSS: `form-modal.css`, `Physio/Patient/mobile-flow.css`
- React:
  - `pages/shared/appointments/AppointmentBookingFields.tsx`
  - Used in:
    - `pages/physio/patients/AppointmentsChainPage.tsx:362-383`
    - `PatientProfilePage.tsx:387-398, 567-595`
    - `SubjectiveInfoPage.tsx:430, 535-563`
- Backend:
  - `PhysioAppointmentsChainController.php:55-100`
  - `app/Domains/Appointments/Requests/PhysioAppointmentRules.php:69-86`
  - `AppointmentBookingComposer.php:93-183`

### D. Health Profile

- Filament:
  - `main:app/Filament/Physio/Patients/Pages/PatientMedicalHistory.php`
  - `main:resources/views/filament/physio/patients/folders/medical-history.blade.php`
  - `.../partials/medical-history/{chronic,allergy,rehab,surgical}-body.blade.php`
  - `.../partials/medications-section.blade.php`
  - Livewire: `PatientGeneralMedicalHistorySection`, `PatientRehabilitationSection`
  - Concerns: `ManagesPatientGeneralMedicalHistory`, `ManagesPatientSurgicalHistory`, `ManagesPatientMedications`
  - CSS: `Physio/Patient/patientMedicalHistory.css`, `mobile-flow.css`, `shared/empty-state.css`
- React:
  - `pages/physio/patients/MedicalHistoryPage.tsx`
  - `components/common/{RecordTable,Tabs,EmptyState}.tsx`
  - `components/ui/empty.tsx`
  - `SleepPatternCard.tsx`
  - `lib/api/physio/patientRecord.ts`
- Backend:
  - `PhysioMedicalHistoryController.php`
  - `MedicalHistoryResource.php`
  - `routes/api.php:356-375, 426`

### E. New case modal

- Filament:
  - `main:resources/views/filament/physio/patients/partials/{create-case-modal,case-form-fields}.blade.php`
  - `main:app/Filament/Physio/Patients/Concerns/ManagesPatientCasesList.php`
  - CSS: `form-modal.css`, `physio-panel.css`
- React:
  - `pages/physio/patients/PatientProfilePage.tsx:86-88, 503-564`
  - `lib/api/physio/patientProfile.ts:82-141`
- Backend:
  - `PhysioPatientProfileController.php:168-191, 357-374`
  - `app/Domains/Injuries/Requests/StoreCaseRules.php`

### F. Case page

- Filament:
  - `main:app/Filament/Physio/Patients/Pages/PatientCaseDetail.php`
  - `main:resources/views/filament/physio/patients/cases/detail.blade.php` (1731 lines)
  - Partials under `patients/partials/`: case-assessment-status-column, discharge-summary-card, pain-map-*, case-layout-settings-modal, case-text-preview-modal, case-closed-notice, upload-case-document-*, assign-template-modal, assigned-templates-section, edit-case-*-modal, close-case-modal
  - Concerns: `ManagesPatientCaseFieldModals`, `ManagesCaseDocuments`, `ManagesAssignedTemplates`
  - CSS: `Physio/Patient/{patientCaseDetail,painMap,assigned-templates}.css`, `physio-pcd-components.css`
- React:
  - `pages/physio/patients/CaseDetailPage.tsx`
  - `.../case/{CaseMainTab,CaseSessionsTab,CaseAssessmentsTab,CaseFilesTab,CaseEditModals,SessionModals,CaseConfirms,PainMapModal,caseForms}.tsx`
  - `lib/api/physio/cases.ts`
  - Tests that pin the tabs:
    - `CaseDetailPage.test.tsx` (lines 89, 120-161, 369-424, 496-522)
    - `CaseFilesTab.test.tsx`
- Backend:
  - `PhysioCaseDetailController.php`
  - `PhysioCaseSessionController.php`
  - `CaseDetailResource.php`, `CaseSessionResource.php`
  - `routes/api.php:376-403`

### G. Session detail

- Filament:
  - `main:app/Filament/Physio/Patients/Livewire/{CaseSessionPanel,SessionTreatmentSection,SessionAssignedTemplates,SessionPaymentModal,SessionExerciseLogModal}.php` with blades under `patients/livewire/`
  - `patients/sessions/partials/{edit-session,add-session-payment,add-session-exercise,session-text-preview}-modal.blade.php`
  - Concerns: `RecordsSessionPayment`, `ManagesSessionPanelExercises`
  - CSS: `Physio/Patient/patientSessionDetail.css`
- React:
  - `.../case/CaseSessionsTab.tsx` and `SessionModals.tsx`

## 2. Design tokens (Filament, `main`)

Paths are relative to `main:public/css/filament/`.

| Token | Value | Source |
|---|---|---|
| Primary bg / hover / text | `#1a6b9e` / `#155a7f` / `#fff` | `Physio/theme-tokens.css:17-18`; `Physio/physio-panel.css:521-530` (overrides `form-modal.css:728-737` in physio) |
| Primary soft | `rgba(26,107,158,.12)` | `theme-tokens.css:19` |
| Selected segmented: generic modal (type, AM/PM) | border `#1a6b9e`, bg primary 10% on white, text `#1a6b9e`, weight 700 | `form-modal.css:2137-2142` |
| Unselected segmented: modal | bg `#f9fafb`, border 1px `#e5e7eb`, text `#6b7280`, 12.5px/600, radius .6rem; hover bg `#f3f4f6` text `#374151` | `form-modal.css:2110-2135` |
| Selected severity: Mild | bg `#eaf3de`, border `#639922`, text `#3b6d11` | `form-modal.css:2278-2294` |
| Selected severity: Moderate | bg `#faeeda`, border `#ef9f27`, text `#854f0b` | same |
| Selected severity: Severe | bg `#fcebeb`, border `#dc2626`, text `#a32d2d` | same |
| Selected tab (Health Profile) | bg `#e8f2f8`, text `#155a7f`, 600, inset `0 0 0 1px rgba(26,107,158,.28)` (not a border) | `Physio/Patient/patientMedicalHistory.css:41-47` |
| Soft danger button | bg `#fef2f2`, text `#b91c1c`, border `rgba(220,38,38,.28)`, hover `#fee2e2` | `physio-pcd-components.css:424-434` (`patientCaseDetail.css` same) |
| Soft danger (Missed) | bg `#fcebeb`, border `color-mix(#dc2626 35%)`, text `#a32d2d` | `Physio/Pages/appointments.css:1191-1203` |
| Soft amber button | bg `#fffbeb`, text `#b45309`, border `rgba(217,119,6,.32)`; hover bg `#fef3c7` text `#92400e` | `physio-pcd-components.css:400-410` |
| Soft info button | bg `#eef5fa`, text `#1a6b9e`, border `rgba(26,107,158,.32)`; hover bg `#d6e8f2`, border .48 | `physio-pcd-components.css:346-356` |
| Section-edit button size | padding 7px 14px, 13px/500, radius 8px, min-h 34px (44px under 768px) | `physio-pcd-components.css:358-386` |
| Neutral button (modal) | bg `#fff`, border `#d1d5db`, text `#374151`, hover `#f9fafb` | `form-modal.css:687-695` |
| Modal button base | h 2.5rem, padding 0 1.2rem, radius .65rem, 14px/600 | `form-modal.css:668-685` |
| Status pills (appointment) | scheduled `#d6e8f2/#155a7f`; completed `#d1fae5/#065f46`; missed `#fecaca/#991b1b`; cancelled `#f3f4f6/#6b7280`; 2px 8px, radius 999px, 11px/600 | `appointments.css:674-699` |
| Type pills | initial `#ede9fe/#5b21b6`; follow-up `#d6e8f2/#155a7f`; re-assessment `#ffedd5/#9a3412`; discharge `#d1fae5/#065f46`; radius 6px, 11px/600 | `appointments.css:701-714` |
| Location chip | bg `#f3f4f6`, text `#374151`, radius 6px, 2px 8px, gap 5px, 11px/600, icon 13px muted (home = Private, building = Clinic) | `appointments.css:718-728, 1224-1228` |
| Payment pill | paid `#eaf3de/#3b6d11`; unpaid `#f3f4f6/#6b7280`; 12px, 4px 12px, radius 20px | `Physio/Patient/patientSessionDetail.css:205-222` |
| Success (case status) | bg `#eaf3de`, text `#3b6d11`, dot `#639922` | `theme-tokens.css:54-56` |
| Warning (status) | bg `#faeeda`, text `#854f0b`, dot `#b8791f` | `theme-tokens.css:57-59` |
| Danger (status) | bg `#fcebeb`, text `#a32d2d`, dot `#dc2626` | `theme-tokens.css:60-62` |
| Modal header / footer | bg `#f8fafc`, border `#f1f5f9`; header padding 1.25rem 1.5rem 1rem; footer 1.25rem 1.5rem, gap .75rem, right aligned | `form-modal.css:176-183, 652-662` |
| Modal title / subtitle | 1.05rem/700 `#111827`; .82rem `#6b7280` | `form-modal.css:204-223` |
| Modal frame | radius 1.25rem (20px), max-w 680px, border `#e5e7eb`, shadow `0 24px 60px rgba(15,23,42,.15)`; detail 620px; case 48rem | `form-modal.css:118-140, 760-762`; `appointments.css:732-737` |
| Modal close X / kebab | X 2.2rem, radius .6rem, `#6b7280`, hover `#f1f5f9`; kebab 2.25rem, radius 8px, hover `#eef2f7`; menu danger `#dc2626` hover `#fef2f2` | `form-modal.css:306-319`; `appointments.css:739-800` |
| Modal section label | .63rem (~10px)/700, letter-spacing .13em, uppercase, `#9ca3af`, mb .8rem | `form-modal.css:342-349` |
| Modal divider | 1px `#f1f5f9`, margin 1.1rem 1.5rem 0 | `form-modal.css:646-650` |
| Page section label | 11px/600, .07em, uppercase, `#111827` | `patientCaseDetail.css:555-562` |
| Health Profile card heading | 14px/600, .02em, uppercase, `#111827` | `patientMedicalHistory.css:105` |
| Uppercase field label (case facts) | 10px/700, .06em, uppercase, `#6b7280` (DIAGNOSIS in `#1a6b9e`, PAIN MAP in `#a32d2d`) | `patientCaseDetail.css:1197-1253` |
| Uppercase key/value label (appointment detail) | 11px/700, .04em, uppercase, `#155a7f` on `#f8fafc`, width 38% | `appointments.css:1028-1038` |
| Modal field label | .78rem/600 `#374151`; required star `#ef4444` | `form-modal.css:381-389` |
| Card | white, 1px `#e5e7eb`, radius 12px, padding 20px 24px | `patientCaseDetail.css:82-88` |
| Info card shadow | `0 1px 2px rgba(15,23,42,.04), 0 1px 3px rgba(15,23,42,.06)` | `patientCaseDetail.css:1115-1129` |
| Dividers | `#e5e7eb` (fact and card dividers), `#f1f5f9` (modal), `#f3f4f6` (table rows) | various |
| Input (modal) | h 40px, padding 0 .85rem, border `#d1d5db`, radius .6rem, 14px; focus border primary + `0 0 0 3px` primary 12% | `form-modal.css:481-498` |
| Input (page) | border `#e5e7eb`, radius 8px, 8px 12px, 13px; focus border `#1a6b9e` + `0 0 0 1px #b5d4f4` | `physio-pcd-components.css:1489-1503` |
| Chevron toggle | 30×30, radius 9px, border `#e2e8f0`, `#64748b`; open rotates 180°, accent, 10% accent bg | `patientCaseDetail.css:1042-1066` |
| Icon button (edit/eye) | 28×28, radius 8px, border `#e2e8f0`, `#64748b`; hover `#eef5fa` / `#c5dce6` / `#1a6b9e` | `patientCaseDetail.css:1288-1308` |
| Empty state | icon box 48px, radius 12px, bg `#f3f4f6`, icon `#9ca3af`; title 15px/600 `#111827`, mt 12px; desc 13px `#6b7280`; dashed footer `1px dashed #e5e7eb` | `shared/empty-state.css:25-101`; `patientMedicalHistory.css:66-103` |
| Scrollbar (modal body) | 8px, thumb `#1a6b9e`, hover `#155a7f`, track transparent | `form-modal.css:142-174` |
| Scrollbar (page) | 10px, thumb `#94a3b8`, hover `#64748b` | `shared/scrollbar.css:4-35` |
| Shell | sidebar solid `#2080be`; active item `color-mix(#2080be 42%)` + white; frame gradient `#4eae92 → #2080be`; inset radius 14px; sidebar 16rem | `theme-tokens.css:26-37`; `theme-bootstrap.blade.php:15-19, 62-64`; `laralcn-sidebar.css:73-83, 182-186` |
| Radii scale | 8px (`--physio-radius-sm`), 12px (`-md`), 14px (card/inset), 9.6px input, 10.4px modal button, 20px modal | `physio-panel.css:34-35` |
| Type scale | 11 / 12 / 13 / 14px (`--physio-font-2xs` … `-base`) | `physio-panel.css:46-49` |

## 3. React token layer and proposal

React uses Tailwind v4 CSS-first (no `tailwind.config`). Token files:
- `styles/palette.css`: raw hex
- `styles/tokens.css`: semantic `:root` plus `@theme inline`
- `styles/physio.css`: `[data-portal="physio"]` overrides
- `styles/panel-theme.css`: shell themes
- `styles/appointment-palette.css`: appointment status and type colors
- `styles/dark-theme.css`

**Already matching:**
- Primary `#1a6b9e`, primary-ink `#155a7f`
- Soft/tint/border `#e8f2f8 / #eef5fa / #b5d4f4`
- Rail gradient stops, card border `#e5e7eb`, success pill, success dot
- Follow-up type pill (via `--appt-scheduled-pill`)
- Location chip values (via `--appt-type`)
- Dark card border

**Missing or different:**

| Token | React today | Filament |
|---|---|---|
| Primary hover | `bg-primary/90` | `#155a7f` |
| Soft danger / amber / info / success backgrounds and borders | 10% tint of the semantic color (`ui/badge.tsx:17-26`) | exact values in §2 |
| Danger | `#e11d48` (rose, `tokens.css:31`) | `#dc2626` |
| Danger soft text | `#9f1239` | `#a32d2d` |
| Warning dot | `#f59e0b` | `#b8791f` |
| Segmented selected | solid primary, white text (`SegmentedControl.tsx:40-50`) | soft |
| Modal radius | 12px (`ui/dialog.tsx:66`, `FormModal.tsx:191`) | 20px |
| Modal width | `sm:max-w-lg` 512px | 620 / 680 / 768px |
| Modal header | not gray by default (`headerTone="subtle"` exists, unused) | `#f8fafc` |
| Modal divider | none | `#f1f5f9` |
| Focus ring | 50% alpha | 12% (modal) / `#b5d4f4` 1px (page) |
| Input height | 36px (`ui/input.tsx:10`) | 40px (modal), 44px on phones |
| Section and field label tokens | none (arbitrary classes in `RecordForm.tsx`) | values in §2 |
| Page scrollbar | none | values in §2 |
| Modal scrollbar | none | values in §2 |
| Shell inset radius | 16px | 14px |
| Page gutter at ≥768px | 1.5rem | 2rem |
| Sidebar width | 15rem | 16rem |

**Proposal: one source, `styles/tokens.css`.**

1. Raw values go in `palette.css`. Semantic variables go in `tokens.css` `:root` and are exposed through `@theme inline` so Tailwind utilities read them. Physio-only values go in `physio.css`; dark counterparts in `dark-theme.css`.
2. New variables, named like the existing `--success-pill`:
   - Buttons: `--primary-hover`, `--soft-info-{bg,border,fg}`, `--soft-warning-{bg,border,fg}`, `--soft-danger-{bg,border,fg}`
   - Status: `--status-{success,warning,danger}-{bg,fg,dot}`
   - Severity: `--severity-{mild,moderate,severe}-{bg,border,fg}`
   - Choices: `--choice-{bg,border,fg}`, `--choice-selected-{bg,border,fg}`
   - Modal: `--modal-{radius,header-bg,divider,shadow}`
   - Labels: `--label-section-{size,tracking,color}`, `--label-field-{size,tracking,color}`
   - Controls: `--input-{height,border,radius,ring}`
   - Scrollbars: `--scrollbar-{size,thumb,thumb-hover}`, `--modal-scrollbar-thumb`
   - Chips: `--location-chip-{bg,fg}`, `--payment-{paid,unpaid}-{bg,fg}`
3. Every shared component in Phase 2 reads only these variables (Modal, SectionLabel, SegmentedChoice, SoftButton, Pill, IconCircleButton, CollapsibleCard, EmptyState). No hex values in TSX.
4. `DesignSystemTokenGuardTest` (referenced at `tokens.css:30`) checks contrast on token pairs. Every new pair must pass it.
5. Changing `--destructive` to `#dc2626` is global and affects every danger button in the app. Alternative: add a `--physio-danger` scoped to the physio portal. Decision needed.

## 4. Unsaved changes

| Screen | Filament | React |
|---|---|---|
| Booking modal (patient) | No prompt. Esc, X or overlay silently save an in-memory draft (`modal-draft.js:237-251`); Cancel discards it. Draft key `modal-booking:{patientId}` is shared by profile and chain and cleared on navigation. Probable bug: `wire:model.blur` fields typed but not yet blurred are not captured. | "Discard unsaved changes?" prompt on every close path (`FormModal.tsx:130-162`). No draft. |
| Booking modal (calendar) | `dirty-key="physio.appointment"`, prompt via the shared store | Same prompt |
| Appointment detail | No form, no prompt | Same |
| New case | Draft on close, Cancel discards, "Restored unsaved changes" banner | Prompt, no draft |
| Health Profile | Per-section `data-unsaved-key` (`health.chronic`, …). Prompts on tab switch, Cancel, Livewire navigation and `beforeunload`. Doc-name edits are not guarded. | One page-level flag covering tab switch, Cancel and row switch. **No navigation guard and no `beforeunload`.** Sidebar navigation or closing the tab loses edits silently. Different copy. |
| Case page | Per-modal drafts plus dirty keys (`case.info`, `case.referral`, …, `case.session-treatment`) | FormModal prompt on each modal. No page or navigation guard. |

## 5. Differences per screen (beyond the brief)

### A. Shell

- **Active nav item:** Filament uses a translucent fill with white text. React uses a white pill with blue text and weight 600. The brief is right.
- **Notification badge:** Filament is solid red. React shows a white pill on the colored rail (deliberate, `panel-theme.css:115-129`) and a soft tint pill elsewhere.
- **Top bar:**
  - The THEME label and the "Colored" dropdown are visible in Filament (`physio-theme-selector.blade.php:38-52`). React hides them inside the avatar menu.
  - Filament's avatar menu holds only Sign out.
- **Search:**
  - Filament has an inline input (max 24rem) with a dropdown and a "Recent patients" section. The ⌘K hint is hidden.
  - React has a button that opens a CommandPalette modal and has no recent patients.
  - Both hide search below 1024px.
- **Sidebar fill:** solid `#2080be` in Filament. React's sidebar is transparent over the gradient.
- **Inset card:**
  - Filament: radius 14px, no border, no shadow. Header min-height 4.25rem, inline padding 2rem at ≥768px.
  - React: 16px radius, border and shadow-sm, 1.5rem gutter.
- **Sidebar footer:**
  - Name: Filament 14px/500, React weight 400.
  - Sign out: Filament has a bordered white button with red hover. React's is a ghost button.
- **Phones:**
  - Bottom bar label: Filament reads "Home"; React reads "Dashboard" because `homeLabel` isn't passed.
  - Sidebar trigger: Filament hides the top-bar trigger below 768px; React keeps it.
- **Logo:** 28px in Filament vs 32px in React.

### B. Appointment details modal

- **Header:**
  - React's isn't gray. Fix by setting `headerTone="subtle"` or using the new Modal.
  - No kebab in React. Filament's chain variant has Delete only; the calendar variant has View patient, Edit and Delete.
- **Body:**
  - **Filament** is a bordered key/value table (radius 10px; th 38% wide, navy `#155a7f` on `#f8fafc`), rows in this order: TIME ZONE (with mismatch note), TYPE (pill), LOCATION (chip), STATUS (pill), PHONE (tel link), NOTES, SESSIONS THIS DAY (name, Paid/Not paid, fee note), LAST SESSION (`M j, Y`), then the reminders-off note.
  - **React chain:** 2-column DescriptionList with badges above it.
  - **React calendar:** plain text, and no Phone or reminders note even though the API returns them.
- **Footer:**
  - **Filament:** equal-width buttons (min-height 44px, radius 8px, 14px/600), shown per status:

    | Status | Complete (`#22c55e`) | Missed (soft danger) | Cancel (neutral outline) | Scheduled (primary) |
    |---|---|---|---|---|
    | scheduled | ✓ | ✓ | ✓ | – |
    | completed | – | ✓ | ✓ | if future |
    | missed | ✓ | – | ✓ | if future |
    | cancelled | ✓ | ✓ | – | if future |

  - **React chain:** Close plus a solid danger Delete, and **no status actions at all** (the largest functional gap).
  - **React calendar:** has the status actions. Its label "Cancel appointment" differs from Filament's "Cancel".
- **Inconsistency:** the React chain-detail badge for "cancelled" is amber, while the chain list pill is gray.
- **Size:** Filament's detail is 620px wide. React's is 512px.

### C. New appointment modal

- **Subtitle:** React uses "Schedule a session." The Filament string "Schedule a session for this patient." exists at `lang/en/physio.php:718` (ar 719) but is unused.
- **Patient card:** React has none and no "Patient is pre-filled for this visit." helper (`lang/en/physio.php:719`). The data is already in `PatientAppointmentsResource.php:93-97`: name, file_no, initials.
- **Sections and order:**
  - **Filament:** PATIENT, SCHEDULE (Date | Time, then Duration | Location), APPOINTMENT TYPE (4 segmented: Initial, Follow-up, Re-assessment, Discharge, default Follow-up), NOTES.
  - **React:** no section labels or dividers. Order is Date, Duration, Time, Location (select), Type (select), Clinic (separate select with a blank option), Notes.
- **Time picker:** Filament uses hour and minute boxes, a colon, then AM/PM segmented (`.tm-time-row`, 40px). React's `TimeField` differs. Compare it in the browser.
- **Location:**
  - **Filament:** segmented Clinic / Private, with the clinic select inside the Clinic option (no blank option, default clinic first). The empty-clinic hint points to Settings → Appointment.
  - **React:** two selects.
- **Notes:** Filament's label is "Pre-session notes", placeholder "Pre-session notes or reminders…", 2 rows, maxlength 5000. The keys exist (`lang/en/physio.php:705-706`) but are unused. React uses "Notes" / "Anything to prepare for this visit", 3 rows, no maxlength.
- **Date icon:** in Filament it's the browser's native glyph on the right.
- **Success toast:** Filament includes the time-zone caption; React's is generic.
- **Phones:**
  - At ≤1023px on patient pages, Filament shows the form modal full-screen with a sticky footer (`mobile-flow.css:222-252`).
  - The 4-option type grid shows 2 columns until the modal is 32rem wide (container query).
  - React keeps a centered dialog.
- **Calendar booking modal (outside this scope):** React can't pick a registered patient (`AppointmentsPage.tsx:396-400` always clears `selectedPatientId`). Its subtitle also differs from Filament's "Book a session for one of your patients."

### D. Health Profile

- **Sleep pattern:** Filament doesn't render it anywhere. Its PHP save code is never called.
  - **Proposal:** remove the React card at `MedicalHistoryPage.tsx:446`, along with `SleepPatternCard.tsx`, its tests and `useSaveSleepPattern`.
  - **Keep:** the endpoint and data.
- **Tabs:** React matches spacing, radius, font, the inset ring and mobile wrapping.
  - Active text: React `--primary` vs Filament `#155a7f`.
  - Inactive text: `#667085` vs `#6b7280`.
  - Active bg: a ~`#e8f1f7` mix vs `#e8f2f8`.
- **Content card, headings and table headers:** match.
- **Primary button:** padding differs by 1-2px.
- **Empty state:** React's icon box is 40px (vs 48px) with a dark icon (vs `#9ca3af`). Gap 16px vs 12px. Title 18px medium vs 15px/600. Description 14px vs 13px.
- **Inline inputs:** React 36px tall. Filament is 12px font with 6px 8px padding on desktop, 44px tall with 16px font at ≤1023px.
- **Icons:** React swaps Heroicons for Lucide equivalents (same meaning, different glyphs). Decide whether to switch to Heroicons.
- **Document date:** the day isn't zero-padded for days 1–9 (API `M j, Y` vs Blade `M d, Y`).
- **Per-tab spec:** in §7.

### E. New case modal

- **Frame:** React 512px wide, 12px radius, no gray header. Filament 768px, 20px radius, gray header and footer.
- **Missing in React:** the subtitle and the CASE DETAILS label.
- **Layout:**
  - **Filament:** Title | Cause; then Body area * | Case type / injury type | Start date * (3 columns, collapsing below a 28rem container); Severity full width; Diagnosis | Notes (textareas, 2 rows).
  - **React:** Title full width, then Body area | Severity, Start date | Injury type, Cause | Status, Diagnosis full width, Notes full width.
- **Required marks:** missing in React.
- **Severity:** React uses a select. Filament has 3 segmented buttons with per-option colors (§2), no default, click again to clear.
- **Status:** the Status select doesn't exist on create in Filament; status is hardcoded `active` (`ManagesPatientCasesList.php:289`). React can also send `on_hold`.
- **Copy differences:**

  | Item | React | Filament |
  |---|---|---|
  | Title placeholder | "e.g. Right knee pain" | "e.g. Left knee rehabilitation" |
  | Body area placeholder | "Select" | "Select body area" |
  | Type label / placeholder | "Injury type" / "e.g. Sprain" | "Case type / injury type" / "e.g. ACL tear" |
  | Diagnosis placeholder | "e.g. Grade II ankle sprain" | "Clinical diagnosis" |
  | Notes placeholder | "Anything worth remembering about this case" | "Additional notes" |
  | Submit / busy | "Save changes" / "Saving…" | "Create case" / "Creating…" |
- **Start date:** Filament uses a native date input with max today. React's DatePicker has no max and isn't marked required.
- **Bug:** React defaults the start date with `new Date().toISOString()`, a UTC date. In UTC+2 between midnight and 02:00 it pre-fills yesterday.
- **Enter key:** submits in Filament (a real `<form>`), not in React.
- **Inputs:** 40px in Filament, 44px with 16px font on phones; React 36px. On phones, Filament goes full-screen with stacked 48px buttons.

### F. Case page

- **Structure:** React has tabs (Main, Sessions, Assessments, Files). Filament is one long page of collapsible sections.
- **Header:**
  - **Filament:** Add session (primary), Upload doc (soft info), Case brief (soft info, flag), gear dropdown.
  - **React:** Add session (disabled when closed instead of hidden), Case brief. Its "More actions" menu sits inside the info card.
  - Items React lacks from the gear dropdown: Templates, Documents, Page layout.
- **Info card:**
  - **Filament:** one bordered card. At ≥768px the facts sit in a row with vertical 1px `#e5e7eb` dividers; Diagnosis is flex 1.35 and pre-wrapped. PAIN MAP is a 150px right column spanning the facts and notes rows. On phones everything stacks with horizontal dividers.
  - **React:** a 4-column DescriptionList with truncated values (Diagnosis loses newlines) and a separate Pain map card.
- **Diagnosis hint:** inside the cell in Filament (11px italic). React shows an Alert below the card.
- **"Ongoing":** green in Filament.
- **Notes / Discharge:**
  - **Filament:** one 2-column grid (from 640px) with icon buttons. Empty text: "No notes" / "—".
  - **React:** separate cards with text buttons. Empty text: "No notes yet" / "No discharge summary".
- **Referral & Assessment:** collapsible, **collapsed by default**, 3 blocks with colored left accents:
  - **Reason for Referral** (accent `#1a6b9e`): filled fields only, in this order: Referred by Dr., Date of referral, Chief Complaint, Past Medical History, Family History, General Health Status, Medication, Referral Diagnosis.
  - **Activities** (accent `#b8791f`): Personal, Occupational/Work, Leisure, Assistive/Adaptive Devices.
  - **Assessment templates** (accent `#64748b`): rows with Filled / Not yet filled badges and Fill / View / Delete actions.
  - React has two standalone cards; assessments live on another tab.
- **Edit Referral modal:** React has 3 of 8 fields and no subtitle. Combined with blocker 1, the data source is also wrong.
- **Edit Case modal:**
  - **Filament:** Status, Body area, Severity toggles, Case type, Cause, Diagnosis / Notes / Discharge textareas.
  - **React:** Status and Severity selects; Diagnosis is a single-line Input.
- **Close case modal:** React is missing the explanatory copy ("Closing a case locks sessions…").
- **Upload:** Filament has a header button, a modal with category, and a success modal. React has an inline form in the Files tab.
- **Sessions:**
  - **Filament:** collapsible (open by default) with a "New Session" button. Pain progression chart (Chart.js, before/after, "Not enough pain data yet" under 2 points). Horizontal card carousel (152–192px cards, active border `#1a6b9e` on `#e8f2f8`), `?session_id=` deep link. Empty: "No sessions yet / Add the first session to start tracking progress."
  - **React:** vertical list in a 16rem column, no ordinal, no chart.
- **New Session form:**
  - **Filament** ("Log Session"): date, duration (default 45), progression, pain before/after sliders, notes, feedback.
  - **React:** date and duration only; sends pain 0 and empty notes.
- **Also missing in React:**
  - Closed-case notice ("This case is closed. Data is read-only. Use Reopen Case to make changes.")
  - Discharge summary card for closed cases
  - Page layout modal (5 toggles, saved in the browser)
  - Mobile anchor nav (Overview, Sessions, Templates, Files) and mobile-record-nav
- **Tests:** `CaseDetailPage.test.tsx` and `CaseFilesTab.test.tsx` pin the tab layout and must be rewritten.

### G. Session detail

- **React order:** Treatment, Exercises, Templates, Payment, Delete.
- **Filament order:** toolbar (Add Payment amber, Edit Session soft info, Delete Session soft red; full width on phones; hidden when closed), then SESSION INFO, TREATMENT, EXERCISES, ASSIGNED TEMPLATES.
  - Each section has a 3px left accent and a tinted header: Info `#eef6fb`, Treatment and Templates `#e8f2f8`, Exercises `#eef5fa`.
- **Session Info** (missing in React): DATE, DURATION, PAYMENT pill, FEEDBACK (eye, clamped), NOTES (eye, clamped).
  - Facts sit in a row with 1px `#e5e7eb` vertical dividers.
  - Labels are 11px/600 uppercase.
  - The payment pill is always USD in Filament ("Paid: $20.00 (1 payment)" or "Not paid yet"). React uses the therapist's currency. Decide which to keep.
- **Edit Session:**
  - **Filament** modal: date, duration 1-480, progression, pain before/after sliders, notes, feedback, treatment.
  - **React:** missing, though `PUT /sessions/{session}` exists with no caller.
- **Treatment:**
  - **Filament:** inline editor (textarea min-height 136px, radius 14px), clamped to 6 lines with "View full".
  - **React:** edits in a modal.
- **Exercises:**
  - **Filament table** columns: #, Exercise + body area, Sets, Reps, Weight (xl), Duration + frequency, Notes (xl), edit and remove actions. Inline edit row, remove confirm, Rows 10/25/50 with pagination. Toolbar: Download PDF (streamed), Create exercise (outline), Add Exercise (primary).
  - **React:** read-only list, add by exercise only (no dose), PDF is queued.
- **Assigned templates:**
  - **Filament table:** Template, Status, Assigned, Last filled, View/Delete.
  - **React:** badge list only.
- **Add Payment:**
  - **Filament:** subtitle "Log a session fee for this visit.", section "Payment details", Amount (USD, step 0.01, min 0.01), Date (default session date), static "Session Fees" badge, button "Save payment".
  - **React:** "Record payment" with a plain Amount input.
- **Delete session confirm:**
  - **Filament:** typed DELETE.
  - **React:** different copy.

## 6. Fields React can't load or save today

| Screen | Field | Gap |
|---|---|---|
| B | Last session date | No endpoint. Filament uses Livewire `loadDetailContext`, not therapist-scoped (blocker 3). |
| B | Sessions this day (name, paid state, fee) | No endpoint (`SessionRepository::findDaySessionsForPatient` plus `TransactionService::sumSessionPayments`). |
| B | Phone, reminders flag (calendar detail) | In the payload, not rendered. |
| C | Patient name, file no., initials | In the payload, not rendered. |
| D | None | Every Health Profile field round-trips. |
| E | None | Payloads match `StoreCaseRules`. React may also send `status: on_hold`, which Filament never sends. |
| F | Case-level referral: referred_by_dr, date_of_referral, chief_complaint, past_medical_history, general_health_status, family_history, referral_medication, referral_diagnosis | **Backend gap (blocker 1).** This branch lacks the `main` migration, model fields and DTO params; React reads and writes the Patient instead. |
| F | Pain progression chart data | Not in `CaseDetailResource` (`PainProgressionService::buildChartPayload`). |
| F | Session `case_ordinal` | Not in the session resource. |
| F/G | Assigned templates Fill / View / Delete | No API routes. |
| G | Session edit (all fields) | Endpoint exists (`routes/api.php:394`), no React caller. |
| G | New session: progression, pain before/after, notes, feedback | Endpoint accepts them, React form doesn't expose them. |
| G | Session exercise dose: sets, reps, weight, duration, times/day, days/week, side, equipment, notes | Store accepts them (`PhysioCaseSessionController.php:159-190`); React sends only the exercise id. The resource omits weight, duration, frequency, side, equipment and body area. |
| G | Edit or remove a session exercise | No PUT or DELETE route. |
| G | Exercise PDF streamed vs queued | Behavior differs; queued export exists. |

## 7. Health Profile per-tab spec (Filament)

| Tab | Heading | Add label | Columns | Empty icon / text |
|---|---|---|---|---|
| Chronic Conditions | CHRONIC CONDITIONS | + Add condition | #, Condition name, Since, Notes | heart / No chronic conditions yet |
| Allergies | ALLERGIES | + Add allergy | #, Allergy name, Since, Notes | exclamation-circle / No allergies yet |
| Rehabilitation | PREVIOUS REHABILITATION | + Add record | #, Condition, Treatment type, Duration, Clinic / facility, Notes | arrow-path / No rehab records yet |
| Surgical History | SURGICAL HISTORY | + Add record | #, Surgery name, Date, Hospital, Surgeon, Notes | scissors / No surgical records yet |
| Chronic medication | CHRONIC MEDICATION | + Add chronic medication | #, Chronic medication, Start date, End date, Dose / freq., Comments | beaker / No medications yet + "Chronic medication records will appear here." |
| Documents | DOCUMENTS | + Upload Document | File name, Category, Type, Size (xl+), Date | files / No documents uploaded yet. + "Upload X-rays, referral letters, scan results, or any relevant files." |

## 8. Proposed Phase 2 order, once the blockers are settled

1. Tokens (§3), then the shared components, then A to G, as in the brief.
2. Before F, port the `main` case-referral backend change, or approve keeping patient-level referral data for now.
3. Rewrite the case-page tests as part of F. Remove the tab components and their tests in the same step.
