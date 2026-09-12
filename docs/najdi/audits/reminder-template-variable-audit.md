# Appointment reminder template variable audit (read-only recon)

> **Historical — superseded:** This audit describes an earlier appointment/subscription reminder state (template variable counts, send timing, and resend suppression may differ from today). For the current integrated behavior, see [`reminder-flow-final-verification.md`](./reminder-flow-final-verification.md) (2026-09-11).

**Date:** 2026-09-11  
**Scope:** Variable count, order, content, date formatting, callback phone sources, Physio preview, sanitizer behavior, test inventory, and codebase assumptions. No code changes. SID/env config out of scope (manual production swap later).

**Incoming Twilio contract (Najdi-provided, for diff only):**

| Template | New count | Mapping |
|----------|-----------|---------|
| Clinic | 6 | `1` patient name, `2` appointment **date**, `3` appointment **time**, `4` therapist name, `5` clinic location, `6` callback phone |
| Private | 5 | `1` patient name, `2` appointment **date**, `3` appointment **time**, `4` therapist name, `5` callback phone (no location) |

New template bodies use “on {{2}} at {{3}}” (English) and “يوم {{2}} الساعة {{3}}” (Arabic), i.e. `{{2}}` is an explicit date, not relative wording like “tomorrow”.

---

## 1. Current variable assembly (send path)

**Resolver:** `AppointmentReminderTemplateResolver` selects clinic vs private **Content SID and friendly name only**. It does **not** build content variables.

```27:44:app/Domains/Appointments/Services/AppointmentReminderTemplateResolver.php
    public function resolveMetadata(AppointmentLocationType $locationType): AppointmentReminderTemplateData
    {
        [$configKey, $templateName] = match ($locationType) {
            AppointmentLocationType::Clinic => [
                'services.twilio.whatsapp_appointment_reminder_template',
                'theralink_appointment_reminder',
            ],
            AppointmentLocationType::Private => [
                'services.twilio.whatsapp_appointment_reminder_private_template',
                'theralink_appointment_reminder_private',
            ],
        };

        return new AppointmentReminderTemplateData(
            contentSid: trim((string) config($configKey)),
            templateName: $templateName,
            locationType: $locationType,
        );
    }
```

**Single builder:** `AppointmentReminderService::buildReminderVariables()` (called from `send()` after template resolution).

```310:318:app/Domains/Appointments/Services/AppointmentReminderService.php
        $template = $this->templateResolver->resolve($appointment->location_type);
        $variables = $this->buildReminderVariables($appointment, $recipient->recipientName);

        $this->messageChannel->send(new MessageData(
            to: $recipient->phone,
            body: '',
            variables: $variables,
            contentSid: $template->contentSid,
        ));
```

### Clinic (`location_type === Clinic`) — **5 variables today**

| Key | Source | Notes |
|-----|--------|--------|
| `1` | `$recipientName` | From `IAppointmentReminderRecipientResolver` at send time |
| `2` | `Carbon::parse((string) $appointment->time)->format('g:i A')` | **Time only**, not appointment date |
| `3` | `therapistProfile->reminderDisplayName()` or `therapist->fullName()` or `'Therapist'` | |
| `4` | `formatClinicLocationVariable($location)` → `TherapistLocation::formattedReminderLocationLine()` or `'Clinic location'` | Location from linked `therapist_location_id`, else default location for therapist |
| `5` | `formatClinicContactPhoneVariable($location, $appointment)` | Location `phone`, else therapist `users.phone`, else `'Contact your clinic'` |

```615:638:app/Domains/Appointments/Services/AppointmentReminderService.php
    private function buildReminderVariables(AppointmentSchedule $appointment, string $recipientName): array
    {
        $therapistName = $appointment->therapist?->therapistProfile?->reminderDisplayName()
            ?? (trim((string) $appointment->therapist?->fullName()) ?: 'Therapist');

        $variables = [
            '1' => $recipientName,
            '2' => Carbon::parse((string) $appointment->time)->format('g:i A'),
            '3' => (string) ($therapistName !== '' ? $therapistName : 'Therapist'),
        ];

        if ($appointment->location_type !== AppointmentLocationType::Clinic) {
            $variables['4'] = $this->formatClinicContactPhoneVariable(null, $appointment);

            return $this->sanitizeReminderVariables($variables, clinic: false);
        }

        $location = $this->resolveClinicLocation($appointment);
        $locationLine = $this->formatClinicLocationVariable($location);

        $variables['4'] = (string) ($locationLine !== '' ? $locationLine : 'Clinic location');
        $variables['5'] = $this->formatClinicContactPhoneVariable($location, $appointment);

        return $this->sanitizeReminderVariables($variables, clinic: true);
    }
```

