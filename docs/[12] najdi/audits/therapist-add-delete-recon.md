# Therapist Add/Delete Flow Recon

Date: 2026-07-22  
Scope: Phase 1 read-only recon. No implementation, migrations, or commits were performed.

## Executive summary

- The Admin create path is `Therapists::submitNewTherapist()` -> `CreateTherapistAction` -> `TherapistService::createTherapist()` -> `TherapistRepository::create()` for the profile. The service creates `User`, `Subscription`, and payment rows directly (the payment itself is routed through the configured gateway/repository).
- The core database writes for creation are inside one `DB::transaction()`: user, role assignment, therapist profile, subscription, and demo payment either commit or roll back together.
- Creation is not end-to-end atomic. Creation audits, cache invalidation, an optional admin-supplied password update, and WhatsApp onboarding all happen after the transaction commits. A post-commit exception can therefore make the Admin UI report failure even though the account exists.
- `SendTherapistActivationMessageListener` is synchronous in the current implementation. It does **not** implement `ShouldQueue`. It issues an activation token, sends through `IMessageChannel`, catches only `MessageDeliveryException`, logs that failure to LogBull, flashes a warning flag, and leaves the persisted account/token available for resend.
- The hard-delete guard blocks five exact conditions: a `patients.therapist_id` row (including soft-deleted rows), a `patients.user_id` row for the therapist user, an `injuries.therapist_id` row, an `appointment_schedules.therapist_id` row, or a `transactions.therapist_id` row.
- Hard delete is `DeleteTherapistAction` -> guard check -> `TherapistService::deleteTherapist()` -> `User::forceDelete()`. The guard check and delete are not in a transaction and acquire no locks, so the check is subject to a time-of-check/time-of-use race.
- `therapist.deleted` is written through `AuditLogService` before `forceDelete()`, as requested. The audit and delete are not atomic: an audit failure prevents deletion, while a successful audit followed by delete failure leaves a false-positive deletion audit.
- `forgetStatsCache()` correctly forgets `admin:therapists:stats` and `admin:dashboard:subscription_stats` on the normal sequential path, using the same default cache store as the readers. It does not invalidate all related therapist/admin caches and has a normal concurrent repopulation race.
- Database cascades remove `quota_limits` and `add_validity_days` rows. They do not remove R2 objects, Redis/cache keys, unreferenced database sessions, password-reset rows, or serialized queued-job payloads.

## 1. Add/create flow

### Entry point and chain

1. `app/Filament/Admin/Pages/Therapist/Therapists.php::submitNewTherapist()` normalizes email/phone, performs Livewire-side validation, verifies that the selected plan is active and that the selected duration is offered, resolves the eligible discount server-side, builds `CreateTherapistDTO`, and calls `CreateTherapistAction::execute()`.
2. `app/Domains/Therapists/Actions/CreateTherapistAction.php` is a thin action delegating to `TherapistService::createTherapist()`.
3. `app/Domains/Therapists/Services/TherapistService.php::createTherapist()` normalizes the phone again and calls `TherapistFieldGuard::assertValidForCreate()`.
4. Inside `DB::transaction()` the service:
   - creates the `users` row with an unknown random placeholder password;
   - assigns the therapist role;
   - creates the `therapist_profiles` row via `TherapistRepository::create()`;
   - creates the `subscriptions` row directly;
   - creates the demo payment through `ISubscriptionPaymentGateway` -> `IPaymentRepository`.
5. After commit, the service writes `therapist.created` and plan-change audits, forgets two admin stat keys, then chooses one onboarding branch:
   - supplied password: updates the password and `portal_enabled_at`, audits it, and sends the login-ready WhatsApp; or
   - blank password: dispatches `TherapistAccountCreated`, whose registered listener sends an activation WhatsApp.

This mostly follows Action -> Service -> Repository, but `User` and `Subscription` are created directly in the service rather than through domain repositories.

### Welcome activation WhatsApp

Registration is in `AppServiceProvider`: `TherapistAccountCreated` -> `SendTherapistActivationMessageListener`.

Current behavior:

- `TherapistAccountCreated` is dispatched only when the Admin password is blank.
- The event is dispatched after the creation transaction has returned, so it cannot run against uncommitted creation rows.
- Neither the event nor listener is queued; the listener class does not implement `ShouldQueue`. Delivery therefore runs in the Admin request.
- The listener returns without sending when phone is blank or the account is already claimed.
- `SendTherapistActivationMessageAction` calls `AccountActivationService::issueActivationUrl()`, which inserts an `account_activation_tokens` row, then sends an `IMessageChannel` message using the configured WhatsApp content template variables.
- On success, `AuditLogService` records `therapist.activation_message_sent` with only the last four phone digits.
- On `MessageDeliveryException`, the listener writes `therapist.activation_message_failed` to the `logbull` channel, flashes `therapist_activation_whatsapp_failed`, does not write the sent audit, and returns normally. The Admin page then shows “created, but activation WhatsApp failed.” The issued token remains stored and the account remains created.

