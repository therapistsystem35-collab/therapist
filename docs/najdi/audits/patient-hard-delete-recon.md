# Patient Hard Delete Recon

Date: 2026-08-26

Scope: Phase 1 only. Read-only audit of current admin patient deletion behavior, patient clinical-data guards, R2 references, and database relationships relevant to a future admin-only hard-delete.

## Findings

### 1. What the `/admin-dashboard/patients` delete icon calls today

The admin patients page is the Filament page class `App\Filament\Admin\Pages\Patients` with view `resources/views/filament/admin/pages/patients.blade.php`.

The row trash icon does not call a hard-delete action. In the desktop table, the trash button calls:

- `wire:click="openDeleteModal(...)"` from `resources/views/filament/admin/pages/patients.blade.php:401-408`
- the modal confirmation then calls `wire:click="confirmDelete"` from the same Blade modal
- `Patients::confirmDelete()` decodes the encrypted `patients.id` and calls `$this->service->unlinkPatientRelationship($patientId, $adminUserId)` at `app/Filament/Admin/Pages/Patients.php:341-352`
- `AdminPatientService::unlinkPatientRelationship()` delegates to `UnlinkPatientFromTherapistAction::execute(..., asAdmin: true)` at `app/Domains/Patients/Services/AdminPatientService.php:125-130`
- `UnlinkPatientFromTherapistAction` soft-deletes the selected `patients` row and deletes its `patient_therapist_visits` row inside a transaction at `app/Domains/Patients/Actions/Patient/UnlinkPatientFromTherapistAction.php:58-68`

The UI copy also describes unlink behavior, not hard delete: the button aria-label is "Unlink from therapist" and the modal title is "Unlink from therapist" (`resources/views/filament/admin/pages/patients.blade.php:401-408`, `:521-532`). On success, the toast title is "Patient unlinked" (`app/Filament/Admin/Pages/Patients.php:363-368`).

One nuance: the admin list is one row per `users` row, not one row per `patients` row. `AdminPatientRepository::listWithFilters()` queries `User` models with at least one patient row and eager-loads `patients` (`app/Domains/Patients/Repositories/AdminPatientRepository.php:25-32`, `:123-128`). The Blade uses `$user->patients->first()` as the target relationship (`resources/views/filament/admin/pages/patients.blade.php:422-425`), and shows `+N more` when multiple relationships exist (`:349-354`, `:462-464`).

### 2. `hasClinicalData()` status and exact checks

Yes, `hasClinicalData()` exists.

- `PatientService::hasClinicalData()` delegates to `PatientRepository::hasClinicalData()` (`app/Domains/Patients/Services/PatientService.php:551-554`).
- `PatientRepository::hasClinicalData()` returns whether `describeRelationshipClinicalData($patientId)` is non-empty (`app/Domains/Patients/Repositories/PatientRepository.php:803-805`).
- `describeRelationshipClinicalData()` loads the selected `patients` row, reads its `therapist_id`, then builds an injury query where `injuries.user_id = patients.user_id` and `injuries.therapist_id = patients.therapist_id` (`app/Domains/Patients/Repositories/PatientRepository.php:808-824`).
- It counts:
  - `injuries` rows matching that patient user and therapist (`cases`)
  - `workout_sessions` rows whose `injury_id` is in that matching injury set (`sessions`)

It does not currently count `patient_document`, `injury_documents`, `session_documents`, `exercise_documents`, medical history, medication history, surgical history, previous rehabilitation, form entries, appointments, guardian links, notifications, reminders, activation tokens, or file usage.

For unlink, `assertUnlinkAllowed()` separately checks whether the underlying user has claimed a portal account; if claimed with no clinical counts, it throws `PatientHasClaimedAccountException`; if clinical counts are present, it throws `PatientHasClinicalDataException` with those case/session counts and claimed-account status (`app/Domains/Patients/Repositories/PatientRepository.php:838-857`).

### 3. Existing `forceDelete()` path for patients

No production application path for patient hard-delete was found.

Found `Patient::forceDelete()` only in non-production data/test cleanup:

- `database/seeders/AnalyticsTestSeeder.php:397`
- `database/seeders/FullDemoDatasetSeeder.php:1230`
- `database/seeders/FilterTestDataSeeder.php:85`
- `tests/Unit/Domains/Patients/GuardianPatientRelationshipTest.php:108`
- `tests/Unit/Domains/Patients/GuardianPatientRelationshipTest.php:139` deletes a guardian `User`, not a `Patient`

