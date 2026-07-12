# Forms inventory by pattern

**Target:** Pattern A — see [03] final_decision_forms_pattern.md  
**Updated:** 2026-06-23 (full repo scan — Admin + Physio + **Patient** Filament panels)

**Scan notes:** Counts are **UI surfaces** (one create/edit/confirm/upload/export flow each), not page count. Shared partials reused on multiple screens are listed once per screen scope. **View-only modals** (read-only displays in a modal shell) and **dormant partials** (in repo but not mounted on any live page) are tracked separately and are **not** included in the pattern counts. Legacy CSS (`plan-modal.css`) remains in repo but **no Blade surface** uses `plan-modal__*` anymore.

**Changes since 2026-05-31:** New surfaces added across Admin (discounts, therapist subscription/manual-days assignment, storage quota, system errors/activity logs modals), Physio (Finance / income statement, appointment booking, guardian handoff/unlink, patient files), and an entirely new **Patient panel**. Patterns **C** and **F** reappear (template builder/question selector); Pattern **D** now covers Admin errors/logs custom modals (Physio exercise edit migrated to A).

---

## Pattern A (standard & migrated) — 41

| Panel | Screen | Form / modal |
|-------|--------|--------------|
| Admin | Patients | Add patient |
| Admin | Therapists | Add therapist |
| Admin | Therapists | Delete therapist confirm (`DeleteTherapistConfirm` / `<x-confirm-modal>`) |
| Admin | Therapist details | Edit therapist |
| Admin | Therapist details | Assign plan subscription (`add-plan-subscription-modal`) |
| Admin | Therapist details | Add manual subscription days (`add-manual-days-subscription-modal`) |
| Admin | Subscription plans | Add plan |
| Admin | Subscription plans | Edit plan (list — Alpine draft) |
| Admin | Plan details | Edit plan (Alpine draft) |
| Admin | Plan details | Delete plan confirm (`<x-confirm-modal>`) |
| Admin | Plan details | Add discount (`add-discount-modal`) |
| Admin | Plan details | Toggle discount status confirm (`toggle-discount-status-confirm`) |
| Admin | Exercises | Add exercise |
| Admin | Exercises | Edit exercise (list — Alpine draft) |
| Admin | Exercise details | Edit exercise |
| Admin | Exercise details | Delete exercise confirm (`<x-confirm-modal>`) |
| Admin | Templates | Create template |
| Admin | Templates | Edit template (Alpine draft) |
| Admin | System settings | Inline sections + save confirm (`<x-settings-save-confirm-modal>`) |
| Admin | System settings | Password change confirm (`<x-settings-password-confirm-modal>`) |
| Physio | Patients list | Add patient |
| Physio | Exercises | Create exercise |
| Physio | Exercises | Edit exercise (library — Alpine draft) |
| Physio | Exercise details | Edit exercise |
| Physio | Exercise details | Delete exercise confirm (`<x-confirm-modal>`) |
| Physio | Cases list | Create case (`create-case-modal`) |
| Physio | Cases list | Edit case metadata (`edit-case-modal`) |
| Physio | Patient profile | Create case (`create-case-modal`) |
| Physio | Patient profile | Export record (`export-modal`) |
| Physio | Patient profile | Book appointment (`booking-appointment-form-modal`) |
| Physio | Patient profile | Delete patient confirm (`delete-patient-confirm-modal`) |
| Physio | Patient profile | Guardian handoff confirm (`guardian-handoff-confirm-modal`) |
| Physio | Patient → Case detail | Export case (`export-modal`) |
| Physio | Appointments | Add/edit appointment (`appointment-form-modal`) |
| Physio | Appointments | Delete appointment confirm (`<x-confirm-modal>`) |
| Physio | Finance → Income statement | Edit transaction (Alpine draft) |
| Physio | Finance → Income statement | Manage categories (`manage-categories-modal`) |
| Physio | Finance → Income statement | Delete transaction confirm (`<x-confirm-modal>`) |
| Physio | Settings | Inline tabbed sections + save confirm (`<x-settings-save-confirm-modal>`) |
| Physio | Settings | Password change confirm (`<x-settings-password-confirm-modal>`) |
| Patient | Profile | End guardian access confirm (`<x-confirm-modal>`) |

