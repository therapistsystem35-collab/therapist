# Patient Limit Full In-App Notification — Phase 1 Recon

**Date:** 2026-07-22  
**Scope:** Phase 1 recon only. No application code or tests were changed or run.  
**Status:** STOP GATE — awaiting explicit approval before Phase 2.

## Executive finding

The operational patient cap is `therapist_profiles.max_patients`. A `quota_limits` patient row is an auditable supplemental-grant record, but creating it immediately increments the profile column; runtime usage checks never sum `quota_limits`. Subscription assignment writes the selected plan's base cap into the same profile column, so the profile column is the sole runtime authority.

Patient creation is **already blocked** when the therapist's current count is greater than or equal to that profile cap. The last allowed create is the transition from `limit - 1` to `limit`; a later create throws `PatientLimitExceededException`, and both therapist/admin Filament flows already show a transient danger toast. Phase 2 must preserve that behavior. The new persisted inbox notification should announce that the last slot was consumed; it should not replace the existing guard or silently permit an over-limit create.

Recommended ongoing trigger: **live, after a successful patient relationship creation/restoration commits**, using an explicit before/after count crossing. Do not add a recurring daily scan for normal operation. Add a one-time, idempotent reconciliation path at rollout for legacy/imported therapists already at or above their cap. Such a therapist should receive one notification, not a daily reminder.

## 1. Existing notification patterns

### 1.1 Storage thresholds

The task's `StorageService::checkThresholds()` / `resolveStatus()` wording does not exactly match the current tree. There is no `checkThresholds()` method. Current behavior is in `StorageService::notifyAfterUpload()` (`app/Domains/Storage/Services/StorageService.php:152`) plus private `resolveStatus()` (`:238`).

Trigger flow:

1. Each non-duplicate upload action reads `IStorageService::getStats()` before reserving/writing the file and captures `previousStatus` and `previousPercent`.
2. After the upload and file-usage write, it invalidates usage caches and calls `notifyAfterUpload()`.
3. The service recalculates percentage/status and emits `StorageThresholdReached` through `INotificationService::notify()`.
4. `NotificationRouter` applies `SystemNotificationRules`, recipient resolvers, and `SystemMessageBuilder`; `NotificationRepository` inserts the inbox rows displayed generically by `BaseNotificationsPage`.

Confirmed upload call sites:

- `UploadPatientDocumentFileAction`
- `UploadInjuryDocumentFileAction`
- `UploadExerciseDocumentFileAction`
- `UploadExerciseImageFileAction`

Threshold/status behavior:

- `< 80%` => `normal`
- `80%` through `< 95%` => `warning`
- `>= 95%` => `full`
- Crossing 80 emits `STORAGE_80` (therapist only).
- Crossing 95 emits `STORAGE_95` (therapist and admin).
- Crossing 100 emits `STORAGE_FULL` (therapist and admin). Because 95 and 100 share the `full` status, the code has a separate percentage-crossing check for 100.
- A single large upload can emit all thresholds it crosses because the 80/95/100 conditions are independent.

Duplicate/repeat prevention is **crossing-based, not database-based**. There is no notification existence query or uniqueness constraint. Repeated checks while usage remains on the same side of a threshold do not notify. If usage later falls below a threshold and crosses it again, it can notify again. Storage therefore does **not** re-notify on every check.

Scheduling:

- Threshold alerts are live on relevant successful uploads.
- `theralink:reconcile-storage` is scheduled daily at 02:00, but it only reconciles `storage_used_bytes` from the file-usage ledger and clears caches. It does not call the threshold notification method.
- Therefore a reconciliation-only correction that moves recorded usage across a threshold does not itself produce a storage notification.

Event/audit/logging convention:

- Event: `App\Domains\Notifications\Events\System\StorageThresholdReached`.
- Storage 80 additionally writes a normal application warning log. The notification itself is not audited through `AuditLogService`.
- Uploads have their own audit events; the storage alert does not create an additional audit record.

### 1.2 Subscription expiry

`CheckSubscriptionExpiryCommand` is a different/older pattern from storage:

- Command: `theralink:check-subscription-expiry`.
- Schedule: daily at 08:00 in `routes/console.php`.
- It scans unblocked therapists with `subscription_ends_at`, resolves the current window through `SubscriptionExpiryNotificationWindow`, and handles 7-day, 1-day, and expired windows.
- On expiry it also marks the latest plan subscription expired and writes an application warning log.

Important routing finding: the command does **not** dispatch `SubscriptionStatusChanged` and does **not** use `NotificationService`. It builds messages inside the command and inserts `Notification` models directly. `SubscriptionStatusChanged` exists but has no current call site.

Duplicate/repeat behavior is per-day:

