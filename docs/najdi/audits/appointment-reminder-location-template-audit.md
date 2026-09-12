# Appointment Reminder: Clinic vs Private Template Selection — Recon

> **Historical — superseded:** This audit describes an earlier appointment/subscription reminder state (template variable counts, send timing, and resend suppression may differ from today). For the current integrated behavior, see [`reminder-flow-final-verification.md`](./reminder-flow-final-verification.md) (2026-09-11).

**Date:** 2026-08-16
**Status:** recon only — no code changes
**Stop gate:** Najdi review required before Phase 2

Approved Twilio WhatsApp Content Templates (same 3 variables: `{{1}}` patient/recipient name, `{{2}}` time, `{{3}}` therapist name):

| Friendly name | Location | Content SID |
|---|---|---|
| `theralink_appointment_reminder` | clinic | `HXfea8bae2f376b88e6c789c5d7b207e7a` |
| `theralink_appointment_reminder_private` | private | `HX9d4f143b8247ede750a24492396b45ab` |

Clinic copy includes “Please arrive 15 minutes early.” Private copy does not.

---

## Executive answer

The job never resolves a Content SID. `SendAppointmentReminderJob` is already thin and delegates to `SendAppointmentReminderAction` → `AppointmentReminderService::send()`. **The SID is chosen in the service**, hardcoded to one config key:

`config('services.twilio.whatsapp_appointment_reminder_template')`

That key is the clinic template. `location_type` is a real, defaulted, enum-cast column on `AppointmentSchedule`, loaded on the same `find()` used at send time — it is available and not lazy-loaded. Existing rows created before the Clinic/Private toggle were backfilled by the migration default `'clinic'`. No data migration is required.

The location → SID decision belongs in the **Application / Services** layer (a small resolver injected into `AppointmentReminderService`), not in the Job and not in `WhatsAppChannel`.

`reminder.sent` records a hardcoded template **name** (`theralink_appointment_reminder`) and does **not** record the SID or `location_type`. That is an audit gap.

---

## 1. Current reminder send path and SID resolution

### Call chain (verified)

```
SendAppointmentReminderJob::handle()
  → SendAppointmentReminderAction::execute($appointmentId, $jobId, $attempt)
    → AppointmentReminderService::send(...)
      → IAppointmentReminderRecipientResolver::resolve($appointment)
      → IMessageChannel::send(MessageData { contentSid, variables })
        → WhatsAppChannel::send()   // Twilio messages->create(contentSid, contentVariables)
```

### Job — does not resolve SID

`app/Domains/Appointments/Jobs/SendAppointmentReminderJob.php`

- Constructor stores `appointmentId` + `jobId` only (lines 37–40).
- `handle()` calls `$sendAction->execute(...)` (lines 42–49). On failure it retries / records final failure. No config read, no `MessageData`, no `location_type`.

This already matches the original design: the job owns retry mechanics only (`docs/[12] najdi/audits/appointment-reminder-design.md` §7).

### Action — pass-through

`app/Domains/Appointments/Actions/SendAppointmentReminderAction.php` lines 15–18:

```php
public function execute(int $appointmentId, string $jobId, int $attempt): void
{
    $this->service->send($appointmentId, $jobId, $attempt);
}
```

### Service — this is where the SID is resolved today

`app/Domains/Appointments/Services/AppointmentReminderService.php` `send()` lines 167–205.

1. Load the row: `$this->repository->findForExecution($appointmentId)` (line 169).
2. Guard status / patient / token / already-sent (lines 171–177).
3. Resolve recipient (line 179).
4. Build `MessageData` and pass the SID (lines 196–205):

```php
$this->messageChannel->send(new MessageData(
    to: $recipient->phone,
    body: '',
    variables: [
        '1' => $recipient->recipientName,
        '2' => Carbon::parse((string) $appointment->time)->format('g:i A'),
        '3' => $therapistName !== '' ? $therapistName : 'Therapist',
    ],
    contentSid: trim((string) config('services.twilio.whatsapp_appointment_reminder_template')),
));
```

**Exact config key in use:** `services.twilio.whatsapp_appointment_reminder_template`

There is no branch on `$appointment->location_type`. Private appointments currently receive the clinic template (including the 15-minute-early sentence).

Variables are already location-agnostic (`'1'`, `'2'`, `'3'`) and do not need to change.

### Channel — transport only; SID is an input

`app/Domains/Automation/DTO/MessageData.php` line 13: `public ?string $contentSid = null`.

