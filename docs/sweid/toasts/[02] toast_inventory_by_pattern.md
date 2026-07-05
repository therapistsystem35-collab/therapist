# Toast inventory by pattern

**Updated:** 2026-07-06 (post Pattern G migration)  
**Reference (correct):** [physio-panel-toasts.md](../references/physio-panel-toasts.md)  
**Overview:** [01] overview_of_toast_patterns.md

---

## Summary totals (current)

| Pattern | ID | Current runtime | vs reference |
|---------|----|-----------------|--------------|
| `Notification::make()` direct | A | Active across ~25 PHP files | ✅ Correct |
| `NotifiesWithFilament` trait / page helpers | B | **10 pages** on shared trait + **11 pages** with private helpers | ✅ Correct |
| `dispatch('notify')` | C | **0** | ✅ Eliminated |
| `notify-toast` partial `@include` | D | **0** | ✅ Eliminated |
| `patientInfoToast` Alpine | E | **0** | ✅ Eliminated |
| `pcd-toast` / `appt-toast` | F | **0** Blade + **0** CSS | ✅ Eliminated |
| JS `showToast()` + flash | G | **0** | ✅ Eliminated |
| `dispatchPageToast()` JS bridge | H | **0** | ✅ Eliminated |
| `@notify.window` edit-mode coupling | I | **0** — profile uses `*-edit-close` events | ✅ Fixed |

**Verification commands (2026-07-06):**
```bash
rg "dispatch\('notify'" app/Filament          # → 0
rg "@include\('filament.shared.notify-toast" resources/  # → 0
rg "pcd-toast|appt-toast" resources/ public/  # → 0
rg "patientInfoToast" resources/views/          # → 0
rg "showToast|toastVisible|physio_exercises_flash_toast" public/js resources/views/filament/physio/pages  # → 0
rg "filament.shared.notify-toast" resources/    # → 0
```

---

## Pattern C migration (completed 2026-07-06)

Migrated **54 dispatches** in **9 PHP files** to [`NotifiesWithFilament`](../../../app/Filament/Concerns/NotifiesWithFilament.php):

| Panel | Screen | PHP file | Was `# dispatch` |
|-------|--------|----------|-----------------:|
| Physio | Appointments | `Physio/Pages/Appointments.php` | 21 |
| Physio | Patient profile | `Physio/Patients/Pages/PatientProfile.php` | 12 |
| Physio | Case detail | `Physio/Patients/Pages/PatientCaseDetail.php` | 10 |
| Physio | Session detail | `Physio/Patients/Pages/PatientSessionDetail.php` | 4 |
| Physio | Patient templates | `Physio/Patients/Pages/PatientTemplates.php` | 2 |
| Physio | Assessments | `Physio/Patients/Pages/PatientAssessments.php` | 1 |
| Physio | Physical exam trait | `Physio/Patients/Concerns/ManagesPhysicalExamination.php` | 1 |
| Admin | Therapist details | `Admin/Pages/Therapist/TherapistDetails.php` | 2 |
| Admin | Storage | `Admin/Pages/Storage/StoragePage.php` | 1 |

Also migrated **5× Pattern H** (`dispatchPageToast`) on Therapist details → `notifySuccess` / `notifyError` / `notifyWarning`.

**Profile Pattern I fix:** Replaced 4× `@notify.window` message-match listeners with dedicated events: `contact-details-edit-close`, `patient-info-edit-close`, `insurance-edit-close`, `activities-edit-close`.

---

## Pattern G migration (completed 2026-07-06)

Migrated physio exercises library + details from client-side `showToast()` to Pattern B:

| Change | Files |
|--------|-------|
| Added `NotifiesWithFilament` to pages | `Physio/Pages/Exercises.php`, `Physio/Pages/ExerciseDetails.php` |
| Unified write-path notifications | `Physio/Concerns/HandlesPhysioExerciseWrite.php` |
| Delete + redirect via Livewire | `ExerciseDetails::deleteExerciseAndRedirect()` |
| Client fetch error bridge | `Exercises::notifyClientError()` |
| Removed JS toast stack | `public/js/filament/filament/exercises.js` |
| Removed Blade shells + CSS | `exercises.blade.php`, `exercise-details.blade.php`, `exercises.css` |

---

## UI renderer cleanup (D / E / F — completed)

### Pattern D — `notify-toast` partial

| Item | Status |
|------|--------|
| `resources/views/filament/shared/notify-toast.blade.php` | ✅ Deleted 2026-07-06 |
| Former includes: therapist-details, storage, session detail | ✅ Removed during C migration |

