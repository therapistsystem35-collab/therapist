# Reminder `failed_final` Audit Payload — Phase 3 Recon

**Date:** 2026-08-16  
**Phase:** Read-only recon — no code changes  
**Context:** Phase 2 added `template`, `content_sid`, and `location_type` to `reminder.sent` via `AppointmentReminderTemplateResolver`. Enriching `reminder.failed_final` was explicitly deferred (`docs/najdi/audits/appointment-reminder-location-template-audit.md` L370, `appointment-reminder-location-template-implementation.md` L78).

**Motivating scenario:** Missing `TWILIO_WHATSAPP_APPOINTMENT_REMINDER_PRIVATE_TEMPLATE_SID` → private reminders throw `MessageDeliveryException` → 3 retries → `reminder.failed_final` with no location/template/SID context in `audit_logs`.

---

## Executive summary

| Question | Answer |
|---|---|
| Where is `reminder.failed_final` written? | `AppointmentReminderService::recordFinalFailure()` at **`app/Domains/Appointments/Services/AppointmentReminderService.php:248–259`**, invoked after job attempt 3 via `RecordAppointmentReminderFinalFailureAction` |
| Current payload keys | `appointment_id`, `attempts`, `exception_class`, `error` (redacted) |
| Is `location_type` available at audit time? | **Yes** — `recordFinalFailure()` re-loads the appointment via `findForExecution()` before auditing |
| Does missing-SID failure reach `failed_final`? | **Yes** — resolver throws `MessageDeliveryException` inside `send()`, job retries 3×, then records final failure |
| Can template/SID be added without flow restructure? | **`location_type` + `template` safely yes.** **`content_sid` requires a non-throwing lookup** (resolver throws on empty SID). Optional **`failure_reason`** recommended to distinguish config vs provider failures without parsing `error` text |
| Test coverage for `failed_final` payload | **Count only** — no payload assertions; **no** end-to-end missing-SID job test |
| `ActivityLabels` | **No `reminder.*` entries** — UI uses `Str::headline` fallback for both `reminder.sent` and `reminder.failed_final` |

---

## 1. Exact audit call site and current payload

### Call chain (attempt 3 only)

```
SendAppointmentReminderJob::handle()                    [Jobs/SendAppointmentReminderJob.php:42–79]
  catch (Throwable $failure) when $attempt >= $tries
    RecordAppointmentReminderFinalFailureAction::execute()   [Actions/RecordAppointmentReminderFinalFailureAction.php:16–27]
      AppointmentReminderService::recordFinalFailure()       [Services/AppointmentReminderService.php:236–259]
        IAuditLogService::log('reminder.failed_final', …)
```

### Current payload keys

Written at **`AppointmentReminderService.php:248–259`**:

| Key | Source | Notes |
|---|---|---|
| `appointment_id` | Method argument `$appointmentId` | Same as entity target |
| `attempts` | Method argument `$attempts` | Job passes `$this->attempts()` (always `3` on final path) |
| `exception_class` | `$failure::class` | Typically `App\Domains\Automation\Exceptions\MessageDeliveryException` for delivery failures |
| `error` | `LogRedactor::maskSensitiveSubstrings($failure->getMessage())` | Human-readable; not structured |

**Early exit (no audit):** If `findForExecution()` returns null or `reminder_job_id !== $jobId`, the method returns silently at **`AppointmentReminderService.php:244–246`** (stale/superseded job).

### Comparison: `reminder.sent` payload (Phase 2 baseline)

At **`AppointmentReminderService.php:219–233`** (success path):

| Key | Present on `reminder.sent` | Present on `reminder.failed_final` |
|---|---|---|
| `appointment_id` | ✓ | ✓ |
| `channel` | `whatsapp` | ✗ |
| `recipient_kind` | ✓ | ✗ |
| `attempt` | ✓ (single attempt number) | ✗ (uses `attempts` = total tries instead) |
| `template` | ✓ | ✗ |
| `content_sid` | ✓ | ✗ |
| `location_type` | ✓ | ✗ |
| `exception_class` | ✗ | ✓ |
| `error` | ✗ | ✓ |

---

## 2. Failure flow vs resolver on success path

### Order of operations inside `send()`

