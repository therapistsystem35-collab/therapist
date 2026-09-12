# Appointment reminder spec gap audit (Phase 1 recon)

> **Historical — superseded:** This audit describes an earlier appointment/subscription reminder state (template variable counts, send timing, and resend suppression may differ from today). For the current integrated behavior, see [`reminder-flow-final-verification.md`](./reminder-flow-final-verification.md) (2026-09-11).

**Date:** 2026-09-11  
**Reference implementation audit:** [reminder-flow-full-audit.md](./reminder-flow-full-audit.md)  
**Scope:** Compare Najdi-confirmed intended behavior (relative vs fixed-time, reschedule, terminal states) against current code. Read-only; no fixes. Excludes claim-before-send race (prior audit findings 1.1 / 1.7).

**Primary code paths**

| Path | Location |
|------|----------|
| Relative / fixed arm | `AppointmentReminderService::arm()` `app/Domains/Appointments/Services/AppointmentReminderService.php:49-161` |
| Fixed same-day fallback | `armFixedTime()` `:402-524` (`MIN_LEAD_MINUTES_FOR_FALLBACK = 60`, `ARM_GRACE_MINUTES = 10`) |
| Reschedule reconcile | `resetAndReconcileAfterStartChange()` `:168-211` |
| Restore / confirm | `reconcileAfterRestore()` `:213-222` via `AppointmentService` `:317-326`, `:376-398` |
| Fixed batch queue | `SendFixedTimeAppointmentRemindersCommand` + `findUnsentScheduledForFixedTimeBatch()` `AppointmentReminderRepository.php:81-100` + `queueForFixedTimeBatch()` `AppointmentReminderService.php:224-261` |
| Send execution | `send()` `:264-343` (all delayed/immediate paths use `SendAppointmentReminderJob`) |
| Terminal cleanup | `invalidate()` `:163-166` on cancel/complete/missed/delete |

---

## Intended spec (summary)

**Mode 1 — Relative:** Fire at start − 24h. If created with &lt;24h lead, send 10 minutes after creation. If &lt;10 minutes lead, send immediately. Skip if start already passed.

**Mode 2 — Fixed-time:** Daily batch at therapist time covers starts in rolling window (now → next batch time / 24h). Late create inside “missed batch” window → 10 minutes after creation. Start after next window → wait for next batch. Same &lt;10 min immediate and passed-start skip as Mode 1 (10-minute floor, not 60-minute).

**Reschedule (start date/time only):** If `reminder_sent_at` set → never auto-resend (any day, any delta). If not sent → full recompute as new create. Patient/location-only changes unchanged.

**Terminal states:** Cancel/delete/missed/complete before send must guarantee no delivery (including immediate/fallback paths).

---

## Scenario matrix

Severity scale: **data-loss**, **user-facing wrong notification**, **silent no-send**, **cosmetic**.

---

### Scenario 1 — Relative, create with 3 days lead

| | |
|---|---|
| **Spec** | Delayed job at appointment start minus 24 hours (e.g. Sep 12 12:00 → Sep 11 12:00). |
| **Current** | `arm()` relative branch: `remindAt = startAt->subHours(24)` (`:132-134`), dispatch delayed `SendAppointmentReminderJob` at `sendAt = graceFlooredSendAt(now, remindAt)` (`:134`, `:526-530`). |
| **Evidence** | Test `AppointmentReminderTest` “arms a matching delayed reminder…” expects delay `2026-07-23 14:30:00` for create `2026-07-24` (`tests/Feature/Domains/Appointments/AppointmentReminderTest.php:150-165`). |
| **Match** | **Yes** (when `remindAt` is not pulled forward by the 10-minute arm grace floor). |

---

### Scenario 2 — Relative, create with 18 hours lead (24h-before point already past)