---

### Pattern E — `patientInfoToast` Alpine

| Panel | Screen | Blade file | Status |
|-------|--------|------------|--------|
| Physio | Patient profile | `profile.blade.php` | ✅ Removed |
| Physio | Patient templates | `patient-templates.blade.php` | ✅ Removed |
| Physio | Assessments | `folders/assessments.blade.php` | ✅ Removed |
| Physio | Cases list | `cases/index.blade.php` | ✅ Removed 2026-07-06 |

---

### Pattern F — `pcd-toast` / `appt-toast`

| Panel | Screen | Blade | CSS | Status |
|-------|--------|-------|-----|--------|
| Physio | Case detail | `cases/detail.blade.php` | `patientCaseDetail.css` | ✅ Removed |
| Physio | Appointments | `appointments.blade.php` | `appointments.css` | ✅ Removed |

---

## Section A — Correct patterns (current)

### Pattern B — `NotifiesWithFilament` shared trait

**File:** `app/Filament/Concerns/NotifiesWithFilament.php`

| Method | Filament chain |
|--------|----------------|
| `notifySuccess($message)` | `->success()->send()` |
| `notifyError($message)` | `->danger()->send()` |
| `notifyWarning($message)` | `->warning()->send()` |
| `notifyValidationFailure($e)` | `->danger()->body(...)->send()` |

**Pages using trait:**

| Panel | Screen | PHP file |
|-------|--------|----------|
| Admin | Storage | `Admin/Pages/Storage/StoragePage.php` |
| Admin | Therapist details | `Admin/Pages/Therapist/TherapistDetails.php` |
| Physio | Appointments | `Physio/Pages/Appointments.php` |
| Physio | Patient profile | `Physio/Patients/Pages/PatientProfile.php` |
| Physio | Case detail | `Physio/Patients/Pages/PatientCaseDetail.php` |
| Physio | Session detail | `Physio/Patients/Pages/PatientSessionDetail.php` |
| Physio | Patient templates | `Physio/Patients/Pages/PatientTemplates.php` |
| Physio | Assessments | `Physio/Patients/Pages/PatientAssessments.php` |
| Physio | Exercises list | `Physio/Pages/Exercises.php` |
| Physio | Exercise details | `Physio/Pages/ExerciseDetails.php` |

**Trait host for concerns:** `ManagesPhysicalExamination` calls `$this->notifySuccess()` on `PatientCaseDetail`. `HandlesPhysioExerciseWrite` requires `NotifiesWithFilament` on consuming pages.

---

### Pattern B — Private page helpers (pre-trait pages)

Pages that define their own `notifySuccess` / `notifyError` / `notifyValidationFailure` (optional refactor to shared trait):

| Panel | Screen | PHP file | Helpers |
|-------|--------|----------|---------|
| Physio | Medical history | `PatientMedicalHistory.php` | all 3 |
| Physio | Surgical history | `PatientSurgicalHistory.php` | all 3 |
| Physio | Rehabilitation | `PatientRehabilitation.php` | all 3 |
| Physio | Files | `PatientFiles.php` | all 3 |
| Physio | Settings | `Settings.php` | validation only |
| Admin | Plan details | `PlanDetails.php` | validation only |
| Admin | Subscription plans | `SubscriptionPlans.php` | validation only |
| Admin | Exercises list | `Exercises.php` | validation only |
| Admin | Exercise details | `ExerciseDetails.php` | validation only |
| Admin | Templates | `Templates.php` | validation only |
| Admin | System settings | `SystemSettings.php` | validation only |

---

### Pattern A — Direct `Notification::make()`

Still used on pages not yet on shared trait, traits (`ManagesPatientPortalActivation`), and inline one-offs (e.g. `PatientCases.php` create/edit case).

---

## Section B — Remaining legacy (current)

_No active legacy toast patterns. Pattern G eliminated 2026-07-06._

<details>
<summary>Pattern G — historical (pre-migration)</summary>

| File | Role |
|------|------|
| `public/js/filament/filament/exercises.js` | `showToast()`, flash via `physio_exercises_flash_toast` |
| `resources/views/filament/physio/pages/exercises.blade.php` | `.toast` shell |
| `resources/views/filament/physio/pages/exercise-details.blade.php` | `.toast` shell + inline calls |
| `public/css/filament/Physio/Pages/exercises.css` | `.toast` styles |

</details>

---

## Section C — Per-screen rollup (current)