The production hard-delete reference pattern found is therapist-only: `TherapistService::deleteTherapist()` locks the `users` row, guards, writes `therapist.deleted`, cleans R2 objects, then `forceDelete()`s the therapist user (`app/Domains/Therapists/Services/TherapistService.php:407-436`).

### 4. Can one `users` row have multiple `patients` rows?

Yes.

Evidence:

- `users` has both `patient(): HasOne` and `patients(): HasMany`; the admin list uses the `patients()` relationship (`app/Domains/Users/Models/User.php:287-295`).
- The `patients` table has a unique composite key on `(user_id, therapist_id)`, not a unique key on `user_id` alone (`database/migrations/2026_04_29_000002_create_patients_table.php:15-16`, `:51`).
- Admin create can select an existing `users` row (`existingUserId`) and create a new `patients` relationship for another therapist (`app/Domains/Patients/Actions/Admin/AdminCreatePatientAction.php:93-100`, `:152-173`).
- Existing link lookup is scoped by both `user_id` and `therapist_id` (`app/Domains/Patients/Repositories/PatientRepository.php:611-616`).

Open decision for Phase 2: if admin hard-deletes one `patients` row, the `users` row should only be force-deleted if product confirms account-scoped deletion and there are no remaining `patients` rows (and no guardian/dependent role that should preserve the user). Current unlink cleanup uses this conservative rule but only soft-deletes the orphaned user (`CleanupOrphanedPatientUserAction`, `app/Domains/Patients/Actions/Patient/CleanupOrphanedPatientUserAction.php:20-58`).

### 5. R2-referenced tables pointing at this patient

`R2ObjectCleanupService` considers these document/reference tables: `patient_document.file_path`, `injury_documents.file_path`, `session_documents.file_url`, `exercise_documents.file_path`, plus legacy `exercises_image.image_url` (`app/Domains/Storage/Services/R2ObjectCleanupService.php:20-25`).

Patient-side reachability:

- `patient_document`: direct patient-user scope via `patient_document.user_id = patients.user_id`; uploader is `uploaded_by` (`database/migrations/2026_04_29_000010_create_patient_document_table.php:13-26`). This table has no FK to a specific `patients.id`.
- `injury_documents`: reached through `injury_documents.injury_id -> injuries.id`; injuries are patient-user and therapist scoped via `injuries.user_id = patients.user_id` and `injuries.therapist_id = patients.therapist_id` (`database/migrations/2026_04_29_000013_create_injuries_table.php:15-16`, `database/migrations/2026_04_29_000018_create_injury_documents_table.php:15-23`).
- `session_documents`: reached through `session_documents.session_id -> workout_sessions.id`; sessions belong to injuries via `workout_sessions.injury_id -> injuries.id` (`database/migrations/2026_04_29_000016_create_workout_sessions_table.php:16-17`, `database/migrations/2026_04_29_000017_create_session_documents_table.php:16-19`).
- `exercise_documents`: not owned by a patient row directly. Patient/session association is through `session_exercise.session_id -> workout_sessions.id` and `session_exercise.exercise_id -> exercise.id`; exercise documents then reference `exercise_documents.exercise_id -> exercise.id` (`database/migrations/2026_04_29_000024_create_session_exercise_table.php:16-17`, `database/migrations/2026_07_21_000002_create_exercise_documents_table.php:15-23`).

Implementation implication: collect document metadata rows and pending-delete IDs before cascading hard deletes remove the rows. For user deletion, `patient_document` is user-wide, so product must decide whether it should be cleaned only when deleting the last `patients` row/user account.

### 6. `PatientHasClinicalDataException`

Yes. It exists at `app/Domains/Patients/Exceptions/PatientHasClinicalDataException.php`.

It accepts an optional `RelationshipClinicalDataCounts` object and defaults to the message "This patient has clinical records and cannot be removed." when no specific message/counts are passed.

### 7. Tables with FK to `patients.id` or `users.id` relevant to patient-side deletion

Direct FKs to `patients.id`:

