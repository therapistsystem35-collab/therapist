# Phase 2 reminder fix — manual / integration QA checklist

> **Historical — superseded:** This audit describes an earlier appointment/subscription reminder state (template variable counts, send timing, and resend suppression may differ from today). For the current integrated behavior, see [`reminder-flow-final-verification.md`](./reminder-flow-final-verification.md) (2026-09-11).

**Purpose:** Run on **local Docker only** after phase 2 implementation (Fixes 1–3 + batch skip). This is the **broader pass** on top of:

- `tests/Feature/Domains/Appointments/AppointmentReminderNajdiSpecTest.php`
- Updated `tests/Feature/Domains/Appointments/AppointmentReminderTest.php`
- `tests/Feature/Console/SendFixedTimeAppointmentRemindersCommandTest.php`

**Safety (mandatory):**

- No VPS, no production DB, no tinker/seeders that mutate real `reminder_job_id` / `reminder_sent_at` except via app flows on **local test therapists**.
- **Twilio faked:** `IMessageChannel` → `RecordingAppointmentReminderChannel` in tests; for manual UI passes use kill switch / test credentials so **no real WhatsApp** fires.
- Claim-before-send race (full audit 1.1 / 1.7) remains **out of scope** — do not treat duplicate-send-on-retry as a phase 2 regression unless explicitly re-scoped.

**How Cursor must report completion:** For **every scenario ID below**, state one of:

| Code | Meaning |
|------|---------|
| **AUTO** | Covered by named Pest test(s); cite file + test name |
| **MANUAL** | Exercised in Docker/UI/integration pass; cite steps + observed `reminder_job_id`, `reminder_sent_at`, queue, audit action |
| **PARTIAL** | Some aspects AUTO, rest MANUAL — split detail |
| **N/A** | Not possible in product (explain) |
| **NOT RUN** | Not yet executed — **do not** mark phase 2 QA complete while any remain |

Do **not** summarize only pass/fail counts. Paste a filled **Coverage matrix** section (template at bottom).

**Therapist matrix:** Run the full checklist **twice** when possible:

1. **Therapist A** — `reminder_mode = relative` for entire pass (create at start of pass).
2. **Therapist B** — `reminder_mode = fixed_time` with a known `reminder_time` (e.g. 08:00 Asia/Beirut).

For mode-specific rows, still run the row on both therapists if the action is allowed (e.g. cancel/delete on fixed therapist validates no cross-mode bleed).

**Primary code paths (for manual tracing):**

- Create → `AppointmentService::create()` → `AppointmentReminderService::arm()`
- Update / drag → `AppointmentService::update()` / `RescheduleAppointmentAction` → `resetAndReconcileAfterStartChange()`
- Cancel / missed / complete → `invalidate()`
- Restore → `revertToScheduled()` / `confirm()` → `reconcileAfterRestore()`
- Fixed batch → `theralink:send-fixed-time-appointment-reminders` → `queueForFixedTimeBatch()`
- Send → `SendAppointmentReminderJob` → `send()` (do not change send-side race behavior in phase 2)

**Audit actions to expect (production debugging):** `reminder.armed`, `reminder.armed_immediate_fixed_time_fallback` (name may change), `reminder.sent`, window suppression (e.g. `reminder.resend_suppressed_same_window`), skips for passed start / walk-in / feature gate — **verify audit row exists** for each arm/skip/suppress decision in MANUAL rows.

---

## Create