`app/Domains/Automation/Interface/Channels/IMessageChannel.php` line 11: `public function send(MessageData $data): void;` — no SID of its own.

`app/Domains/Automation/Channels/WhatsAppChannel.php` lines 36–47:

```php
$contentSid = trim($data->contentSid ?? (string) config('services.twilio.whatsapp_activation_template'));

if ($contentSid === '') {
    throw new MessageDeliveryException(
        'WhatsApp delivery failed: content template SID is not configured.',
    );
}

$this->resolveClient()->messages->create($toWhatsapp, [
    'from' => $fromWhatsapp,
    'contentSid' => $contentSid,
    'contentVariables' => json_encode($variables, JSON_THROW_ON_ERROR),
]);
```

`contentSid` is passed in. The only channel-side fallback is: if `contentSid` is **null**, use `services.twilio.whatsapp_activation_template`. Empty string does **not** fall through (`??` is null-only) and throws. The reminder service always passes a string from config, so the activation-template fallback is not used on this path.

**Do not put location branching in `WhatsAppChannel`.** It is shared by OTP, activation, login-ready, lockout, and subscription-expiry sends.

### Repository load at send time

`AppointmentReminderRepository::findForExecution()` (`app/Domains/Appointments/Repositories/AppointmentReminderRepository.php` lines 16–21):

```php
return AppointmentSchedule::query()
    ->with(['therapist', 'patient.user'])
    ->find($appointmentId);
```

This is a full-row `find()`. `location_type` is a column on `appointment_schedules`, not a relation. It is hydrated on the model instance before `send()` builds `MessageData`. No extra `with()`, no lazy load, no extra query.

---

## 2. `AppointmentSchedule.location_type`

### Enum

`app/Domains/Appointments/Enums/AppointmentLocationType.php`

| Case | Value | Label |
|---|---|---|
| `Clinic` | `clinic` | Clinic |
| `Private` | `private` | Private |

Backed string enum. `values()` / `options()` exist for validation/UI. No third case.

### Model

`app/Domains/Appointments/Models/AppointmentSchedule.php`

- Fillable: `'location_type'` (line 41).
- Cast: `'location_type' => AppointmentLocationType::class` (line 54).

Access at send time is `$appointment->location_type` → `AppointmentLocationType` enum instance.

### Database

`database/migrations/2026_07_27_000003_add_location_type_to_appointment_schedules_table.php` lines 13–15:

```php
$table->string('location_type')->default('clinic')->after('type');
```

Laravel `string()` is **NOT NULL** unless `->nullable()` is used. Default `'clinic'`. PHP enum is the constraint; the column is a plain string (same pattern as `type` / `status`).

The original create migration (`2026_04_29_000033_create_appointment_schedules_table.php`) did not have this column. Adding a NOT NULL column with a default fills existing rows with `'clinic'` at migrate time. **No backfill migration is needed** for historical rows.

Confirmed by unit test `it('defaults location_type to clinic when not supplied')` in `tests/Unit/Domains/Appointments/Models/AppointmentScheduleModelTest.php` (lines 132–151).

### Is it reliably set on the instance the job uses?

| Path | How `location_type` is set | Risk |
|---|---|---|
| `AppointmentService::create()` | Required `CreateAppointmentData::$locationType` (non-nullable enum); persisted as `$data->locationType->value` | None |
| `AppointmentService::update()` | Required `UpdateAppointmentData::$locationType`; always written | None |
| Factory | Always set; random clinic/private, plus `clinic()` / `private()` states | Tests that send without pinning location will flake after branching (see §5) |
| Direct `AppointmentSchedule::create()` omitting the field | DB default `'clinic'` | Covered by model test |
| Raw repository `create()` omitting the key | Same DB default | Unlikely; service always passes it |
| Invalid string in DB | Eloquent backed-enum cast throws `ValueError` on attribute access | Only if data is corrupted; not a null case |

`location_type` is **not null** for production rows that went through the migration. PHP null would only appear if the column were nullable (it is not) or if someone unset the attribute in memory (the send path does not).

**Send-time vs arm-time:** template SID is resolved at **send**, not at arm. A location change that does not change date/time does **not** re-arm the job (`AppointmentReminderTest`: “preserves reminder state when an edit does not change date or time”). That is the correct behavior for this feature: the delayed job loads the row fresh and will use whatever `location_type` is current at `start − 24h`. No extra invalidate-on-location-change is required for SID selection.

---