```169:208:app/Domains/Appointments/Services/AppointmentReminderService.php
    public function send(int $appointmentId, string $jobId, int $attempt): void
    {
        $appointment = $this->repository->findForExecution($appointmentId);
        // … guards: null / wrong status / stale job / already sent → silent return (no exception)

        $recipient = $this->recipientResolver->resolve($appointment);
        if ($recipient === null) {
            // … reminder.skipped_no_contact → return (no exception, no retry)
        }

        $therapistName = trim((string) $appointment->therapist?->fullName());
        $template = $this->templateResolver->resolve($appointment->location_type);  // ← line 197

        $this->messageChannel->send(new MessageData(…, contentSid: $template->contentSid));  // ← line 199
        // … mark sent + reminder.sent audit
    }
```

### Failure categories and retry behavior

| Stage | What fails | Exception? | Retries → `failed_final`? | Resolver ran? | `contentSid` known? |
|---|---|---|---|---|---|
| Send guards (stale job, cancelled, etc.) | Appointment no longer eligible | No — silent `return` | **No** | No | No |
| No contact | `recipientResolver` returns null | No — `reminder.skipped_no_contact` | **No** | No | No |
| **Missing template SID** | `templateResolver->resolve()` empty config | **Yes** — `MessageDeliveryException` | **Yes** (×3) | Yes (throws) | **No** — never returned |
| Twilio / transport | `messageChannel->send()` | **Yes** — `MessageDeliveryException` | **Yes** (×3) | Yes (succeeded) | **Yes** — was in `MessageData` but not persisted |
| JSON encode (WhatsAppChannel) | Invalid variables | **Yes** — `MessageDeliveryException` | **Yes** | Yes | Yes |

### Missing-SID path — confirmed end-to-end

`AppointmentReminderTemplateResolver::resolve()` at **`AppointmentReminderTemplateResolver.php:27–33`**:

```php
if ($contentSid === '') {
    throw new MessageDeliveryException(
        'WhatsApp delivery failed: '.$locationType->value.' appointment reminder content template SID is not configured.',
    );
}
```

- Exception propagates uncaught from `send()` → `SendAppointmentReminderAction` → job `catch`.
- Job **`SendAppointmentReminderJob.php:51–59`**: attempts 1–2 call `$this->release($delay)` (60s, 300s backoff).
- Attempt 3: **`SendAppointmentReminderJob.php:62–68`** calls `RecordAppointmentReminderFinalFailureAction` **before** `$this->fail($failure)`.
- Each retry re-executes full `send()`, so the resolver throws again on every attempt with the same missing-SID message.

**Conclusion:** Missing private (or clinic) SID is a first-class path to `reminder.failed_final`. The final `$failure` passed to `recordFinalFailure()` is the attempt-3 `MessageDeliveryException` from the resolver (not Twilio).

### Appointment context at `recordFinalFailure`

```236:246:app/Domains/Appointments/Services/AppointmentReminderService.php
    public function recordFinalFailure(…): void
    {
        $appointment = $this->repository->findForExecution($appointmentId);

        if ($appointment === null || $appointment->reminder_job_id !== $jobId) {
            return;
        }
        // … audit
    }
```

- **`$appointment->location_type`** is available — cast to `AppointmentLocationType` on `AppointmentSchedule` (`Models/AppointmentSchedule.php:54`).
- **`findForExecution`** eager-loads `therapist` and `patient.user` (`AppointmentReminderRepository.php:16–20`) — same loader as `send()`.
- **Risk is low** for losing appointment context: the method already re-fetches the row; no restructuring required to read `location_type`.

**Caveat:** Calling `templateResolver->resolve($appointment->location_type)` inside `recordFinalFailure()` for a missing-SID failure **would throw again**. Any Phase 3 enrichment that needs template metadata must use a **non-throwing** lookup (duplicate config read, new resolver method, or try/catch with fallback fields).

---

## 3. Distinguishing failure causes in the audit payload

### Today: partially inferrable from unstructured fields

All delivery failures surface as `MessageDeliveryException`. Discrimination today requires parsing `error`:

| Cause | Typical `exception_class` | Typical `error` substring | `location_type` in audit? |
|---|---|---|---|
| Missing clinic/private SID | `MessageDeliveryException` | `{clinic\|private} appointment reminder content template SID is not configured` | **No** (only in error text via location enum value) |
| Twilio API rejection | `MessageDeliveryException` | `WhatsApp delivery failed:` + Twilio message | **No** |
| Simulated test failure | `MessageDeliveryException` | `Simulated provider failure` | **No** |

`exception_class` alone is **not** sufficient. `error` is redacted (`LogRedactor`) but still carries the resolver’s location-specific SID message — fragile for support tooling and filters.

### Is `failure_reason` in scope?

**Flag for Najdi — proposal only, not decided:**

