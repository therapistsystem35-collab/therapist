# Forms inventory by pattern

**Target:** Pattern A — see [03] final_decision_forms_pattern.md  
**Updated:** 2026-05-31 (full repo scan — Admin + Physio Filament panels)

**Scan notes:** Counts are **UI surfaces** (one create/edit/confirm/upload flow each), not page count. Shared partials reused on multiple screens are listed once with screen scope in parentheses. Legacy CSS (`plan-modal.css`) remains in repo but **no Blade surface** uses `plan-modal__*` anymore.

---

## Pattern A (standard & migrated) — 27

| Panel  | Screen | Form / modal |
|--------|--------|--------------|
| Admin  | Therapists | Create therapist |
| Admin  | Therapists | Delete confirm (`<x-confirm-modal>`) |
| Admin  | Therapist details | Edit therapist |
| Admin  | Subscription plans | Add plan |
| Admin  | Subscription plans | Edit plan (list — Alpine draft) |
| Admin  | Plan details | Edit plan |
| Admin  | Plan details | Delete confirm (`<x-confirm-modal>`) |
| Admin  | Templates | Create template |
| Admin  | Templates | Edit template (Alpine draft) |
| Admin  | Exercises | Create exercise |
| Admin  | Exercises | Edit exercise (list — Alpine draft) |
| Admin  | Exercise details | Edit exercise |
| Admin  | Exercise details | Delete confirm (`<x-confirm-modal>`) |
| Admin  | System settings | Inline sections + save confirm (`<x-settings-save-confirm-modal>`) |
| Admin  | Patients | Add patient |
| Physio | Exercises | Create exercise |
| Physio | Exercise details | Edit exercise |
| Physio | Exercise details | Delete confirm (`<x-confirm-modal>`) |
| Physio | Patients list | Add patient |
| Physio | Patient profile | Create case (`create-case-modal`) |
| Physio | Patient → Cases | New case (`create-case-modal`) |
| Physio | Patient profile | Deactivate patient (`<x-confirm-modal>`) |
| Physio | Patient profile | Reactivate patient (`<x-confirm-modal>`) |
| Physio | Patient profile | Delete patient (`<x-confirm-modal>`) |
| Physio | Patient profile | Export record (`export-modal`) |
| Physio | Patient → Case detail | Export case (`export-modal`) |
| Physio | Settings | Inline tabbed sections + save confirm (`<x-settings-save-confirm-modal>`) |

**Refs:** `Therapists.php` + `AddTherapist.blade.php`;  
`SubscriptionPlans.php` + `add/edit-subscription-plan-modal`;  
`Patients.php` (Admin) + `add-patient-modal.blade.php`;  
`PatientsList.php` + `add-patient-modal.blade.php`;  
`PatientCases.php` + `create-case-modal.blade.php`;  
`SystemSettings.php` / `Settings.php` + `settings-save-confirm-modal.blade.php`.

---

## Pattern B — Livewire `$show*` + `@if` / `wire:click` open — 6

| Panel | Screen | Form / modal |
|-------|--------|--------------|
| Physio | Patient → Templates | Create template |
| Physio | Patient → Templates | View fields |
| Physio | Patient → Assessments (also case detail, session detail) | Template picker |
| Physio | Patient → Assessments (also case detail, session detail) | Fill assessment |
| Physio | Patient → Assessments (also case detail, session detail) | View entry (read-only) |
| Physio | Patient → Files → Documents | Upload document |

**Refs:** `PatientTemplates.php` + `patient-templates.blade.php`;  
`ManagesTemplateAssessments` + `template-picker-modal` / `fill-form-modal` / `view-entry-modal`;  
`PatientFiles.php` + `folders/documents.blade.php`.

---

## Pattern B (hybrid) — Livewire bool + Alpine/CSS show — 8

| Panel | Screen | Form / modal |
|-------|--------|--------------|
| Admin | Patients | Delete patient confirm (`@entangle` + `tm-overlay`) |
| Admin | Patient detail | Disable account confirm (`@entangle` + `tm-overlay`) |
| Physio | Patient → Case detail | New session |
| Physio | Patient → Case detail | Document upload panel |
| Physio | Patient → Case detail | Delete case confirm |
| Physio | Session detail | Delete session confirm |
| Physio | Appointments | Add/edit slideover |
| Physio | Appointments | Detail panel |