## 3. Recommended DDD layer for location → SID

Architecture: Actions → Services → Repositories. Cross-domain transport stays in Automation.

| Layer | Verdict |
|---|---|
| `SendAppointmentReminderJob` | **No.** Already correctly thin. Design forbids constructing template data here. |
| `WhatsAppChannel` / `IMessageChannel` | **No.** Shared transport. Must keep receiving `MessageData.contentSid`. |
| Repository | **No.** Query only. |
| `AppointmentLocationType` enum method that calls `config()` | **No.** Enums/VOs must not take Laravel dependencies. |
| `AppointmentReminderService::send()` inline `match` | Acceptable but mixes lifecycle with config mapping. |
| **Small Application Service resolver** | **Yes — recommended.** |

### Recommended owner

Mirror the existing recipient split:

- `IAppointmentReminderRecipientResolver` + `AppointmentReminderRecipientResolver` already own “who gets the message.”
- Add `IAppointmentReminderTemplateResolver` + `AppointmentReminderTemplateResolver` to own “which Content SID / friendly name.”

`AppointmentReminderService::send()` would call the resolver with `$appointment->location_type` (or the appointment), then pass `contentSid` into `MessageData` and the friendly name (+ SID, location) into `reminder.sent`.

Bind in `AppointmentServiceProvider` next to the recipient resolver (`app/Providers/AppointmentServiceProvider.php` lines 31–34).

A Support class like `ActivationWhatsAppVariables` is the wrong analog: that helper is a single-SID config read with no domain branch. `AppointmentScheduleStatusResolver` is pure (no `config()`). Template selection needs config + the location enum, so it belongs in Services.

Actions stay one-method pass-throughs. No new Action.

Suggested resolver return (readonly DTO, no methods), so audit and send share one decision:

- `contentSid: string`
- `templateName: string` (`theralink_appointment_reminder` \| `theralink_appointment_reminder_private`)
- optionally `locationType: AppointmentLocationType`

Empty SID after `trim()` should throw (or let `WhatsAppChannel` throw `MessageDeliveryException`) rather than silently sending the clinic copy to a private visit.

---

## 4. `config/services.php` Twilio key convention

Current `twilio` block (`config/services.php` lines 38–55):

```php
'twilio' => [
    'sid' => env('TWILIO_ACCOUNT_SID'),
    'token' => env('TWILIO_AUTH_TOKEN'),
    'from' => env('TWILIO_FROM_NUMBER'),
    'whatsapp_from' => env('TWILIO_WHATSAPP_FROM', 'whatsapp:+14155238886'),
    'whatsapp_activation_template' => env('TWILIO_WHATSAPP_ACTIVATION_TEMPLATE_SID'),
    'whatsapp_login_ready_template' => env('TWILIO_WHATSAPP_LOGIN_READY_TEMPLATE_SID', ''),
    'whatsapp_otp_template' => env('TWILIO_WHATSAPP_OTP_TEMPLATE_SID'),
    'whatsapp_account_locked_template' => env('TWILIO_WHATSAPP_ACCOUNT_LOCKED_TEMPLATE_SID', ''),
    'whatsapp_appointment_reminder_template' => env(
        'TWILIO_WHATSAPP_APPOINTMENT_REMINDER_TEMPLATE_SID',
        '',
    ),
    'whatsapp_subscription_expiry_template' => env(
        'TWILIO_WHATSAPP_SUBSCRIPTION_EXPIRY_TEMPLATE_SID',
        '',
    ),
],
```

Pattern: config key `whatsapp_{purpose}_template` → env `TWILIO_WHATSAPP_{PURPOSE}_TEMPLATE_SID`, empty-string default on the later keys.

`.env.example` (and `env/.env.example`) line 132–133:

```
# theralink_appointment_reminder — {{1}} recipient, {{2}} time, {{3}} therapist
TWILIO_WHATSAPP_APPOINTMENT_REMINDER_TEMPLATE_SID=
```

### Proposed keys

Keep the existing clinic key (already in production env, tests, and docs). Add a sibling for private. Do **not** rename the clinic env var — that would be a breaking deploy-time secret change for no product gain.

| Role | Config key | Env var | SID |
|---|---|---|---|
| Clinic (existing) | `services.twilio.whatsapp_appointment_reminder_template` | `TWILIO_WHATSAPP_APPOINTMENT_REMINDER_TEMPLATE_SID` | `HXfea8bae2f376b88e6c789c5d7b207e7a` |
| Private (new) | `services.twilio.whatsapp_appointment_reminder_private_template` | `TWILIO_WHATSAPP_APPOINTMENT_REMINDER_PRIVATE_TEMPLATE_SID` | `HX9d4f143b8247ede750a24492396b45ab` |