### Validation and failure gaps

Duplicate safeguards are present but not completely race-proof:

- The Admin validator uses database uniqueness rules for `users.email` and `users.phone`.
- `TherapistFieldGuard` independently checks `User::withTrashed()`: email comparisons are trimmed/case-insensitive and phone comparisons use normalized digits. Soft-deleted users therefore reserve both credentials.
- The database has unique constraints on the stored email and phone, and the Admin page maps `UniqueConstraintViolationException` to a friendly duplicate message. Exact duplicate races are ultimately stopped by the database.
- PostgreSQL's ordinary unique email constraint is case-sensitive, while the application pre-check is case-insensitive. Two concurrent requests using case variants can both pass the pre-check and both satisfy the database constraint, allowing case-variant duplicate emails.

The Admin entry point validates all intended required fields: first name, last name, email, phone, date of birth, therapist type, plan, and duration. Middle name, license number, clinic address, discount, and password are intentionally optional.

The service/action boundary is weaker than the Admin boundary:

- It enforces nonblank first/last names, email syntax/availability, E.164 phone/availability, date-of-birth range, therapist type, and the license character pattern.
- It does not apply the first/last-name pattern on create, even though the UI does.
- It does not enforce UI maximum lengths for names, email, license, or clinic address.
- It does not enforce password minimum length when called outside the Admin validator.
- It does not explicitly require an existing/active plan or a valid/offered duration. An invalid plan generally fails at the subscription foreign key and rolls back, but a missing duration is cast to zero months and is not rejected at this boundary.

Transaction/failure boundaries:

- User, role, profile, subscription, and payment database writes are all-or-nothing inside `DB::transaction()`.
- `therapist.created`, plan-change audit, cache invalidation, password replacement, and both WhatsApp variants are outside that transaction.
- If a creation audit, plan audit, cache operation, password update, activation-token insert, event listener, or sent-message audit throws, the account remains committed and the Admin catch-all can display “Could not create therapist.”
- The activation listener catches only `MessageDeliveryException`. Unexpected channel errors, token-generation/database errors, session errors, and audit errors propagate after persistence.
- In the supplied-password branch, the real password is written only after commit. Failure before/during that update can leave a committed account with the unknown random placeholder password and no activation event.
- A successful WhatsApp followed by failure to write `therapist.activation_message_sent` can report an overall create error even though both the account and message succeeded.

## 2. Delete flow

### Entry point and guard

`Therapists::confirmDeleteTherapist(profile_id)` calls `DeleteTherapistAction::execute()`. `CheckTherapistDeletableAction` resolves the profile to `users.id`, then `TherapistDeletionGuardRepository::getBlockingReasons()` runs raw query-builder `exists()` checks.

Exact blockers are:

| Check | Blocking message | Notes |
|---|---|---|
| any `patients.therapist_id = therapist users.id` | `This therapist has patient relationship records.` | Query builder has no soft-delete scope, so active and soft-deleted patient relationships both block. |
| any `patients.user_id = therapist users.id` | `This user has a patient profile linked.` | Prevents deleting a user that is also represented by a patient row. |
| any `injuries.therapist_id = therapist users.id` | `This therapist has clinical injury records.` | No status/date filter. |
| any `appointment_schedules.therapist_id = therapist users.id` | `This therapist has appointment records.` | Includes past, completed, cancelled, missed, and future appointments. |
| any `transactions.therapist_id = therapist users.id` | `This therapist has finance transaction records.` | No status/date filter. |

All matching reasons are collected. There is no check for active browser/database sessions, queued jobs, subscriptions/payments, custom transaction categories without transactions, notifications, activation tokens, documents uploaded for another owner, exercises, `file_usage`, `quota_limits`, or `add_validity_days`.

The check and delete are separate operations with no transaction, row lock, or database advisory lock. A new blocking record can be inserted after the guard passes. If it commits before `DELETE users`, its cascade FK can cause the just-created business record to be silently deleted; if the user delete wins, the insert fails its FK. Two concurrent delete attempts can both pass the guard; the second then reaches a missing profile/user and can throw an uncaught model-not-found error in the Admin method.

### `User::forceDelete()` database effects