Adding a structured `failure_reason` (or `failure_stage`) is **adjacent but valuable** for Phase 3 if the goal is diagnosable `audit_logs` without LogBull. Template/SID fields alone do not distinguish “missing SID” from “valid SID but Twilio 400”.

**Minimal proposal** (derive at audit-write time from `$failure`):

| `failure_reason` | Detection heuristic |
|---|---|
| `template_sid_not_configured` | Error contains `content template SID is not configured` **or** config trim empty for resolved location’s key |
| `provider_rejected` | `$failure instanceof MessageDeliveryException && $failure->getPrevious() instanceof TwilioException` |
| `delivery_failed` | Other `MessageDeliveryException` |
| `unknown` | Non-`MessageDeliveryException` (should be rare on this path) |

Optional companion field **`failure_stage`**: `template_resolution` vs `message_send` — inferrable from whether a non-throwing SID lookup succeeds (empty = resolution; non-empty + provider error = send).

**Separate concern if omitted:** Support can still join LogBull (`SendAppointmentReminderJob::writeLog` at L75–77 logs the same masked error with `appointment_id`). Phase 3 audit enrichment reduces cross-system dependency but does not replace operational logs.

---

## 4. Test coverage

### `AppointmentReminderTest.php`

| Test | Lines | What it asserts for `reminder.failed_final` |
|---|---|---|
| `releases at 60 and 300 seconds then logs audits and fails on attempt three` | L431–465 | **Count === 1 only**; verifies backoff 60/300, `$job->assertFailedWith(MessageDeliveryException::class)`, LogBull permanent-failure log. **Does not read `new_values`.** Uses simulated channel failure **after** resolver (clinic SID configured in `beforeEach`). |
| `can succeed after a transient released attempt without a final failure audit` | L467–486 | **Count === 0** — negative case only |

**Case numbering note:** These are tests 13 and 14 in the file order (after 12 prior `it()` blocks). They match the original recon references.

### Missing-SID / resolver failure tests

| File | Coverage |
|---|---|
| `tests/Unit/Domains/Appointments/Services/AppointmentReminderTemplateResolverTest.php` | Unit tests: empty/blank clinic and private config throw `MessageDeliveryException` with expected message. **Does not** exercise job retry → `reminder.failed_final`. |
| `tests/Feature/Domains/Appointments/AppointmentReminderTest.php` | **No** feature test with empty `whatsapp_appointment_reminder_private_template` through the job |

### Gap summary

- No assertion on `reminder.failed_final` **`new_values` keys** today.
- No integration test proving missing private SID produces `failed_final` with diagnosable payload.
- Phase 3 should add payload assertions to the existing “attempt three” test at minimum, plus a dedicated missing-SID scenario if `failure_reason` / empty `content_sid` are added.

---

## 5. `ActivityLabels` / System Activity UI

**Confirmed:** `app/Domains/System_Loggings/Support/ActivityLabels.php` **`ACTION_LABELS` contains zero `reminder.*` keys** (grep returns no matches).

Fallback at **`ActivityLabels.php:97–99`**:

```php
return self::ACTION_LABELS[$action] ?? Str::headline(str_replace('.', ' ', $action));
```

So:

- `reminder.sent` → **“Reminder Sent”** (headline fallback)
- `reminder.failed_final` → **“Reminder Failed Final”** (headline fallback)

Same treatment as pre–Phase 2. `ActivityDescriptionResolver` has **no `reminder.*` match arms** — both actions use the generic fallback at **`ActivityDescriptionResolver.php:95–96`** (`"{actor} performed {label} on {target}."`).

Phase 2 did not add ActivityLabels entries; Phase 3 audit payload work is **independent** of ActivityLabels unless Najdi wants richer System Activity copy (optional polish, same as original recon L368).

---

## 6. Can fields be added safely at `recordFinalFailure`?

| Field | Safe without restructuring? | Recommended approach |
|---|---|---|
| `location_type` | **Yes** | `$appointment->location_type->value` from re-fetched row |
| `template` | **Yes** | Derive friendly name from `location_type` using same `match` as resolver (`theralink_appointment_reminder` / `_private`) — no throw |
| `content_sid` | **Yes, with non-throwing lookup** | `trim((string) config($configKey))` — emit resolved SID or `null`/omit when empty. **Do not** call throwing `resolve()` |
| `failure_reason` | **Yes** | Classify from `$failure` + optional config check (see §3) |
| `channel` | **Yes** | Constant `'whatsapp'` — parity with `reminder.sent` |
| `recipient_kind` | **Maybe** | Not stored on failure today; would require re-running `recipientResolver` in `recordFinalFailure` (usually safe — null recipient skips send without retry, so unlikely on `failed_final` path). Optional parity field |

