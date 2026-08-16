# Reminder `failed_final` Audit Payload — Phase 3 Implementation

**Date:** 2026-08-16  
**Status:** Implemented, staged (not committed — Najdi owns git)  
**Recon:** `docs/najdi/audits/reminder-failed-final-audit-payload-audit.md`

---

## Summary

Enriched `reminder.failed_final` audit payload with `location_type`, `template`, `content_sid`, `failure_reason`, and `channel` without changing the job retry flow. Template metadata is resolved via a new non-throwing `resolveMetadata()` on `AppointmentReminderTemplateResolver`; `resolve()` delegates to it and retains the same throw-on-empty-SID behavior.

---

## Changes

### 1. Resolver — non-throwing metadata + single mapping source

| File | Change |
|---|---|
| `app/Domains/Appointments/Interface/Services/IAppointmentReminderTemplateResolver.php` | Added `resolveMetadata(AppointmentLocationType): AppointmentReminderTemplateData` |
| `app/Domains/Appointments/Services/AppointmentReminderTemplateResolver.php` | `resolveMetadata()` — same clinic/private `match`, returns DTO with empty `contentSid` when config missing; `resolve()` calls `resolveMetadata()` then throws `MessageDeliveryException` if SID empty |

### 2. Service — classification + enriched audit

| File | Change |
|---|---|
| `app/Domains/Appointments/Services/AppointmentReminderService.php` | Private `classifyFailureReason(Throwable): string`; `recordFinalFailure()` calls `resolveMetadata()` and appends five new payload keys after existing four |

**`classifyFailureReason()` rules:**

| Return value | Condition |
|---|---|
| `template_sid_not_configured` | `MessageDeliveryException` + message contains `content template SID is not configured` |
| `provider_rejected` | `MessageDeliveryException` + `getPrevious()` is `Twilio\Exceptions\TwilioException` (same class `WhatsAppChannel` wraps) |
| `delivery_failed` | Any other `MessageDeliveryException` |
| `unknown` | Non-`MessageDeliveryException` |

### 3. Tests

| File | Change |
|---|---|
| `tests/Feature/Domains/Appointments/AppointmentReminderTest.php` | Case 13: pinned `location_type` clinic; simulated channel failure wraps `TwilioException` for `provider_rejected`; asserts full `failed_final` payload. New case: missing private SID → 3 attempts → `template_sid_not_configured` payload |
| `tests/Unit/Domains/Appointments/Services/AppointmentReminderTemplateResolverTest.php` | Four `resolveMetadata()` cases (configured clinic/private, empty clinic/private); existing `resolve()` throw tests unchanged (regression) |

---

## New `reminder.failed_final` payload shape

Existing keys unchanged and first; new keys appended:

```php
[
    'appointment_id' => int,
    'attempts' => int,
    'exception_class' => string,
    'error' => string,              // LogRedactor-masked
    'location_type' => string,        // clinic | private
    'template' => string,             // theralink_appointment_reminder[_private]
    'content_sid' => ?string,         // HX… or null when config empty
    'failure_reason' => string,       // template_sid_not_configured | provider_rejected | delivery_failed | unknown
    'channel' => 'whatsapp',
]
```

### Observed in tests

**Provider rejection (clinic, configured SID, simulated Twilio wrap):**

```json
{
  "appointment_id": "<id>",
  "attempts": 3,
  "exception_class": "App\\Domains\\Automation\\Exceptions\\MessageDeliveryException",
  "error": "WhatsApp delivery failed: Simulated provider failure for +96170123456",
  "location_type": "clinic",
  "template": "theralink_appointment_reminder",
  "content_sid": "HXfea8bae2f376b88e6c789c5d7b207e7a",
  "failure_reason": "provider_rejected",
  "channel": "whatsapp"
}
```

**Missing private SID (resolver throws before channel send):**

```json
{
  "appointment_id": "<id>",
  "attempts": 3,
  "exception_class": "App\\Domains\\Automation\\Exceptions\\MessageDeliveryException",
  "error": "WhatsApp delivery failed: private appointment reminder content template SID is not configured.",
  "location_type": "private",
  "template": "theralink_appointment_reminder_private",
  "content_sid": null,
  "failure_reason": "template_sid_not_configured",
  "channel": "whatsapp"
}
```

---

## Test runs (Docker `myproject-app-1`)

Command (both runs, no `--parallel`):

```bash
php artisan test --colors=never \
  tests/Feature/Domains/Appointments/AppointmentReminderTest.php \
  tests/Unit/Domains/Appointments/Services/AppointmentReminderTemplateResolverTest.php
```

| Run | Pass | Fail | Skip | Assertions | Duration |
|---|---|---|---|---|---|
| 1 | 27 | 0 | 0 | 117 | 2.81s |
| 2 | 27 | 0 | 0 | 117 | 3.15s |

Breakdown: 16 feature (`AppointmentReminderTest`) + 11 unit (`AppointmentReminderTemplateResolverTest`).

No pre-existing failures observed; no bisect required.

Pint (`vendor/bin/pint --dirty`): 0 files changed.

---

## Staging groups (not committed)

1. Resolver + interface  
2. `AppointmentReminderService.php`  
3. Test files + this implementation doc  

---

## Explicitly not changed (per scope)

- `SendAppointmentReminderJob`, `WhatsAppChannel`, `IMessageChannel`, `MessageData`, `AppointmentReminderRepository`
- `reminder.sent` payload
- `failure_stage`, `recipient_kind`
- `ActivityLabels` / `ActivityDescriptionResolver`
- `attempt` vs `attempts` naming
- TheraLink-Project-Flows.md / PRD

---

## Stop gate

Implementation complete. Najdi to review staged changes, verify in staging (especially missing `TWILIO_WHATSAPP_APPOINTMENT_REMINDER_PRIVATE_TEMPLATE_SID` → `reminder.failed_final` row in System Activity / `audit_logs`), then commit when ready.
