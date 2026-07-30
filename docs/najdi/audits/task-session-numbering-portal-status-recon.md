# Task: Session Numbering Fix + Portal Status Correction (Therapist View) — Recon

Date: 2026-07-30
Scope: Phase 1 recon only. No implementation performed.

## Findings

### 1. Session `#` is generated from display index, not chronological ordinal

- The therapist case detail page pulls sessions from `PatientCaseDetail::getSessionsProperty()` and delegates to `ISessionService::listForCase($caseId)`: [app/Filament/Physio/Patients/Pages/PatientCaseDetail.php](/home/user/myproject/app/Filament/Physio/Patients/Pages/PatientCaseDetail.php:267).
- The repository returns sessions newest-first by `session_date` only: [app/Domains/Sessions/Repositories/SessionRepository.php](/home/user/myproject/app/Domains/Sessions/Repositories/SessionRepository.php:13).
- The blade renders the `#` column as `$index + 1`, so the first visible row always becomes `1`: [resources/views/filament/physio/patients/cases/detail.blade.php](/home/user/myproject/resources/views/filament/physio/patients/cases/detail.blade.php:303).
- Result: when the table is sorted newest-first, the newest session is labeled `#1`, which matches the reported bug.

### 2. `WorkoutSession` does not already expose a session sequence / ordinal

- `WorkoutSession` only carries clinical/session fields like `injury_id`, `therapist_id`, `session_date`, pain values, duration, progression, and notes: [app/Domains/Sessions/Models/WorkoutSession.php](/home/user/myproject/app/Domains/Sessions/Models/WorkoutSession.php:15).
- I did not find an existing `sequence`, `ordinal`, `session_number`, or similar field/method for case-local session numbering.
- There is precedent elsewhere for computing an ordinal from persisted ordering rather than list position: the appointments page computes visit number by counting rows up to the current record id: [app/Filament/Physio/Pages/Appointments.php](/home/user/myproject/app/Filament/Physio/Pages/Appointments.php:1383).
- Recon conclusion: session numbering will need either:
  - a computed ordinal derived from a stable chronological ordering for the case, or
  - a persisted/session-domain ordinal added explicitly.

### 3. Therapist patients list portal badge is currently driven by `users.is_active`

- The therapist patients page class is `PatientsList`: [app/Filament/Physio/Pages/PatientsList.php](/home/user/myproject/app/Filament/Physio/Pages/PatientsList.php:90).
- In the desktop list, the portal badge sets `$accountActive = (bool) ($patientUser?->is_active ?? true)` and renders `Active` / `Disabled`: [resources/views/filament/physio/pages/patients.blade.php](/home/user/myproject/resources/views/filament/physio/pages/patients.blade.php:317).
- The mobile card view duplicates the same logic with `$accountActiveM`: [resources/views/filament/physio/pages/patients.blade.php](/home/user/myproject/resources/views/filament/physio/pages/patients.blade.php:426).
- This means the current therapist-facing “Portal” badge is not a portal activation badge at all. It is an account enable/disable badge.

### 4. The domain already has the correct portal-activation state model

- `PatientPortalService::resolvePortalAccessBadge(int $patientId)` already exists and delegates to activation-state logic: [app/Domains/PatientPortal/Services/PatientPortalService.php](/home/user/myproject/app/Domains/PatientPortal/Services/PatientPortalService.php:98).
- `PatientPortalActivationService::resolvePortalAccessBadge(User $patientUser)` maps portal state as:
  - `Active` when `account_claimed_at` is set
  - `AwaitingFirstLogin` for admin-password / consumed-token onboarding
  - `ActivationPending` when a pending token or prior send exists
  - `NotActivated` otherwise
  Source: [app/Domains/PatientPortal/Services/PatientPortalActivationService.php](/home/user/myproject/app/Domains/PatientPortal/Services/PatientPortalActivationService.php:110).
