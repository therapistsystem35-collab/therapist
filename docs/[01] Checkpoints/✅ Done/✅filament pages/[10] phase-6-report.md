# Phase 6 report — Case detail + session panel

**Date:** 2026-09-12  
**Status:** ✅ Complete  
**Plan:** `[01] phased-fat-pages-plan.md` Phase 6

---

## What changed

### Domain & Application (new)

| Piece | Path |
|-------|------|
| Case/Session Guard Service | `app/Domains/Injuries/Services/PhysioCaseSessionGuard.php` |
| Case Update DTO Builder | `app/Domains/Injuries/Support/CaseUpdateDataBuilder.php` |
| Pain Chart Query | `app/Domains/Sessions/Queries/GetCasePainChartQuery.php` |
| Repository extension (Patient) | `IPatientRepository::therapistOwnsPatient(int $patientId, int $therapistUserId): bool` |
| Repository extension (Injury) | `IInjuryRepository::caseBelongsToPatient(int $injuryId, int $patientUserId): bool` |
| Repository extension (Session) | `ISessionRepository::sessionBelongsToCase(int $sessionId, int $injuryId): bool` |

### Policy

- Added `close(User $user, Injury $injury): bool` to `InjuryPolicy` (physio owner check).
- Added `reopen(User $user, Injury $injury): bool` to `InjuryPolicy` (physio owner check).
- `PatientCaseDetail::closeCase()` calls `$this->authorize('close', $case)`.
- `PatientCaseDetail::reopenCase()` calls `$this->authorize('reopen', $case)`.
- Verified `WorkoutSessionPolicy` and `TransactionPolicy` coverage in `CaseSessionPanel`.

### Presentation thinned

- `AuthorizesPhysioPatientAccess`: removed inline `DB::table(...)` and `Patient::query()` calls; delegates `authorizePatientOwnership`, `authorizeCaseBelongsToPatient`, and `authorizeSessionBelongsToCase` to `PhysioCaseSessionGuard`.
- `GuardsClosedPhysioCase`: delegates `isCaseClosed` check to `PhysioCaseSessionGuard`.
- `PatientCaseDetail`:
  - `caseUpdateDataPreserving` removed; replaced with `CaseUpdateDataBuilder::fromInjury($case, $overrides)` in `saveCaseInfo`, `saveCaseNotes`, `saveCaseDischargeSummary`, `closeCase`, and `reopenCase`.
  - `painChartPayload` delegates to `GetCasePainChartQuery::execute($this->caseId, $this->sessions)`.
- `RecordsSessionPayment`: verified single persistence path via `RecordSessionPaymentAction` and `RecordSessionPaymentData`.

---

## Behaviour freeze

| Concern | Freeze |
|---------|--------|
| Livewire events | `session-deleted`, `session-updated`, `pain-chart-updated` unchanged |
| Session caching | `cacheSessionPanel`, `prefetchAdjacentSessions` untouched |
| Exercise state | Exercise form validation and UI flow preserved |
| Pain chart contract | Payload structure (`hasChart: bool`, `points: list<...>`) matches Chart.js Blade island exactly |

---

## Tests

| Suite | Result |
|-------|--------|
| `tests/Unit/Domains/Injuries/Services/PhysioCaseSessionGuardTest` | ✅ 4 passed |
| `tests/Unit/Domains/Injuries/Support/CaseUpdateDataBuilderTest` | ✅ 2 passed |
| `tests/Unit/Domains/Sessions/Queries/GetCasePainChartQueryTest` | ✅ 3 passed |
| `tests/Unit/Domains/Injuries/Policies/InjuryPolicyTest` | ✅ 3 passed |
| `tests/Feature/Filament/Physio/PatientCaseDetailSectionMutationTest` | ✅ 4 passed |
| `tests/Feature/Filament/Physio/CaseSessionEmbedTest` | ✅ 23 passed |
| `tests/Feature/Filament/Physio/ClosedCaseReadOnlyTest` | ✅ 8 passed |
| `tests/Feature/Filament/Physio/PatientCaseDetailReferralSaveTest` | ✅ 8 passed |
| `tests/Feature/Filament/Physio/SessionPaymentQuickEntryTest` | ✅ 16 passed |
| **Combined Phase 6 & Domain test run** | **✅ 169 passed (1,489 assertions)** |

---

## LOC impact

| File | Baseline (Phase 0) | Post-Phase 6 | Δ |
|------|--------------------|--------------|---|
| `PatientCaseDetail.php` | 1327 | 1246 | −81 |
| `CaseSessionPanel.php` | 974 | 949 | −25 |
| **Top 10 total** | **14601** | **14038** | **−563** |

---

## Exit criteria

- [x] Ownership/closed-case checks shared, not copy-pasted (`PhysioCaseSessionGuard` via repositories).
- [x] Case section persistence goes through Actions with DTOs (`CaseUpdateDataBuilder::fromInjury` + `UpdateCaseAction`).
- [x] Pest green; open case → edit session → delete session smoke (`PatientCaseDetailSectionMutationTest` & `CaseSessionEmbedTest`).
