# Phase 16 Report — Presentation Split (PatientCaseDetail Field Modals)

**Date:** 2026-09-13  
**Reference:** `docs/[01] Checkpoints/filament pages/[01] phased-fat-pages-plan.md` (§ Phase 16)

---

## 1. Executive Summary

Phase 16 implemented the UI presentation split for `app/Filament/Physio/Patients/Pages/PatientCaseDetail.php`.

Prior to this phase, the page stood at **1,246 LOC** (domain-clean from Phase 6) while still owning edit-case, notes, referral, activities, discharge, close/delete/reopen modal state and mutations alongside session carousel, pain map, and chart orchestration.

Through Phase 16 (behavior freeze):
- Field-modal props/methods moved into `ManagesPatientCaseFieldModals`.
- Production hosts nested Livewire `PatientCaseFieldModals`; Pest keeps a parent Blade include bridge (`runningUnitTests()`).
- Parent `PatientCaseDetail.php` dropped from **1,246 LOC to 651 LOC** (below the &lt; 700 LOC exit threshold).
- Successful field mutations additionally dispatch `case-updated` so the parent summary refreshes.

**Out of scope:** ICD codes, referral letter uploads, insurance claims, discharge report generator, renaming referral to a drawer shell.

---

## 2. Component Architecture & Event Contract

| Artifact | Responsibility | LOC (approx.) |
|---|---|---|
| `Pages/PatientCaseDetail.php` | Header, sessions, chart, pain map, docs/templates; dual-hosts field-modal Concern for Pest | 651 |
| `Concerns/ManagesPatientCaseFieldModals.php` | Edit/notes/referral/activities/discharge/close/delete/reopen + display helpers | 630 |
| `Livewire/PatientCaseFieldModals.php` | Thin shell + open event listeners | ~95 |
| `livewire/patient-case-field-modals.blade.php` | Includes field modal partials | ~20 |

### Event contract

```
Alpine open → caseFormsWire().editCaseInfo() / openEditCase* / openCloseCaseModal
Child (or parent bridge) → Actions
Success → close-*-modal + case-updated
Parent #[On('case-updated')] → unset($this->case, $this->patient)
```

Delete-case confirm remains parent-hosted (`$wire.showDeleteCaseModal`).

---

## 3. Test Verification

| Suite | Result |
|---|---|
| `PatientCaseFieldModalsTest` | **3 passed** |
| `PatientCaseDetailSectionMutationTest` | **4 passed** |
| `PatientCaseDetailReferralSaveTest` | **10 passed** |
| `DischargeSummaryTest` | **13 passed** |
| `ClosedCaseReadOnlyTest` | **8 passed** |

---

## 4. LOC Tracking

| Metric | Before | After | Δ |
|---|---|---|---|
| `PatientCaseDetail.php` | 1,246 | **651** | **−595 (−48%)** |

Exit criteria fulfilled for the behavior-freeze field-modal scope.
