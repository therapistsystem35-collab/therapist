# WhatsApp outbound send failure — 2026-09-03 17:00 GMT+3

> **Historical — superseded:** This audit describes an earlier appointment/subscription reminder state (template variable counts, send timing, and resend suppression may differ from today). For the current integrated behavior, see [`reminder-flow-final-verification.md`](./reminder-flow-final-verification.md) (2026-09-11).

**Date:** 2026-09-03  
**Status:** Read-only recon — no code changes, no env changes, no resends  
**Stop gate:** Do not remediate until explicit go-ahead  

---

## Executive summary

**Classification: Twilio error 21656 — “The ContentVariables Parameter is invalid.”**  
This is **not** a 24-hour session-window failure (63016), **not** a kill-switch block, **not** an in-app opt-out, and **not** a send through `TWILIO_WHATSAPP_ACTIVATION_TEMPLATE_SID`.

All three Failed Outbound API messages are the **same appointment-reminder job retried three times** (`SendAppointmentReminderJob`: attempt 1 → wait 60s → attempt 2 → wait 300s → attempt 3).

| SID | Twilio `date_created` (UTC) | Local (GMT+3) | Status | Error code | Error message (REST) |
|---|---|---|---|---|---|
| `MM192d73803ec2da51734f2b4212b0b495` | 2026-09-03 14:00:02 | 17:00:02 | failed | **21656** | `null` on the Message resource (see below) |
| `MMae1d39a6a54145877e2cdedeb0b6c894` | 2026-09-03 14:01:02 | 17:01:02 | failed | **21656** | `null` |
| `MMd6d8b1b4bec8bee081c3ea105e8ee27b` | 2026-09-03 14:06:05 | 17:06:05 | failed | **21656** | `null` |

Twilio Monitor alerts `NO2014f1a55d85b3e74eb15ffb42d3e42b`, `NOa31121cb6340de1c3ab2740cdc25aceb`, `NOc1ebf427ffe59d62bb735e41f34fa1ab` each have `error_code=21656` and `more_info=https://www.twilio.com/docs/errors/21656`. The Message REST field `error_message` is empty; the documented title for 21656 is **“The ContentVariables Parameter is invalid.”** Debugger `request_variables` / `response_body` on those alerts are also `null`, so the **exact invalid key/value was not recoverable from the API**.

From / To (all three): `whatsapp:+19843712599` → `whatsapp:+9613937658`. `body` length 0 (Content Template send, not freeform text).

**What 21656 means here:** WhatsApp rejected the `ContentVariables` JSON (empty value, newline/tab/>4 spaces, variable-count mismatch, or similar). It does **not** mean the recipient is unreachable on WhatsApp.

---

## 1. Twilio error (Phase 1)

### 1.1 Codes for all three SIDs

Identical: **21656**. No 63016 / 63015 / 63003 / 63007 / 63005 / 63028 on these resources.

### 1.2 Cross-reference

| Code | Meaning | This incident |
|---|---|---|
| **21656** | Invalid `ContentVariables` for a `ContentSid` send | **Match — all three SIDs** |
| 63016 | Outside 24h session without an approved template | Ruled out (wrong code; these are template sends) |
| 63015 | Channel / template mismatch | Ruled out |
| 63003 | Recipient not found on WhatsApp | Ruled out |
| 63007 | Channel not configured | Ruled out |
| 63005 | Wrong Content SID format | Ruled out |
| 21610 | Unsubscribed recipient | Ruled out |

Official 21656 causes include: malformed JSON; `null`/empty substitution; newline, tab, or more than four consecutive spaces in a value; **and** “the number of variables defined in the template must equal the number of variables provided.”

### 1.3 Related 21656 cluster earlier the same day

Five Failed 21656 messages to **`whatsapp:+96181995013`** at 09:48:03–09:56:05 UTC (12:48–12:56 GMT+3). That is the maps-URL newline incident documented in `docs/najdi/audits/whatsapp-21656-diagnosis.md`. **Different To number** than this 17:00 cluster.

---

## 2. Triggering feature (Phase 2)

### 2.1 Job: `SendAppointmentReminderJob` — three retries, one appointment

Evidence:

- Cadence **14:00:02 → 14:01:02 → 14:06:05 UTC** is exactly `tries = 3` and `backoff() = [60, 300]` in `app/Domains/Appointments/Jobs/SendAppointmentReminderJob.php`.
- Other WhatsApp jobs (`DispatchPasswordResetOtpJob`, `SendSubscriptionExpiryWhatsAppJob`, `DispatchAccountLockoutNotificationJob`) have **`$tries = 1`** and cannot produce this 60s-then-300s pattern.
- The production sender’s other outbound WhatsApp traffic that day is almost entirely **on the hour** (`07:00`, `08:00`, … `13:00` UTC) with status `delivered`/`read` — the same delayed-reminder pattern (`remindAt` = appointment start minus 24 hours, typically landing on a clock hour).

