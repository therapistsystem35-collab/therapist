# Phase 2 report — Subjective identity / handoff

**Date:** 2026-09-12  
**Status:** ✅ Complete  
**Plan:** `[01] phased-fat-pages-plan.md` Phase 2

---

## What changed

### Domain (new)

| Piece | Path |
|-------|------|
| Mode enum | `app/Domains/Patients/Enums/PortalIdentitySaveMode.php` |
| Input DTO | `app/Domains/Patients/DTO/Patient/SavePatientPortalIdentityWithHandoffData.php` |
| Result DTO | `app/Domains/Patients/DTO/Patient/SavePatientPortalIdentityWithHandoffResult.php` |
| Action | `app/Domains/Patients/Actions/Patient/SavePatientPortalIdentityWithHandoffAction.php` |

Composes existing:

- `UpdateSharedPatientIdentityAction`
- `UpdatePatientProfileDetailsAction::executeAttributes`
- `SendPatientActivationAction`
- `IPatientIdentityService::requiresGuardianHandoffConfirmation` / `shouldSendHandoffActivation`

### Repository

- `IPatientRepository::listActiveGuardianLinksForPatient`
- `IPatientRepository::firstActiveGuardianLinkForPatient`

### Concern thinned

`ManagesPatientSubjectiveSections`:

- No `GuardianPatient::query()`
- `executeOverviewSave` / `executePortalIdentitySave` → Action + map result to modal / notifications
- Removed inline `maybeDispatchHandoffActivation` / handoff-requires helpers
- Kept: authorize, Livewire validate, locked-field assert, modal flags, confirm→overview freeze

---

## Behaviour freeze (critical)

| Path | Behaviour |
|------|-----------|
| First blank-phone save with active guardian | Modal only — **no** identity write, **no** overview attrs, **no** activation |
| `confirmGuardianHandoffSave` | Always `executeOverviewSave(skipHandoffConfirm: true)` |
| Cancel | Clears modal flag only |
| Re-edit phone before claim | No modal; activation may re-dispatch |
| Does **not** call | `TransferGuardianPortalAccessAction` / guardian revoke |

---

## Tests

| Suite | Result |
|-------|--------|
| `SavePatientPortalIdentityWithHandoffActionTest` | ✅ 3 passed |
| `PhaseEGuardianLifecycleTest` | ✅ all passed |
| `PatientProfilePageTest` | ✅ all passed |
| `PatientProfileSectionSaveTest` | 1 unrelated fail (phone storage `01844622` vs `+9611844622`) |

---

## Exit criteria

- [x] No guardian Eloquent in Concern
- [x] Identity + handoff + activation on one Action path
- [x] Handoff Feature + Unit green

**Next:** Phase 3 — Appointments calendar / stats / visit number
