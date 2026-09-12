# Appointment reminder health check — Phase 1 Recon

> **Historical — superseded:** This audit describes an earlier appointment/subscription reminder state (template variable counts, send timing, and resend suppression may differ from today). For the current integrated behavior, see [`reminder-flow-final-verification.md`](./reminder-flow-final-verification.md) (2026-09-11).

**Audit date:** 2026-09-10  
**Revised:** 2026-09-10 (Check 3 timezone arithmetic; explicit §4.3 batch-miss row)  
**Status:** Recon only — no code changes, no commits  
**Stop gate:** Review before Phase 2 implementation. **Blocked** until `fixed-time-daily-batch-redesign.md` has shipped to production and been verified working.  
**Related:** `appointment-patient-selection-reminder-gap.md`, `fixed-time-daily-batch-redesign.md`, `fixed-time-reminder-gap-recon.md`, `reminder-timing-modes-recon.md`

---

## Executive summary

**Goal:** Add `theralink:audit-appointment-reminders` — a **read-only** Artisan command that runs three checks across all therapists and prints a plain-text report (console + optional structured log). It replaces hand-written SQL for recurring reminder correctness verification.

**Recommendation:** Ship **report-only** in Phase 2. Do **not** bundle a `--fix` flag in the same task. Optional remediation belongs in a separate, reviewed command that reuses existing domain paths (`AppointmentService::update` for relink, `RearmTherapistUpcomingRemindersAction` for re-arm, fixed-time batch / `arm()` for same-day gaps).

**Scheduling:** Safe to schedule daily (read-only, no writes). Prefer **once per day** after the last plausible fixed-time batch window (e.g. **23:55 `Asia/Beirut`**) plus **on-demand** for incidents. Avoid `everyMinute()` — that cadence is reserved for `theralink:send-fixed-time-appointment-reminders`.

**Critical nuance for Check 2:** A naive `reminder_job_id IS NULL AND reminder_sent_at IS NULL` scan on all future linked scheduled rows will **false-positive** on fixed-time therapists for **future calendar days** and **same-day before `reminder_time`** — both are **intentionally unarmed**. The audit must apply **mode-aware expected-state rules** (§4.3) **and** explicitly classify the **batch-miss** state (same day, cutoff passed, ≥60 min to start) as **ACTIONABLE** — never by fall-through. Clock math for that classification is **PHP/Carbon**, not SQL `AT TIME ZONE` arithmetic (§5.2).

---

## 1. Command design (Phase 2 target)

### 1.1 Signature and options

| Piece | Proposal |
|---|---|
| **Name** | `theralink:audit-appointment-reminders` |
| **Description** | Report walk-in name collisions, stranded reminder state, and fixed-time gap counts across therapists. |
| **Options** | `{--therapist= : Limit to one therapist user_id}` (optional), `{--json : Machine-readable stdout}` (optional), `{--log : Emit summary to observability channel}` (optional), `{--fail-on-findings : Exit code 1 when actionable rows exist}` (optional; default exit 0 for cron stability) |
| **Explicitly omit (this task)** | `--fix`, `--dry-run` (nothing to dry-run if read-only) |

### 1.2 Layering (DDD)

| Layer | Responsibility |
|---|---|
| `app/Console/Commands/AuditAppointmentRemindersCommand.php` | Parse options, call application service, render tables/lines, optional `Log::channel('logbull')` summary |
| `app/Domains/Appointments/Services/AppointmentReminderAuditService.php` (or `Actions/RunAppointmentReminderAuditAction`) | Orchestrate three checks; **no** Filament / HTTP |
| `app/Domains/Appointments/Repositories/AppointmentReminderAuditRepository.php` (+ interface) | SQL / Eloquent predicates only |
| DTO | Readonly `AppointmentReminderAuditReportData` with sections + counts |

Follow precedents: `CheckSubscriptionExpiryCommand` (scheduled audit + console summary), `BackfillCaseReferralDataCommand` (tabular metrics). Keep **coarse** predicates in the repository (date / status / `patient_id` / reminder columns). Do **not** duplicate `AppointmentReminderService::arm()` clock math in SQL — Check 1 name match and Check 3 cutoff / 60-minute floor are **PHP-side**, same Carbon timezone as `startAt()`.

