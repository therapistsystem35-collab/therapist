# Phase 2 reminder implementation — test plan (pre-implementation sign-off)

> **Historical — superseded:** This audit describes an earlier appointment/subscription reminder state (template variable counts, send timing, and resend suppression may differ from today). For the current integrated behavior, see [`reminder-flow-final-verification.md`](./reminder-flow-final-verification.md) (2026-09-11).

**Status:** Tests written; **implementation not started** (awaiting sign-off).  
**New file:** `tests/Feature/Domains/Appointments/AppointmentReminderNajdiSpecTest.php` (34 examples in 7 `describe` groups).  
**Shared helpers:** `tests/Feature/Domains/Appointments/Support/AppointmentReminderTestHelpers.php` (loaded from `tests/Pest.php`).

Twilio is never called in these tests: `RecordingAppointmentReminderChannel` is bound to `IMessageChannel` in `beforeEach` (same pattern as `AppointmentReminderTest.php`).

---

## New tests mapped to requested scenarios

| # | Requested scenario | Najdi spec test name |
|---|-------------------|----------------------|
| — | Relative, 3 days lead | `arms at start minus 24 hours when created with three days of lead time` |
| — | Relative, 18 hours lead | `arms at now plus 10 minutes when created with 18 hours of lead time` |
| — | Relative, 5 minutes lead | `arms immediately when created with five minutes of lead time` |
| — | Relative, past start | `does not arm when the appointment start is already in the past` |
| — | Fixed, 9am create 3pm same day after 8am batch | `arms at now plus 10 minutes when created same day after the batch time` |
| — | Fixed, 9am create 3pm tomorrow | `does not arm immediately when created for tomorrow inside the next batch window` |
| — | Fixed, &lt;10 min to start | `arms immediately when created with less than 10 minutes before start after batch time` |
| — | Fixed, 7:55 → 8:05, batch 8:00 | `waits for the batch before cutoff then sends immediately when under 10 minutes at batch run` |
| — | Batch skip if already armed | `does not double-arm in the batch when reminder_job_id is already set` |
| — | Reschedule before send, relative same window | `relative mode recomputes to new start minus 24 hours within the same calendar window` |
| — | Reschedule before send, fixed same batch window | `fixed-time mode leaves a same-batch-window move waiting without an immediate catch-up job before batch` |
| — | Reschedule before send, relative next day | `relative mode recomputes fresh when crossing to the next calendar day` |
| — | Reschedule before send, fixed next batch cycle | `fixed-time mode waits for the next batch when rescheduled into the next batch cycle` |
| — | Reschedule before send, fixed into current window | `fixed-time mode catch-up immediately when reschedule lands in the current window after batch time` |
| — | Patient + time change, window changed, before send | `recomputes before send when patient and time change together and the reminder window changed` |
| — | After send, same window, relative | `relative mode does not resend when moved within the same calendar day window` |
| — | After send, same window, fixed | `fixed-time mode does not resend when moved within the same batch window after send` |
| — | After send, cross window, relative | `relative mode resends when crossing into the next calendar day window` |
| — | After send, cross window, fixed | `fixed-time mode resends when crossing into the next batch cycle` |
| — | After send, earlier same window | `does not resend when moved earlier but still inside the same relative calendar window` |
| — | After send, patient+time same window | `does not resend after send when patient and time change stay inside the same window` |
| — | Restore, sent, same start | `does not resend when restored to scheduled with an unchanged start after a prior send` |
| — | Restore, sent, start moved next window | `resends through the resolver when restored after start moved into the next window` |
| — | Restore, not sent | `arms normally through the resolver when cancelled before send then restored` |
| — | Walk-ins | `never arms walk-ins on create or when switched to walk-in on reschedule` |
| — | Cancel before send | `clears pending work on cancel before send and never fires later` |
| — | Cancel after send | `is a no-op on cancel after send` |
| — | Delete before send | `invalidates before delete so nothing fires for deleted rows` |
| — | Patient/location only | `does not resend on patient-only or location-only edits regardless of prior send` |
| — | Missed / complete before send | `blocks reminder send after missed or complete before the scheduled fire time` |

**Not duplicated here (covered by existing `AppointmentReminderTest.php`):** delete after send row gone, multiple reschedule token supersession, job retry/final failure, template variables, subscription-adjacent tests. Those must still pass after implementation.