- `createIfNotDuplicate()` checks recipient + type + `created_at >= today()`.
- Therapist reminders are limited to one row of that type per day.
- Admin reminders also include the full message in the duplicate key so multiple therapists can each generate an admin row.
- Because the dedupe window resets at midnight, the 7-day window repeats daily while it remains the resolved type, then the 1-day type repeats daily in its window, and an expired profile can repeat `subscription_expired` daily until its source state changes.

The command does not create audit rows for reminder delivery. That matches storage alert delivery: ordinary/application logging where applicable, but no notification-specific audit event.

### 1.3 Inbox display

`BaseNotificationsPage` is type-agnostic for loading, reading, filtering, and deleting notifications through `INotificationService`. A new `SystemNotificationType` is automatically classified into the System tab by `NotificationRepository::systemTypeValues()` / `Notification::displayCategory()`. Phase 2 still needs explicit additions for routing, message building, and visual severity mapping; otherwise the new row would fall back to activity/default styling.

## 2. Patient-limit data model

### 2.1 Runtime authority and supplemental caps

`therapist_profiles.max_patients` is the runtime source of truth.

- New/assigned subscriptions copy `subscription_plans.max_patients` into `therapist_profiles.max_patients` through `SubscriptionPlanUsageGuard::profileLimitsFromPlan()` and the subscription services.
- `-1` is the application sentinel for unlimited; `null` is also treated as no enforced cap by `TherapistProfileUsageGuard`.
- A `quota_limits` row with `type = patients` is a supplemental-grant ledger row. `TherapistQuotaLimitService::addLimit()` calculates `profile.max_patients + number`, stores that total back to the profile, and records/audits the grant.
- Runtime guards and usage displays read only the profile column; they do not sum quota rows.

Thus the effective cap is conceptually **plan base plus grants already folded into the profile**, not two independently applied limits. One caveat is that assigning a later subscription plan writes the plan limit back to the profile and does not re-sum historical quota rows, so old supplemental rows are history rather than a permanently composable entitlement.

`SubscriptionPlanUsageGuard` prevents assigning a plan whose patient cap is **below** current usage (`current > new cap`). Equality is allowed. Supplemental quota operations only add positive capacity. These sanctioned paths therefore normally cannot create a newly over-limit therapist.

### 2.2 What is counted

The cap guard calls `IPatientRepository::countForTherapist($therapistUserId)` with default filters. That method uses the same base query as the Patients page's unfiltered **Total patients / full caseload** count:

- scoped by `patients.therapist_id`;
- excludes soft-deleted patient relationship rows through Eloquent's `SoftDeletes` scope;
- does **not** filter by `patients.is_active`, `users.is_active`, or injury/case status.

Therefore the quota count is all current, non-soft-deleted patient relationships owned by that therapist, including disabled/deactivated accounts and patients with no open case.

The dashboard/list **Open cases** metric is different. `countOpenCasesForTherapist()` counts patients having at least one injury with status `active` or `on_hold`, and caches that result for 60 seconds. `countClosedCasesForTherapist()` counts patients with no such injury. Neither of those case-status counts is used by the patient-cap guard.

### 2.3 Existing block/warn behavior

`TherapistProfileUsageGuard::assertCanAddPatient()` already implements a hard domain guard:

```text
if currentPatients >= maxPatients: throw PatientLimitExceededException
```

It is called inside the create transaction by both:

- `PatientService::createForTherapist()` for therapist-side creation/linking;
- `AdminCreatePatientAction::execute()` for admin-side creation/linking.

Both therapist and admin Filament pages catch the exception and show a transient danger notification titled **Patient limit reached**. Creation does not silently exceed the limit on an ordinary new relationship path.

There is one confirmed bypass relevant to legacy/over-limit handling: both create paths call `findOrRestoreTherapistLink()` **before** the quota guard and return early when it finds a row. That repository method restores a soft-deleted relationship. Restoring can therefore increase the counted caseload without executing `assertCanAddPatient()`, including at/over the cap. Direct imports/SQL can obviously do the same. This is evidence that over-limit records can exist even though ordinary inserts are guarded.

The existing block is intentional and covered by focused unit tests for finite, under-limit, unlimited, and admin-message cases. Phase 2 should not remove it. Whether the restore bypass itself should become blocking is a separate behavior change; the notification task can observe and alert on a successful restore without changing that authorization/entitlement behavior unless explicitly approved.

## 3. Trigger recommendation

### 3.1 Recommended ongoing mechanism: live crossing check

Choose option **(a) live on the relationship-count mutation** for ongoing behavior.

The check should live in a service/helper, not Filament/Livewire. It should run only after a transaction has successfully created or restored a relationship. The normal threshold condition is:

```text
previous count < finite max
new count >= finite max
```