| Table | Column | Delete action | Notes |
| --- | --- | --- | --- |
| `patient_therapist_visits` | `patient_id` | cascade | Relationship visit row (`database/migrations/2026_04_29_000003_create_patient_therapist_visits_table.php:15-27`). |
| `guardian_patients` | `patient_id` | cascade | Dependent/guardian link (`database/migrations/2026_06_18_000001_create_guardian_patients_table.php:15-19`). |
| `appointment_schedules` | `patient_id` | null on delete | Appointment remains but loses direct patient row pointer (`database/migrations/2026_04_29_000033_create_appointment_schedules_table.php:16-19`). |

Patient-user clinical/data FKs to `users.id`:

| Table | Column | Delete action | Notes |
| --- | --- | --- | --- |
| `patients` | `user_id` | cascade | Deleting the user deletes all patient relationship rows (`database/migrations/2026_04_29_000002_create_patients_table.php:15`). |
| `medical_history` | `user_id` | cascade | User-level clinical history. |
| `medication_history` | `user_id` | cascade | User-level clinical history. |
| `surgical_history` | `user_id` | cascade | User-level clinical history. |
| `previous_rehabilation` | `user_id` | cascade | User-level clinical history. |
| `patient_document` | `user_id` | cascade | Direct patient-user R2 metadata; must collect paths first. |
| `injuries` | `user_id` | cascade | Clinical cases; case/session/document cascade chain begins here. |
| `form_entries` | `patient_user_id` | null on delete | Clinical/template answers are not hard-blocked by DB. `injury_id` cascades if the injury is deleted. |
| `file_usage` | `user_id` | cascade | Storage accounting metadata for patient-owned files. |
| `account_activation_tokens` | `user_id` | cascade | Portal activation tokens. |
| `reminders` | `user_id` | cascade | User reminders/notifications area. |
| `notifications` | `user_id`, `from_user_id`, `to_user_id` | cascade | Any notification involving the user may be deleted. |
| `guardian_patients` | `guardian_user_id` | cascade | If the patient user also acts as a guardian for others, user deletion removes those links. |

Other `users.id` FKs that probably are not patient-side but would still matter if deleting any arbitrary user:

| Table | Column | Delete action | Notes |
| --- | --- | --- | --- |
| `audit_logs` | `user_id` | null on delete | Audit actor/reference preserved without blocking. |
| `templates` | `user_id` | null on delete | Therapist/custom-template ownership style. |
| `exercise` | `user_id` | null on delete | Custom exercise owner. |
| `exercise_documents` | `uploaded_by` | cascade | R2 metadata can disappear if the user uploaded exercise docs. |
| `injury_documents` | `uploaded_by` | cascade | R2 metadata can disappear if the user uploaded case docs. |
| `session_documents` | `uploaded_by` | cascade | R2 metadata can disappear if the user uploaded session docs. |
| `therapist_export_requests` | `requested_by` | restrict | Would block user deletion if this patient user somehow requested a therapist export. |
| `therapist_export_requests` | `therapist_id` | cascade | Therapist-side. |
| `therapist_profiles`, `subscriptions`, `transactions`, `transaction_categories`, `quota_limits`, `add_validity_days`, `therapist_addons`, `monthly_neglected_cases_report_deliveries`, `therapist_hidden_templates` | therapist-owned columns | cascade/null | Therapist-side, not expected for patient-role accounts. |

No DB-level FK directly links `patient_document` to `patients.id`, and no DB-level FK directly links `injuries` to `patients.id`; those are joined through `patients.user_id` plus therapist scope.

## Current Behavior Summary

Current `/admin-dashboard/patients` deletion is unlink-only. It soft-deletes one selected `patients` relationship row, deletes the matching `patient_therapist_visits` row, writes `patient.unlinked`, then may soft-delete the orphaned `users` row only if no active patient links, no relationship-scoped clinical data, and no guardian links remain.

The hard-delete behavior described in `TheraLink-Project-Flows.md:504-507` is not implemented today.

## Phase 2 Decisions Needed

1. Should admin hard-delete be row-scoped (`patients.id` only) or account-scoped when this is the last relationship?
2. If the selected row is the user's last `patients` row, should Phase 2 force-delete the `users` row or leave it intact/soft-deleted?
3. Should the hard-delete guard block on documents/forms/appointments/user-level medical history in addition to the current case/session counts?
4. Should `patient_document` R2 objects be deleted only when the `users` row is deleted, since they are user-wide rather than `patients.id`-scoped?

**Resolved 2026-08-26**: decisions 1–4 above are superseded. Hard-delete is now a full
account-wide cascade wipe (no blocking guard, no row-scoping) — see Phase 1b addendum below.