### 1.3 Report shape (console)

Plain sections, fixed order:

1. **Header** — run timestamp, timezone (`config('app.timezone')`), optional therapist filter.
2. **Check 1 — Walk-in / name-collision candidates** — row list or “none”.
3. **Check 2 — Actionable “no reminder at all”** — row list with `reason_hint` column (see §4.3).
4. **Check 3 — Fixed-time therapist rollup** — one line per `fixed_time` therapist: `therapist_id`, `reminder_time`, `gap_count`, optional appointment ids.
5. **Totals** — aggregate counts; if `--fail-on-findings`, non-zero only when **actionable** Check 2 or Check 3 gaps &gt; 0 (not Check 1 alone — candidates need human review).

Optional `--log`: single `logbull` event e.g. `audit.appointment_reminders` with redacted counts and max 20 appointment ids per section (no PHI in guest names in logs — use ids only).

### 1.4 Read-only vs `--fix`

| Mode | Verdict |
|---|---|
| **Default (report-only)** | **Recommended for Phase 2.** SELECT-only (or Eloquent read). Safe for `Schedule::command(...)->dailyAt(...)->withoutOverlapping()->onOneServer()`. |
| **`--fix` later** | **Separate decision.** Would invoke existing write paths, not ad-hoc SQL: relink via `UpdateAppointmentData` + `updatePatient: true`; re-arm via `resetAndReconcileAfterStartChange` / `RearmTherapistUpcomingRemindersAction`; fixed-time same-day via `queueForFixedTimeBatch` or `arm(..., 'audit_fix')`. Requires idempotency rules, audit actor (`null` system), and Pest coverage. **Do not bundle with initial audit command.** |

---

## 2. Shared predicates

Use **`Asia/Beirut`** via `config('app.timezone')` (same as `AppointmentReminderService` / repository).

**Future scheduled start** (aligned with `AppointmentReminderRepository::findUpcomingUnsentScheduledForTherapist`):

```sql
-- $today = (now() AT TIME ZONE 'Asia/Beirut')::date
-- $clock = (now() AT TIME ZONE 'Asia/Beirut')::time
a.status = 'scheduled'
AND (
  a.date > :today
  OR (a.date = :today AND a.time > :clock)
)
```

**Linked (reminder-eligible patient):** `a.patient_id IS NOT NULL`.

**Walk-in (reminder-ineligible):** `a.patient_id IS NULL` — reminders never armed (`AppointmentReminderService::arm()` L90–94).

---

## 3. Check 1 — Walk-in / patient name-collision candidates

### 3.1 Intent

Find **legacy or edge-case** rows still stored as walk-ins while the typed guest name **exactly** matches an owned patient’s full name — the class of bugs described in `appointment-patient-selection-reminder-gap.md`. These rows **cannot** receive WhatsApp reminders until relinked.

**Scope per product request:** **future scheduled only** (§2). Past walk-ins with collision are informational only; exclude from default report or tag `bucket=past`.

### 3.2 Name equality rule (must match app, not approximate SQL)

Production matching uses **`Patient::fullName()`** and **`PatientRepository::listOwnedPatientIdsByExactFullName()`** — case-insensitive trim, PHP `mb_strtolower` on both sides:

```742:759:app/Domains/Patients/Repositories/PatientRepository.php
    public function listOwnedPatientIdsByExactFullName(int $therapistUserId, string $fullName): array
    {
        $needle = mb_strtolower(trim($fullName));
        // ...
            ->filter(
                fn (Patient $patient): bool => mb_strtolower(trim($patient->fullName())) === $needle,
            )
```

**Phase 2 implementation note:** Prefer loading candidate walk-ins in SQL (`patient_id IS NULL`, future scheduled, non-blank guest) then resolving matches in PHP via the repository method — avoids `concat_ws` drift vs `array_filter` empty parts.

**Approximate SQL (ops paste / sanity check only):**

