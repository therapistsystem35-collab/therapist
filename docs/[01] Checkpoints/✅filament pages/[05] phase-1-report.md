# Phase 1 report — Shared patient create / search / phone-duplicate

**Date:** 2026-09-12  
**Status:** ✅ Complete  
**Plan:** `[01] phased-fat-pages-plan.md` Phase 1

---

## What changed

### Domain (new)

| Piece | Path |
|-------|------|
| Audience enum | `app/Domains/Patients/Enums/PatientPhoneDuplicateAudience.php` |
| Input DTO | `app/Domains/Patients/DTO/Patient/CheckPatientPhoneDuplicateData.php` |
| Result DTO | `app/Domains/Patients/DTO/Patient/PatientPhoneDuplicateResult.php` |
| Action | `app/Domains/Patients/Actions/Patient/CheckPatientPhoneDuplicateAction.php` |

Physio vs Admin duplicate rules remain intentionally different (product freeze), but live in **one** Action.

### Repository / service extensions

- `IPatientRepository::therapistLinkExists($userId, $therapistUserId, $withoutGlobalScopes = false)`
- `IPatientSearchService::findUserById(int $userId): ?User`
- `ITherapistUserSelectRepository::userIdForProfileId` + `suggestTherapistsForAdminFilter`

### Policy

- `PatientPolicy::link()` — Physio `addExistingPatient` now `$this->authorize('link', Patient::class)`

### Pages thinned

- **Physio `PatientsList`:** pin/reorder via `findForTherapist`; link-existing via `findUserById`; `checkPhoneDuplicate` → Action
- **Admin `Patients`:** `checkPhoneDuplicate` → Action; therapist filter suggestions + profile→user id via Therapists select repo  
- **No** `Patient::query()` / `User::query()` / `TherapistProfile::query()` left on create/duplicate/pin paths

Create persistence still goes through existing `CreatePatientAction` / `AdminCreatePatientAction` (already domain). Livewire method names frozen for Blade.

---

## Tests

| Suite | Result |
|-------|--------|
| `CheckPatientPhoneDuplicateActionTest` | ✅ 7 passed |
| `AdminPatientsPageTest` (incl. link-existing) | ✅ passed |
| Physio create / addExisting / limit filters | ✅ passed |
| Full `PatientsListPageTest` | 98 passed / **1 unrelated fail** (country-code stored phone format `01844622` vs `+9611844622`) |

---

## Exit criteria checklist

- [x] No business Eloquent on create/duplicate/pin in either Page
- [x] Shared duplicate implementation
- [x] Phase 1 Pest paths green; UI contracts unchanged

---

## Out of scope / follow-ups

- Country-picker phone **storage format** Feature assertion (not duplicate extraction)
- Mega `PhysioCreatePatientFromFormAction` (unnecessary — create Actions already exist)
- Settings / MedicalHistory / DTO folder renames

**Next:** Phase 2 — Subjective identity / handoff