| | |
|---|---|
| **Spec** | Send 10 minutes after creation. |
| **Current** | `startAt->lt($now->addHours(24))` → `clearJobId`, audit `reminder.skipped_less_than_24h`, return (`AppointmentReminderService.php:115-129`). No job dispatched. |
| **Evidence** | Test explicitly expects no arm for create &lt;24h away (`AppointmentReminderTest.php:182-192`). |
| **Match** | **No** |
| **Severity** | **silent no-send** |

---

### Scenario 3 — Relative, create with 5 minutes lead

| | |
|---|---|
| **Spec** | Send immediately on creation (&lt;10 minutes to start). |
| **Current** | Same &lt;24h branch as scenario 2: skip, no job (`:115-129`). |
| **Evidence** | Same test file pattern as scenario 2. |
| **Match** | **No** |
| **Severity** | **silent no-send** |

---

### Scenario 4 — Relative, start already in the past (backdated / timezone edge)

| | |
|---|---|
| **Spec** | Skip; no reminder. |
| **Current** | On create, `AppointmentScheduleStatusResolver::afterScheduleChange()` sets status **Completed** when `endTime()` is past (`AppointmentService.php:87-95`, `AppointmentScheduleStatusResolver.php:27-29`). `arm()` requires `Scheduled` (`AppointmentReminderService.php:96-99`) → clears job, no dispatch. Fixed path also skips when `startAt->lte($now)` (`:445-459`). |
| **Evidence** | No dedicated relative “start in past but still Scheduled” path in happy create; manual DB oddities would hit status or &lt;24h skip. |
| **Match** | **Yes** for normal create/update flows that auto-complete past rows. |

---

### Scenario 5 — Fixed-time, create 9:00 for 15:00 same day after 8:00 batch ran

| | |
|---|---|
| **Spec** | Reminder ~10 minutes after creation (missed-batch catch-up). |
| **Current** | After `reminder_time`, `armFixedTime()` dispatches fallback job with `fallbackSendAt()` → effectively `now + 10 minutes` when start is far enough ahead (`:474-503`, `:533-538`, `ARM_GRACE_MINUTES = 10`). Example aligned with test at 10:00 create for 11:05 (`AppointmentReminderTest.php:1307-1337`) uses **now+5** because of **60-minute** cap (`start - 60`), not +10. For 9:00→15:00, send schedules at ~9:10. |
| **Evidence** | 9:00→15:00: `graceEnd` 9:10 &lt; `latestUseful` 14:00 → delay 9:10. |
| **Match** | **Yes** for this example (10-minute post-create delay). |

---

### Scenario 6 — Fixed-time, create 9:00 for 15:00 tomorrow (outside today’s batch window)

| | |
|---|---|
| **Spec** | Wait for tomorrow’s batch; no immediate reminder. |
| **Current** | `appointmentDate > today` → `clearJobId`, return (`AppointmentReminderService.php:437-441`). Batch command picks up when start ∈ (now, now+24h] at matching `reminder_time` (`AppointmentReminderRepository.php:89-94`, command `:65-74`). |
| **Evidence** | Test “does not apply the relative 24-hour skip to fixed-time and leaves future days for the batch” (`AppointmentReminderTest.php:1340-1358`). |
| **Match** | **Yes** |

---

### Scenario 7 — Fixed-time, create 7:55 for 8:05 same day (batch at 8:00)

| | |
|---|---|
| **Spec** | Boundary: batch at 8:00 covers rolling window; &lt;10 min rules apply as floor. |
| **Current** | **At 7:55 create:** `now->lt(todaysCutoff)` → clear job, wait for scheduler (`:467-471`) — no immediate send. **At 8:00 batch:** appointment in `(now, now+24h]` → `queueForFixedTimeBatch()` delay **+5 seconds** (`:235`), not immediate. **If instead create after 8:00 with &lt;60 min to start:** `skipped_fixed_time_too_soon` (`:476-492`). |
| **Match** | **No** (before batch: no &lt;10 min immediate at 7:55; at batch: +5s not spec immediate; within 60 min after batch: skip not immediate) |
| **Severity** | **silent no-send** (worst case 7:55–8:05 path); else **user-facing wrong notification** (late vs immediate timing) |