`User` uses `SoftDeletes`, and `forceDelete()` issues a physical delete. Based on the current migrations, direct `ON DELETE CASCADE` references from `users` affect these tables:

| Directly cascaded table | User-reference column(s) |
|---|---|
| `therapist_profiles` | `user_id` |
| `patients` | `user_id`, `therapist_id` |
| `patient_therapist_visits` | `therapist_id` |
| `notifications` | `user_id`, `from_user_id`, `to_user_id` |
| `medical_history` | `user_id` |
| `medication_history` | `user_id` |
| `surgical_history` | `user_id` |
| `previous_rehabilation` | `user_id` |
| `patient_document` | `user_id`, `uploaded_by` |
| `injuries` | `user_id`, `therapist_id` |
| `workout_sessions` | `therapist_id` |
| `session_documents` | `uploaded_by` |
| `injury_documents` | `uploaded_by` |
| `reminders` | `user_id` |
| `subscriptions` | `therapist_id` |
| `appointment_schedules` | `therapist_id` |
| `device_fingerprints` | `user_id` |
| `transaction_categories` | `therapist_id` |
| `transactions` | `therapist_id` |
| `guardian_patients` | `guardian_user_id` |
| `account_activation_tokens` | `user_id` |
| `add_validity_days` | `therapist_id` |
| `quota_limits` | `therapist_id` |
| `file_usage` | `user_id` |
| `exercise_documents` | `uploaded_by` |

Potential transitive cascade targets are:

- `subscriptions` -> `payments`;
- `patients` -> `patient_therapist_visits`, `guardian_patients`;
- `injuries` -> `workout_sessions`, `injury_documents`, `injury_physical_assessments`, `injury_lifestyles`, `injury_psychological`, `form_entries`;
- `workout_sessions` -> `session_documents`, `session_exercise`;
- `form_entries` -> `form_answers`.

The guard normally makes the patient/injury/appointment/transaction branches unreachable for an allowed delete, but the FK behavior still exists and matters for races or direct service calls that bypass `DeleteTherapistAction`.

Separate `SET NULL` effects occur on `templates.user_id`, `exercise.user_id`, `audit_logs.user_id` (actor), `form_entries.patient_user_id`, `form_entries.therapist_id`, and `file_usage.uploaded_by`. These rows survive. `system_errors` was dropped by the July 14 migration.

### Data outside cascade coverage

R2/object storage:

- No hard-delete code enumerates or deletes R2 objects.
- Database FK cascades do not invoke the document deletion actions/services and do not trigger object deletion. The document models also define no deletion hook that removes storage objects.
- Consequently, if `patient_document`, `injury_documents`, `session_documents`, `exercise_documents`, `file_usage`, or exercise-image metadata is deleted/nullified while an object exists, the R2 object can remain.
- The guard blocks the usual owned patient/injury path, but it does not block documents whose `uploaded_by` is the therapist for another owner, exercise documents, session documents, or exercises/images created by the therapist. `exercise.user_id` is nulled rather than cascaded, so the exercise and its image rows survive with no creator; deleting an `exercise_documents` row through `uploaded_by` can leave its R2 file without metadata.
- The existing hard-delete feature test starts with an empty fake R2 disk and asserts it remains empty. It does not seed an object or prove cleanup.

Cache/Redis:

- `forgetStatsCache()` forgets exactly `admin:therapists:stats` and `admin:dashboard:subscription_stats` after successful deletion.
- It does not clear `admin:dashboard:attention_stats`, `admin:analytics:*`, `admin:storage:stats`, `portal-activation:{user_id}`, per-therapist patient/appointment/storage keys, analytics metric/version keys, finance stat-card/version keys, or rate-limiter keys.
- Many value keys expire in 30-300 seconds, but analytics/finance version keys can persist. Stale Redis entries are logically orphaned even though an already-deleted therapist cannot normally access them.
- The two intended keys are consistent between writer and reader and work on the sequential path. `AdminDashboardTest` verifies recomputation after hard delete. Reliability is not absolute: a concurrent reader can begin computing old stats before deletion, the delete can forget the key, and the reader can then repopulate stale data after the forget. Cache backend failure after `forceDelete()` also leaves deletion committed but the request failing/stale.

Queues/sessions/tokens:

