# Recon + Fix Plan: Stranded Export Job & Silent Reminder-Arm Skip

Date: 2026-07-28
Phase: 1 (read-only recon). No code changed while producing this document.

Findings referenced:
- `docs/najdi/audits/task-export-flow-recon-2026-07-28.md`
- `docs/najdi/audits/task-appointment-jobs-flow-recon-2026-07-28.md`

Scope is exactly the two bugs below. Grace-window/fee-band logic, DDD cleanup, and
`NOTES_MAX` enforcement are explicitly out of scope and were not touched.

---

## Bug 1 — Stranded export job (`GenerateTherapistExportJob`)

### 1. Current `$tries`, timeout, and where the kill happens

- `app/Domains/Exports/Jobs/GenerateTherapistExportJob.php:37` — `public int $tries = 1;`
- `app/Domains/Exports/Jobs/GenerateTherapistExportJob.php:45` — `public int $timeout = 1800;`
- `docker/queue-workers.sh:29` — the exports worker is launched as
  `php artisan queue:work exports --queue=exports --sleep=3 --tries=1 --max-time=3600`
  — **no `--timeout` flag is passed**, so the CLI option defaults to 60s. That default is
  irrelevant here because Laravel prefers the job's own `$timeout` property:
  `vendor/laravel/framework/src/Illuminate/Queue/Worker.php:296-298`
  (`timeoutForJob()` returns `$job->timeout()` whenever it's non-null). So the effective
  timeout in production is the job's own **1800s**, not the CLI default — confirmed, not a bug.
- The kill itself is a `pcntl_alarm` + signal handler registered in
  `Worker.php:247-272` (`registerTimeoutHandler`). When the alarm fires, the handler calls
  `$this->kill(static::EXIT_ERROR, $options, WorkerStopReason::TimedOut)`, which (`Worker.php:864+`)
  dispatches a `WorkerStopping` event and then `exit($status)`. `exit()` aborts the PHP
  process immediately — it does **not** unwind the call stack, so `handle()`'s own
  `try { $action->execute(...) } catch (Throwable $exception) { $this->markFailed(...) }`
  (`GenerateTherapistExportJob.php:75-93`) is never reached. The whole worker process dies,
  taking the in-flight job attempt with it.

### 2. Why the timeout kill bypasses `failed()` — confirmed

`GenerateTherapistExportJob` has **no public `failed(Throwable $exception): void` method** —
only a private `markFailed()` called solely from inside `handle()`'s own catch block
(`GenerateTherapistExportJob.php:96-142`). Two independent problems compound:

1. Because `exit()` bypasses `handle()`'s try/catch entirely (per #1), `markFailed()` never
   runs on the attempt that actually timed out.
2. Laravel's own recovery path also doesn't help, because there's nothing to call. Traced the
   framework source directly:
   - `Worker::process()` (`Worker.php:485-516`) calls
     `markJobAsFailedIfAlreadyExceedsMaxAttempts()` (`Worker.php:578-594`) **before**
     `$job->fire()` on every subsequent attempt. Its doc comment literally says: *"This will
     likely be because the job previously exceeded a timeout."* Since `$tries = 1` and the
     killed attempt already incremented Redis's attempt counter, the next time any worker
     pops this job (after the `exports` connection's `retry_after` elapses — see #4 below),
     this check fires and calls `$this->failJob($job, $e)` **without ever calling
     `$job->fire()` again** — `handle()` is never re-invoked.
   - `failJob()` → `CallQueuedHandler::failed()` (`CallQueuedHandler.php:340-362`) ends with:
     ```php
     if (method_exists($command, 'failed')) {
         $command->failed($e);
     }
     ```
     (`CallQueuedHandler.php:359-361`). Since `GenerateTherapistExportJob` has no `failed()`
     method, `method_exists` is false and **nothing domain-specific happens** — no status
     update, no audit entry, no notification. Only the generic `JobFailed` event fires.

   Net effect: a timeout-killed export is invisible to the application. The
   `TherapistExportRequest` row is stuck at whatever status `GenerateTherapistExportAction`
   last wrote before the kill (`Pending`, since `execute()` flips it to `Generating` as its
   first statement — `GenerateTherapistExportAction.php:51-58` — before the chunked loop even
   starts) forever, with no audit trail entry and no operator-visible signal.

   For comparison, `app/Domains/PatientPortal/Jobs/SendPatientCaseReportEmailJob.php:62-84`
   **does** implement `failed(Throwable $failure): void`, resolving `IAuditLogService` via the
   `app()` helper (since Laravel does not run container method-injection on `failed()`, unlike
   `handle()`). This is the existing in-repo precedent to mirror.

### 3. Every place `status = Generating` is checked as a duplicate-in-flight guard

Only one true guard exists:

- `app/Domains/Exports/Actions/RequestTherapistExportAction.php:21-33` — before creating a new
  `TherapistExportRequest`, checks `whereIn('status', [Pending, Generating])->exists()` and
  throws `TherapistExportAlreadyInProgressException` if so. **This is the guard that
  permanently blocks re-export** once a request is stuck.

Two other `Generating` references are not guards and don't need touching:
- `app/Domains/Exports/Actions/GenerateTherapistExportDownloadUrlAction.php:24` — only chooses
  a user-facing message string ("still being generated").
- `app/Filament/Admin/Pages/Therapist/TherapistDetails.php:1594` — only gates whether an ETA
  is computed for the progress bar (`estimateExportSecondsRemaining()`), purely cosmetic.

So the fix only needs to ensure the stuck row's status changes away from `Pending`/`Generating`
— no other call site needs updating.

### 4. Existing status enum — no new status needed

`app/Domains/Exports/Enums/TherapistExportStatus.php` already defines
`Pending | Generating | Ready | Failed | Expired`. **`Failed` already exists** and is already
used correctly by the existing `markFailed()` path and by
`app/Console/Commands/CleanTherapistExports.php`. No enum change needed.

### 5. Orphaned R2 files / local temp files on a stranded job

- R2: `GenerateTherapistExportAction::execute()` only performs the R2 `put()` **after** the
  entire chunked patient loop finishes (`GenerateTherapistExportAction.php:122-141`), and it's
  a single `put()` call, not multi-part — so a kill during the (30-minute-budget) generation
  loop leaves **no R2 object at all**. No R2 orphan-cleanup work is needed for this fix.
- Local disk: `TherapistExportZipBuilder` writes the working zip and per-table CSVs via
  `tempnam(sys_get_temp_dir(), ...)` (`app/Domains/Exports/Support/TherapistExportZipBuilder.php:34,164`).
  If the process is `exit()`-killed mid-run, this temp file is orphaned on the container's
  local disk — the `finally { @unlink($localZipPath); }` around the upload
  (`GenerateTherapistExportAction.php:139-141`) never runs because `exit()` doesn't unwind
  finally blocks either. Because `docker/queue-workers.sh` runs both queue workers under a
  single `wait -n` / `trap terminate` script (see comment block at the top of that file) that
  exits the whole script — and therefore the whole container process — when either worker
  process dies, the container's restart policy is what actually reclaims this temp space in
  practice, not application code. **This is a pre-existing, low-severity gap** (ephemeral temp
  file, self-heals on container restart) — flagging it, not fixing it as part of this task;
  recommend a separate follow-up if Najdi wants an explicit `sys_get_temp_dir()` sweep alongside
  the existing `theralink:clean-therapist-exports` command.

### Proposed fix (Bug 1) — for approval

Two complementary pieces, both matching existing codebase conventions:

**(a) Add `failed(Throwable $exception): void` to `GenerateTherapistExportJob`.**
Mirrors `SendPatientCaseReportEmailJob::failed()` — resolve `TherapistExportRequest` from
`$this->therapistExportRequestId`, guard so it only acts if the row is still
`Pending`/`Generating` (idempotent, in case this is ever reached in some other edge case),
then reuse the exact same fill/audit/notify sequence as the existing private `markFailed()`
(reason string should note this came from the framework's max-attempts path, e.g.
`'Export job did not complete before its timeout.'` when `$exception` is Laravel's own
`MaxAttemptsExceededException`). Reuse the existing `therapist.export_failed` audit event name
— no new event name needed, this is the same failure outcome as the existing catch path, just
reached via a different trigger. Resolve `IAuditLogService`/`INotificationService` via `app()`
inside `failed()`, since Laravel does not inject method parameters there.

This closes the gap *eventually* — but only after the `exports` connection's
`retry_after = 2400s` (`config/queue.php:86`, 40 minutes) elapses and a worker happens to poll
that queue again, which is when `markJobAsFailedIfAlreadyExceedsMaxAttempts` actually fires.

**(b) Add a scheduled reconciliation command as the real safety net — recommended as the
primary fix, not just a defensive extra.** A 40-minute blind spot that depends on internal
Redis reservation bookkeeping rather than an observable, testable condition is fragile and
matches exactly the kind of problem this codebase already solves with dedicated `theralink:*`
reconciliation commands: `app/Console/Commands/ReconcileStorageUsage.php` (daily),
`app/Console/Commands/ReconcilePatientLimitNotificationsCommand.php`, and
`app/Console/Commands/CleanTherapistExports.php` itself, all registered in
`routes/console.php:12-22` following the same `Schedule::command(...)->withoutOverlapping()`
pattern (some also `->onOneServer()`).

Recommend a new `theralink:reconcile-stuck-therapist-exports` command:
- Finds `TherapistExportRequest` rows with `status` in `Pending`/`Generating` whose
  `requested_at` (for `Pending`) or `export_started_at` (for `Generating`) is older than the
  job's own timeout plus a safety buffer (e.g. `1800s + 300s = 35 minutes`).
- Flips them to `Failed` with a `failure_reason` like `'Reconciled: export exceeded maximum runtime.'`,
  and writes the same `therapist.export_failed` audit event (payload can include a
  `'source' => 'reconciliation'` marker to distinguish from job-level failures during
  debugging).
- Scheduled every 15 minutes with `withoutOverlapping()` (matching
  `theralink:clear-stale-device-sessions`'s cadence, the tightest existing precedent) — bounds
  the stuck window to ~35–50 minutes worst case, deterministically, independent of whether the
  framework's own retry bookkeeping ever re-fires.

Recommend **not** pursuing the "lower in-job soft-timeout with controlled early exit" option
mentioned in the task brief: the chunked patient loop
(`GenerateTherapistExportAction.php:76-110`) would need soft-timeout checks sprinkled through
`chunkById`'s callback, adds real complexity, and still wouldn't cover the case where the kill
happens during the single blocking R2 `put()` call. The scheduled reconciliation achieves the
same safety goal with a pattern already proven in this codebase.

**Decision needed:** confirm (a) + (b) together, or just (b) alone (skipping the `failed()`
method since the reconciliation command alone already bounds the damage). Recommend both,
since (a) is a ~15-line addition following an existing pattern and gives a faster, more
precise resolution than waiting for the next 15-minute reconciliation tick.

---

## Bug 2 — Silent reminder-arm skip (`AppointmentReminderService::arm()`)

### 1. Every early-return branch in `arm()` — audited vs. not

Full method: `app/Domains/Appointments/Services/AppointmentReminderService.php:34-100`.

| Line(s) | Condition | Audited? |
|---|---|---|
| 39-41 | `! featureAccessService->hasAutomation($therapistId)` | **No** — silent `return` |
| 45-47 | `TherapistSubscriptionGuard::isLockedOut($therapist)` | **No** — silent `return` |
| 49-53 | `appointment->patient_id === null` (walk-in) | No — but this is an intentional, already-confirmed-correct branch (Part B recon), not a "gate" skip; out of scope per task brief |
| 55-59 | `status !== Scheduled` | No — same as above, normal lifecycle branch, out of scope |
| 61-63 | `reminder_sent_at !== null` | No — same as above, normal lifecycle branch, out of scope |
| 68-83 | `< 24h` away | **Yes** — `reminder.skipped_less_than_24h` (the model to mirror) |

Only the two gate checks (feature-access, subscription-lockout) are in scope per the task
brief, and both are confirmed silent today.

### 2. Existing `<24h` skip's exact audit call (the convention to match)

`AppointmentReminderService.php:70-80`:
```php
$this->auditLogService->log(
    'reminder.skipped_less_than_24h',
    $appointment,
    $actorId,
    [],
    [
        'appointment_id' => (int) $appointment->id,
        'trigger' => $trigger,
        'appointment_start' => $startAt->toIso8601String(),
    ],
);
```
`IAuditLogService::log()` signature (`app/Domains/System_Loggings/Interface/Services/IAuditLogService.php:16-24`):
`log(string $action, ?Model $target, ?int $actorId, array $oldValues, array $newValues, ?string $entityType, ?int $entityId): AuditLog`.

### 3. One event name vs. two — recommendation

Checked what detail each gate can actually provide:
- `IFeatureAccessService::hasAutomation()` (`app/Domains/Subscriptions/Services/FeatureAccessService.php:31-34`)
  returns a plain `bool` off the resolved catalog plan — no reason code beyond "plan lacks the
  automation feature."
- `TherapistSubscriptionGuard::isLockedOut()` (`app/Domains/Therapists/Support/TherapistSubscriptionGuard.php:43-52`)
  is also a plain `bool` — expired + past grace period.

Both are booleans with no further detail, so payload richness isn't a factor either way.
**Recommend two distinct event names** rather than one combined reason field:
`reminder.skipped_feature_gate` and `reminder.skipped_subscription_lockout`. Reasoning: these
are operationally very different situations for whoever is debugging later — one means "this
therapist's plan doesn't include automation" (a sales/plan question), the other means "this
therapist's subscription lapsed past grace" (a billing/lockout question). The existing
`reminder.skipped_less_than_24h` convention is itself a specific, single-purpose event name
rather than a generic `reminder.skipped` + reason field — two specific names is consistent with
that precedent and makes both event-log filtering and future metrics trivial without needing
to parse a payload key.

### Proposed fix (Bug 2) — for approval

- After the `hasAutomation` check fails (`AppointmentReminderService.php:39-41`), add:
  ```php
  $this->auditLogService->log(
      'reminder.skipped_feature_gate',
      $appointment,
      $actorId,
      [],
      [
          'appointment_id' => (int) $appointment->id,
          'trigger' => $trigger,
          'therapist_id' => (int) $appointment->therapist_id,
      ],
  );
  ```
  before the `return;`.
- After the `isLockedOut` check succeeds (`AppointmentReminderService.php:45-47`), add the
  mirrored call with `'reminder.skipped_subscription_lockout'` and the same payload shape.
- No change to the walk-in / non-Scheduled / already-sent branches (out of scope, already
  confirmed correct).
- New Pest test coverage in `tests/Feature/Domains/Appointments/AppointmentReminderTest.php`
  (existing file, has the `<24h` skip test already to pattern-match against): one case per new
  gate confirming (1) `reminder_job_id` stays null / `SendAppointmentReminderJob` is never
  dispatched, and (2) the correct audit event fires with the expected payload.

---

## Summary of decisions needed before Phase 2

1. **Bug 1:** approve adding `failed()` to `GenerateTherapistExportJob` (mirroring
   `SendPatientCaseReportEmailJob`) **and** a new `theralink:reconcile-stuck-therapist-exports`
   scheduled command (every 15 min, `withoutOverlapping()`) as the primary safety net. Confirm
   the 35-minute stuck threshold and the `therapist.export_failed` event reuse (vs. a new event
   name) are acceptable.
2. **Bug 2:** approve two distinct audit event names — `reminder.skipped_feature_gate` and
   `reminder.skipped_subscription_lockout` — added at the two currently-silent gate checks only.

No code has been changed. Awaiting approval to proceed to Phase 2.