---

### Scenario 8 — Fixed-time, create with &lt;10 minutes lead (after batch time)

| | |
|---|---|
| **Spec** | Send immediately on creation. |
| **Current** | `minutesRemaining < MIN_LEAD_MINUTES_FOR_FALLBACK` (60) → skip, audit `reminder.skipped_fixed_time_too_soon` (`:474-492`). Test documents 30-minute case as intentional skip (`AppointmentReminderTest.php:1281-1304`). |
| **Match** | **No** |
| **Severity** | **silent no-send** |

---

### Scenario 9 — Reschedule before send, same mode, new time still in window / still &gt;24h out (relative)

| | |
|---|---|
| **Spec** | Recompute from scratch; new delayed trigger. |
| **Current** | `AppointmentService::update()` calls `resetAndReconcileAfterStartChange()` when start key changes (`AppointmentService.php:241-251`). `resetState()` clears job + `reminder_sent_at` (`AppointmentReminderRepository.php:50-57`), then `arm(..., 'reschedule')` (`AppointmentReminderService.php:204-209`). Old queue token invalidated by new UUID + `send()` token check. |
| **Evidence** | Tests “re-arms a same-day time nudge when no reminder was sent yet” (`AppointmentReminderTest.php:305-333`). |
| **Match** | **Yes** when new start still passes relative &gt;24h gate (or fixed batch/fallback rules). |

---

### Scenario 10 — Reschedule before send, fixed-time: cross from current window to next window

| | |
|---|---|
| **Spec** | Recompute; e.g. move from today in-window to tomorrow → wait for next batch. |
| **Current** | `resetState()` + `armFixedTime()` for future calendar day clears job (`:437-441`); no immediate job until batch. |
| **Match** | **Yes** (wait-for-batch behavior). |

---

### Scenario 11 — Reschedule before send, relative: move from &gt;24h to &lt;24h out

| | |
|---|---|
| **Spec** | Apply &lt;24h fallback → 10 minutes after reschedule (or immediate if &lt;10 min). |
| **Current** | After `resetState()`, `arm()` hits &lt;24h skip (`:115-129`). Test “invalidates and does not re-arm when rescheduled to less than 24 hours away” expects skip even when prior `reminder_sent_at` was set and cleared by reset (`AppointmentReminderTest.php:371-395`). |
| **Match** | **No** |
| **Severity** | **silent no-send** |

---

### Scenario 12 — Reschedule after send, one day later

| | |
|---|---|
| **Spec** | Never auto-resend; therapist handles patient manually. |
| **Current** | Same-day + sent → suppressed (`resetAndReconcileAfterStartChange()` `:178-201`). **Cross-day** with sent → `resetState()` **clears `reminder_sent_at`**, then `arm()` re-arms (`:204-209`). Test “invalidates the old token and re-arms after a date or time reschedule” uses `reminder_sent_at` set and moves to next day (`AppointmentReminderTest.php:235-263`). |
| **Match** | **No** |
| **Severity** | **user-facing wrong notification** (second WhatsApp) |

---

### Scenario 13 — Reschedule after send, one week later

| | |
|---|---|
| **Spec** | No resend (suppression not limited to same calendar day). |
| **Current** | Same as scenario 12: cross-day clears sent marker and re-arms. Same-day-only suppression (`:178-181`). |
| **Match** | **No** |
| **Severity** | **user-facing wrong notification** |

---

### Scenario 14 — Reschedule after send, moved earlier (same day)

| | |
|---|---|
| **Spec** | No resend. |
| **Current** | Same calendar date + `previousReminderSentAt` set → early return, audit `reminder.resend_suppressed_same_day` (`:178-201`). Test (`AppointmentReminderTest.php:265-303`). |
| **Match** | **Yes** for same-day start date. |