Location line formatting:

```43:56:app/Domains/Therapists/Models/TherapistLocation.php
    public function formattedReminderLocationLine(): string
    {
        $address = trim((string) ($this->address ?? ''));
        $name = trim((string) $this->name);
        $mapsUrl = trim((string) ($this->maps_url ?? ''));

        $primary = $address !== '' ? $address : $name;

        if ($mapsUrl !== '') {
            return $primary !== '' ? $primary.' — '.$mapsUrl : $mapsUrl;
        }

        return $primary !== '' ? $primary : 'Clinic location';
    }
```

Callback phone resolution (clinic variable `5` / private variable `4` today):

```694:713:app/Domains/Appointments/Services/AppointmentReminderService.php
    private function formatClinicContactPhoneVariable(
        ?TherapistLocation $location,
        AppointmentSchedule $appointment,
    ): string {
        if ($location !== null) {
            $locationPhone = trim((string) ($location->phone ?? ''));

            if ($locationPhone !== '') {
                return $locationPhone;
            }
        }

        $therapistPhone = trim((string) ($appointment->therapist?->phone ?? ''));

        if ($therapistPhone !== '') {
            return $therapistPhone;
        }

        return 'Contact your clinic';
    }
```

### Private — **4 variables today**

Same base keys `1`–`3` as clinic. Key `4` is **only** the callback phone chain above (no location key).

### Documented contract in repo (matches current code, not incoming Twilio)

```135:138:.env.example
# theralink_appointment_reminder — {{1}} recipient, {{2}} time, {{3}} therapist, {{4}} location, {{5}} contact phone
TWILIO_WHATSAPP_APPOINTMENT_REMINDER_TEMPLATE_SID=
# theralink_appointment_reminder_private — {{1}} recipient, {{2}} time, {{3}} therapist, {{4}} contact phone
TWILIO_WHATSAPP_APPOINTMENT_REMINDER_PRIVATE_TEMPLATE_SID=
```

### Diff vs incoming Twilio mapping (informational)

Incoming templates **insert a date at `{{2}}`**, move time to `{{3}}`, therapist to `{{4}}`, and shift location/phone. That is not only “+1 variable”; **semantic indices `2`–`5`/`6` all change** relative to today’s payload.

| Slot | Current clinic | Incoming clinic |
|------|----------------|-----------------|
| `2` | Time (`g:i A`) | Date |
| `3` | Therapist | Time |
| `4` | Location | Therapist |
| `5` | Callback phone | Location |
| `6` | — | Callback phone |

| Slot | Current private | Incoming private |
|------|-----------------|------------------|
| `2` | Time | Date |
| `3` | Therapist | Time |
| `4` | Callback phone | Therapist |
| `5` | — | Callback phone |

---

## 2. Date variable (`{{2}}` in new templates)

**Send path:** Appointment **date is not passed** in content variables today. `$appointment->date` is used elsewhere in `AppointmentReminderService` (arming/skip windows, audit `appointment_start`), but **`buildReminderVariables()` never formats `date`**.

**What currently occupies Twilio `{{2}}` in code and docs:** appointment **time** only:

```622:622:app/Domains/Appointments/Services/AppointmentReminderService.php
            '2' => Carbon::parse((string) $appointment->time)->format('g:i A'),
```

**Format string:** `g:i A` (12-hour, no leading zero on hour, AM/PM), e.g. `2:30 PM` in tests (`tests/Feature/Domains/Appointments/AppointmentReminderTest.php` default appointment time `14:30:00`).

**No relative date wording in send path:** There is no `tomorrow`, `today`, `diffForHumans`, or similar in `buildReminderVariables()` or related reminder send code.

**Empty-slot fallback for key `2`:** sanitizer fallback is the literal `'soon'` (not a date):

```649:655:app/Domains/Appointments/Services/AppointmentReminderService.php
        $fallbacks = [
            '1' => 'Patient',
            '2' => 'soon',
            '3' => 'Therapist',
            '4' => $clinic ? 'Clinic location' : 'Contact your clinic',
            '5' => 'Contact your clinic',
        ];
```

**Audit field `content_variable_2`:** stores whatever is in `$variables['2']` (today: time string):

```342:344:app/Domains/Appointments/Services/AppointmentReminderService.php
                'appointment_start' => $this->startAt($appointment)->toIso8601String(),
                'content_variable_2' => $variables['2'],
                'content_variables' => $this->auditReminderContentVariables($variables),
```

**Physio preview (not send path):** hardcoded relative **prose** “tomorrow” / Arabic “غدًا”, with literal `x` placeholders for name/time — see §5.