**Not three distinct product triggers.** One `SendAppointmentReminderJob` for one `appointmentId`; Twilio created one Message SID per attempt because each attempt called `messages->create()`.

Path:

```
SendAppointmentReminderJob::handle()
  → SendAppointmentReminderAction::execute()
    → AppointmentReminderService::send()
      → AppointmentReminderTemplateResolver (clinic vs private SID)
      → WhatsAppChannel::send() (contentSid + contentVariables)
```

### 2.2 Content Template SID

Reminder SIDs are **not** the activation SID. Resolver (`AppointmentReminderTemplateResolver`):

| `location_type` | Config / env | Live Content API (this recon) |
|---|---|---|
| Clinic | `TWILIO_WHATSAPP_APPOINTMENT_REMINDER_TEMPLATE_SID` | `theralink_appointment_reminder` — SID `HXaf357a2ff03bae92f5d0bdfcbf119e15` — **{{1}}–{{5}}** — updated 2026-08-29 |
| Private | `TWILIO_WHATSAPP_APPOINTMENT_REMINDER_PRIVATE_TEMPLATE_SID` | `theralink_appointment_reminder_private` — SID `HX44c29b9057485aff604e0afae3dec5bd` — **{{1}}–{{4}}** (`{{4}}` = reschedule phone, not location) — updated 2026-08-29 |

Twilio Message resources do not echo `contentSid`. Identification is by **job identity + empty body + hourly reminder traffic**, not by guessing OTP/activation.

**`TWILIO_WHATSAPP_ACTIVATION_TEMPLATE_SID` (flagged historically):** present and non-empty in the local env used for this Twilio read. Content API resolves it as **`copy_account_activation_link`** (`HX0e6f9e8e55a5ce1eebe99e320413ec5c`), type `twilio/call-to-action`, **{{1}}** in the activate URL. `WhatsAppChannel` only falls back to that SID when `MessageData.contentSid` is null/empty. The reminder path **always** sets `contentSid` from the resolver. **This incident did not use the activation template.**

### 2.3 Variable count vs production code (`origin/main` at send time)

Deploy of the 21656 maps-newline fix (`745424f9`, includes `9f4cda39`) **succeeded** at **2026-09-03 10:02–10:03 UTC (13:02–13:03 GMT+3)** — about four hours **before** this failure. Production `buildReminderVariables()` at that commit:

| Branch | Production (`origin/main` / `745424f9`) | Live Twilio template |
|---|---|---|
| Clinic | `'1'`–`'5'` (location line + phone) | `'1'`–`'5'` — **count matches** |
| Private | **`'1'`–`'3'` only** (`return $variables` before `'4'`) | `'1'`–`'4'` — **count mismatch → 21656** |

`sanitizeReminderVariables()` and private `'4'` (therapist phone) exist on **`dev`** (`835347fe`, 15:08 GMT+3) but were **not on `origin/main` and not deployed** at 17:00.

Clinic `formattedReminderLocationLine()` on `main` already joins maps URL with `' — '` (no `"\n"`). **The 12:48 maps-newline join is not the explanation for 17:00 unless this row still contains CR/LF inside `address` / `name` / `maps_url` themselves** — production has no sanitizer yet.

**Cannot prove from Twilio which `location_type` this appointment used** (no `contentSid` / payload on the Message or Alert). Both remaining 21656 mechanisms are ContentVariables:

1. **If private:** production sends three keys; template requires four. That alone is 21656. Structurally true for **every** private reminder on current `main`.
2. **If clinic:** key count matches; 21656 would be a **value** problem (newline/tab/empty/apostrophe/etc. in a substitution). The six **successful** reminders at 13:00 UTC (16:00 GMT+3) to **other** numbers show clinic-shaped sends can succeed after the 13:03 deploy.

This To number has **only these three Twilio messages** in the Messages list (no prior delivered/read outbound, no inbound — see §3.3). That is consistent with a first reminder to this patient, not with a broken global SID.

---

## 3. Environmental causes (Phase 3)

### 3.1 WhatsApp kill-switch — **off (sends allowed)**

`AppointmentReminderService::send()` returns **before** `WhatsAppChannel` when `areWhatsAppRemindersEnabled()` is false (`reminder.skipped_whatsapp_reminders_disabled`). Twilio would **not** create Message SIDs. Three Outbound API creates at 17:00–17:06 prove the kill-switch did **not** block this job.