**Refs:** `Therapists.php` + `AddTherapist.blade.php`;  
`TherapistDetails.php` + `add-plan-subscription-modal` / `add-manual-days-subscription-modal`;  
`SubscriptionPlans.php` / `PlanDetails.php` + `add/edit-subscription-plan-modal`, `add-discount-modal`, `toggle-discount-status-confirm`;  
`Patients.php` (Admin) + `add-patient-modal.blade.php`; `PatientsList.php` + `add-patient-modal.blade.php`;  
`PatientCases.php` / `PatientProfile.php` + `create-case-modal` / `edit-case-modal` / `export-modal` / `booking-appointment-form-modal`;  
`Appointments.php` + `appointment-form-modal.blade.php`; `IncomeStatement.php` + `edit-transaction-modal` / `manage-categories-modal`;  
`SystemSettings.php` / `Settings.php` (Physio) + `settings-save-confirm-modal` / `settings-password-confirm-modal`;  
`Patient/Pages/Profile.php` + `<x-confirm-modal>`.

---

## Pattern B — Livewire `$show*` + `@if` / `wire:click` open — 2

| Panel | Screen | Form / modal |
|-------|--------|--------------|
| Physio | Patient → Templates | Create assessment template (`@if ($showCreateModal)` + `wire:click="openCreateModal"`) |
| Physio | Patient → Case detail | New session (`@if ($showSessionModal)` + `tl-modal-overlay`) |

**Refs:** `PatientTemplates.php` + `patient-templates.blade.php`; `PatientCaseDetail.php` + `cases/detail.blade.php`.

---

## Pattern B (hybrid) — Livewire bool + Alpine/CSS show — 9

| Panel | Screen | Form / modal |
|-------|--------|--------------|
| Admin | Patients | Unlink patient confirm (`@entangle('showDeleteModal')` + `tm-overlay`) |
| Admin | Patients | Cannot-unlink blocked notice (`@entangle('showBlockedModal')`) |
| Admin | Patient detail | Remove guardian confirm (`@entangle('showRemoveGuardianModal')` + `tm-overlay`) |
| Admin | Therapist details | Adjust storage quota (`@entangle('showAdjustQuotaModal')` + `strg-modal-*`) |
| Admin | Storage | Adjust storage quota (`$wire.showQuotaModal` + `strg-modal-*`) |
| Physio | Appointments | Detail panel (`@entangle('showDetail')` + `x-show`) |
| Physio | Patient → Case detail | Document upload panel (`$showDocumentUpload` + `x-show`) |
| Physio | Patient → Case detail | Delete case confirm (`@if ($showDeleteCaseModal)` + Alpine `confirmText`) |
| Physio | Session detail | Delete session confirm (`$wire.showDeleteSessionModal` + Alpine class bind) |

**Refs:** `Patients.php` + `patients.blade.php`; `PatientDetail.php` + `patient-detail.blade.php`;  
`TherapistDetails.php` / `StoragePage.php` + `shared/adjust-storage-quota-modal.blade.php`;  
`Appointments.php` + `appointments.blade.php`; `PatientCaseDetail.php` + `cases/detail.blade.php`;  
`PatientSessionDetail.php` + `sessions/detail.blade.php`.

---

## Pattern C — vanilla JS + `display:none` / `[hidden]` toggle — 1

| Panel | Screen | Form / modal |
|-------|--------|--------------|
| Physio | Edit template | Question type selector (`#question-selector-backdrop[hidden]` + `edit-template.js`) |

**Ref:** `EditTemplate.php` + `templates/edit-template.blade.php` + `public/js/filament/filament/edit-template.js`. Legacy `plan-modal.css` still has **no** active Blade surface.

---

## Pattern D — custom Alpine modal (no `tm-*` / `<x-confirm-modal>` shell) — 2

| Panel | Screen | Form / modal |
|-------|--------|--------------|
| Admin | System errors | Delete error(s) confirm (`errors-page__modal-*` + Alpine `deleteOpen`) |
| Admin | Activity logs | Delete log(s) confirm (`logs-page__confirm-*` + Alpine `deleteOpen`) |