---

## 3. Date format conventions elsewhere (patient/therapist-facing)

No single global “WhatsApp date” helper exists. Patterns observed:

| Area | File / context | Format | Example shape |
|------|----------------|--------|----------------|
| Physio appointment detail (modal/calendar payload) | `AppointmentDetailPayload.php` | `Y-m-d` (machine), `D, M d` (label), `g:i A` (time) | `Fri, Aug 01` + `2:30 PM` |
| FullCalendar month agenda | `resources/js/filament/appointments-calendar.js` | `Intl`/FC: weekday + long month + day + year | `Friday, August 1, 2026` |
| Patient portal cases/sessions | `case-detail.blade.php`, `therapist-detail.blade.php` | `M d, Y` / `M j, Y` | `Aug 01, 2026` |
| Patient search / DOB display | `PatientSearchService.php` | `M d, Y` | |
| Medical history display | `PatientMedicalHistory.php` | `d M Y` | `01 Aug 2026` |
| Physio PDF day export | `ExportAppointmentsDayPdfAction.php` | `l, F j, Y` | `Friday, August 1, 2026` |
| Physio PDF month export | `ExportAppointmentsMonthPdfAction.php` | `l, M d Y` per day header | |
| Subscription in-app notifications | `CheckSubscriptionExpiryCommand.php` | `Y-m-d` embedded in English sentences | `2026-09-12` |
| Subscription UI labels | `Subscription.php`, `SubscriptionRenewalGate.php`, etc. | `M j, Y` | |
| Income / analytics chart buckets | various | `M d`, `M j, Y`, `M Y` | |
| App timezone | `config/app.php` | `Asia/Beirut` | affects `Carbon` parsing/formatting |

**Not found as a dominant patient-facing pattern:** `d/m/Y` or `m/d/Y` in the grep sample above for appointment/reminder-adjacent UI.

**Time convention aligned with reminders today:** `g:i A` in `AppointmentDetailPayload` matches reminder variable `2`.

---

## 4. Phone fields that could feed callback / contact variables

| Field | Storage | Used today for reminder callback? | Other notes |
|-------|---------|-----------------------------------|-------------|
| `therapist_locations.phone` | `therapist_locations.phone` (nullable string) | **Yes** — first choice when clinic location resolved | Backfill migration copied therapist `users.phone` into default location (`2026_08_30_000005_backfill_therapist_locations_table.php`) |
| Therapist account phone | `users.phone` (nullable, unique) | **Yes** — fallback in `formatClinicContactPhoneVariable()` | `TherapistProfile::phone()` delegates to `user?->phone` |
| Preview-only phone | `Settings` → `formPreviewLocation.phone` | **No** (preview UI only) | Saved back to selected `TherapistLocation` via location save action |
| Patient / recipient phone | `users.phone` on patient (and guardians) | **No** for callback — used as **WhatsApp `to`** via recipient resolver | `Patient` also has encrypted `work_phone`, `insurance_phone` — not referenced in reminder send path |
| Twilio sender | `config('services.twilio.from')` / `TWILIO_FROM_NUMBER` | **No** — outbound sender, not a template variable | Present in `.env` locally (`+96181995013` in workspace `.env`); not in `AdminSetting` |
| Admin settings | `admin_settings` model | **No phone columns** | `AdminSetting::$fillable` has toggles only (e.g. `whatsapp_reminders_enabled`) |

**Local DB population:** `php artisan tinker` could not run in this environment (Composer platform requires PHP `>= 8.4.1`, shell has `8.3.6`). Row counts for populated phones were **not** inspected.

**Similar-purpose usage today:** The same location-then-therapist phone chain in `formatClinicContactPhoneVariable()` populates clinic `{{5}}` and private `{{4}}` in the **current** index scheme.

---

## 5. Physio Settings — message preview

**Location:** Settings → Appointment tab → “Preview” card when `$appointmentRemindersEnabled` and a preview location exists.

- Blade: `resources/views/filament/physio/pages/settings.blade.php` (Alpine scope + `<x-appointment-reminder-preview />`)
- Component: `resources/views/components/appointment-reminder-preview.blade.php`

**Template text:** Hardcoded English/Arabic copy in the Blade component — **not** loaded from Twilio and **not** produced by `buildReminderVariables()`.

Clinic bubble (excerpt):