| Panel | Screen | PHP | Blade / JS | Pattern(s) | Aligned? | Notes |
|-------|--------|-----|------------|------------|----------|-------|
| Admin | Patients list | `Patients.php` | — | A | ✅ | |
| Admin | Patient detail | `PatientDetail.php` | — | A (+ portal trait) | ✅ | |
| Admin | Therapists list | `Therapists.php` | — | A | ✅ | |
| Admin | Therapist details | `TherapistDetails.php` | — | B (trait) | ✅ | C+H+D removed |
| Admin | Subscription plans | `SubscriptionPlans.php` | — | A + B | ✅ | |
| Admin | Plan details | `PlanDetails.php` | — | A + B | ✅ | |
| Admin | Exercises list | `Exercises.php` | — | A + B | ✅ | |
| Admin | Exercise details | `ExerciseDetails.php` | — | A + B | ✅ | |
| Admin | Templates | `Templates.php` | — | A + B | ✅ | |
| Admin | System settings | `SystemSettings.php` | — | A + B | ✅ | |
| Admin | Storage | `StoragePage.php` | — | B (trait) | ✅ | D removed |
| Physio | Patients list | `PatientsList.php` | — | A | ✅ | |
| Physio | Patient profile | `PatientProfile.php` | — | B (trait) | ✅ | C+E+I removed |
| Physio | Cases list | `PatientCases.php` | — | B | ✅ | D+E removed |
| Physio | Case detail | `PatientCaseDetail.php` | — | B (trait) | ✅ | C+F removed |
| Physio | Session detail | `PatientSessionDetail.php` | — | B (trait) | ✅ | C+D removed |
| Physio | Medical history | `PatientMedicalHistory.php` | — | A + B | ✅ | Reference page |
| Physio | Surgical history | `PatientSurgicalHistory.php` | — | A + B | ✅ | |
| Physio | Rehabilitation | `PatientRehabilitation.php` | — | A + B | ✅ | |
| Physio | Files | `PatientFiles.php` | — | A + B | ✅ | |
| Physio | Assessments | `PatientAssessments.php` | — | B (trait) | ✅ | C+E removed |
| Physio | Patient templates | `PatientTemplates.php` | — | B (trait) | ✅ | C+E removed |
| Physio | Appointments | `Appointments.php` | — | B (trait) | ✅ | C+F removed |
| Physio | Exercises list | `Exercises.php` + trait | `exercises.js` | B | ✅ | G removed |
| Physio | Exercise details | `ExerciseDetails.php` + trait | `exercises.js` | B | ✅ | G removed |
| Physio | Settings | `Settings.php` | — | A + B | ✅ | |
| Physio | Subscription | `Subscription.php` | — | A | ✅ | |
| Physio | Income statement | `IncomeStatement.php` | — | A | ✅ | |
| Patient | Profile | `Profile.php` | — | A | ✅ | |
| Patient | Reports | `Reports.php` | — | A | ✅ | |

**Totals:** 30 fully aligned · 0 hybrid · 0 partial

---

## Section D — Orphans / dead code (current)

| Item | Location | Status |
|------|----------|--------|
| `plan-toast` CSS | `public/css/filament/Admin/Pages/plan-modal.css` | Orphan — out of scope |
| Domain notification inbox | `app/Domains/Notifications/` | N/A — not toast UI |

---

## Remaining migration priority

1. **Optional** — refactor pre-trait private helper pages to `NotifiesWithFilament`
2. **Optional** — refactor `PatientCases.php` to use trait instead of inline `Notification::make()`

---

## Pre-migration baseline (historical — 2026-07-06 initial scan)

<details>
<summary>Pattern counts before C migration (click to expand)</summary>

| Pattern | ID | Was | Files |
|---------|----|----:|-------|
| `Notification::make()` direct | A | 139 | 25 PHP files |
| Page helpers | B | 59 calls | 11 pages |
| `dispatch('notify')` | C | 54 | 9 PHP files |
| `notify-toast` partial | D | 3 includes | 1 partial + 3 pages |
| `patientInfoToast` | E | 4 Blade pages | 4 views |
| `pcd-toast` / `appt-toast` | F | 2 pages | 2 views + 2 CSS |
| JS `showToast()` | G | 22 calls | 1 JS + 2 views |
| `dispatchPageToast()` | H | 5 calls | 1 page |
| Edit-mode `@notify.window` | I | 4 listeners | profile sections |

**Pre-migration alignment:** 20/30 screens (67%) fully aligned.

</details>
