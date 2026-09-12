# WhatsApp Clinic Appointment Reminder Failure — Phase 1 Recon

> **Historical — superseded:** This audit describes an earlier appointment/subscription reminder state (template variable counts, send timing, and resend suppression may differ from today). For the current integrated behavior, see [`reminder-flow-final-verification.md`](./reminder-flow-final-verification.md) (2026-09-11).

**Date:** 2026-08-31  
**Status:** Recon only — no code changes, no commits  
**Incident window:** ~22:35–22:36 GMT+3 on 2026-08-31  
**Stop gate:** Najdi approval required before any fix

---

## Executive summary

**Primary hypothesis (high confidence):** The **clinic** Content Template (`theralink_appointment_reminder`, SID `HXaf357a2ff03bae92f5d0bdfcbf119e15`, last updated **2026-08-29** in Twilio Console) expects **more Content Variables than the application sends**. The codebase sends **only `{{1}}`–`{{3}}`** for **both** clinic and private reminders. The **private** template (`cop_theralink_appointment_reminder_pri…`, SID `HX5bedc639db9d951484e7e327eb4911fc`) still matches that 3-variable payload and **delivered successfully** in the same window.

The in-app reminder preview and multi-location recon docs already describe clinic copy that includes **Location** and **contact phone** lines — intended as Twilio `{{4}}` / `{{5}}` — but **reminder payload assembly was never implemented**. After the Aug 29 clinic template re-approval, WhatsApp likely rejects renders where required placeholders are missing or misaligned (**Twilio error 63028** class), while the private template continues to work.

**SID wiring is not the problem.** Production container env (verified live on VPS) loads both SIDs correctly:

| Template | Twilio friendly name (console) | Production SID | Delivery |
|---|---|---|---|
| Clinic | `theralink_appointment_reminder` | `HXaf357a2ff03bae92f5d0bdfcbf119e15` | **Failed** (2 consecutive) |
| Private | `cop_theralink_appointment_reminder_pri…` | `HX5bedc639db9d951484e7e327eb4911fc` | **Delivered** |

**Twilio error details:** Not pasted into the recon brief (`[PASTE ERROR CODE + MESSAGE HERE]` was empty). Based on symptom pattern, prioritize checking for **63028** (*Number of parameters provided does not match the expected number of parameters*) or WhatsApp-side template rendering rejection. **63016** (outside 24h window / freeform) and **63018** (rate limit) are **less likely** here because the private reminder succeeded in the same minute using the same send path and sender.

---

## 1. Send path (verified)

```
SendAppointmentReminderJob::handle()
  → SendAppointmentReminderAction::execute($appointmentId, $jobId, $attempt)
    → AppointmentReminderService::send($appointmentId, $jobId, $attempt)
      → AppointmentReminderRecipientResolver::resolve($appointment)
      → AppointmentReminderTemplateResolver::resolve($appointment->location_type)
      → IMessageChannel::send(MessageData { contentSid, variables })
        → WhatsAppChannel::send()
          → Twilio Client::messages->create(..., contentSid, contentVariables)
```

| Layer | File | Role |
|---|---|---|
| Job | `app/Domains/Appointments/Jobs/SendAppointmentReminderJob.php` | Retries (60s, 300s), 3 tries; no template logic |
| Action | `app/Domains/Appointments/Actions/SendAppointmentReminderAction.php` | Pass-through to service |
| Service | `app/Domains/Appointments/Services/AppointmentReminderService.php` | Guards, recipient, **variable assembly**, audit |
| Template resolver | `app/Domains/Appointments/Services/AppointmentReminderTemplateResolver.php` | Clinic vs private **SID only** |
| Channel | `app/Domains/Automation/Channels/WhatsAppChannel.php` | Twilio API + LogBull on `TwilioException` |
| Config | `config/services.php` | `whatsapp_appointment_reminder_template` / `_private_template` |

---

## 2. Clinic vs private — code comparison

### 2.1 Template SID selection

