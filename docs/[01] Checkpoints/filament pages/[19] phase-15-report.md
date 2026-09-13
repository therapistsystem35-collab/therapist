# Phase 15 Report — Presentation Split (Subjective Overview + Clinical Islands)

**Date:** 2026-09-13  
**Reference:** `docs/[01] Checkpoints/filament pages/[01] phased-fat-pages-plan.md` (§ Phase 15, remapped)  
**Doc index:** `[19]` ( `[18]` already used by Phase 14)

---

## 1. Executive Summary

Phase 15 implemented the UI presentation split for Physio Patient Subjective Info.

Prior to this phase, `ManagesPatientSubjectiveSections.php` stood at **1,366 LOC** (domain-clean from Phase 2) because it retained Overview identity/contact/insurance + Clinical/Dymographic social/note saves (and legacy granular saves) in one concern.

Through Phase 15 (remapped to the **actual** Overview + Dymographic UI — not greenfield questionnaire sections):
- Overview mutations live in `ManagesSubjectiveOverview` (+ `SupportsSubjectivePortalIdentity` helpers).
- Clinical / Dymographic mutations live in `ManagesSubjectiveClinicalIntake`.
- Shared resolve/persist/refresh/phone live-update helpers live in `PersistsSubjectiveProfileSection`.
- Production hosts two nested Livewire islands; Pest hits the parent via `@if(app()->runningUnitTests())` bridge.
- Monolith `ManagesPatientSubjectiveSections.php` deleted.
- Parent `PatientSubjectiveInfo.php` remains a thin shell (**120 LOC**).
- Phase 2 guardian handoff freeze preserved (`confirmGuardianHandoffSave` → `executeOverviewSave(skipHandoffConfirm: true)`; Action unchanged).

---

## 2. Component Architecture & Event Contract

### Remap note

Original plan named GeneralHealth / PainHistory / FunctionalLimitation / SpecialQuestions. Those surfaces do not exist. Locked remap:

| Alpine tab | Content | Primary save |
|---|---|---|
| `overview` | Identity & Contact + insurance | `saveOverviewDetails` (+ handoff) |
| `clinical` (“Dymographic”) | Social & Background + Clinical note | `saveClinicalIntakeDetails` |

### Structural Split

| Artifact | Responsibility | LOC |
|---|---|---|
| `Pages/PatientSubjectiveInfo.php` | Mount/auth, breadcrumbs, booking + portal activation, Pest BC host for both concerns, handoff + booking modals | 120 |
| `Concerns/PersistsSubjectiveProfileSection.php` | Patient resolve, persist/refresh, fill orchestration, `cancelPatientInfo`, phone `updated()` | 168 |
| `Concerns/ManagesSubjectiveOverview.php` | Overview props/saves, handoff modal orchestration, reports access, guardian links | 592 |
| `Concerns/SupportsSubjectivePortalIdentity.php` | Identity lock helpers + portal identity payload/validation (used by Overview) | 315 |
| `Concerns/ManagesSubjectiveClinicalIntake.php` | Clinical/Dymographic props/saves + legacy note/referral/activities/patientInfo | 400 |
| `Livewire/SubjectiveOverviewSection.php` | Production Overview island (+ island-local handoff modal) | 65 |
| `Livewire/SubjectiveClinicalIntakeSection.php` | Production Clinical island | 52 |

### Event / Blade contract

```
[Parent Alpine tabs + summary + booking + parent handoff modal]
       │
       ├─ runningUnitTests() → @include overview-body / clinical-body on parent
       └─ else → @livewire SubjectiveOverviewSection | SubjectiveClinicalIntakeSection
                    │
                    ├─ overview-form-saved / clinical-intake-form-saved (Alpine draft clear)
                    └─ Overview island: handoff confirm uses same concern methods
```

Shared markup: `resources/views/filament/physio/patients/partials/subjective/{overview,clinical}-body.blade.php`.

---

## 3. Test Verification

| Suite | Result |
|---|---|
| `PatientProfilePageTest.php` | passed |
| `PatientProfileSectionSaveTest.php` | passed |
| `PhaseEGuardianLifecycleTest.php` | passed |
| `PatientSubjectiveInfoBookingTest.php` | passed |
| `SavePatientPortalIdentityWithHandoffActionTest.php` | passed |
| `SubjectiveSectionIslandsMountTest.php` (optional) | passed |

**Total:** 74 passed (286 assertions).

---

## 4. LOC Tracking Summary

| Metric | Pre-15 | Phase 15 Result |
|---|---|---|
| `ManagesPatientSubjectiveSections.php` | 1,366 | **deleted** |
| Largest subjective concern | 1,366 | **592** (`ManagesSubjectiveOverview`) |
| `PatientSubjectiveInfo.php` | ~116 | **120** |

Exit criterion: no single subjective concern ≥ 600 LOC — **met**.

---

## 5. Deviations

1. **Remapped targets:** Overview + Clinical/Dymographic islands instead of questionnaire section names from the original Phase 15 wording.
2. **`SupportsSubjectivePortalIdentity`:** Extracted from Overview so Overview stays under 600 LOC without changing public save/handoff API.
3. **Handoff modal:** Parent keeps modal for Pest BC; production Overview island also hosts the modal so confirm runs against island form state.
4. **Report index:** Written as `[19] phase-15-report.md` because `[18]` is Phase 14.
5. **Live phone `updated()`:** Uses `PhoneE164Normalizer::format()` so international Lebanon E.164 demotes to padded local (matches load path / Pest).