**Refs:** `SystemErrors.php` + `errors.blade.php`; `ActivityLogs.php` + `logs.blade.php`. Physio exercise list edit (previously D) is now **Pattern A** (`<x-form-modal>` + Alpine draft).

---

## Pattern E — inline / embedded — 30

| Panel | Screen | Form / UI |
|-------|--------|-----------|
| Admin | Patient detail | Identity & contact inline edit |
| Admin | Patient detail | Portal activation SMS (inline phone + send) |
| Physio | Patient profile | Portal identity (inline edit) |
| Physio | Patient profile | Emergency contact (inline) |
| Physio | Patient profile | Social & background (inline) |
| Physio | Patient profile | Insurance (inline) |
| Physio | Patient profile | Referral & clinical intake (inline) |
| Physio | Patient profile | Activities (inline) |
| Physio | Patient profile | Medications table (inline CRUD) |
| Physio | Patient profile | Clinical note (inline) |
| Physio | Patient folder | Medical history — conditions & allergies CRUD |
| Physio | Patient folder | Surgical history CRUD |
| Physio | Patient folder | Rehabilitation CRUD |
| Physio | Patient → Files | Document upload (inline `$showUploadForm` panel) |
| Physio | Patient → Files | Document delete confirm (inline row) |
| Physio | Patient → Case detail | Physical examination (tabbed inline) |
| Physio | Patient → Case detail | Case info edit (inline) |
| Physio | Patient → Case detail | Close case confirm (inline) |
| Physio | Patient → Case detail | Case document delete confirm (inline) |
| Physio | Session detail | Edit session info (inline) |
| Physio | Session detail | Add session exercise (inline row) |
| Physio | Session detail | Edit / remove exercise (inline) |
| Physio | Finance → Income statement | Quick entry — create transaction (embedded form) |
| Physio | Patient → Templates | Delete template confirm (inline row) |
| Patient | Profile | Identity target selector (multi-profile picker) |
| Patient | Reports | Approve reports access (inline action) |
| Patient | Reports | Decline reports access (inline action) |
| Patient | Reports | Dismiss care-team notice (inline action) |
| Patient | Case detail | Download case report PDF (inline export) |
| Patient | Case detail | Download session report PDF (inline export, per row) |

**Refs:** `PatientDetail.php` (Admin) + `patient-detail.blade.php`;  
`PatientProfile.php` + `profile.blade.php`; `PatientMedicalHistory.php`, `PatientSurgicalHistory.php`, `PatientRehabilitation.php`, `PatientFiles.php`;  
`PatientCaseDetail.php` + `cases/detail.blade.php` (+ `ManagesPhysicalExamination`); `PatientSessionDetail.php` + `sessions/detail.blade.php`;  
`IncomeStatement.php` + `finance/income-statement.blade.php`; `PatientTemplates.php` + `patient-templates.blade.php`;  
`Patient/Pages/Profile.php`, `Reports.php`, `CaseDetail.php`.

---

## Pattern F — full-page (non-`tm-*`) — 3

| Panel | Screen | Form / modal |
|-------|--------|--------------|
| Physio | Edit template | Template builder (full-page + footer save) |
| Patient | Profile | Identity & contact form (`wire:submit="saveProfile"`, `pt-*`) |
| Patient | Profile | Change password (`wire:submit="savePassword"`) |

**Refs:** `EditTemplate.php` + `templates/edit-template.blade.php`; `Patient/Pages/Profile.php` + `patient/pages/profile.blade.php`. The Patient profile loads `form-modal.css` only for the guardian confirm modal; the profile + password blocks are **not** Pattern A inline settings (no `<x-settings-save-confirm-modal>`).

---

## Pattern G — Filament `mountAction` + schema — 0

No active UI surfaces. Tests may still reference `mountAction('editTemplate')` — stale vs current Blade.

---

## Counts

| Pattern | Surfaces | Action |
|---------|----------|--------|
| A | 41 | Keep / extend |
| B | 2 | Migrate to A |
| B hybrid | 9 | Migrate to A |
| C | 1 | Migrate to A (greenfield-forbidden) |
| D | 2 | Migrate to A (`<x-confirm-modal>`) |
| E | 30 | Optional `tm-*` polish; not modal rewrites |
| F | 3 | Settings-style or `tm-*` migration when touched |
| G | 0 | Keep at zero |