```sql
SELECT a.id AS appointment_id,
       a.therapist_id,
       trim(a.guest_patient_name) AS guest_name,
       p.id AS matched_patient_id,
       a.date,
       a.time,
       a.reminder_job_id,
       a.reminder_sent_at,
       a.created_at
FROM appointment_schedules a
INNER JOIN patients p ON p.therapist_id = a.therapist_id
INNER JOIN users u ON u.id = p.user_id
WHERE a.patient_id IS NULL
  AND trim(a.guest_patient_name) <> ''
  AND a.status = 'scheduled'
  AND (
    a.date > (NOW() AT TIME ZONE 'Asia/Beirut')::date
    OR (
      a.date = (NOW() AT TIME ZONE 'Asia/Beirut')::date
      AND a.time > (NOW() AT TIME ZONE 'Asia/Beirut')::time
    )
  )
  AND lower(trim(a.guest_patient_name)) = lower(trim(concat_ws(' ',
      nullif(trim(u.first_name), ''),
      nullif(trim(u.middle_name), ''),
      nullif(trim(u.last_name), '')
  )))
ORDER BY a.therapist_id, a.date, a.time;
```

**False positives:** intentional walk-in when therapist chose “Use as walk-in” for a homonym (blocked on **create** when ambiguous; homonyms with distinct full names still possible). **False negatives:** guest name typo, missing middle name, or `NameCasing` mismatch vs profile.

### 3.3 Create-path mitigation (context for declining candidate rate)

Calendar save now calls `AppointmentFieldGuard::resolveOwnedPatientForTypedGuestName()` in `Appointments::resolvePatientSelection()` and `AppointmentService::coerceGuestNameToOwnedPatient()` on create. **New** exact matches should auto-link; Check 1 mainly finds **historical** rows or **edit** paths that still set guest without resolution.

### 3.4 Remediation reference (not in audit command)

Document only — see `appointment-patient-selection-reminder-gap.md` §9: relink via `AppointmentService::update()` with `updatePatient: true`, then `resetAndReconcileAfterStartChange()` fires automatically when patient changes.

---

## 4. Check 2 — “Fell through every crack” (no job, not sent)

### 4.1 Raw signal (product wording)

**Linked**, **scheduled**, **future** appointments where **`reminder_job_id IS NULL`** and **`reminder_sent_at IS NULL`**.

```sql
SELECT a.id, a.therapist_id, a.date, a.time, a.patient_id,
       tp.reminder_mode, tp.reminder_time::text
FROM appointment_schedules a
LEFT JOIN therapist_profiles tp ON tp.user_id = a.therapist_id
WHERE a.status = 'scheduled'
  AND a.patient_id IS NOT NULL
  AND a.reminder_job_id IS NULL
  AND a.reminder_sent_at IS NULL
  AND (
    a.date > (NOW() AT TIME ZONE 'Asia/Beirut')::date
    OR (
      a.date = (NOW() AT TIME ZONE 'Asia/Beirut')::date
      AND a.time > (NOW() AT TIME ZONE 'Asia/Beirut')::time
    )
  )
ORDER BY a.therapist_id, a.date, a.time;
```

### 4.2 Hard exclusions — no reminder was ever supposed to exist

These must **not** appear in the **actionable** section (may appear in an optional “raw inventory” appendix):

| Condition | Why excluded |
|---|---|
| `patient_id IS NULL` | Walk-in — `arm()` clears job and returns (`AppointmentReminderService` L90–94). |
| `status != scheduled` | Completed / cancelled / missed — `arm()` clears job (L96–99); terminal for reminders. **Delete** removes row entirely. |
| Start in the past | Not “future”; auto-close / status resolver may have completed row. |
| `reminder_sent_at IS NOT NULL` | Already delivered; `arm()` no-ops (L102–104). Job id may be null after successful send (L288–290). |

### 4.3 Mode-aware classification — expected null job vs primary batch-miss

Apply after the raw query using therapist profile + clocks in **PHP** (same Carbon `startAt()` / `reminder_time` pattern as `arm()` / the batch command — not SQL timestamp arithmetic; see §5.2).

