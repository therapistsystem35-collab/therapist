# Phase 13 Report — Presentation Split (PatientsList Add-Patient Modal)

**Date:** 2026-09-13  
**Reference:** `docs/[01] Checkpoints/filament pages/[01] phased-fat-pages-plan.md` (§ Phase 13)

---

## 1. Executive Summary

Phase 13 implemented the UI presentation split for `app/Filament/Physio/Pages/PatientsList.php`.

Prior to this phase, the page stood at **1,527 LOC** (domain-clean from Phase 1) because it still owned the full Add Patient modal: form props, search state machine, guardian capture, create/link mutations, and draft-related Livewire hooks — alongside the patient table, filters, pins, and cursor pagination.

Through Phase 13 (behavior freeze — **create-only**):
- Modal state and mutations moved into `ManagesAddPatientModal`.
- Production hosts a nested Livewire child `PhysioPatientModal`; Pest keeps a parent Blade include bridge (`runningUnitTests()`), matching Phase 10.
- Parent `PatientsList.php` dropped from **1,527 LOC to 687 LOC** (below the &lt; 700 LOC exit threshold).

**Out of scope (deferred):** edit slide-over, portal activation modal, emergency contact fields, inventing a `patient-saved` in-place list refresh. Success still redirects to `PatientProfile`.

---

## 2. Component Architecture & Event Contract

### Structural Split

| Artifact | Responsibility | LOC (approx.) |
|---|---|---|
| `Pages/PatientsList.php` | Table, filters, pins, cursor pagination, portal badges; dual-hosts `ManagesAddPatientModal` for Pest | 687 |
| `Concerns/ManagesAddPatientModal.php` | Add form props, search/create/link, guardian helpers, phone duplicate guard | 846 |
| `Livewire/PhysioPatientModal.php` | Thin shell + `#[On('open-add-patient')]` | 28 |
| `livewire/physio-patient-modal.blade.php` | Includes shared add-patient modal partial | ~3 |
| `partials/add-patient-modal.blade.php` | Pattern A form-modal markup (unchanged UX) | 569 |

### Event Communication Contract

```
[Toolbar Add Patient]
       │
       ▼ Alpine (instant)
  createModalOpen = true
  addPatientDraftPrepareOpen(addPatientWire())
  Livewire.dispatch('open-add-patient')
       │
       ▼
[PhysioPatientModal]
  #[On('open-add-patient')] → resetAddModal()
       │
       ├── CreatePatientAction / CheckPatientPhoneDuplicateAction / PatientSearchService
       │
       ▼
  dispatch('close-add-patient-modal') + redirect PatientProfile
       │
       ▼
[Parent Alpine]
  x-on:close-add-patient-modal.window → createModalOpen = false + draft saved cleanup
```

`addPatientWire()` resolves the nested modal Livewire component in production and falls back to the parent `$wire` under the Pest test bridge.

---

## 3. Test Verification

| Suite | Result |
|---|---|
| `tests/Feature/Filament/Physio/PhysioPatientModalTest.php` | **4 passed** (16 assertions) |
| `tests/Feature/Filament/Physio/FormDraftPersistencePhase2Test.php` | **6 passed** |
| `tests/Feature/Filament/Physio/PatientsListPageTest.php` | **66 passed** (incl. guardian + phone suites) |

**Combined gate:** 76 passed (430 assertions).

Also aligned one outdated phone-storage assertion (`01844622` → `+9611844622` E.164) and draft-wiring expectations to `addPatientWire()` / `modalWire`.

---

## 4. LOC Tracking Summary

| Metric | Before Phase 13 | After Phase 13 | Δ |
|---|---|---|---|
| `PatientsList.php` | 1,527 | **687** | **−840 (−55%)** |
| `ManagesAddPatientModal.php` | — | 846 | (extracted) |
| `PhysioPatientModal.php` | — | 28 | (new) |

Exit criteria from the phased plan are fulfilled for the create-only scope.