| ID | Scenario | Expected (spec) | Automated hint |
|----|----------|-----------------|----------------|
| **C-01** | Far in advance, **relative** | Job at start − 24h | Najdi: `arms at start minus 24 hours…`; `AppointmentReminderTest` 3-day create |
| **C-02** | Far in advance, **fixed-time**, start in **future batch window** | No immediate job; wait for batch on appropriate day | Najdi: `does not arm immediately when created for tomorrow…` |
| **C-03** | Same day **fixed**, inside window **last batch already covered** | Catch-up ~now+10m (or immediate if &lt;10m to start) | Najdi: `arms at now plus 10 minutes when created same day after the batch time` |
| **C-04** | Same day **fixed**, **batch not run yet** today | No job until batch minute (or resolver at/after batch) | Najdi: `waits for the batch before cutoff…` (create at 7:55, batch 8:00) |
| **C-05** | Lead time **between 10m and 24h**, **relative** | now + 10m | Najdi: `arms at now plus 10 minutes when created with 18 hours…` |
| **C-06** | Lead time **under 10m**, **both modes** | Immediate arm | Najdi: relative `five minutes…`; fixed `less than 10 minutes before start…` |
| **C-07** | Start **already in past**, **both modes** (backdate / import-style create) | No arm, no crash; status likely Completed | Najdi: `does not arm when the appointment start is already in the past` — **MANUAL** also via UI/import if exists |
| **C-08** | **Walk-in**, both modes | Never armed | Najdi: `never arms walk-ins on create…` |
| **C-09** | **Batch boundary** fixed-time (create 1–2 min before/after batch clock) | Resolver/batch picks correct window; no double arm | **MANUAL** + partial Najdi boundary test |

---

## Cancel

| ID | Scenario | Expected | Automated hint |
|----|----------|----------|----------------|
| **X-01** | Cancel **before send**, relative | `reminder_job_id` null; stale job no-ops | Najdi: `clears pending work on cancel before send…` |
| **X-02** | Cancel **before send**, fixed, **waiting for batch** | Job cleared / none; batch must not send after cancel | **MANUAL** (extend Najdi cancel with fixed future-day row) |
| **X-03** | Cancel **before send**, fixed, **armed via catch-up** | Same as X-01 | **MANUAL** |
| **X-04** | Cancel **after send** | `reminder_sent_at` unchanged; no new job | Najdi: `is a no-op on cancel after send` |
| **X-05** | Cancel **walk-in** / no job | No error | **MANUAL** |

---

## Delete

| ID | Scenario | Expected | Automated hint |
|----|----------|----------|----------------|
| **D-01** | Delete **before send**, relative | invalidate then row gone; send no-ops | Najdi: `invalidates before delete…` |
| **D-02** | Delete **before send**, fixed | Same | **MANUAL** on fixed therapist |
| **D-03** | Delete **after send** | Row gone; no send | `AppointmentReminderTest` terminal delete (partial) |
| **D-04** | Delete **mid-flight** (delayed job in queue) | Job runs → no error, no WhatsApp | Najdi send after delete; **MANUAL** with real queue worker if not sync |

---

## Reschedule — time only (no cancel)

| ID | Scenario | Expected | Automated hint |
|----|----------|----------|----------------|
| **R-01** | Move **later, same day**, relative, **before send** | Re-arm start − 24h (same calendar window) | Najdi: `recomputes to new start minus 24 hours within the same calendar window` |
| **R-02** | Move **later, next day**, relative, **before send** | Fresh arm | Najdi: `recomputes fresh when crossing to the next calendar day` |
| **R-03** | Move **later, same batch window**, fixed, **before send** | Wait for batch / no premature catch-up | Najdi: `leaves a same-batch-window move waiting…` |
| **R-04** | Move **later, next batch window**, fixed, **before send** | Wait for next batch | Najdi: `waits for the next batch when rescheduled into the next batch cycle` |
| **R-05** | Move **earlier, same window**, **before send**, both modes | Recompute, no erroneous resend | Najdi earlier same window (after send) analogous; **MANUAL** before send |
| **R-06** | Move **earlier, crosses earlier window** (edge) | **Recompute fresh**, not “unchanged” | **MANUAL** — no dedicated AUTO |
| **R-07** | Move **later, same day**, relative, **after send** | **No resend** | Najdi: `does not resend when moved within the same calendar day window` |
| **R-08** | Move **later, next day**, relative, **after send** | **Resend** | Najdi: `resends when crossing into the next calendar day window` |
| **R-09** | Move **later, same window**, fixed, **after send** | **No resend** | Najdi: `does not resend when moved within the same batch window after send` |
| **R-10** | Move **later, next window**, fixed, **after send** | **Resend** | Najdi: `resends when crossing into the next batch cycle` — verify AUTO after Fix 3 |
| **R-11** | Move **earlier, same window**, **after send**, both modes | **No resend** | Najdi: `does not resend when moved earlier but still inside the same relative calendar window` |
| **R-12** | **Multiple reschedules before send** | Only **final** start matters; no orphan fires | `AppointmentReminderTest` token tests — **MANUAL** triple drag |
| **R-13** | **Multiple reschedules after send** (cross window → resend, then same window again) | **Third send must NOT happen** | **MANUAL** |
| **R-14** | **Calendar drag** vs **edit form** | **Same** reconcile logic | **MANUAL** — drag: `Appointments::persistCalendarReschedule()` → `RescheduleAppointmentAction` |
| **R-15** | **Duration/end change only**, start unchanged | **No resend** | `AppointmentReminderTest` preserves state on non-start edit |

