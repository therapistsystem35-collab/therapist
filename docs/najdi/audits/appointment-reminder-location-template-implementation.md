# Appointment Reminder: Clinic vs Private Template Selection — Implementation

> **Historical — superseded:** This audit describes an earlier appointment/subscription reminder state (template variable counts, send timing, and resend suppression may differ from today). For the current integrated behavior, see [`reminder-flow-final-verification.md`](./reminder-flow-final-verification.md) (2026-09-11).

**Date:** 2026-08-16
**Status:** Phase 2 implemented, not committed (Najdi owns git)
**Recon:** `docs/najdi/audits/appointment-reminder-location-template-audit.md`

Clinic template `theralink_appointment_reminder` SID `HXfea8bae2f376b88e6c789c5d7b207e7a` is unchanged.
Private template `theralink_appointment_reminder_private` SID `HX9d4f143b8247ede750a24492396b45ab` is now selected when `AppointmentSchedule.location_type` is `private`.

No Job, Channel, UI, Filament, or Livewire files were modified.

---

## What changed

### 1. Config + env examples

`config/services.php` — sibling key added; existing clinic key untouched:

```php
'whatsapp_appointment_reminder_private_template' => env(
    'TWILIO_WHATSAPP_APPOINTMENT_REMINDER_PRIVATE_TEMPLATE_SID',
    '',
),
```

`.env.example` and `env/.env.example`:

```
# theralink_appointment_reminder_private — {{1}} recipient, {{2}} time, {{3}} therapist
TWILIO_WHATSAPP_APPOINTMENT_REMINDER_PRIVATE_TEMPLATE_SID=
```

### 2. DTO + resolver + binding

| File | Role |
|---|---|
| `app/Domains/Appointments/DTO/AppointmentReminderTemplateData.php` | readonly DTO: `contentSid`, `templateName`, `locationType` |
| `app/Domains/Appointments/Interface/Services/IAppointmentReminderTemplateResolver.php` | `resolve(AppointmentLocationType): AppointmentReminderTemplateData` |
| `app/Domains/Appointments/Services/AppointmentReminderTemplateResolver.php` | `match` clinic/private → config key + friendly name; empty SID throws `MessageDeliveryException` |
| `app/Providers/AppointmentServiceProvider.php` | `bind(IAppointmentReminderTemplateResolver, AppointmentReminderTemplateResolver)` next to the recipient resolver |

Empty/blank SID after `trim()` throws `App\Domains\Automation\Exceptions\MessageDeliveryException` naming the location (`clinic` or `private`). There is no clinic↔private fallback.

### 3. Service wiring + audit

`AppointmentReminderService` constructor now injects `IAppointmentReminderTemplateResolver` (same DI style as the recipient resolver).

`send()` replaces the inline `config('services.twilio.whatsapp_appointment_reminder_template')` read with:

```php
$template = $this->templateResolver->resolve($appointment->location_type);
```

`MessageData.contentSid` is `$template->contentSid`. Variables `'1'`/`'2'`/`'3'`, arm/invalidate, and recipient resolution are unchanged.

`reminder.sent` `new_values` now includes:

- existing: `appointment_id`, `channel`, `recipient_kind`, `attempt`
- new: `template` (from resolver, no longer hardcoded), `content_sid`, `location_type`

### 4. Tests

`AppointmentReminderTest` `beforeEach` stubs both SIDs. Case 11 pins `location_type` to clinic and asserts the clinic audit payload. New case: private location → private SID + private audit payload.

`AppointmentReminderTemplateResolverTest` covers clinic, private, empty, and blank config for both branches, plus no clinic fallback when private SID is missing.

---

## Explicitly not touched

- `SendAppointmentReminderJob`
- `WhatsAppChannel` / `IMessageChannel` / `MessageData`
- `AppointmentReminderRepository`
- `AppointmentLocationType` enum
- `AppointmentReminderRecipientResolver`
- `tests/Feature/Domains/Subscriptions/AutomationFeatureGatingTest.php`
- ActivityLabels, `reminder.failed_final` SID, Project-Flows / PRD docs
- Any Filament / Livewire / Blade UI

---

## Test runs (Docker, no `--parallel`)

Command (both runs, consecutive):

```bash
docker compose -f docker-compose.yml -f docker-compose.local.yml exec -T app sh -lc \
  'COLUMNS=300 php artisan test --colors=never tests/Feature/Domains/Appointments/AppointmentReminderTest.php tests/Unit/Domains/Appointments/Services/AppointmentReminderTemplateResolverTest.php'
```

Container: `myproject-app-1` (local compose, healthy).

| Run | Passed | Failed | Skipped | Assertions | Duration | Exit |
|---|---|---|---|---|---|---|
| 1 | 22 | 0 | 0 | 87 | 3.27s | 0 |
| 2 | 22 | 0 | 0 | 87 | 2.85s | 0 |

Breakdown (identical both runs):

- `AppointmentReminderTest`: 15 passed (14 original + 1 new private SID case)
- `AppointmentReminderTemplateResolverTest`: 7 passed

No pre-existing failures appeared in this scoped suite. `AutomationFeatureGatingTest` was not run (out of scope; it stubs the clinic key only and does not assert `contentSid`).

Pint was run on the changed PHP files inside the same container. It reordered imports in `AppointmentReminderService.php` and `AppointmentReminderTest.php` only.

---

## Ops (same deploy, not done here)

Set staging/production:

```
TWILIO_WHATSAPP_APPOINTMENT_REMINDER_PRIVATE_TEMPLATE_SID=HX9d4f143b8247ede750a24492396b45ab
```

If this env var is missing, private-location reminders throw `MessageDeliveryException`, retry 3 times, then `reminder.failed_final`. Clinic reminders keep using `TWILIO_WHATSAPP_APPOINTMENT_REMINDER_TEMPLATE_SID`.

---

## Git

No commit, no push, no stage. Logical groups for Najdi if committing:

1. config + `.env.example` + `env/.env.example`
2. DTO + interface + resolver + `AppointmentServiceProvider`
3. `AppointmentReminderService` wiring + `reminder.sent` payload
4. feature + unit tests

Unrelated dirty files in this workspace (docker, `.env.production.example` whitespace, `pain_image.png`, etc.) were not part of this change and should not be included.