VPS `admin_settings.whatsapp_reminders_enabled` row was **not** read (no SSH/Docker). Runtime behavior is sufficient for the send window.

### 3.2 Opt-out / blocked in our records

There is **no** `opted_out` / WhatsApp-stop flag on patient or therapist models. Account `blocked_at` is login lockout, not WhatsApp. Twilio error is not 21610.

Whether `+9613937658` exists as a user phone was **not** queried (no production DB). The reminder recipient resolver only sends if a patient or guardian phone normalizes to E.164; a SID targeting that number means the resolver accepted it.

### 3.3 24-hour customer-service window — **not the failure mode**

- Error is **21656**, not **63016**.
- Sends used Content Templates (`body` empty).
- Prompt note that inbound from **this** recipient at 16:00:58 GMT+3 is **not supported by the Twilio Messages API**: inbound to `whatsapp:+19843712599` at **13:00:58 UTC** is from **`whatsapp:+96171553980`**, not `+9613937658`. Outbound `read` at **13:00:05 UTC** went to other numbers (including `+96171553980`), **not** to `+9613937658`. Likely adjacent-row mix-up in Console. Does not change the 21656 diagnosis.

### 3.4 Env / secrets (redacted)

| Source | Result |
|---|---|
| Workspace `.env.production` | Placeholder only (~118 bytes: “real production values belong on the production host”). **No production keys in this checkout.** |
| Local `.env` Twilio keys (presence only) | `TWILIO_ACCOUNT_SID`, `TWILIO_AUTH_TOKEN`, `TWILIO_WHATSAPP_FROM` (production sender `…2599`), and all listed `TWILIO_WHATSAPP_*_TEMPLATE_SID` keys **present and non-empty**. Used only to **GET** Message/Alert/Content resources. **No tokens copied here.** |
| VPS `.env.production` | **Not read** — SSH `root@186.240.156.156` → `Permission denied (publickey,password)`. |

### 3.5 App / queue / LogBull logs — **inconclusive**

| Check | Result |
|---|---|
| Docker `app` / `queue-1` / `therapist-queue-1` | Docker CLI **not available** in this WSL distro |
| SSH to VPS + `docker exec therapist-queue-1` / Laravel log | **Failed** (no key) |
| LogBull (tunnel or UI) | **Not queried** |

Expected log lines if workers were reachable: `whatsapp.send_failed` (LogBull), `Appointment reminder delivery retry scheduled.` (attempts 1–2), `Appointment reminder delivery failed permanently.` (attempt 3), audit `reminder.failed_final`. **Not confirmed from logs.** Job dispatch is confirmed by Twilio SID timing matching the job backoff.

---

## 4. Ruled-out vs remaining

| Hypothesis | Verdict | Evidence |
|---|---|---|
| 24h window / freeform (63016) | **Ruled out** | Error 21656; template send |
| Kill-switch on | **Ruled out** | Three Twilio API creates |
| In-app WhatsApp opt-out | **Ruled out** | No such field; wrong error code |
| Stale/bad **activation** Content SID | **Ruled out** | Reminder job + resolver SID; activation is CTA + {{1}} URL only |
| Missing reminder SID (empty config) | **Ruled out** | Empty SID throws in-app before Twilio; these SIDs exist on Twilio |
| Recipient not on WhatsApp (63003) | **Ruled out** | Wrong error code |
| **Invalid ContentVariables (21656)** | **Confirmed** | All three Message + Alert resources |
| Private template 3 vs 4 keys on `main` | **Plausible if `location_type=private`** | Live template {{1}}–{{4}}; production code {{1}}–{{3}} |
| Clinic row still has CR/LF (or empty/apostrophe) in a value | **Plausible if clinic** | No sanitizer on `main`; Debugger payload missing |
| Which of the two 21656 shapes | **Not determined** | No appointment row, no `contentSid` on the Message |

---

## 5. Verification checklist

- [x] Exact Twilio error code for all three SIDs: **21656**
- [x] Error message: REST `error_message` is `null`; documented text **“The ContentVariables Parameter is invalid.”**; Monitor `more_info` points at `/docs/errors/21656`
- [x] Trigger: **`SendAppointmentReminderJob`**
- [x] Three failures = **retries of one job**, not three features
- [x] Classification among the named options: **something else — 21656 ContentVariables on the appointment-reminder path** (with private key-count mismatch on `main` vs clinic value-level 21656 as the two remaining shapes)

---

## 6. location_type confirmation