## Phase 1b Addendum — full account-wipe recon (2026-08-26)

Scope: re-audit for the reworked design — admin permanently deletes the patient's `users` row
and everything reachable from it across every therapist relationship, with a pre-delete summary
replacing the blocking guard.

### 1. `appointment_schedules.patient_id` / `form_entries.patient_user_id` — confirmed null-on-delete, no existing app-level cascade

Both FKs are `nullOnDelete()` at the DB level (confirmed again from the migrations:
`database/migrations/2026_04_29_000033_create_appointment_schedules_table.php:17`,
`database/migrations/2026_04_29_000031_create_form_entries_table.php:16`). Searched the
codebase for any observer, listener, or action that explicitly deletes these rows when a user
or patient is removed:

- `app/Domains/Users/Observers/UserObserver.php` only maintains `name_metaphone` on save; it has
  no `deleting`/`deleted` hook.
- No `PatientObserver` exists.
- `CleanupOrphanedPatientUserAction` (the only other place that soft-deletes a patient `users`
  row) does not touch `appointment_schedules` or `form_entries` at all — Eloquent's default
  soft-delete never fires DB-level FK actions anyway.
- Grepping `appointment_schedules` and `form_entries` across `app/` turns up only the guard
  query I added in the (now superseded) Phase 2 guard, plus the models/repositories that read
  them normally.

Confirmed: nothing in the application layer cleans these up today. If we `forceDelete()` the
`users` row without explicitly deleting these rows first, `appointment_schedules.patient_id`
and `form_entries.patient_user_id`/`therapist_id` simply null out and the rows survive as
orphaned/anonymized records (an appointment with no patient, a form entry with no respondent).
Per the new spec, Phase 2 must delete these rows explicitly rather than rely on the null-cascade.

### 2. `guardian_patients.guardian_user_id` — this user can be a guardian for other (unrelated) patients; no existing notification path for that direction

Confirmed via `User::guardianPatients(): HasMany` (`app/Domains/Users/Models/User.php:299`,
keyed on `guardian_user_id`) that any user can be linked as guardian for one or more patients
that are otherwise unrelated to their own `patients` rows. `guardian_patients.guardian_user_id`
is `cascadeOnDelete()` on `users.id`
(`database/migrations/2026_06_18_000001_create_guardian_patients_table.php:15`), so
force-deleting this user's `users` row will hard-delete every `guardian_patients` row where they
are the guardian — silently, for every dependent, regardless of whether the dependent has
another guardian.

What breaks for those dependents: the dependent patient loses this guardian link entirely (not
soft-revoked — the row is gone). If this was the dependent's only guardian, portal-side guardian
access for that dependent disappears with no record other than the pre-delete audit payload we
write. I did not find any dependent-facing notification that fires when a guardian link is
removed:

- `RemoveGuardianRelationshipAction` (`app/Domains/Patients/Actions/RemoveGuardianRelationshipAction.php`)
  is the existing manual "admin or the guardian themself removes this link" flow. It writes a
  `patient.guardian_relationship_removed` audit log and hard-deletes the `GuardianPatient` row
  (the model carries no `SoftDeletes`/`deleted_at` column) — no notification is dispatched, and
  it never checks whether this was the dependent's last guardian.
- `RevokeGuardianAccessAction` (`app/Domains/Patients/Actions/RevokeGuardianAccessAction.php`) is
  the closest thing to a "warning" mechanism, but it runs in the opposite direction: it revokes
  guardians *of* the patient being acted on (e.g. when a minor patient claims their own account
  or transfers to a new guardian via phone reuse), not this user's guardianship *of others*. It
  soft-revokes (`revoked_at`/`revoked_by_user_id`/`revocation_reason`, added by
  `database/migrations/2026_08_25_000002_add_revocation_columns_to_guardian_patients_table.php`)
  rather than deleting, and again dispatches no notification — it only writes an audit log.

Conclusion: there is no existing notification/warning infrastructure to reuse for "your
guardian was deleted." The only existing pattern is an audit-log write. This matches the new
spec's ask, which only requires the **admin** to see and acknowledge this in the confirmation
modal before proceeding — not a dependent-facing notification. Recommend building that
acknowledgment fresh rather than trying to reuse `RevokeGuardianAccessAction` (wrong direction)
or `RemoveGuardianRelationshipAction` (no summary/acknowledgment concept).

### 3. Enumerating chains across ALL of the user's `patients` rows; R2 cleanup service needs no code change