| Scenario | Mode | Expected state | Audit treatment |
|---|---|---|---|
| Start **&lt; now + 24h** | `relative` (default) | Skip arm — `reminder.skipped_less_than_24h` | Exclude from actionable; tag `expected: relative_under_24h` |
| Appointment **date &gt; today** | `fixed_time` | `armFixedTime()` clears job — batch owns future days (L405–409) | Exclude; tag `expected: fixed_time_future_day` |
| **Same day**, now **&lt; reminder_time** | `fixed_time` | Cleared job — wait for `theralink:send-fixed-time-appointment-reminders` (L435–439) | Exclude until cutoff passed |
| **Same day**, start **≤ now** (but row still scheduled — edge) | `fixed_time` | `skipped_fixed_time_passed` (L412–427) | Exclude if start passed; status should usually flip via auto-close |
| **Same day**, now **≥ reminder_time**, start − now **≥ 60 min** | `fixed_time` | Should have been armed/sent by batch or fallback and wasn’t | **ACTIONABLE** — this is the primary batch-miss signal, **never exclude** |
| No automation feature | any | `reminder.skipped_feature_gate` | Exclude or separate `ineligible: no_automation` |
| Subscription lockout | any | `reminder.skipped_subscription_lockout` | Exclude or `ineligible: lockout` |
| Fixed time missing `reminder_time` | `fixed_time` | `skipped_fixed_time_missing` | Actionable **config** gap for therapist |
| Same day after cutoff, **&lt; 60 min** to start | `fixed_time` | `skipped_fixed_time_too_soon` | Exclude; tag `expected: too_soon` |

The **ACTIONABLE** fixed_time row is **not optional** and must **never** be merged into, implied by, or subsumed by any future addition to the “expected” exclusions. It is the confirmed production signal (appointment **253**, Ghenwa / Fatima: `reminder_time` 09:00 already passed, start 18:30 still hours away, `reminder_job_id` and `reminder_sent_at` both null). Classify it **by explicit match**, not by “whatever is left after the four expected exclusions.” A later edit that broadens an expected rule must not swallow this state — if it would, the expected rule is wrong.

**Other actionable Check 2 rows:** pass §4.2 and fail all **expected** §4.3 rules — e.g. relative mode with start ≥ now+24h still null/null (automation + not locked out).

**Related anomaly (optional fourth metric, out of scope unless requested):** `reminder_job_id IS NOT NULL` + `reminder_sent_at IS NULL` + future + linked — **armed but not sent** (queue lag, failed job with token retained). `recordFinalFailure()` does **not** clear `reminder_job_id` — those rows won’t appear in Check 2.

### 4.4 Lifecycle confirmation — `AppointmentService` reminder hooks

Every mutation path and effect on reminder state:

| Trigger | Method | Reminder behavior | Check 2 impact |
|---|---|---|---|
| **Create** | `create()` → `arm(..., 'create')` | Arms if scheduled, linked, gates pass; walk-in → no job; past window may resolve to Completed before arm | Future linked should arm (relative ≥24h or fixed_time rules) |
| **Update / reschedule** | `update()` → `resetAndReconcileAfterStartChange` **only if** patient or start changed | Resets `reminder_job_id` + `reminder_sent_at`, re-`arm(..., 'reschedule')` | Duration/notes-only edit: **no** re-arm — stale job ok |
| **Confirm** | `confirm()` → `reconcileAfterRestore(..., 'restore')` | Re-`arm` without clearing sent marker | If already sent, arm no-ops |
| **Complete** | `complete()` → `invalidate()` | Clears job only; preserves `reminder_sent_at` | Exclude (not scheduled) |
| **Cancel** | `cancel()` → `invalidate()` | Clears job | Exclude |
| **No-show** | `markNoShow()` → `invalidate()` | Clears job | Exclude (`missed`) |
| **Revert to scheduled** | `revertToScheduled()` → `reconcileAfterRestore` + auto-close | Re-`arm` if still future | Should re-enter eligible pool |
| **Delete** | `delete()` → `invalidate()` then row deleted | N/A | Row gone |