**Date of this addendum:** 2026-09-03  
**Goal:** Decide private (3-vs-4 keys) vs clinic (bad value in location fields).  
**Result: `location_type` was not read.** Neither candidate is confirmed. The two 21656 shapes from §4 remain open. No force-fit.

### 6.1 remindAt on the code that actually sent (production `main`)

Timezone: `config/app.php` → `'timezone' => 'Asia/Beirut'` (GMT+3 on this date).

`origin/main` at send time (`745424f9`) only arms with **relative −24h**:

```
$startAt = Carbon::parse($appointment->date + $appointment->time, Asia/Beirut);
$remindAt = $startAt->copy()->subHours(24);
```

There is **no** `ReminderMode::FixedTime` on that commit (`armFixedTime` / `reminder_time` landed later on `dev` as `835347fe` and was **not deployed**). So a send at **2026-09-03 17:00:02 Asia/Beirut** corresponds to an appointment whose **start is 2026-09-04 17:00:02 Asia/Beirut** (same clock time next day). Search window: `appointment_schedules.date = 2026-09-04` and `time` near `17:00:00` (allow a few minutes; the Twilio SID is at `:02`).

Table/columns: `appointment_schedules.location_type` (`clinic` | `private`), `therapist_location_id` → `therapist_locations`. Phone is `users.phone` (patient `user_id` or `guardian_patients.guardian_user_id`). Recipient resolver prefers patient phone, then active guardians.

On `origin/main` `buildReminderVariables()`: **private → keys `1`,`2`,`3` only**; **clinic → keys `1`–`5`** with `{{4}}` = `formattedReminderLocationLine()` (`address` else `name`, then `' — '` + `maps_url` if set). Tracing that path does not require a live row: it is a hard `location_type !== Clinic` early return. A real private row **would** reproduce the 3-vs-4 mismatch against live `theralink_appointment_reminder_private`. That reproduction was **not** executed against production data.

`recordFinalFailure()` writes `location_type` into `audit_logs.new_values` for `reminder.failed_final` (does not clear `reminder_job_id`). That row would have been the shortest confirmation.

### 6.2 Production DB access (attempted, failed)

Read-only `SELECT` was required via SSH + Docker (`therapist-postgres-1` / `therapist-app-1` per deploy naming; compose service is `postgres`, not a host `psql`).

| Attempt | Result |
|---|---|
| SSH `root@186.240.156.156` and `root@theralink.cloud` (`id_ed25519`, deploy key; also `ubuntu`/`admin`/`deploy`) | `Permission denied (publickey,password)` |
| Docker in this WSL distro | CLI not integrated; Windows `docker.exe` → Docker Desktop engine pipe missing |
| Local Postgres `127.0.0.1:5432` / `15432` | Closed; local `.env` is `APP_ENV=local`, `DB_HOST=postgres.` — not production |

No `SELECT` ran. No appointment id, `location_type`, or `therapist_locations` bytes were observed.

### 6.3 Intended confirmation query (not executed)

On the VPS, inside the Postgres container, the lookup would be:

1. Match `users.phone` whose digits are `9613937658` (patient or guardian). Redact to last 4 (`7658`) in any paste.
2. Join `patients` / `guardian_patients` → `appointment_schedules` where `date = '2026-09-04'` and `time` between `'16:50:00'` and `'17:10:00'`.
3. Read `location_type`, `therapist_location_id`, `reminder_job_id`, `reminder_sent_at`.
4. Optionally `audit_logs` where `action = 'reminder.failed_final'` and `created_at` around `2026-09-03 14:06 UTC` — `new_values->>'location_type'`.
5. If `clinic`: inspect `therapist_locations.address`, `name`, `maps_url` with `position(E'\n' in …)`, `E'\r'`, `E'\t'`, and `similar to '%    %'` (4+ spaces). Also inspect recipient `fullName` / therapist display name the same way (`{{1}}`/`{{3}}`).

### 6.4 Answer required by this pass

| Question | Answer |
|---|---|
| `location_type` for this appointment | **Unknown — not read from production** |
| If private: did 3 variables reproduce on this row? | **Not run** (code on `main` would send 3 keys; template needs 4 — still hypothetical until the row is `private`) |
| If clinic: which field has CR/LF/tab/4+ spaces? | **Not inspected** — cannot claim clean or dirty |
| Does this close §4? | **No.** Do not treat private-mismatch or clinic-newline as confirmed for `+9613937658`. |

**STOP.** No deploy of `dev` sanitizer/private-`{{4}}`, no resend, no data edits. Production SSH/Docker is required before `location_type` can be stated.