- No queued job class serializes a property literally named `therapist_id`. Appointment jobs serialize `appointmentId`/`jobId`; because allowed deletion has no appointments, the guard normally prevents those jobs from being relevant. If an appointment disappears through a bypass/race, both appointment job handlers safely return when the row is missing.
- Auth jobs serialize `userId` (and may also serialize phone/OTP data). They look up the user and return if it has been deleted, but the queued payload itself is not removed by hard delete.
- The database `jobs` and `failed_jobs` tables contain serialized payloads and have no therapist/user FK, so database cascade cannot purge relevant queued or failed jobs.
- The `sessions.user_id` column is indexed but has no FK. Delete does not call `RevokeUserSessionsAction`; session rows can remain until normal cleanup, and an already-running request can continue with its in-memory authenticated principal.
- `password_reset_tokens` is keyed by email and has no FK, so an outstanding row is not removed by `User::forceDelete()`.
- `quota_limits` and `add_validity_days.therapist_id` are **not** orphan risks: both directly cascade from `users.id`. `add_validity_days.therapist_profile_id` is a legacy unsigned column with no FK; its row is still deleted through `therapist_id` when that column is correct.

### Audit ordering and atomicity

`TherapistService::deleteTherapist()` calls `IAuditLogService::log('therapist.deleted', $profile, ...)` before `$profile->user->forceDelete()`. The write correctly routes through `AuditLogService`, and the audit row's polymorphic `entity_id` remains the deleted therapist profile id. The actor FK is `SET NULL`, so deleting the same user would not delete the audit.

There is no surrounding transaction:

- audit failure => delete is not attempted;
- audit success + delete failure => `therapist.deleted` remains even though the therapist remains;
- delete success + cache failure => deletion/audit remain, but the UI can fail and caches can remain stale.

## 3. Test coverage

### Named existing tests

`tests/Unit/Domains/Therapists/Actions/CheckTherapistDeletableActionTest.php` contains six tests:

1. allows a zero-blocker account;
2. blocks an active patient relationship;
3. blocks a soft-deleted patient relationship;
4. blocks an injury without a patient relationship;
5. blocks an appointment without a patient;
6. blocks a transaction without a patient.

`tests/Feature/Filament/Admin/AdminTherapistDeleteGuardTest.php` contains seven tests:

1. Admin UI blocks an active patient relationship;
2. Admin UI blocks a soft-deleted patient relationship;
3. Admin UI blocks an injury;
4. Admin UI blocks an appointment;
5. Admin UI blocks a transaction;
6. a zero-footprint therapist is hard-deleted and selected non-blocking rows cascade (`quota_limits`, notification, activation token);
7. email and phone can be reused after hard delete.

Relevant ancillary coverage exists in `LogbullInfoTrimAuditTest` for presence of `therapist.deleted` after a successful action and in `AdminDashboardTest` for sequential therapist stats recomputation after direct service deletion. Neither proves audit-before-delete ordering/failure semantics or concurrent cache safety.

### Test execution

Executed inside Docker as required:

```text
php artisan test --colors=never \
  tests/Unit/Domains/Therapists/Actions/CheckTherapistDeletableActionTest.php \
  tests/Feature/Filament/Admin/AdminTherapistDeleteGuardTest.php
```

Exact result: **13 passed, 0 skipped, 0 failed; 59 assertions**.

### Untested or incompletely tested edges

- the `patients.user_id = therapist users.id` blocker;
- multiple simultaneous blocking reasons and their message ordering;
- concurrent guard/insert/delete and two concurrent delete attempts;
- deletion during an active authenticated request/session;
- pending/failed queued jobs and session/password-reset cleanup;
- direct calls to `TherapistService::deleteTherapist()` bypassing the guard;
- audit failure before delete, delete failure after audit, and cache failure after delete;
- explicit proof that the audit is persisted before the delete call;
- the cache repopulation race and invalidation of related admin/therapist cache families;
- R2 cleanup with pre-seeded objects and metadata, including uploader-owned documents for another subject;
- `add_validity_days`, subscription/payment, custom transaction-category, `file_usage`, document, and transitive cascade cases;
- `SET NULL` survivors such as exercises, templates, forms, and audit actors;
- not-found behavior after a duplicate/concurrent delete;
- case-variant concurrent email creation and other create pre-check races;
- post-commit create failures in audits, password update, token creation, message-send success audit, and unexpected listener/channel exceptions;
- direct action/service validation for plan activity/duration, password length, maximum lengths, and first/last name patterns.

## 4. Conventions intentionally preserved

The known schema conventions `reffered_by`, `medicationm_name`, `eequipment`, `target_munscle`, `difficulety_klevel`, `diagnose`, `family_tel`, and `alchohol_use` were treated as established names and are not findings in this audit.

## Stop gate

Recon is complete. No Phase 2 fix or implementation work has been started. Explicit approval is required before proceeding.