**Scenario 28 (bulk reschedule):** No bulk appointment action in codebase — not added; noted as N/A in spec gap audit.

**Scenario 22 (multiple reschedules):** Relies on existing `resetState` + token invalidation tests; no new test (behavior unchanged by spec).

---

## Existing tests to update when implementing (explicit list)

| File | Test (approx.) | Current expectation | New expectation | Reason |
|------|----------------|---------------------|-----------------|--------|
| `AppointmentReminderTest.php` | `does not arm a linked appointment created less than 24 hours away` | No job; `skipped_less_than_24h` | Job at `now+10m` | Fix 1 relative fallback |
| `AppointmentReminderTest.php` | `invalidates and does not re-arm when rescheduled to less than 24 hours away` | Skip after reset | Arm at `now+10m` | Fix 1 on reschedule recompute |
| `AppointmentReminderTest.php` | `re-arms after a same-day time nudge when patient identity also changes` | Re-arm despite prior `reminder_sent_at` | No re-arm (same window) | Fix 3; remove patient bypass |
| `AppointmentReminderTest.php` | `skips fixed-time fallback when remaining time is below the minimum lead-time floor` | Skip `skipped_fixed_time_too_soon` | Immediate arm | Fix 1; remove 60m floor |
| `AppointmentReminderTest.php` | `caps the fixed-time fallback grace delay so it never eats into the minimum lead-time floor` | Delay `now+5` capped by start−60 | Delay `now+10` or immediate per resolver | Fix 1 |
| `AppointmentReminderTest.php` | `invalidates the old token and re-arms after a date or time reschedule` (with prior `reminder_sent_at`) | Re-arm cross-day | **Keep re-arm** but via window rule (cross calendar day = resend) | Align naming/assertions with Fix 3 |
| `AppointmentReminderTest.php` | `re-arms an eligible restored appointment but not an already-sent unchanged slot` | Unchanged | Unchanged | Regression anchor |
| `SendFixedTimeAppointmentRemindersCommandTest.php` | (new example) | — | Batch skips row with existing `reminder_job_id` | Fix 2 (also in Najdi spec file) |

**Audit actions removed by Fix 1 (tests must stop expecting them):**

- `reminder.skipped_less_than_24h` (as hard skip on create/reschedule)
- `reminder.skipped_fixed_time_too_soon`

**Optional audit additions (implementation choice, not asserted in Najdi spec file unless you want them):**

- `reminder.resend_suppressed_same_window` replacing `reminder.resend_suppressed_same_day`

---

## Files touched in this PR step (tests only)

| File | Change |
|------|--------|
| `tests/Feature/Domains/Appointments/Support/AppointmentReminderTestHelpers.php` | **Added** — shared channel + factories + delay assertions |
| `tests/Feature/Domains/Appointments/AppointmentReminderNajdiSpecTest.php` | **Added** — full Najdi scenario matrix |
| `tests/Feature/Domains/Appointments/AppointmentReminderTest.php` | **Refactor only** — helpers extracted to Support file (no assertion changes yet) |
| `tests/Pest.php` | **Require** helpers globally for Console tests using `reminderTherapist()` |

---

## Implementation scope reminder (after sign-off)

1. `resolveSendInstant()` (or equivalent) — Fix 1 + Fix 4  
2. `queueForFixedTimeBatch()` skip if `reminder_job_id` set — Fix 2  
3. Window-based `resetAndReconcileAfterStartChange()` + restore path — Fix 3  
4. `RearmTherapistUpcomingRemindersAction` uses same resolver — Fix 4  

**Out of scope:** send-before-claim race (1.1/1.7), migrations, VPS, any change to `send()` beyond what Fixes 1–3 require for arming/suppression.

---

## Sign-off checklist

- [ ] All rows in “New tests mapped” accepted as minimum coverage  
- [ ] Existing-test update table approved  
- [ ] Restore cross-window test accepted (update while cancelled + `revertToScheduled`)  
- [ ] After-send **cross-window resend** behavior confirmed (differs from phase 1 “never after send” doc)  
- [ ] Approve proceeding to implementation against failing Najdi spec tests  

---

*No production code changed in this step.*