Proposed `config/services.php` addition (same shape as the existing reminder key):

```php
'whatsapp_appointment_reminder_private_template' => env(
    'TWILIO_WHATSAPP_APPOINTMENT_REMINDER_PRIVATE_TEMPLATE_SID',
    '',
),
```

Rejected alternative: rename clinic to `whatsapp_appointment_reminder_clinic_template` / `TWILIO_WHATSAPP_APPOINTMENT_REMINDER_CLINIC_TEMPLATE_SID` for symmetry. Cleaner names, but requires dual-read/alias or a coordinated secret rename. Not worth it unless Najdi wants the break.

---

## 5. Existing tests

File: `tests/Feature/Domains/Appointments/AppointmentReminderTest.php`

**14 `it()` cases** (matches memory). Coverage map:

| # | Test | Touches SID / variables / `reminder.sent`? |
|---|---|---|
| 1 | arms a matching delayed reminder… | No (arm only) |
| 2 | treats exactly 24 hours as eligible | No |
| 3 | does not arm … less than 24 hours | No |
| 4 | never arms … walk-in | No |
| 5 | invalidates … after reschedule | No |
| 6 | invalidates … rescheduled to < 24h | No |
| 7 | preserves reminder state when an edit does not change date or time | Indirect: location-only edits already do not re-arm |
| 8 | invalidates on complete/cancel/no-show/delete | No |
| 9 | re-arms restored … | No |
| 10 | resolves the guardian from this exact patient relationship | Recipient only |
| 11 | **sends approved variables and marks success so replay cannot duplicate delivery** | **Yes — the SID/variables/`reminder.sent` case** |
| 12 | skips without retry when no … contact | No SID |
| 13 | releases at 60 and 300 … | Delivery failure, not SID |
| 14 | can succeed after a transient released attempt | Asserts a send happened, not which SID |

`beforeEach` (lines 116–126) sets only:

```php
'services.twilio.whatsapp_appointment_reminder_template' => 'HXfea8bae2f376b88e6c789c5d7b207e7a',
```

Case 11 (lines 356–381) asserts:

- `contentSid === 'HXfea8bae2f376b88e6c789c5d7b207e7a'`
- variables `'1'/'2'/'3'` = Rana Saleh / 2:30 PM / Maya Haddad
- `reminder.sent` count === 1
- **does not** inspect `new_values.template`

`reminderAppointment()` uses the factory, which **randomizes** `location_type`. That is harmless today because every send uses the clinic SID. After branching, case 11 (and case 14) will flake unless those fixtures pin `location_type`.

`reminderCreateData()` already hardcodes `AppointmentLocationType::Clinic` — create/arm tests stay stable.

Related file (arm gating only, not SID): `tests/Feature/Domains/Subscriptions/AutomationFeatureGatingTest.php` also stubs the clinic config key (line 41). No change required unless that file later asserts `contentSid`.

### What to update vs net-new (Phase 2)

**Update**

- `AppointmentReminderTest` `beforeEach`: also stub `services.twilio.whatsapp_appointment_reminder_private_template` => `HX9d4f143b8247ede750a24492396b45ab`.
- Case 11: pin `location_type => clinic` (or factory `->clinic()`) so the existing SID assertion stays deterministic.
- Optionally assert `reminder.sent` payload `template` / `content_sid` / `location_type` once those fields exist.

**Net-new**

- Send path with `location_type = private` → SID `HX9d4f143b8247ede750a24492396b45ab`, template name `theralink_appointment_reminder_private`.
- Unit tests for the template resolver (clinic / private / empty SID).
- Variables unchanged for both locations (one assertion is enough).

---

## 6. Audit logging gap

`AppointmentReminderService::send()` after `markSentIfCurrent` (lines 216–228):

```php
$this->auditLogService->log(
    'reminder.sent',
    $appointment,
    null,
    [],
    [
        'appointment_id' => $appointmentId,
        'channel' => 'whatsapp',
        'recipient_kind' => $recipient->recipientKind,
        'attempt' => $attempt,
        'template' => 'theralink_appointment_reminder',
    ],
);
```

Stored on `audit_logs.new_values` via `AuditLogService::log()`.