`AppointmentReminderTemplateResolver::resolveMetadata()` (`app/Domains/Appointments/Services/AppointmentReminderTemplateResolver.php:27-44`):

| `location_type` | Config key | Hardcoded friendly name |
|---|---|---|
| `clinic` | `services.twilio.whatsapp_appointment_reminder_template` | `theralink_appointment_reminder` |
| `private` | `services.twilio.whatsapp_appointment_reminder_private_template` | `theralink_appointment_reminder_private` |

Production env → config mapping is correct (SIDs confirmed via `docker exec therapist-app-1 env | grep -i twilio` on VPS).

### 2.2 Content Variables — **identical for both branches**

The **only** variable assembly lives in `AppointmentReminderService::send()` lines 215–227:

```php
$this->messageChannel->send(new MessageData(
    to: $recipient->phone,
    body: '',
    variables: [
        '1' => $recipient->recipientName,
        '2' => Carbon::parse((string) $appointment->time)->format('g:i A'),
        '3' => $therapistName !== '' ? $therapistName : 'Therapist',
    ],
    contentSid: $template->contentSid,
));
```

There is **no** `match ($appointment->location_type)` around variables. Clinic and private receive the **same JSON payload shape**:

```json
{"1":"<recipient name>","2":"<g:i A time>","3":"<therapist name>"}
```

### 2.3 Expected vs actual (clinic template)

| Twilio placeholder | Documented / preview intent | Code sends today |
|---|---|---|
| `{{1}}` | Recipient / patient name | ✅ `$recipient->recipientName` |
| `{{2}}` | Appointment time | ✅ `Carbon::…->format('g:i A')` |
| `{{3}}` | Therapist name | ✅ therapist `fullName()` or `'Therapist'` |
| `{{4}}` | **Clinic location** (address / location label) | ❌ **Not sent** |
| `{{5}}` | **Clinic contact phone** (for rescheduling) | ❌ **Not sent** |

**Private template (working):** Preview copy omits the location block and “arrive 15 minutes early” (`resources/views/components/appointment-reminder-preview.blade.php:36-44`). Consistent with a **3-variable** approved template.

**Clinic template (failing):** Preview copy includes:

- `Location: …` (`appointment-reminder-preview.blade.php:23-24`)
- `Please arrive 15 minutes early.` (static in template body, not a variable)
- `For questions or rescheduling, call …` (`appointment-reminder-preview.blade.php:25`)

Multi-location recon explicitly flags this gap:

> *Current appointment reminder send payload includes only Twilio variables `1`-`3`; there is no code source for `{{4}}/{{5}}` today.*  
> — `docs/najdi/audits/multi-location-appointments-recon.md`

Phase 2.2 report (`docs/najdi/audits/multi-location-appointments-phase-2-2-report-2026-08-30.md`):

> *Reminder payload assembly still needs dynamic clinic location/address and phone values for Twilio variables `{{4}}` and `{{5}}`.*

---

## 3. `therapist_locations` / location FK — not wired into reminders

Schema foundation exists:

- `therapist_locations` table + `TherapistLocation` model
- `appointment_schedules.therapist_location_id` (nullable FK)
- Physio Settings UI manages locations and drives **preview** address/phone via `formPreviewLocation` (`app/Filament/Physio/Pages/Settings.php`)

**Reminder send path does not read any of it:**

| Check | Result |
|---|---|
| `AppointmentReminderRepository::findForExecution()` eager loads | `therapist`, `patient.user` only — **not** `therapistLocation` |
| `AppointmentReminderService::send()` references `therapist_location_id` | **No** |
| Variables `'4'` / `'5'` | **Never set** |
| Fallback to `therapist_profiles.clinic_address` / `users.phone` | **Not implemented** |

So even if the failing appointment had a valid `therapist_location_id`, the current code would **not** inject location/phone into the Twilio payload. Null/malformed location data is **not** the direct cause — **omission of the variables entirely** is.

---

## 4. SID drift: repo/tests vs production