**Related mismatch (same rule family):** Reschedule after send with **both** start time change and patient change on the **same day** still re-arms because `patientChanged` bypasses suppression (`:178`, test `AppointmentReminderTest.php:336-368`). Spec ties suppression to any start change when already sent → **No** / **user-facing wrong notification**.

---

### Scenario 15 — Cancel before send

| | |
|---|---|
| **Spec** | Nothing fires later. |
| **Current** | `cancel()` → `invalidate()` clears `reminder_job_id` (`AppointmentService.php:339-351`). `send()` requires matching token + `Scheduled` (`AppointmentReminderService.php:268-273`). Stale delayed jobs exit without sending. |
| **Match** | **Yes** |

---

### Scenario 16 — Cancel after send

| | |
|---|---|
| **Spec** | No-op for reminders. |
| **Current** | `invalidate()` clears job only; `reminder_sent_at` unchanged. No new arm. |
| **Match** | **Yes** |

---

### Scenario 17 — Delete before send (including UI delete)

| | |
|---|---|
| **Spec** | No send after delete. |
| **Current** | `delete()` → `invalidate()` then row removed (`AppointmentService.php:407-412`). UI: `ManagesAppointmentDetail::deleteAppointment()` → `DeleteAppointmentAction` (no bulk/multi-select delete found under Physio appointments). |
| **Match** | **Yes** for single delete path. |

---

### Scenario 18 — Delete after send

| | |
|---|---|
| **Spec** | No further reminder activity. |
| **Current** | Same delete path; row gone; queued job no-ops on missing row / token. |
| **Match** | **Yes** |

---

### Scenario 19 — Missed (no-show) before send

| | |
|---|---|
| **Spec** | No reminder. |
| **Current** | `markNoShow()` → status Missed + `invalidate()` (`AppointmentService.php:354-366`). `send()` requires Scheduled. |
| **Match** | **Yes** |

---

### Scenario 20 — Restore/reconfirm to scheduled before original send time

| | |
|---|---|
| **Spec** | Re-arm from current start using full mode rules. |
| **Current** | `revertToScheduled()` / `confirm()` → `reconcileAfterRestore()` → `arm()` (`AppointmentService.php:317-326`, `:376-398`, `AppointmentReminderService.php:213-222`). Does **not** call `resetState()`; if `reminder_sent_at` still set, `arm()` returns at `:102-104`. Cancel before send: only `invalidate()`, sent null → re-arm OK. |
| **Match** | **Yes** when `reminder_sent_at` is null. **Partial** if row had been sent before cancel (arm blocked — spec silent on that edge). |

---

### Scenario 21 — Restore/reconfirm after original send time would have passed

| | |
|---|---|
| **Spec** | Apply &lt;24h / fixed-window fallbacks, not silent skip. |
| **Current** | `reconcileAfterRestore()` → `arm()` only. Relative &lt;24h → skip (`:115-129`). Fixed same-day → 60-minute floor or skip (`armFixedTime`). No special restore logic. |
| **Match** | **No** |
| **Severity** | **silent no-send** |

---

### Scenario 22 — Multiple reschedules before send

| | |
|---|---|
| **Spec** | Only final state matters; no orphan fires. |
| **Current** | Each start change: `resetState()` + new UUID job (`:204-209`, `:132-141`). Superseded jobs fail token check in `send()`. |
| **Match** | **Yes** |

---

### Scenario 23 — Therapist switches reminder mode (relative ↔ fixed-time)

| | |
|---|---|
| **Spec** | Not fully specified; flag undefined behavior. |
| **Current** | `UpdateTherapistReminderTimingAction` updates profile then `RearmTherapistUpcomingRemindersAction::execute()` (`UpdateTherapistReminderTimingAction.php:75-76`). That action **invalidates** each upcoming unsent row, skips `arm()` for fixed-time **future calendar days** (`RearmTherapistUpcomingRemindersAction.php:38-40`), otherwise calls `arm(..., 'settings_rearm')`. Does not replay batch history or spec-accurate window recompute. |
| **Match** | **No** (behavior defined in code but **not aligned** with Najdi spec; no “wait for next batch” / 10-minute catch-up semantics) |
| **Severity** | **silent no-send** or **user-facing wrong notification** depending on row timing |