**Refs:** `Patients.php` + `patients.blade.php`; `PatientDetail.php` + `patient-detail.blade.php`;  
`PatientCaseDetail.php` + `cases/detail.blade.php`;  
`PatientSessionDetail.php` + `sessions/detail.blade.php`;  
`Appointments.php` + `appointments.blade.php`.

---

## Pattern C — plan-modal + vanilla JS — 0

No active Blade surfaces. `public/css/filament/Admin/Pages/plan-modal.css` is legacy CSS only.

---

## Pattern D — Alpine `x-model` + JS submit — 1

| Panel | Screen | Form / modal |
|-------|--------|--------------|
| Physio | Exercises (list) | Edit exercise (`exercise-form-modal.blade.php` — Alpine draft, not `tm-*`) |

**Ref:** `Exercises.php` + `exercise-form-modal.blade.php` + `physio-exercises-page.js`. Create on same page is **Pattern A** (`create-exercise-modal`).

---

## Pattern E — inline / embedded — 7

| Panel | Screen | Form / UI |
|-------|--------|-----------|
| Physio | Patient folder | Medical history add/edit |
| Physio | Patient folder | Surgical history add/edit |
| Physio | Patient folder | Rehabilitation add/edit |
| Physio | Patient profile | Info, referral, medications, notes (inline edit sections) |
| Physio | Patient profile | Book appointment panel |
| Physio | Patient → Case detail | Edit case info (inline) |
| Physio | Session detail | Add exercise inline |

**Refs:** `PatientMedicalHistory.php`, `PatientSurgicalHistory.php`, `PatientRehabilitation.php`;  
`PatientProfile.php` + `profile.blade.php`; `PatientCaseDetail.php`; `PatientSessionDetail.php`.

---

## Pattern F — full-page (non-`tm-*`) — 0

No active surfaces. Admin + Physio settings migrated to **Pattern A inline settings variant** (2026-05-31).

---

## Pattern G — Filament `mountAction` + schema — 0

No active UI surfaces. Admin Templates edit uses **Pattern A** (`edit-template-modal`). Tests may still reference `mountAction('editTemplate')` — stale vs current Blade.

---

## Counts

| Pattern | Surfaces | Action |
|---------|----------|--------|
| A | 27 | Keep / extend |
| B | 6 | Migrate to A |
| B hybrid | 8 | Migrate to A |
| C | 0 | Keep at zero |
| D | 1 | Migrate edit to A (Alpine draft + `tm-*`) |
| E | 7 | Optional `tm-*` polish; not modal rewrites |
| F | 0 | Migrated to Pattern A (inline settings) |
| G | 0 | Keep at zero |

**Total tracked surfaces:** 49

---

## Recent migrations (since 2026-05-26 inventory)

| Surface | From | To | Date |
|---------|------|-----|------|
| Admin System settings | F | A (inline + confirm modal) | 2026-05-31 |
| Physio Settings | F | A (inline + confirm modal) | 2026-05-31 |
| Physio Patient → Cases — New case | B hybrid | A (`create-case-modal`) | 2026-05-31 |
| Admin Patients — Add patient | *(new)* | A | pre-2026-05-31 |
| Physio Patients list — Add patient | B | A | pre-2026-05-31 |

---

## Migration order (suggested)

1. **D** — Physio Exercises list edit → Pattern A Alpine draft + `tm-*` (align with Admin exercises)
2. **B** — Patient templates, assessments (picker / fill / view), document upload
3. **B hybrid** — Case detail (session, upload, delete), session delete, appointments slideover/detail, Admin patient delete/disable confirms
4. **E** — Visual `tm-*` pass on inline sections (optional)

---

## Related

- [01] overview_of_current_forms_types.md  
- [02] overview_and_difference_ways_of_forms_used_to_decide.md  
- [03] final_decision_forms_pattern.md  
- `.cursor/rules/theralink-form-modal-pattern.mdc`