---

## Update — patient / location only (no time change)

| ID | Scenario | Expected | Automated hint |
|----|----------|----------|----------------|
| **P-01** | **Patient change**, no time, **before send** | Still armed for **same start** (re-arm ok if unsent) | **MANUAL** — Najdi patient-only-after-send expects **no** reconcile; before-send may re-arm today — confirm spec: arms for same start |
| **P-02** | **Patient change**, no time, **after send** | **No resend** | Najdi: `does not resend on patient-only…` (must pass after Fix 3 — no `patientChanged` bypass on time change only; patient-only must not call reconcile) |
| **P-03** | **Location type** clinic ↔ private, no time, **before send** | At send: correct template/SID | `AppointmentReminderTest` template tests — **MANUAL** arm unchanged until send |
| **P-04** | **Location type** change, no time, **after send** | No resend; no template “upgrade” WhatsApp | **MANUAL** |
| **P-05** | **Clinic location** (address) change, no time | Same as P-03/P-04 for vars 4/5 | **MANUAL** + location template AUTO tests |

---

## Update — time + other fields together

| ID | Scenario | Expected | Automated hint |
|----|----------|----------|----------------|
| **T-01** | **Time + patient**, **before send** | Arm for **new start** | Najdi: `recomputes before send when patient and time change together and the reminder window changed` |
| **T-02** | **Time + patient**, **same window**, **after send** | **No resend** (patient irrelevant) | Najdi: `does not resend after send when patient and time change stay inside the same window` |
| **T-03** | **Time + patient**, **cross window**, **after send** | **Resend** to **new patient** phone | **MANUAL** — verify `AppointmentReminderRecipientResolver` on new `patient_id` |
| **T-04** | **Time + location type**, cross window, **after send** | Resend with **new** template | **MANUAL** |

---

## Cancel then restore

| ID | Scenario | Expected | Automated hint |
|----|----------|----------|----------------|
| **S-01** | **Sent**, cancel, restore, **unchanged time** | **No resend** | Najdi: `does not resend when restored to scheduled with an unchanged start after a prior send` |
| **S-02** | **Sent**, cancel, **move to next window**, restore | **Resend**, fresh resolver | Najdi: `resends through the resolver when restored after start moved into the next window` |
| **S-03** | **Sent**, cancel, move time but **same window**, restore | **No resend** | **MANUAL** |
| **S-04** | **Not sent**, cancel, restore, **unchanged time** | Re-arm via resolver | Najdi: `arms normally through the resolver when cancelled before send then restored` |
| **S-05** | **Not sent**, cancel, restore with start **&lt;10m away** | **Immediate** | **MANUAL** |
| **S-06** | **Not sent**, cancel, restore with start **in past** | No arm, no crash | **MANUAL** |
| **S-07** | **Cancel twice** without restore | No duplicate cleanup errors | **MANUAL** |
| **S-08** | Restore **same minute as batch** | No double send / lost arm | **MANUAL** race watch |

UI: **Mark scheduled** → `revertToScheduled()`; confirm/missed reopen paths if exposed.

---

## Missed and complete

| ID | Scenario | Expected | Automated hint |
|----|----------|----------|----------------|
| **M-01** | **Missed manually** before send | No reminder | Najdi: `blocks reminder send after missed…` |
| **M-02** | **Missed after send** | No-op | **MANUAL** |
| **M-03** | **Auto-complete** (`CloseAppointmentAtEndTimeJob`) before pending reminder fires | Reminder does **not** send (status ≠ Scheduled) | **MANUAL** / unit `CloseAppointmentAtEndTimeJobTest` partial |
| **M-04** | **Missed → scheduled** (if UI allows) | Same as cancel-restore | **MANUAL** — `revertToScheduled` from Missed |