---

### Scenario 24 — Walk-in (`patient_id` null)

| | |
|---|---|
| **Spec** | Never armed in either mode. |
| **Current** | `arm()` clears job when `patient_id === null` (`:90-93`). Batch query excludes null patient (`AppointmentReminderRepository.php:97`). `queueForFixedTimeBatch` / `send()` guard patient. |
| **Evidence** | `AppointmentReminderTest.php:222-233`. |
| **Match** | **Yes** at create; reschedule to walk-in goes through `resetAndReconcile` with `patientChanged` and fails arm at patient null. |

---

### Scenario 25 — Patient reassignment only, already sent

| | |
|---|---|
| **Spec** | Out of scope; no resend. |
| **Current** | Reminder reconcile runs only if `patientChanged \|\| start changed` (`AppointmentService.php:241`). Patient-only edit does not call `resetAndReconcileAfterStartChange`. Test “preserves reminder state when an edit does not change date or time” (`AppointmentReminderTest.php:397-419`). |
| **Match** | **Yes** |

---

### Scenario 26 — Location change only, no time change

| | |
|---|---|
| **Spec** | No resend; out of scope. |
| **Current** | Same gate as scenario 25 — no start change → no reconcile. |
| **Match** | **Yes** |

---

### Scenario 27 — Armed/waiting, then cancel before trigger

| | |
|---|---|
| **Spec** | Nothing left pending. |
| **Current** | `invalidate()` on cancel; token cleared. Relative, fixed fallback, and batch paths all use the same `SendAppointmentReminderJob` + token gate. |
| **Match** | **Yes** |

---

### Scenario 28 — Two appointments same patient; bulk reschedule

| | |
|---|---|
| **Spec** | Independent handling per appointment. |
| **Current** | No bulk reschedule/delete for appointments found in Filament Physio code (only per-id `deleteAppointment`, calendar drag one event at a time). Each update invokes service per appointment id. |
| **Match** | **N/A** (no bulk action); per-appointment logic would be independent if added. |
| **Severity** | **cosmetic** (feature gap, not spec violation in code) |

---

### Scenario 29 — Fixed batch runs while row already armed from immediate fallback

| | |
|---|---|
| **Spec** | Should not double-arm / double-send. |
| **Current** | `queueForFixedTimeBatch()` does not check existing `reminder_job_id`; always sets new UUID and dispatches (`AppointmentReminderService.php:234-249`). See prior audit **Finding 1.5**. |
| **Match** | **No** |
| **Severity** | **user-facing wrong notification** (duplicate risk; mitigated only by token/send guards) |

---

### Scenario 30 — Immediate / fallback paths vs cancel-delete kill switch

| | |
|---|---|
| **Spec** | Terminal actions must stop all paths, including immediate/fallback. |
| **Current** | Fallback and batch both dispatch **`SendAppointmentReminderJob`** with delay (`:139-141`, `:500-503`, `:240-242`). Cancel/delete/missed/complete call `invalidate()` clearing `reminder_job_id`. `send()` validates token + status. No separate non-queue immediate mechanism. |
| **Match** | **Yes** for cancel/delete/missed/complete (excluding separate kill-switch / audit-only skip behaviors documented in full audit 1.3). |

---

## Extra scenarios found in code

### E1 — Relative create: start − 24h in the past but start still ≥24h away (grace floor)

| | |
|---|---|
| **Spec** | Fire at start − 24h; if that instant is past but &lt;24h create rules don’t apply, spec implies exact −24h (or immediate if &lt;10 min to start). |
| **Current** | If eligible (&gt;24h out), `graceFlooredSendAt` pushes send to **now + 10 minutes** when `remindAt` &lt; now + 10 (`:526-530`, test `AppointmentReminderTest.php:195-219`). |
| **Match** | **Partial** — delay may be +10 min after create rather than exact historical −24h point. |
| **Severity** | **user-facing wrong notification** (timing skew, usually minor) |