For an ordinary guarded create this will be `max - 1 -> max`. A restore can make the same crossing. If a restore increases an already-full count (`previous >= max`, `new > previous`), use the already-over dedupe rule in §3.2 rather than treating every additional restored row as a fresh threshold crossing. An already-active link produces no count change and must not notify.

Why live is preferable to a recurring schedule:

- patient relationship mutations are low volume;
- it alerts at the exact useful moment, while the therapist still has context;
- the existing create transaction holds the file-number advisory lock, so the relevant creation paths are serialized and a before/after crossing can be captured reliably;
- it matches storage's event-driven crossing semantics and avoids subscription's intentional daily-repeat behavior;
- sanctioned plan/quota services already prevent or avoid transitions into an over-limit state.

The persisted alert should be dispatched **after commit**. It should route through a new system event and `INotificationService` to the therapist recipient. The alert does not need a second audit record: `patient.created` already audits the mutation, and neither storage nor subscription reminder creation is itself audited.

### 3.2 Already at/over limit

Already-at/over therapists (legacy/imported data, direct writes, or the restore bypass) should receive **one alert for the current cap condition**, not one per day and not one on unrelated actions. Storage is the better precedent here: notify on entering the condition, remain quiet while it persists.

Recommended rollout handling is a **one-time idempotent reconciliation/backfill**, not a recurring daily schedule. It should:

- scan finite, non-null caps where current count is `>= max_patients`;
- create the same routed system notification once;
- include the observed `current_count` and `max_patients` as event/notification metadata;
- dedupe by therapist + notification type + observed cap so rerunning the rollout reconciliation does not spam.

Use that same existence check only for a count-increasing restore whose **previous** count was already at/over the cap. Ordinary below-to-full crossings should remain crossing-based, so a therapist who later drops below the cap and genuinely fills the same cap again can be notified again, matching storage's re-crossing semantics.

A recurring schedule is not recommended for this task because durable episode-state/reset semantics do not exist today, inbox rows can be hard-deleted, and using the subscription command's “once today” convention would intentionally spam a still-full therapist every day. If the product wants ongoing detection of out-of-band database imports, that should be approved as a separate reconciliation feature with durable “condition active / cleared” state rather than inferred from deletable notifications.

### 3.3 Duplicate prevention for normal creates

Do not use a “created today” query. Use the mutation crossing itself:

- under cap after create: no alert;
- last allowed create reaches cap: one alert;
- later attempted create: existing guard blocks it before insert, no new persisted alert (the caller still gets the existing transient error toast);
- already-active relationship selected again: no count delta, no alert;
- successful restore that crosses into at/over: one alert;
- successful restore while already over: alert only if no alert for the current cap exists;
- unrelated patient/profile actions while already full: no alert.

This requires preserving an explicit `wasCreated` / `wasRestored` or before/after-count context through the service result rather than relying on `created_at` recency. `CreatePatientAction` currently uses a five-second `created_at` heuristic for `PatientCreated`; that heuristic is not strong enough for quota duplicate prevention and should not be copied.

## 4. Proposed Phase 2 shape (for approval, no code yet)

Minimal application changes after approval:

1. Add `PATIENT_LIMIT_REACHED` (proposed value `patient_limit_reached`) to `SystemNotificationType`, with label/severity/system-inbox mappings.
2. Add a system event carrying therapist user ID, sender/system user ID, therapist name, current count, and cap.
3. Route it therapist-only through `SystemNotificationRules` and build the therapist message through `SystemMessageBuilder`.
4. Add service-layer post-commit notification checks to both therapist and admin patient-relationship creation paths, including successful restores, without moving logic into Filament.
5. Preserve `TherapistProfileUsageGuard` and its hard block for subsequent creates.
6. Add the one-time idempotent already-full reconciliation only if approved at this gate.
7. Do not add a notification-specific audit event; retain existing `patient.created` and quota/subscription audits.

Focused Phase 2 tests should prove only:

- under-cap successful create does not persist the new type;
- the last allowed create reaches the cap and persists exactly one therapist notification;
- the next create remains blocked and does not add a repeat notification;
- an already-active link does not add a repeat;
- if rollout reconciliation is approved, an existing over-limit therapist receives one alert and a second reconciliation run does not duplicate it.

Run only the matching `PatientLimit`-filtered/path-scoped tests in Docker. Full-suite verification remains out of scope.

## STOP GATE decisions

Approval is needed before Phase 2, specifically for:

1. Preserve the existing hard block and add the persisted alert on the last allowed create (`count == cap`).
2. Include successful soft-deleted relationship restores as live count-increasing triggers, without changing the current restore bypass into a new hard block.
3. Add a one-time idempotent reconciliation for therapists already at/over their finite cap; do not add a recurring daily schedule.
4. Route the new system alert to the therapist only and add no notification-specific audit entry.