**Conclusion:** Check 2’s base filters (`scheduled`, linked, future, both null) correctly **exclude walk-ins and non-scheduled** statuses. **Must** apply §4.3: expected exclusions for future days / before cutoff / too-soon / relative &lt;24h, **and** the explicit **ACTIONABLE** same-day batch-miss row (never implied by fall-through).

---

## 5. Check 3 — Fixed-time per-therapist gap count

### 5.1 Intent

Per **`reminder_mode = fixed_time`** therapist, surface count of **linked, scheduled, future, unsent** appointments that are **still unarmed when they should not be** — the Ghenwa / appointment **253** class (skipped after cutoff, day-before formula, or batch miss after Phase 2).

This is **not** “count all future rows with null job” — that equals almost all tomorrow+ appointments by design.

### 5.2 Recommended gap predicate (actionable)

Same signal as the explicit §4.3 **ACTIONABLE** fixed_time row, rolled up per therapist.

**Do not compute “minutes to start” or “now vs reminder_time” in SQL.** A draft that mixed naive `timestamp` (`NOW() AT TIME ZONE 'Asia/Beirut'`) with `timestamptz` (`…::timestamp AT TIME ZONE 'Asia/Beirut'`) was reproduced on production: `type_a = timestamp without time zone`, `type_b = timestamp with time zone`, and a `'15:00:00'` Beirut wall-clock came back as `12:00:00+00` — a **3-hour** double-conversion error driven by the session timezone, not Beirut. Subtracting those types forces an implicit cast. That expression is **forbidden** in this command.

**Split of work (same pattern as Check 1 §3.2):**

| Layer | Allowed | Forbidden |
|---|---|---|
| Repository SQL | Filter `reminder_mode`, `date`, `status`, `patient_id`, `reminder_job_id`, `reminder_sent_at` | Interval / `AT TIME ZONE` arithmetic on appointment start vs now |
| App service (PHP) | `startAt()`, cutoff vs `reminder_time`, 60-minute floor, rollup counts | Re-implementing clocks in raw SQL |

**Repository: candidate filter only** (`:today` from PHP `now(config('app.timezone'))->toDateString()`):

```sql
SELECT a.id,
       a.therapist_id,
       a.date,
       a.time,
       tp.reminder_time
FROM therapist_profiles tp
JOIN appointment_schedules a
  ON a.therapist_id = tp.user_id
WHERE tp.reminder_mode = 'fixed_time'
  AND tp.reminder_time IS NOT NULL
  AND a.date = :today
  AND a.status = 'scheduled'
  AND a.patient_id IS NOT NULL
  AND a.reminder_sent_at IS NULL
  AND a.reminder_job_id IS NULL
ORDER BY a.therapist_id, a.time, a.id;
```

**App service: Carbon, matching `AppointmentReminderService::startAt()`:**

```php
$tz = (string) config('app.timezone'); // Asia/Beirut
$now = now($tz);
$startAt = Carbon::parse(
    $appointment->date->format('Y-m-d').' '.(string) $appointment->time,
    $tz,
);
$todaysCutoff = Carbon::parse($now->toDateString().' '.$reminderTime, $tz);
$minutesRemaining = (int) $now->diffInMinutes($startAt, false);

$isGap = $startAt->gt($now)
    && $now->gte($todaysCutoff)
    && $minutesRemaining >= 60;
```

Count rows where `$isGap` is true, grouped by `therapist_id` (+ `reminder_time` for the report line). That is `same_day_batch_miss` — the 253-class hole.

Optionally split after the same PHP pass:

| Sub-metric | Meaning |
|---|---|
| `same_day_batch_miss` | `$isGap` true (Check 3 headline) |
| `armed_awaiting_send` | Informational: same-day linked scheduled unsent with `reminder_job_id IS NOT NULL` — **separate** SQL filter if wanted; not a Check 3 gap |

Include therapists with **zero** gaps as `gap_count=0` when `--verbose` for dashboard-style runs.

### 5.3 Relation to existing batch command

`theralink:send-fixed-time-appointment-reminders` (`SendFixedTimeAppointmentRemindersCommand`) runs **`everyMinute()`**, matches `reminder_time` to current `HH:MM`, loads today’s unsent linked scheduled rows via `findTodaysUnsentScheduledForFixedTimeBatch`, calls `queueForFixedTimeBatch()`.

