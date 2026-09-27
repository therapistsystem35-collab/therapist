# Phase 19 Report — Presentation Split (Physio Add-Patient Concern & Admin↔Physio twin)

**Date:** 2026-09-13  
**Reference:** `docs/[01] Checkpoints/filament pages/[01] phased-fat-pages-plan.md` (§ Phase 19)

---

## 1. Executive Summary

Phase 13 extracted Add Patient into `ManagesAddPatientModal` (**846 LOC**) hosted by `PhysioPatientModal` / `PatientsList` (Pest bridge). Phase 19 shrinks that fat Concern into focused traits behind a thin facade and shares identical Admin↔Physio presentation helpers (phone normalise + duplicate-result apply + Alpine field mapper).

| Artifact | Before | After |
|---|---|---|
| `ManagesAddPatientModal.php` | **846** | **23** (facade) |
| `ManagesAddPatientFormState.php` | — | 175 |
| `ManagesAddPatientSearch.php` | — | 191 |
| `ManagesAddPatientCreate.php` | — | 424 |
| Shared `NormalizesAddPatientFormPhones` | — | 39 |
| Shared `AppliesPatientPhoneDuplicateResult` | — | 65 |
| Shared `AddPatientFormPayloadMapper` | — | 76 |
| `PhysioPatientModal.php` | 28 (unchanged shell) | 28 |
| `ManagesAdminPatientModal.php` | 754 | 711 (uses shared traits) |

Exit: `ManagesAddPatientModal.php` ≪ 400 LOC. Domain create / phone-duplicate Eloquent remains in Application Actions only.

---

## 2. Component Architecture

### Structural split

```
ManagesAddPatientModal (facade)
 ├── ManagesAddPatientFormState   // props, reset, hydrate, practice flags
 ├── ManagesAddPatientSearch      // idle/results/toomany/notfound
 └── ManagesAddPatientCreate     // link + createNew + createDirect + DTO build
```

Hosts unchanged:
- Production: `PhysioPatientModal` `use ManagesAddPatientModal`
- Pest bridge: `PatientsList` `use ManagesAddPatientModal`

### Shared Admin↔Physio helpers

| Helper | Path | Used by |
|---|---|---|
| Phone normalise + guardian sync | `app/Filament/Concerns/NormalizesAddPatientFormPhones.php` | Physio FormState + Admin modal |
| Duplicate Action → Livewire errors/cache/search reset | `app/Filament/Concerns/AppliesPatientPhoneDuplicateResult.php` | Physio Create + Admin modal |
| Alpine `addForm_*` payload map | `app/Filament/Support/AddPatientFormPayloadMapper.php` | Physio hydrate |

Panels keep separate Livewire classes (`PhysioPatientModal` vs `AdminPatientModal`) — product UX still differs (therapist picker, password, delete/hard-delete on Admin).

### Behavior freeze

- Search state machine, create/link redirects to `PatientProfile`, guardian capture, practice-setting defaults unchanged.
- Phone duplicate still goes through `CheckPatientPhoneDuplicateAction` with Physio/Admin audiences — no panel Eloquent for duplicate checks.

---

## 3. Test Verification

Isolated Docker DB `therapist_testing_iso` (avoids shared `therapist_testing` migrate races):

| Suite | Result |
|---|---|
| `PatientsListPageTest.php` | PASS |
| `PhysioPatientModalTest.php` | PASS |
| `PatientPracticeSettingListTest.php` | PASS |
| `AdminPatientsPageTest.php` | PASS |
| `LebanonPhoneLengthValidationTest.php` | PASS |
| `CheckPatientPhoneDuplicateActionTest.php` | PASS |
| `AddPatientSearchMatchingTest.php` | PASS |

**Combined gate:** **122 passed** (562 assertions).

---

## 4. Exit criteria

- [x] `ManagesAddPatientModal.php` &lt; 400 LOC (23 LOC facade; logic in FormState / Search / Create).
- [x] Physio + Admin create/duplicate Feature tests green.
- [x] No duplicated phone-duplicate Eloquent in either panel (shared Action + shared result applier).

---

## 5. Out of scope

- Merging Physio and Admin into one Livewire class.
- Moving Admin unlink / hard-delete out of `ManagesAdminPatientModal` (still hosts delete chrome).
- Edit slide-over / portal activation inventing (deferred since Phase 13).
