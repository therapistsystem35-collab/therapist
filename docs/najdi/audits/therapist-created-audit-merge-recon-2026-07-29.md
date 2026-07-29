# Therapist Created Audit Merge Recon

Date: 2026-07-29

## Scope

- Phase 1 read-only recon for merging duplicate therapist-creation audit events.
- No implementation changes made in this phase.
- Stop Gate 1 remains active: wait for explicit approval before Phase 2.

## Therapist Create Flow

Source: `app/Domains/Therapists/Services/TherapistService.php`

Relevant method: `createTherapist(CreateTherapistDTO $dto): TherapistProfile`

### Current audit sequence

- The therapist user/profile/subscription/payment are created inside a DB transaction.
- After the transaction commits, the method enters a post-commit `try` block.
- First post-commit audit write:
  - action: `therapist.created`
  - target: `$profile`
  - new values:
    - `type`
    - `license_nb`
- Then plan-change audit/cache invalidation happen.
- Then `$adminPassword = trim((string) ($dto->password ?? ''))` decides the branch.
- If `$adminPassword !== ''`:
  - the therapist user password is updated
  - `portal_enabled_at` is set
  - second audit write fires:
    - action: `therapist.created_with_admin_password`
    - target: `$user`
    - new values:
      - `user_id`
  - login-ready WhatsApp is sent
- Else:
  - no `therapist.created_with_admin_password` audit is written
  - `TherapistAccountCreated` is dispatched for the activation flow

## Co-fire Answer

- In the normal successful create flow with an explicit admin password, both events are produced by the same `createTherapist(...)` method and same request path:
  - `therapist.created`
  - `therapist.created_with_admin_password`
- They are not genuinely independent business actions. The second action is only a branch marker for the same therapist creation operation.
- There is a normal create path without an explicit password where only `therapist.created` fires. This is the only ordinary non-error variant found.
- The trigger is a single `if ($adminPassword !== '')` branch inside `createTherapist(...)`, not a separate admin-only sub-flow.
- Nuance: because these audit writes are in a post-commit `try`, exception paths can currently create partial audit history. For example, if `therapist.created` succeeds but a later password update or `therapist.created_with_admin_password` audit fails, the first audit row can exist without the second even though a password was supplied. That is an error-path artifact, not an independent business case.
- Recon conclusion: the merge approach is appropriate. Putting `admin_password_set` on the single `therapist.created` audit row represents the successful business event more accurately and reduces the current partial-audit risk for this branch fact.

## References to `therapist.created_with_admin_password`

Full search across `app/`, `tests/`, `database/`, `resources/`, and `docs/` found these references:

- `app/Domains/Therapists/Services/TherapistService.php`
  - Current write site for the duplicate audit action.
- `app/Domains/AdminAnalytics/Support/AdminDashboardActivityPresenter.php`
  - Groups `therapist.created_with_admin_password` with `therapist.created` under "New therapist account created".
  - This consumer should be updated/cleaned when the old action stops being written.
- `docs/najdi/audits/logbull-vs-auditlogs-coverage-recon-2026-07-29.md`
  - Historical coverage note.
- `docs/najdi/audits/therapist-create-postcommit-recon.md`
  - Historical post-commit ordering note.
- `docs/[04] Main/TheraLink-Patient-Account-and-Portal-Architecture.md`
  - Architecture documentation references at two locations.

No tests were found asserting the exact `therapist.created_with_admin_password` string.

Related search for `therapist.created` found:

- `app/Domains/Therapists/Services/TherapistService.php`
- `app/Domains/AdminAnalytics/Support/AdminDashboardActivityPresenter.php`
- `app/Domains/System_Loggings/Support/ActivityLabels.php`
- `app/Domains/System_Loggings/Services/ActivityDescriptionResolver.php`
- `tests/Feature/Filament/Admin/AdminDashboardTest.php`

## Patient Analogue

Source: `app/Domains/Patients/Actions/Admin/AdminCreatePatientAction.php`

- The same broad pattern exists for patient creation.
- A base `patient.created` audit is written after the create transaction when `$auditContext !== null`.
- If the created patient is a new user and the admin supplied a password, the later branch writes:
  - `patient.created_with_admin_password`
- This appears to be the same duplicate-event concept as the therapist case.
- Per task instruction, this is flagged as related-but-separate and was not changed.

Current references to `patient.created_with_admin_password`:

- `app/Domains/Patients/Actions/Admin/AdminCreatePatientAction.php`
- `app/Domains/AdminAnalytics/Support/AdminDashboardActivityPresenter.php`
- `docs/najdi/audits/logbull-vs-auditlogs-coverage-recon-2026-07-29.md`
- `docs/[04] Main/TheraLink-Patient-Account-and-Portal-Architecture.md`

## Audit Schema / Payload Support

Source: `database/migrations/2026_04_29_000025_create_audit_logs_table.php`

- `audit_logs` has a nullable JSON `new_values` column.
- `AuditLog` model casts `new_values` to `array`.
- `AuditLogService::log(...)` accepts arbitrary `array $newValues` and stores it directly.
- No dedicated schema change is needed for `admin_password_set`; it can be stored as a boolean key inside `new_values`.

## Recommended Phase 2 Plan

- Remove the separate `therapist.created_with_admin_password` audit write from `TherapistService`.
- Add `admin_password_set => $adminPassword !== ''` to the existing `therapist.created` `new_values` payload.
- Because the code currently computes `$adminPassword` after the first audit write, move that trim before the `therapist.created` audit call.
- Update `ActivityDescriptionResolver` so `therapist.created` appends `(password set)` only when `new_values.admin_password_set` is truthy.
- Remove or simplify the obsolete `therapist.created_with_admin_password` branch in `AdminDashboardActivityPresenter`.
- Do not touch `AdminCreatePatientAction.php` in this task.

## Stop Gate 1

Recon is complete. The two therapist events are duplicate representations of one successful create action, not independent business events. Wait for explicit approval before implementation.