**Total tracked surfaces:** 88

---

## View-only modals (not data-entry forms — excluded from counts)

| Panel | Screen | Modal | Shell |
|-------|--------|-------|-------|
| Admin | Plan details | View subscription | `<x-form-modal>` (read-only) |
| Admin | Plan details | View discount | `<x-form-modal>` (read-only) |
| Admin | System errors | View error details / stack trace | `<x-form-modal>` (read-only) |
| Admin | Activity logs | View audit log detail | `logs-page__modal-*` (Pattern D shell, read-only) |
| Physio | Patient → Templates | View fields | `@if ($showViewFieldsModal)` (Pattern B shell, read-only) |
| Physio | Patient profile | Unlink blocked notice (`unlink-blocked-modal`) | `<x-confirm-modal>` (informational only) |
| Physio | Preview template | Patient form preview | full-page (read-only) |

---

## Dormant partials (in repo, not mounted on any live page)

| Partial | Intended pattern | Note |
|---------|------------------|------|
| `deactivate-patient-confirm-modal.blade.php` | A | No `@include` / no open trigger in any Physio view |
| `reactivate-patient-confirm-modal.blade.php` | A | Same — unused |
| `assessments/template-picker-modal.blade.php` | B | Livewire props exist on `PatientAssessments`; view is a stub |
| `assessments/fill-form-modal.blade.php` | B | Bundled in `assessments/section.blade.php`, never `@include`d |
| `assessments/view-entry-modal.blade.php` | B | Read-only; not mounted |
| `patient/pages/partials/files-empty-state.blade.php` | — | Unreferenced |

Current `patients/folders/assessments.blade.php` is an empty placeholder — no assessment modals render.

---

## Recent migrations / additions (since 2026-05-31 inventory)

| Surface | From | To | Notes |
|---------|------|-----|-------|
| Physio Exercises list edit | D | A (`<x-form-modal>` + Alpine draft) | `exercise-form-modal` migrated off `physio-exercises-page.js`-only flow |
| Physio Patient → Cases — Edit case | *(new)* | A (`edit-case-modal`) | Distinct from inline case-info edit (E) |
| Physio Finance → Income statement | *(new)* | A + E | Edit/categories/delete modals + inline quick entry |
| Physio Patient profile — Book appointment | *(new)* | A (`booking-appointment-form-modal`) | |
| Physio Patient profile — Guardian handoff / delete patient | *(new)* | A | Replaces former deactivate/reactivate confirms (now dormant) |
| Admin Therapist details — Plan / manual-days subscription | *(new)* | A | Subscription duration + validity-days flows |
| Admin Plan details — Discounts (add / toggle) | *(new)* | A | + view-only discount/subscription modals |
| Admin Storage / Therapist details — Adjust quota | *(new)* | B hybrid | `strg-modal-*` custom shell |
| Admin System errors / Activity logs — Delete confirms | *(new)* | D | Custom Alpine modals |
| Physio Edit template — Question selector | *(new)* | C | Vanilla JS `[hidden]` backdrop |
| Patient panel (Profile / Reports / Case detail) | *(new)* | A + E + F | New panel: 1×A, 6×E, 2×F |

---

## Migration order (suggested)

1. **C** — Physio edit-template question selector → Pattern A modal (greenfield-forbidden pattern, highest priority).
2. **D** — Admin system-errors + activity-logs delete confirms → `<x-confirm-modal>`.
3. **B** — Patient templates create, case-detail new session → Pattern A.
4. **B hybrid** — Storage/therapist quota (`strg-modal-*`), appointments detail panel, case-detail upload/delete, session delete, Admin patient unlink/blocked/remove-guardian confirms.
5. **F** — Patient profile (forms + password) → settings-style inline + `<x-settings-save-confirm-modal>` / `<x-settings-password-confirm-modal>`; Physio template builder when next touched.
6. **E** — Visual `tm-*` pass on inline sections (optional; not modal rewrites).

---

## Related

- [01] overview_of_current_forms_types.md  
- [02] overview_and_difference_ways_of_forms_used_to_decide.md  
- [03] final_decision_forms_pattern.md  
- `.cursor/rules/theralink-form-modal-pattern.mdc`