**No job or catch-block restructuring required** if enrichment happens entirely inside `recordFinalFailure()` after the appointment re-fetch.

---

## 7. Risk flags

| Risk | Severity | Notes |
|---|---|---|
| Calling throwing `templateResolver->resolve()` inside `recordFinalFailure()` | **High** | Re-throws on missing SID; could prevent audit write. Job wraps `failureAction` in try/catch (`SendAppointmentReminderJob.php:69–73`) — audit loss becomes silent LogBull error only. **Use non-throwing metadata lookup.** |
| Stale `reminder_job_id` guard | Low (existing) | Reschedule/cancel between attempt 3 failure and audit → no `failed_final` row. Acceptable existing behavior. |
| Duplicating resolver `match` logic | Low | DTO/resolver already owns mapping; prefer shared helper or `resolveOrNull()` over copy-paste drift. |
| `error` text as sole discriminator | Medium | Works today for missing SID but brittle; motivates `failure_reason`. |
| Masked phone in error strings | Low | `LogRedactor` already applied; new fields must remain non-PHI (SID, enum, template name OK). |
| Inconsistent key naming | Low | `reminder.sent` uses `attempt` (singular); `failed_final` uses `attempts` (plural). Phase 3 could document intentional difference or align — cosmetic. |

---

## 8. Proposed Phase 3 payload shape (implementation proposal — not built)

Align with `reminder.sent` where possible; keep existing failure diagnostics.

```php
[
    // Existing — retain
    'appointment_id' => $appointmentId,
    'attempts'         => $attempts,
    'exception_class'  => $failure::class,
    'error'            => LogRedactor::maskSensitiveSubstrings($failure->getMessage()),

    // New — template/location visibility
    'location_type'    => $appointment->location_type->value,   // clinic | private
    'template'         => $templateName,                          // theralink_appointment_reminder[_private]
    'content_sid'      => $contentSid !== '' ? $contentSid : null,  // HX… or null when config empty

    // New — structured diagnosis (recommended)
    'failure_reason'   => 'template_sid_not_configured',          // or provider_rejected | delivery_failed | unknown
    'failure_stage'    => 'template_resolution',                  // or message_send — optional

    // Optional parity with reminder.sent
    'channel'          => 'whatsapp',
]
```

### Example rows

**Missing private SID (motivating scenario):**

```json
{
  "appointment_id": 42,
  "attempts": 3,
  "exception_class": "App\\Domains\\Automation\\Exceptions\\MessageDeliveryException",
  "error": "WhatsApp delivery failed: private appointment reminder content template SID is not configured.",
  "location_type": "private",
  "template": "theralink_appointment_reminder_private",
  "content_sid": null,
  "failure_reason": "template_sid_not_configured",
  "failure_stage": "template_resolution",
  "channel": "whatsapp"
}
```

**Twilio rejection after valid SID:**

```json
{
  "appointment_id": 42,
  "attempts": 3,
  "exception_class": "App\\Domains\\Automation\\Exceptions\\MessageDeliveryException",
  "error": "WhatsApp delivery failed: …",
  "location_type": "clinic",
  "template": "theralink_appointment_reminder",
  "content_sid": "HXfea8bae2f376b88e6c789c5d7b207e7a",
  "failure_reason": "provider_rejected",
  "failure_stage": "message_send",
  "channel": "whatsapp"
}
```

---

## 9. Suggested Phase 3 touch list (for Najdi approval only)

| File | Change |
|---|---|
| `app/Domains/Appointments/Services/AppointmentReminderService.php` | Enrich `recordFinalFailure()` payload; optional package private helper for non-throwing template metadata + failure classification |
| `app/Domains/Appointments/Services/AppointmentReminderTemplateResolver.php` | Optional: add `resolveMetadata()` or `lookupContentSid()` that never throws (avoids duplication) |
| `tests/Feature/Domains/Appointments/AppointmentReminderTest.php` | Assert `new_values` on existing attempt-3 test; add missing private SID job test |
| `docs/[04] Main/TheraLink-Project-Flows.md` | Document new audit keys (when implemented) |
| `ActivityLabels.php` / `ActivityDescriptionResolver.php` | Optional UI polish — not required for audit payload |

---

## 10. Stop gate

Recon complete. **No implementation.** Najdi must explicitly approve Phase 3 scope (payload fields only vs including `failure_reason` / ActivityLabels) before code changes.