Re-examined `R2ObjectCleanupService::deleteIfUnreferenced()`
(`app/Domains/Storage/Services/R2ObjectCleanupService.php`). It already takes a single
`storedPath` plus a `pendingDeleteIds: array<string, list<int>>` map that is not scoped to one
relationship — the map's job is to exclude specific about-to-be-deleted rows (across ALL
tables) when checking whether a path is still referenced elsewhere. Both
`TherapistService::cleanupTherapistDocumentObjects()` and the (superseded) Phase 2
`HardDeletePatientAction::cleanupDocumentObjects()` already call it once per unique path in a
loop. **No change to the service is needed** — only the enumeration query that builds
`$rowsByTable` needs to widen from "this one `therapist_id`" to "every `patients` row this user
has."

Chain, per document table, once widened to all of the user's `patients` rows:

- `patient_document`: already `user_id`-scoped only (not per-relationship) — unchanged.
- `injury_documents`: via `injuries.id` where `injuries.user_id = $userId` (drop the
  `therapist_id` filter entirely, since we now want every therapist's injuries for this
  patient-user, not one).
- `session_documents`: via `workout_sessions.id` where `workout_sessions.injury_id IN
  (all of that user's injury ids)` (also drop the `therapist_id` filter on
  `workout_sessions` for the same reason).
- `exercise_documents` (via `session_exercise`): `session_exercise.session_id` cascades
  from `workout_sessions` (`session_exercise` → `workout_sessions.id` cascadeOnDelete,
  `database/migrations/2026_04_29_000024_create_session_exercise_table.php:16`), but
  `session_exercise.exercise_id` points at a **therapist-owned, potentially shared** `exercise`
  row (`exercise.user_id` nulls on delete when the owning therapist is removed, per
  `database/migrations/2026_04_29_000022_create_exercise_table.php:15-18` — it is not
  patient-owned and is not exclusive to one patient's sessions). Deleting this patient's
  sessions cascades away the `session_exercise` pivot rows automatically, but the `exercise`
  row and its `exercise_documents`/R2 objects must **not** be deleted — another patient's
  session may reference the same exercise. This mirrors the existing "legacy shared" case
  already covered in `AdminTherapistDeleteGuardTest` for therapist hard-delete.
  **Recommendation**: count `exercise_documents` reachable via this patient's sessions for the
  summary display only ("N exercise attachments used in sessions"); do not include them in the
  R2 deletion sweep or force-delete the `exercise`/`exercise_documents` rows.

### 4. Audit log payload capacity — fine as-is; `audit_logs.user_id` is the actor, not the target, so it is unaffected

`audit_logs.old_values` and `audit_logs.new_values` are both `json` columns
(`database/migrations/2026_04_29_000025_create_audit_logs_table.php:16-17`) with no practical
size ceiling for a structured per-category count summary (plus a guardian-of-others flag/list).
`AuditLogService::log()` already accepts arbitrary `array` payloads for both
(`app/Domains/System_Loggings/Interface/Services/IAuditLogService.php`) — no interface change
needed.

The column that nulls on delete is `audit_logs.user_id`
(`->nullable()->constrained('users')->nullOnDelete()`), and that column stores the **actor**
who performed the audited action, not the entity being acted on — the entity is
`entity_type`/`entity_id`, which carry no FK constraint at all (already the case for
`therapist.deleted` today). So:

- Our new `patient.hard_deleted` audit row will have `user_id` = the admin's id (survives, since
  the admin isn't being deleted) and `entity_type`/`entity_id` pointing at the now-deleted
  `patients` row/`users` row — a dangling reference by design, identical to how `therapist.deleted`
  already leaves `entity_id` pointing at a force-deleted `therapist_profiles` row.
- Pre-existing audit rows where `user_id` happens to equal *this* patient's own user id (i.e.
  logged actions the patient themself performed, e.g. `patient.identity_updated` if a patient
  ever self-serves) will have `user_id` nulled out by the FK once their `users` row is
  force-deleted. This is pre-existing, unavoidable behavior for hard-deleting **any** user
  (already true for therapist hard-delete) and is not something this feature needs to guard
  against — just something to note so it isn't mistaken for a bug later.

Conclusion: write the full structured summary directly into `new_values` at audit-write time
(before the transaction commits), not just entity IDs, exactly as the spec requires — the schema
already supports it with no changes.