---

## Fixed-time — batch mechanics

| ID | Scenario | Expected | Automated hint |
|----|----------|----------|----------------|
| **B-01** | Two appts: one **catch-up armed**, one **waiting**; batch runs | Armed **skipped** (Fix 2); waiting **queued** | Najdi: `does not double-arm…`; **MANUAL** two-row |
| **B-02** | Change **reminder_time** only (not mode) with pending appts | No double-send; no silent drop | **MANUAL** — `UpdateTherapistReminderTimingAction` rearm |
| **B-03** | Batch run with **Twilio down** / bad SID | Per-row failure; other rows still attempted | **MANUAL** / `AppointmentReminderTest` job failure tests partial |

---

## Mode switch

| ID | Scenario | Expected | Automated hint |
|----|----------|----------|----------------|
| **K-01** | **Relative → fixed**, unsent pending | Re-evaluate via resolver; no stale relative job | `AppointmentReminderTest` timing save / `RearmTherapistUpcomingRemindersAction` — **MANUAL** full UI |
| **K-02** | **Fixed → relative**, unsent pending | Same | **MANUAL** |
| **K-03** | Mode switch with some **already sent** | Sent rows **untouched** | Najdi: `does not touch already-sent reminder columns when the therapist flips modes` |

---

## Cross-cutting sanity

| ID | Scenario | Expected | Automated hint |
|----|----------|----------|----------------|
| **G-01** | Walk-in exclusion on **all** reschedule/restore paths | Never arm if `patient_id` null | Najdi walk-in create + switch to walk-in |
| **G-02** | **Audit log** for every arm / skip / suppress (not only sends) | Query `audit_logs` action `reminder.*` per MANUAL scenario | **MANUAL** checklist column |
| **G-03** | Full matrix on **relative therapist** + **fixed therapist** | Both passes completed | Process requirement |
| **G-04** | Appointments created under **old mode** after config change over time | Current profile mode + resolver used on (re)arm | **MANUAL** historical row |

---

## Coverage matrix (Cursor fills after implementation QA)

Copy this table into the PR / handoff comment and fill every row.

```
| ID | Coverage | Evidence (test name or manual steps) | Therapist A (rel) | Therapist B (fix) | Audit checked |
|----|----------|--------------------------------------|-------------------|-------------------|---------------|
| C-01 | | | ☐ | ☐ | ☐ |
| C-02 | | | ☐ | ☐ | ☐ |
… (all IDs through G-04) …
```

**Sign-off line:** “All IDs are AUTO, MANUAL, or N/A with evidence; zero NOT RUN.”

---

## Suggested manual session order (Docker)

1. Seed or create **Therapist A (relative)** + **Therapist B (fixed 08:00)** + linked patients with test phones.
2. Enable automation plan; keep **WhatsApp kill switch off** only if channel is mocked at infrastructure level — otherwise keep reminders disabled and validate **arm timestamps + audit** without send.
3. Run `php artisan test tests/Feature/Domains/Appointments/AppointmentReminderNajdiSpecTest.php` (two identical consecutive runs per project convention).
4. Walk IDs **C-*** → **X-*** → **D-*** → **R-*** → **P-*** → **T-*** → **S-*** → **M-*** → **B-*** → **K-*** → **G-*** on each therapist as applicable.
5. For batch rows: `php artisan theralink:send-fixed-time-appointment-reminders` inside app container at frozen `Carbon` test times or wait for scheduled minute in local env.
6. Optional: run queue worker once (`queue:work --once`) after arming to confirm send guards — still **no real Twilio**.

---

## Related docs

- [reminder-phase2-test-plan.md](./reminder-phase2-test-plan.md) — unit test sign-off list  
- [reminder-flow-spec-gap-audit.md](./reminder-flow-spec-gap-audit.md) — spec vs old code  
- [reminder-flow-full-audit.md](./reminder-flow-full-audit.md) — production audit (1.1/1.7 out of scope here)