```26:31:resources/views/components/appointment-reminder-preview.blade.php
                        <div class="appt-phone__bubble" x-show="template === 'clinic'">
                            <p class="appt-phone__headline">Appointment Reminder</p>
                            <p>Hello x, this is a reminder that you have an appointment tomorrow at x with <span x-text="value(therapistName)"></span>.</p>
                            <p>Location: <span x-text="value(formattedLocation())"></span></p>
                            <p>Please arrive 15 minutes early.</p>
                            <p>For questions or rescheduling, call <span x-text="value(phone)"></span>.</p>
```

Private bubble uses the same “tomorrow at x” pattern without location block (`appointment-reminder-preview.blade.php` lines 42–49).

**Dynamic values in preview:**

| UI slot | Source |
|---------|--------|
| Therapist name | Alpine `$wire.entangle('formReminderDisplayName').live` (mirrors `Settings::reminderTherapistName()` logic, not the service) |
| Location | Alpine `formattedLocation()` from `formPreviewLocation.address` + `maps_url` (same ` — ` join as send path) |
| Phone | Alpine `$wire.entangle('formPreviewLocation.phone').live` |
| Patient name / date / time | Static `x` or “tomorrow” / “غدًا” — **not** tied to a real appointment row |

```785:809:resources/views/filament/physio/pages/settings.blade.php
                    x-data="{
                        template: 'clinic',
                        location: $wire.entangle('formPreviewLocation.address').live,
                        phone: $wire.entangle('formPreviewLocation.phone').live,
                        mapsUrl: $wire.entangle('formPreviewLocation.maps_url').live,
                        therapistName: $wire.entangle('formReminderDisplayName').live,
                        value(value) {
                            const normalized = String(value || '').trim();

                            return normalized === '' ? 'x' : normalized;
                        },
                        formattedLocation() {
                            ...
                        },
                    }"
```

**Drift vs real send path:** Preview copy assumes **relative “tomorrow”** and collapses date+time into prose; send path puts **only time** in variable `2` and never sends date. Preview structure is closer to **incoming** Twilio English (“on … at … with …”) than current code indices, but still hardcoded and not index-aligned.

**No `appt-reminder-preview__vars` variable list** in current Settings Blade (CSS classes exist in `settings.css`; no live dt/dd variable map in the view grep).

---

## 6. `sanitizeReminderVariables()`

```647:667:app/Domains/Appointments/Services/AppointmentReminderService.php
    private function sanitizeReminderVariables(array $variables, bool $clinic): array
    {
        $fallbacks = [
            '1' => 'Patient',
            '2' => 'soon',
            '3' => 'Therapist',
            '4' => $clinic ? 'Clinic location' : 'Contact your clinic',
            '5' => 'Contact your clinic',
        ];

        $clean = [];

        foreach ($variables as $key => $value) {
            $key = (string) $key;
            $text = trim(str_replace(["\r", "\n", "\t"], ' ', (string) $value));
            $collapsed = preg_replace('/ {5,}/', '    ', $text);
            $text = is_string($collapsed) ? $collapsed : $text;
            $clean[$key] = $text !== '' ? $text : ($fallbacks[$key] ?? 'n/a');
        }

        return $clean;
    }
```

- **Does not assume a fixed array length** — iterates whatever keys exist in `$variables`.
- **Does not strip or reject extra keys** — a 6th key would pass through sanitization like any other.
- **Fallback map only defines `1`–`5`:** empty `6` would become `'n/a'`, not `'Contact your clinic'`.
- **`$clinic` flag** only changes the fallback for empty `'4'` (location vs “Contact your clinic”).

Related: `auditReminderContentVariables()` masks `'4'` and `'5'` as contact/location; other keys use generic masking. Key `'2'` is stored **unredacted** in audits (currently time).

---

## 7. Tests asserting variable count, order, or slot semantics

All in `tests/Feature/Domains/Appointments/AppointmentReminderTest.php` unless noted.