| Template | SID in tests / Aug audits | SID in production (2026-08-31) |
|---|---|---|
| Clinic | `HXfea8bae2f376b88e6c789c5d7b207e7a` | `HXaf357a2ff03bae92f5d0bdfcbf119e15` |
| Private | `HX9d4f143b8247ede750a24492396b45ab` | `HX5bedc639db9d951484e7e327eb4911fc` |

Repo `env/.env.example` comments still describe **3 variables** for both templates (lines 132–135). Tests assert 3-variable payloads (`tests/Feature/Domains/Appointments/AppointmentReminderTest.php:383-387, 413-417`).

**Interpretation:** Najdi updated production SIDs after Twilio resubmits (private name now `cop_theralink_…`; clinic updated Aug 29). Code/env examples were not updated to reflect the **new clinic variable schema**. Private resubmit likely kept 3 placeholders; clinic resubmit likely **added** location + phone placeholders.

---

## 5. Log investigation (not completed by this audit agent)

Automated SSH to the VPS failed (batch mode, no key). Najdi’s terminal session confirmed env SIDs but did not yet pull failure logs.

### Commands to run on production

```bash
# Laravel log around incident (19:35–19:37 UTC = 22:35–22:37 GMT+3)
docker exec therapist-app-1 sh -lc \
  'grep -E "reminder\.|whatsapp\.send_failed|Appointment reminder" storage/logs/laravel.log | tail -n 100'

# LogBull (if message persisted)
docker exec therapist-app-1 sh -lc \
  'grep -E "whatsapp\.send_failed|reminder" storage/logs/logbull.log 2>/dev/null | tail -n 50'

# Audit trail — distinguish API rejection vs async delivery failure
docker exec therapist-app-1 php artisan tinker --execute="
\$from = now()->parse('2026-08-31 22:30:00', 'Asia/Beirut');
\$to   = now()->parse('2026-08-31 22:40:00', 'Asia/Beirut');
\App\Domains\System_Loggings\Models\AuditLog::query()
  ->whereIn('action', ['reminder.sent', 'reminder.failed_final'])
  ->whereBetween('created_at', [\$from, \$to])
  ->get(['action','new_values','created_at'])
  ->each(fn (\$r) => print(json_encode(\$r->only('action','new_values','created_at')).PHP_EOL));
"
```

### How to read outcomes

| Observation | Meaning |
|---|---|
| `reminder.failed_final` with `failure_reason: provider_rejected` and Twilio error in `error` | API rejected at send time (likely **63028** variable mismatch) — job retried 3× |
| `reminder.sent` with `content_sid: HXaf357a2…` but Twilio Console shows **Failed** | API accepted; WhatsApp rejected at **delivery** — code may have marked appointment reminded incorrectly |
| `whatsapp.send_failed` in LogBull | TwilioException from `WhatsAppChannel` (masked message) |
| No Laravel/audit entries | Check `failed_jobs` table for `SendAppointmentReminderJob` |

`WhatsAppChannel` only logs to LogBull on **`TwilioException` at `messages->create()`** time (`app/Domains/Automation/Channels/WhatsAppChannel.php:49-56`). Pure delivery failures after accept may **only** appear in Twilio Console unless audit/`reminder.sent` was written.

---

## 6. Twilio Console verification checklist (manual — required to confirm)

For **`HXaf357a2ff03bae92f5d0bdfcbf119e15`** (`theralink_appointment_reminder`):

1. Open Content Template Builder → approved body → count **`{{n}}` placeholders** in order.
2. Compare to what PHP sends (3 keys vs 4/5 keys).
3. Paste the exact **Error Code** and **Message** from the failed message `(i)` panel into this doc.
4. Confirm whether `{{4}}` / `{{5}}` have **default values** in the template (Twilio can substitute defaults for omitted keys only when configured).

For **`HX5bedc639db9d951484e7e327eb4911fc`** (private — delivered):

1. Confirm placeholder count = **3** (validates “private works because schema matches code”).

---

## 7. Root cause hypothesis (ranked)

