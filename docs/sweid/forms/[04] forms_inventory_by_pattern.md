# Forms inventory by pattern

**Target:** Pattern A — see [03] final_decision_forms_pattern.md  
**Updated:** 2026-05-26 (repo scan)

---

## Pattern A (standard & migrated) — 13

| Panel  | Screen            | Form / modal                       |
|--------|-------------------|------------------------------------|
| Admin  | Therapists        | Create therapist                   |
| Admin  | Therapists        | Delete confirm (`<x-confirm-modal>`) |
| Admin  | Therapist details | Edit therapist                     |
| Admin  | Subscription plans| Add plan                           |
| Admin  | Subscription plans| Edit plan (list + plan details)    |
| Admin  | Plan details      | Delete confirm (`<x-confirm-modal>`) |
| Admin  | Templates         | Create template                    |
| Admin  | Templates         | Edit template                      |
| Admin  | Exercises         | Create, edit (list)                |
| Admin  | Exercise details  | Edit, delete                       |
| Physio | Exercises         | Create                             |
| Physio | Exercise details  | Edit                               |
| Physio | Patients list     | Add patient                        |

**Refs:** `Therapists.php` + `AddTherapist.blade.php`;  
`SubscriptionPlans.php` + `add/edit-subscription-plan-modal`;  
`PatientsList.php` + `add-patient-modal.blade.php`;  
`Exercises.php` + corresponding modals/partials.

## Pattern B — Livewire `$show*` + `@if` / `wire:click` open — 5

| Panel | Screen | Form / modal |
|-------|--------|----------------|
| Physio | Patient → Templates | Create template |
| Physio | Patient → Templates | View fields |
| Physio | Patient → Assessments | Template picker |
| Physio | Patient → Assessments | Fill assessment |
| Physio | Patient → Files → Documents | Upload document |

---

## Pattern B (hybrid) — Livewire bool + Alpine/CSS show — 8

| Panel | Screen | Form / modal |
|-------|--------|----------------|
| Physio | Patient profile | Create case drawer |
| Physio | Patient profile | Deactivate / reactivate / delete patient |
| Physio | Patient profile, Case detail | Export record |
| Physio | Patient → Cases | New case |
| Physio | Patient → Case detail | New session |
| Physio | Patient → Case detail | Document upload panel |
| Physio | Session detail | Delete session confirm |
| Physio | Appointments | Add/edit slideover + detail panel |

---

## Pattern C — plan-modal + vanilla JS — 0

No active surfaces.

---

## Pattern D — Alpine `x-model` + JS submit — 1

| Panel | Screen | Form / modal |
|-------|--------|----------------|
| Physio | Exercise details | Delete |

---

## Pattern E — inline / embedded — 5

| Panel | Screen | Form / UI |
|-------|--------|-----------|
| Physio | Patient folder | Medical history add/edit |
| Physio | Patient folder | Surgical history add/edit |
| Physio | Patient folder | Rehabilitation add/edit |
| Physio | Patient profile | Info, referral, medications, notes |
| Physio | Session detail | Add exercise inline |

---

## Pattern F — full-page — 2

| Panel | Screen | Notes |
|-------|--------|--------|
| Admin | System settings | `wire:model` on page |
| Physio | Settings | Mostly static placeholders (not wired) |

---

## Pattern G — Filament `mountAction` + schema — 0

No active surfaces.

---

## Counts

| Pattern | Surfaces | Action |
|---------|----------|--------|
| A | 13 | Keep |
| B | 5 | Migrate to A |
| B hybrid | 8 | Migrate to A |
| C | 0 | Keep at zero |
| D | 1 | Migrate or keep D for heavy client UX |
| E | 5 | Optional `tm-*`; not modal rewrites |
| F | 2 | Keep F; optional shared input styles |
| G | 0 | Keep at zero |

---

## Migration order (suggested)

1. C — Templates and/or Subscription plans  
2. B — Patient templates, assessments, document upload  
3. B hybrid — Profile, cases, export, sessions, appointments  
4. C — Therapist edit when enabled  
5. D — Exercises (if same modal shell wanted)  
6. E / F — Visual pass only  

---

## Related

- [01] overview_of_current_forms_types.md  
- [02] overview_and_difference_ways_of_forms_used_to_decide.md  
- [03] final_decision_forms_pattern.md  
- `.cursor/rules/theralink-form-modal-pattern.mdc`