| Test name | What it asserts |
|-----------|-----------------|
| `sends approved variables and marks success so replay cannot duplicate delivery` | Clinic full payload keys `1`–`5`; `'2' => '2:30 PM'`; audit `content_variable_2` |
| `records redacted reminder content variables on send` | Private `'2' => '4:00 PM'`; `'4'` phone masked in audit |
| `uses account full name for reminder variable three when no reminder display name override is saved` | Private `variables['3']` therapist name |
| `uses reminder_display_name override for reminder variable three when set` | Private `variables['3']` |
| `reverts reminder display name override to null on empty save and falls back to account name on send` | Private `variables['3']` |
| `uses default therapist location fallbacks for clinic reminders when appointment has no linked location` | `toHaveKeys(['1','2','3','4','5'])`; `'4'` address; `'5'` location phone |
| `uses linked therapist location address and phone for clinic reminder variables` | `'4'` / `'5'` address and phone |
| `uses the assigned clinic location in reminder variables after that location is soft-deleted` | `'4'` / `'5'` from soft-deleted assigned location |
| `appends maps_url onto clinic reminder variable four when the location has a maps link` | `'4'` includes maps URL; `toHaveKeys` 5 keys |
| `sanitizes a multiline clinic address into a single-line content variable four` | `'4'` newline collapse; 5 keys |
| `strips carriage returns and tabs from clinic location address in content variables` | `'4'` sanitization |
| `leaves clinic reminder variable four unchanged when maps_url is null` | `'4'` address only |
| `never sends a three-variable payload for clinic appointment reminders` | `toHaveCount(5)`, not 3; fallbacks for empty location/phone |
| `sends the private template SID when location_type is private` | Exact 4-key payload including `'4' => 'Contact your clinic'` |
| `sends therapist phone as private reminder variable four` | Exact 4-key payload with therapist phone in `'4'` |
| `strips tabs and newlines from reminder content variables` | `array_keys($variables))->toHaveCount(4)` |

**Not asserting template variables:** `tests/Feature/Domains/Appointments/AppointmentReminderNajdiSpecTest.php` (timing/arming/reschedule behavior).  
**Resolver tests:** `tests/Unit/Domains/Appointments/Services/AppointmentReminderTemplateResolverTest.php` — SID/name only, no variable payloads.

---

## 8. Other codebase assumptions (clinic 5 / private 4)

| Location | Assumption |
|----------|------------|
| `.env.example` / `env/.env.example` | Comments document clinic 5 vars, private 4 vars; `{{2}}` = **time** |
| `docs/[04] Main/TheraLink-Project-Flows.md` (~L746–747) | **Stale:** still describes **3** variables (name, time, therapist) for reminders |
| `docs/najdi/audits/reminder-flow-full-audit.md` | Clinic 5 / private 4; `{{2}}` time-only at send |
| `docs/najdi/audits/reminder-stale-time-audit.md` | Twilio `{{2}}` documented as time from `buildReminderVariables()` |
| `docs/najdi/audits/reminder-timing-modes-phase2-report.md` | Explicit “`{{1}}`–`{{5}}`” unchanged |
| `docs/najdi/audits/whatsapp-send-failure-2026-09-03.md` | Historical Twilio {{1}}–{{5}} clinic / {{1}}–{{4}} private |
| `AppointmentReminderService::auditReminderContentVariables()` | Treats `'4'` and `'5'` specially; `'2'` unmasked |
| `AppointmentReminderService::sanitizeReminderVariables()` | Fallback literals only through `'5'` |
| `tests/Feature/Domains/Appointments/AppointmentReminderTest.php` | Multiple exact payload expectations (§7) |

**Application PHP outside the service:** No other producers of appointment reminder `contentVariables` were found (grep for `buildReminderVariables`, assignment to `$variables['1']`… in `app/`).

---

## Open decisions for Najdi

### 1. Date format to standardize on for template `{{2}}`

Recon found **no existing formatted appointment date** in the reminder send path. Candidate conventions already used in product surfaces:

- **`M d, Y`** / **`M j, Y`** — patient portal sessions, referrals, exports (common “human” date)
- **`D, M d`** — physio appointment detail label (no year)
- **`l, F j, Y`** / **`l, M d Y`** — PDF schedule exports (verbose)
- **`Y-m-d`** — subscription notification sentences, form values, ISO-style storage
- **Relative wording** — preview UI only (“tomorrow” / “غدًا”); **not** implemented on send today

Also decide: **locale** (English template vs Arabic template — same PHP format for both vs localized `translatedFormat`), and **timezone** (`Asia/Beirut` app default vs explicit on `$appointment->date`).

### 2. Which phone field should populate the callback variable (incoming clinic `{{6}}` / private `{{5}}`)

Options **actually present in the codebase** today:

1. **`therapist_locations.phone`** for the resolved clinic location (already first choice for current clinic `{{5}}` / private fallback chain when location is null)
2. **`users.phone`** on the appointment’s therapist (already second choice / private path when no location phone)
3. **`formPreviewLocation.phone` / saved location record** — same as (1) after therapist saves location in Settings
4. **`TWILIO_FROM_NUMBER`** — configured business sender; **not** used as a template variable anywhere in reminder code today
5. **Admin / platform support number** — **no** `AdminSetting` or admin-configured business phone field found
6. **Patient or guardian phones** — used as delivery target, not as callback source in current design

Current implementation already encodes a **location → therapist → literal fallback** policy in `formatClinicContactPhoneVariable()`; Najdi to confirm whether incoming `{{6}}`/`{{5}}` should keep that policy or pull from a new/global number.