| # | Hypothesis | Confidence | Evidence |
|---|---|---|---|
| **1** | **Clinic template re-approved Aug 29 with `{{4}}`/`{{5}}` (location + phone) but code still sends 3 variables** | **High** | Private succeeds with same code path; preview + recon docs expect location/phone; Phase 2.2 explicitly lists reminder variables as unfinished |
| 2 | Clinic template variable **semantics changed** (e.g. `{{2}}` now date+time) while code sends time-only | Medium | Would often break private too if shared copy — less likely given private success |
| 3 | Empty/missing `therapist_location_id` causes blank `{{4}}`/`{{5}}` | Low as primary cause | Variables are not sent at all; null FK cannot explain omission |
| 4 | Wrong SID | **Ruled out** | Production env + delivered private prove wiring works |
| 5 | Rate limit / window (63018 / 63016) | Low | Same sender, same minute, private delivered |

---

## 8. Proposed fix (do **not** implement until approved)

### 8.1 Application change (recommended)

1. **Extend `AppointmentReminderService::send()`** — build variables with a location-type branch:
   - **Private:** keep `'1'`, `'2'`, `'3'` only (unchanged).
   - **Clinic:** add `'4'` and `'5'` per Twilio-approved mapping (confirm order in Console first).

2. **Source for clinic `{{4}}` / `{{5}}`** (mirror Settings preview intent):
   - Primary: `$appointment->therapistLocation` (name/address + phone)
   - Fallback chain: therapist default location → `therapist_profiles.clinic_address` + `users.phone`
   - Never send empty strings if WhatsApp rejects them — use safe fallbacks (`'Clinic location'`, therapist phone).

3. **Eager-load** in `AppointmentReminderRepository::findForExecution()`:
   ```php
   ->with(['therapist', 'patient.user', 'therapistLocation'])
   ```

4. **Optional:** Extract `AppointmentReminderWhatsAppVariables` service (mirrors `ActivationWhatsAppVariables`) to keep Filament/service thin.

5. **Tests:** Update `AppointmentReminderTest` clinic case to assert 5-variable payload; add cases for missing location FK + fallback behavior.

6. **Docs/env:** Update `.env.example` clinic comment to document `{{4}}`/`{{5}}`; refresh test SIDs to production HX values once stable.

### 8.2 Ops / Twilio alternatives (if Console shows 3 vars only)

If Console proves clinic template still has **only 3 placeholders**, investigate:

- Template category / WhatsApp policy rejection on static Arabic block or “15 minutes early” copy
- Whether failed messages used a **different** `contentSid` (audit `content_sid` field)

In that case, fix is Twilio-side template adjustment **or** code alignment to the actual placeholder list — still requires Console `(i)` error text.

### 8.3 Verification after fix

1. Send test clinic reminder via tinker or staging appointment.
2. Confirm Twilio message **Delivered** with populated location/phone.
3. Confirm `reminder.sent` audit includes `location_type: clinic`, correct `content_sid`, no `reminder.failed_final`.

---

## 9. Files reference (exact locations)

| Concern | Path |
|---|---|
| Variable assembly | `app/Domains/Appointments/Services/AppointmentReminderService.php:215-227` |
| SID selection | `app/Domains/Appointments/Services/AppointmentReminderTemplateResolver.php:27-44` |
| Twilio API call | `app/Domains/Automation/Channels/WhatsAppChannel.php:44-48` |
| Appointment load (missing `therapistLocation`) | `app/Domains/Appointments/Repositories/AppointmentReminderRepository.php:16-20` |
| In-app clinic preview (location + phone UI) | `resources/views/components/appointment-reminder-preview.blade.php` |
| Config keys | `config/services.php:47-54` |
| Env comments (3-var assumption) | `env/.env.example:132-135` |
| Tests (3-var assertions) | `tests/Feature/Domains/Appointments/AppointmentReminderTest.php` |

---

## Stop

Recon complete. **No code, config, env, or commit changes made.**  
Waiting for Najdi to (1) paste Twilio `(i)` error code/message, (2) confirm placeholder count on `HXaf357a2ff03bae92f5d0bdfcbf119e15`, and (3) approve Phase 2 implementation.