---

### E2 — Fixed batch delay +5 seconds vs spec “10 minutes after creation”

| | |
|---|---|
| **Spec** | Batch is the primary fixed-time send; late-create catch-up uses +10 minutes. |
| **Current** | Batch path uses `now()->addSeconds(5)` (`queueForFixedTimeBatch()` `:235`). |
| **Match** | **Partial** for batch-owned sends (timing cosmetic unless conflated with catch-up rule). |
| **Severity** | **cosmetic** |

---

### E3 — Batch window shape: `now + 24 hours` vs “until next batch clock”

| | |
|---|---|
| **Spec** | At 8:00 batch, window to next 8:00. |
| **Current** | At batch run, `windowEnd = localNow + 24 hours` (`AppointmentReminderRepository.php:87-93`). Equivalent at 8:00; not equivalent if batch were ever run off-schedule. |
| **Match** | **Yes** at scheduled batch minute; **partial** if command timing drifts. |
| **Severity** | **cosmetic** / edge **silent no-send** if mis-scheduled |

---

### E4 — Complete before send

| | |
|---|---|
| **Spec** | No reminder (terminal). |
| **Current** | `complete()` → `invalidate()` (`AppointmentService.php:328-336`). |
| **Match** | **Yes** |

---

## Structural rewrite vs isolated fix

### Likely needs structural rewrite (not a one-line patch)

These scenarios show the **suppression / re-arm / timing model** does not match the Najdi spec as a whole:

| Theme | Scenarios | Why structural |
|-------|-----------|----------------|
| **Post-send reschedule must never resend** | 12, 13, 14 (patient+time same day), plus test at `AppointmentReminderTest.php:235-263` | `resetAndReconcileAfterStartChange()` clears `reminder_sent_at` on cross-day moves (`:204`) and only suppresses same calendar day (`:178-181`). Spec requires unconditional suppress when sent. |
| **Relative &lt;24h / &lt;10 min fallbacks** | 2, 3, 11, 21 | Single `skipped_less_than_24h` branch (`:115-129`) replaces entire fallback ladder; restore uses same `arm()`. |
| **Fixed-time floor = 10 minutes, not 60** | 7, 8, E1 overlap | `MIN_LEAD_MINUTES_FOR_FALLBACK = 60` and `skipped_fixed_time_too_soon` (`:34-35`, `:474-492`) conflict with spec; `fallbackSendAt()` caps against start−60 (`:533-538`). |
| **Unified “compute send instant” for create + reschedule + restore** | 9–11, 20–21, 23 | Logic split across `arm()`, `armFixedTime()`, batch command, and `RearmTherapistUpcomingRemindersAction` with different gates; spec wants one recompute from current start. |
| **Fixed-time missed-batch detection** | 5 vs 7 vs 6 | Spec window vs “after batch” catch-up is not expressed as one rule; current mix of calendar-day branches (`:437-471`) and batch SQL window. |

### Scenarios that might be isolated once the model exists

| Scenario | Notes |
|----------|--------|
| 29 | Guard in `queueForFixedTimeBatch()` if `reminder_job_id` already set — still needs correct single-send semantics globally. |
| E2 | Batch +5s vs +10m — small constant change after behavior is defined. |
| E3 | Tighten batch window to “next `reminder_time`” if product wants strict clock anchor. |
| 28 | Product/UX gap only. |

### Scenarios already matching spec (no change required for gap doc)

1, 4, 5, 6, 9 (relative &gt;24h / fixed wait paths), 10, 14 (same-day time-only), 15–19, 24–27, 30, E4.

---

*End of Phase 1 spec gap audit. No code changes. No fix proposals.*