- The therapist patient profile already uses this richer badge model and renders labels like `Portal active`, `Activation pending`, and `Portal not activated`: [resources/views/filament/physio/patients/folders/subjective-info.blade.php](/home/user/myproject/resources/views/filament/physio/patients/folders/subjective-info.blade.php:107).
- Existing feature coverage also expects those therapist-facing states on profile: [tests/Feature/Domains/PatientPortal/ActivationScaffoldingTest.php](/home/user/myproject/tests/Feature/Domains/PatientPortal/ActivationScaffoldingTest.php:510).

### 5. `patients.is_active` is not the right field for portal/account status

- `Patient::getIsActiveAttribute()` is a computed accessor derived from whether the patient has an injury with status `active`: [app/Domains/Patients/Models/Patient.php](/home/user/myproject/app/Domains/Patients/Models/Patient.php:192).
- That accessor is case/clinical-status semantics, not auth or portal semantics.
- This matches existing repository comments elsewhere in the codebase warning not to use `patients.is_active` for account status decisions.

### 6. There is a distinct system-level active/disabled flag on `users`

- The therapist list repository joins `users` and applies the “account status” filter using `users.is_active`: [app/Domains/Patients/Repositories/PatientRepository.php](/home/user/myproject/app/Domains/Patients/Repositories/PatientRepository.php:187).
- Current therapist list behavior therefore already distinguishes active vs disabled accounts at query/filter level, not just cosmetically in the badge.
- This is important for the requested privacy boundary: if therapists must not infer admin-disabled/suspended state, the current `accountStatusFilter` and its backing query semantics are part of the problem surface, not only the badge text.

## Risk / privacy notes

- The requested behavior says therapists should not be able to distinguish “never activated” from “admin-disabled/suspended”; both should appear as “not active / not logged in yet”.
- Today’s implementation leaks that distinction in two ways:
  - the therapist list badge literally says `Disabled`
  - the list filter/query exposes active vs disabled accounts via `accountStatusFilter` on `users.is_active`
- Because this touches role-based visibility and what a therapist is allowed to infer about an account’s admin state, phase 2 should treat this as a privacy/security-sensitive change rather than a simple label swap.

## Recommended phase-2 implementation seams

### Session numbering

- Safest seam appears to be domain/service-level shaping of case sessions rather than computing the number ad hoc in the blade.
- Current repository ordering is newest-first for display. The requested behavior needs:
  - display order unchanged: newest first
  - numbering source changed: oldest chronological session = `1`, newest = highest number
- A likely low-risk approach is to compute a case-local ordinal map using stable chronological ordering such as:
  - primary: `session_date` ascending
  - tie-breaker: `id` ascending
- Then render that ordinal while preserving the existing display sort.
- Note: current repository only orders by `session_date desc`; if multiple sessions share a date, there is no explicit tie-breaker today.

### Therapist portal badge

- Reuse `PatientPortalService::resolvePortalAccessBadge()` or a dedicated presenter/DTO derived from it instead of reading `users.is_active` directly in the blade.
- The existing domain states are richer than the requested therapist list labels, so phase 2 will likely need a therapist-list-specific mapping layer, for example:
  - `Active` -> `Active`
  - `AwaitingFirstLogin` / `ActivationPending` / `NotActivated` -> a non-sensitive inactive/pending label
  - `users.is_active = false` should not surface as a distinct therapist-visible disabled state
- If the therapist page keeps an account-status filter, its meaning should be revisited carefully because the current active/disabled filter itself may violate the requested non-inferability requirement.

## Open questions for implementation

- Should session ordinal be based on:
  - chronological order by `session_date`, tie-broken by `id`, or
  - pure creation/id order?
- For therapist list copy, should non-active portal states collapse to a single label (`Not activated`) or preserve a neutral pending label (`Pending activation`) as long as disabled accounts are indistinguishable from never-activated accounts?
- Should the existing therapist patients “Account status” filter be removed, renamed, or remapped once disabled state is no longer therapist-visible?

## Validation status

- Recon only.
- No implementation changes made.
- No test suite runs performed in this phase.
- The task’s required “two consecutive clean full-suite Docker runs” remains future implementation-phase work, not yet attempted here.