Check 3 at **23:55** answers: “After today’s batches, who still has same-day holes?” Morning runs catch **yesterday’s** batch failures if any same-day late bookings existed — prefer end-of-day primary schedule.

### 5.4 Legacy “day-before” pattern

Pre–daily-batch code armed **date−1** delayed jobs; rows skipped with `reminder.skipped_fixed_time_passed` left **null/null**. Check 3 same-day predicate targets the **successor** gap (batch miss / fallback miss). Historical **tomorrow** appointments with null job under old prod are **expected** until appointment day — do not sum into Check 3; use Check 2 with `expected: fixed_time_future_day`.

---

## 6. Cross-check matrix (quick reference)

| Check | Primary audience | Writes data? | Typical schedule |
|---|---|---|---|
| 1 Name collision | Data quality / support | No | Weekly or daily (low noise) |
| 2 Actionable null/null | Engineering / on-call | No | Daily + on-demand |
| 3 Fixed-time rollup | Engineering / CS (fixed-time therapists) | No | Daily after last `reminder_time` |

---

## 7. Schedule cadence recommendation

| Cadence | Use |
|---|---|
| **Daily `23:55` Asia/Beirut** | Primary automated run — all fixed-time `reminder_time` values have passed; Check 3 same-day gaps are meaningful. Register with `withoutOverlapping()` + `onOneServer()` like other `theralink:*` reconcilers in `routes/console.php`. |
| **On-demand** | Deploy verification, post-incident, after relink backfill. |
| **Not recommended** | `everyMinute()` (collides with sender semantics), hourly (noisy for relative 24h window). |

**Read-only safety:** No row mutations, no queue dispatch — safe for cron even if overlapping with `send-fixed-time-appointment-reminders` (only reads).

**Exit code:** Default **0** so daily cron does not page; ops enable `--fail-on-findings` in manual runs or a wrapper monitor that parses counts.

---

## 8. Phase 2 implementation checklist (post-approval)

1. Add repository **filter** queries + unit tests for PHP predicates (Carbon `startAt()` / cutoff / 60-minute floor, relative 24h edge). Do **not** test timezone correctness via SQL `AT TIME ZONE` arithmetic.
2. Add `AuditAppointmentRemindersCommand` + feature test with frozen `Carbon::setTestNow` (mirror `SendFixedTimeAppointmentRemindersCommandTest`).
3. Register optional schedule in `routes/console.php` (only after Najdi confirms time).
4. Document command in ops runbook (paste SQL superseded by artisan).
5. **Defer** `--fix` to separate RFC referencing `RearmTherapistUpcomingRemindersAction`, relink update flow, and batch queue path.

---

## 9. Existing remediation building blocks (for future `--fix` RFC)

| Problem | Existing path |
|---|---|
| Walk-in relink | `AppointmentService::update()` with `updatePatient: true` → `resetAndReconcileAfterStartChange` |
| Settings / mode rearm | `RearmTherapistUpcomingRemindersAction::execute($therapistUserId)` — fixed_time skips future days (L38–40) |
| Same-day fixed-time send | `SendFixedTimeAppointmentRemindersCommand` + `queueForFixedTimeBatch()` |
| Single appointment re-arm | `AppointmentReminderService::arm($appointment, $trigger, $actorId)` |

---

## STOP GATE

**Do not begin Phase 2 implementation of this command until the fixed-time daily-batch redesign (see `fixed-time-daily-batch-redesign.md`) has shipped to production and been verified working — this command's Check 3 design assumes that redesign's schema/behavior already exists.**

Phase 1 recon complete (revised). **No implementation changes made.**

Awaiting Najdi (unchanged from first recon pass):

1. Confirm **report-only** scope (no `--fix` in Phase 2).  
2. Confirm Check 2 uses **actionable** filters (§4.3), not raw SQL only.  
3. Confirm daily schedule time (**23:55 Beirut** vs alternative).  
4. Approve optional `--fail-on-findings` and `--log` behavior.