| Field | Today | Gap |
|---|---|---|
| `template` | Hardcoded friendly name of the **clinic** template | Will lie for private sends unless updated |
| Content SID | Not recorded | Support cannot see which HX* was used |
| `location_type` | Not recorded | Cannot confirm the branch from the audit row |

`ActivityLabels` has no `reminder.*` entries (`app/Domains/System_Loggings/Support/ActivityLabels.php`); admin UI falls back to `Str::headline`. Optional polish, not required for SID selection.

`reminder.failed_final` also does not record template/SID. Lower priority (failure may happen before SID is the interesting bit), but worth adding the chosen SID if the resolver already ran.

**Phase 2 audit payload recommendation** (non-sensitive; no names/phones):

```php
'template' => $resolved->templateName,          // theralink_appointment_reminder[_private]
'content_sid' => $resolved->contentSid,         // HX…
'location_type' => $appointment->location_type->value,  // clinic | private
```

Keep existing keys `appointment_id`, `channel`, `recipient_kind`, `attempt`.

---

## Risk flags

| Flag | Severity | Notes |
|---|---|---|
| Private appointments currently get the clinic copy | Product | Current behavior; this is the reason for Phase 2. |
| Null `location_type` on existing rows | **None** | NOT NULL + default `'clinic'`; migration backfilled. No backfill job. |
| Invalid enum value | Low | Cast throws; treat as delivery failure / retry. |
| Production env missing new private SID | **High for private sends** | Empty SID → `MessageDeliveryException` → 3 retries → `reminder.failed_final`. Clinic sends unaffected. **Must set `TWILIO_WHATSAPP_APPOINTMENT_REMINDER_PRIVATE_TEMPLATE_SID` in the same deploy.** Do not silently fall back to clinic (wrong copy). |
| WhatsAppChannel null-SID → activation template | Low on this path | Reminder always passes a string. Resolver must pass the resolved SID, never `null`. |
| Factory-randomized `location_type` in reminder tests | Test | Case 11 will flake after branching unless pinned. |
| Location change after arm, before send | None (desired) | SID is chosen at send from the fresh row. |
| Renaming the existing clinic env var | Avoid | Keep `TWILIO_WHATSAPP_APPOINTMENT_REMINDER_TEMPLATE_SID`. |

---

## Proposed Phase 2 scope (files only)

Touch list. No implementation in this recon.

**Must**

- `config/services.php` — add `whatsapp_appointment_reminder_private_template`
- `.env.example` and `env/.env.example` — add `TWILIO_WHATSAPP_APPOINTMENT_REMINDER_PRIVATE_TEMPLATE_SID=` with a comment naming `theralink_appointment_reminder_private`
- `app/Domains/Appointments/Interface/Services/IAppointmentReminderTemplateResolver.php` (new)
- `app/Domains/Appointments/Services/AppointmentReminderTemplateResolver.php` (new)
- `app/Domains/Appointments/DTO/AppointmentReminderTemplateData.php` (new, readonly)
- `app/Providers/AppointmentServiceProvider.php` — bind the interface
- `app/Domains/Appointments/Services/AppointmentReminderService.php` — use resolver for `contentSid` + `reminder.sent` payload
- `tests/Feature/Domains/Appointments/AppointmentReminderTest.php` — stub both keys; pin clinic on existing send test; add private-location send case; assert audit payload
- `tests/Unit/Domains/Appointments/Services/AppointmentReminderTemplateResolverTest.php` (new)

**Ops (same deploy, not app code)**

- Production / staging secret: `TWILIO_WHATSAPP_APPOINTMENT_REMINDER_PRIVATE_TEMPLATE_SID=HX9d4f143b8247ede750a24492396b45ab`

**Do not touch**

- `SendAppointmentReminderJob`
- `WhatsAppChannel` / `IMessageChannel` / `MessageData` (already accepts `contentSid`)
- `AppointmentReminderRepository` / `findForExecution` (column already loaded)
- `AppointmentLocationType` enum (no `config()`)
- New migration / backfill
- Recipient resolver, arm/invalidate lifecycle, variable formatting

**Optional (out of SID-selection MVP unless Najdi includes them)**

- `ActivityLabels` entries for `reminder.sent` / other `reminder.*`
- `reminder.failed_final` SID field
- Docs in `TheraLink-Project-Flows.md` / appointment-reminder design (post-implement)

---

## Stop

Recon complete. No code was modified except this audit file. Waiting for Najdi go-ahead before Phase 2.
